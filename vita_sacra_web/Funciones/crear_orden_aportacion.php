<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function responderJsonAportacion(int $estadoHttp, array $respuesta): void
{
    http_response_code($estadoHttp);

    echo json_encode(
        $respuesta,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function leerConfiguracionAportacion(string $nombre): ?string
{
    $valor = $_ENV[$nombre]
        ?? $_SERVER[$nombre]
        ?? getenv($nombre);

    if (!is_string($valor) || trim($valor) === '') {
        return null;
    }

    return trim($valor);
}

function solicitudHttpPaypalAportacion(
    string $metodo,
    string $url,
    array $encabezados,
    ?string $cuerpo = null,
    ?string $usuario = null,
    ?string $contrasena = null
): array {
    $curl = curl_init($url);

    if ($curl === false) {
        throw new RuntimeException('No se pudo iniciar la solicitud HTTP.');
    }

    $opciones = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $metodo,
        CURLOPT_HTTPHEADER => $encabezados,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ];

    if ($cuerpo !== null) {
        $opciones[CURLOPT_POSTFIELDS] = $cuerpo;
    }

    if ($usuario !== null && $contrasena !== null) {
        $opciones[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
        $opciones[CURLOPT_USERPWD] = $usuario . ':' . $contrasena;
    }

    if (!curl_setopt_array($curl, $opciones)) {
        curl_close($curl);
        throw new RuntimeException('No se pudo configurar la solicitud HTTP.');
    }

    $contenido = curl_exec($curl);
    $errorCurl = curl_error($curl);
    $estadoHttp = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

    curl_close($curl);

    if ($contenido === false) {
        throw new RuntimeException(
            'Error de comunicación con PayPal: ' . $errorCurl
        );
    }

    $datos = json_decode($contenido, true);

    if (!is_array($datos)) {
        throw new RuntimeException('PayPal devolvió una respuesta inválida.');
    }

    return [
        'estado_http' => $estadoHttp,
        'datos' => $datos
    ];
}

function convertirMontoAportacionACentavos($valor): ?int
{
    if (!is_string($valor)) {
        return null;
    }

    $valor = trim($valor);

    if (!preg_match('/\A(?:0|[1-9]\d{0,4})(?:\.\d{1,2})?\z/', $valor)) {
        return null;
    }

    $partes = explode('.', $valor, 2);
    $unidades = (int)$partes[0];
    $centavosTexto = $partes[1] ?? '';
    $centavosTexto = str_pad($centavosTexto, 2, '0');

    return ($unidades * 100) + (int)$centavosTexto;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    responderJsonAportacion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

if (!verificarCSRF($csrf)) {
    responderJsonAportacion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderJsonAportacion(400, [
        'error' => 'La solicitud está vacía o excede el tamaño permitido.'
    ]);
}

try {
    $entrada = json_decode(
        $contenidoEntrada,
        true,
        16,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $error) {
    responderJsonAportacion(400, [
        'error' => 'El contenido de la solicitud no es JSON válido.'
    ]);
}

if (!is_array($entrada)) {
    responderJsonAportacion(400, [
        'error' => 'La solicitud no tiene el formato esperado.'
    ]);
}

$centavos = convertirMontoAportacionACentavos($entrada['monto'] ?? null);

if ($centavos === null || $centavos < 1000 || $centavos > 1000000) {
    responderJsonAportacion(422, [
        'error' => 'El importe debe estar entre $10 y $10,000 MXN, con máximo dos decimales.'
    ]);
}

$monto = sprintf(
    '%d.%02d',
    intdiv($centavos, 100),
    $centavos % 100
);

$clientId = leerConfiguracionAportacion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionAportacion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionAportacion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderJsonAportacion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

try {
    $idUsuario = null;

    if (
        isset($_SESSION['id_usr'])
        && verificarUsuarioActual($mysqli)
    ) {
        $idUsuario = (int)$_SESSION['id_usr'];
    }

    $apiBase = 'https://api-m.sandbox.paypal.com';

    $respuestaToken = solicitudHttpPaypalAportacion(
        'POST',
        $apiBase . '/v1/oauth2/token',
        [
            'Accept: application/json',
            'Accept-Language: es_MX',
            'Content-Type: application/x-www-form-urlencoded'
        ],
        'grant_type=client_credentials',
        $clientId,
        $clientSecret
    );

    $token = $respuestaToken['datos']['access_token'] ?? null;

    if (
        $respuestaToken['estado_http'] < 200
        || $respuestaToken['estado_http'] >= 300
        || !is_string($token)
        || $token === ''
    ) {
        throw new RuntimeException(
            'PayPal no autorizó la solicitud de acceso. HTTP '
            . $respuestaToken['estado_http']
        );
    }

    $solicitudOrden = [
        'intent' => 'CAPTURE',
        'purchase_units' => [
            [
                'description' => 'Aportación voluntaria a Vita Sacra',
                'payee' => [
                    'merchant_id' => $merchantId
                ],
                'amount' => [
                    'currency_code' => 'MXN',
                    'value' => $monto
                ]
            ]
        ]
    ];

    $cuerpoOrden = json_encode(
        $solicitudOrden,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_THROW_ON_ERROR
    );

    $idSolicitudPaypal = bin2hex(random_bytes(16));

    $respuestaOrden = solicitudHttpPaypalAportacion(
        'POST',
        $apiBase . '/v2/checkout/orders',
        [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
            'Prefer: return=representation',
            'PayPal-Request-Id: ' . $idSolicitudPaypal
        ],
        $cuerpoOrden
    );

    $datosOrden = $respuestaOrden['datos'];
    $idOrden = $datosOrden['id'] ?? null;
    $unidades = $datosOrden['purchase_units'] ?? null;
    $unidad = is_array($unidades) && count($unidades) === 1
        ? $unidades[0]
        : null;

    $montoPayPal = is_array($unidad)
        ? ($unidad['amount']['value'] ?? null)
        : null;

    $monedaPayPal = is_array($unidad)
        ? ($unidad['amount']['currency_code'] ?? null)
        : null;

    $comercioPayPal = is_array($unidad)
        ? ($unidad['payee']['merchant_id'] ?? null)
        : null;

    if (
        $respuestaOrden['estado_http'] < 200
        || $respuestaOrden['estado_http'] >= 300
        || !is_string($idOrden)
        || $idOrden === ''
        || ($datosOrden['status'] ?? null) !== 'CREATED'
        || !is_string($montoPayPal)
        || !hash_equals($monto, $montoPayPal)
        || $monedaPayPal !== 'MXN'
        || !is_string($comercioPayPal)
        || !hash_equals($merchantId, $comercioPayPal)
    ) {
        throw new RuntimeException(
            'PayPal devolvió una orden que no coincide con los datos esperados. HTTP '
            . $respuestaOrden['estado_http']
        );
    }

    $tipo = 'aportacion';
    $moneda = 'MXN';
    $entorno = 'sandbox';

    $mysqli->begin_transaction();

    try {
        $consulta = $mysqli->prepare(
            "INSERT INTO pagos (
                usr_id,
                promocion_id,
                tipo,
                paypal_order_id,
                monto,
                moneda,
                entorno,
                estatus
            ) VALUES (?, NULL, ?, ?, ?, ?, ?, 'creado')"
        );

        $consulta->bind_param(
            'isssss',
            $idUsuario,
            $tipo,
            $idOrden,
            $monto,
            $moneda,
            $entorno
        );

        $consulta->execute();
        $consulta->close();

        $mysqli->commit();
    } catch (Throwable $error) {
        $mysqli->rollback();
        throw $error;
    }

    if (
        !isset($_SESSION['aportaciones_pendientes'])
        || !is_array($_SESSION['aportaciones_pendientes'])
    ) {
        $_SESSION['aportaciones_pendientes'] = [];
    }

    $ahora = time();

    foreach ($_SESSION['aportaciones_pendientes'] as $ordenPendiente => $datosPendientes) {
        if (
            !is_array($datosPendientes)
            || !isset($datosPendientes['creado_en'])
            || (int)$datosPendientes['creado_en'] < $ahora - 1800
        ) {
            unset($_SESSION['aportaciones_pendientes'][$ordenPendiente]);
        }
    }

    while (count($_SESSION['aportaciones_pendientes']) >= 10) {
        $ordenMasAntigua = null;
        $fechaMasAntigua = PHP_INT_MAX;

        foreach ($_SESSION['aportaciones_pendientes'] as $ordenPendiente => $datosPendientes) {
            $fecha = (int)($datosPendientes['creado_en'] ?? 0);

            if ($fecha < $fechaMasAntigua) {
                $fechaMasAntigua = $fecha;
                $ordenMasAntigua = $ordenPendiente;
            }
        }

        if ($ordenMasAntigua === null) {
            break;
        }

        unset($_SESSION['aportaciones_pendientes'][$ordenMasAntigua]);
    }

    $_SESSION['aportaciones_pendientes'][$idOrden] = [
        'monto' => $monto,
        'moneda' => 'MXN',
        'creado_en' => $ahora
    ];

    session_write_close();

    responderJsonAportacion(200, [
        'id' => $idOrden
    ]);
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo crear una orden de aportación. '
        . $error->getMessage()
    );

    responderJsonAportacion(500, [
        'error' => 'No se pudo crear la orden de PayPal. Inténtalo nuevamente.'
    ]);
}