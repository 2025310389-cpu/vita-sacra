<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function responderCancelacionAportacion(
    int $estadoHttp,
    array $respuesta
): void {
    http_response_code($estadoHttp);

    echo json_encode(
        $respuesta,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function leerConfiguracionCancelacionAportacion(
    string $nombre
): ?string {
    $valor = $_ENV[$nombre]
        ?? $_SERVER[$nombre]
        ?? getenv($nombre);

    if (!is_string($valor) || trim($valor) === '') {
        return null;
    }

    return trim($valor);
}

function solicitudHttpCancelacionAportacion(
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

function centavosCancelacionAportacion($valor): ?int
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
    $centavos = str_pad($partes[1] ?? '', 2, '0');

    return ($unidades * 100) + (int)$centavos;
}

function validarOrdenCancelacionAportacion(
    array $orden,
    string $idOrden,
    string $monto,
    string $merchantId
): array {
    $unidades = $orden['purchase_units'] ?? null;

    if (
        ($orden['id'] ?? null) !== $idOrden
        || !is_array($unidades)
        || count($unidades) !== 1
    ) {
        throw new RuntimeException(
            'PayPal devolvió una orden distinta de la esperada.'
        );
    }

    $unidad = $unidades[0];
    $importePaypal = $unidad['amount']['value'] ?? null;
    $monedaPaypal = $unidad['amount']['currency_code'] ?? null;
    $beneficiarioPaypal = $unidad['payee']['merchant_id'] ?? null;

    if (
        !is_string($importePaypal)
        || centavosCancelacionAportacion($importePaypal)
            !== centavosCancelacionAportacion($monto)
        || $monedaPaypal !== 'MXN'
        || !is_string($beneficiarioPaypal)
        || !hash_equals($merchantId, $beneficiarioPaypal)
    ) {
        throw new RuntimeException(
            'El importe, la moneda o el beneficiario no coinciden con PayPal.'
        );
    }

    return $unidad;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');

    responderCancelacionAportacion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

if (!verificarCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    responderCancelacionAportacion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderCancelacionAportacion(400, [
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
    responderCancelacionAportacion(400, [
        'error' => 'El contenido de la solicitud no es JSON válido.'
    ]);
}

$idOrden = is_array($entrada)
    ? ($entrada['orderID'] ?? null)
    : null;

if (
    !is_string($idOrden)
    || !preg_match('/\A[A-Za-z0-9-]{1,150}\z/', $idOrden)
) {
    responderCancelacionAportacion(422, [
        'error' => 'El identificador de la orden no es válido.'
    ]);
}

$ordenPendiente = $_SESSION['aportaciones_pendientes'][$idOrden] ?? null;

if (
    !is_array($ordenPendiente)
    || !isset($ordenPendiente['monto'], $ordenPendiente['creado_en'])
    || (int)$ordenPendiente['creado_en'] < time() - 1800
) {
    responderCancelacionAportacion(403, [
        'error' => 'La orden no pertenece a esta sesión o ya expiró.'
    ]);
}

$montoEsperado = $ordenPendiente['monto'];
$centavosEsperados = centavosCancelacionAportacion($montoEsperado);

if (
    $centavosEsperados === null
    || $centavosEsperados < 1000
    || $centavosEsperados > 1000000
) {
    responderCancelacionAportacion(422, [
        'error' => 'El importe asociado a la orden no es válido.'
    ]);
}

$clientId = leerConfiguracionCancelacionAportacion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionCancelacionAportacion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionCancelacionAportacion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderCancelacionAportacion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

try {
    $consulta = $mysqli->prepare(
        "SELECT id_pago, monto, moneda, entorno, estatus, paypal_capture_id
         FROM pagos
         WHERE paypal_order_id = ?
           AND tipo = 'aportacion'
           AND promocion_id IS NULL
         LIMIT 1"
    );

    $consulta->bind_param('s', $idOrden);
    $consulta->execute();
    $pago = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    if (!$pago) {
        responderCancelacionAportacion(404, [
            'error' => 'No se encontró el registro de esta aportación.'
        ]);
    }

    if ($pago['estatus'] === 'completado' || $pago['paypal_capture_id'] !== null) {
        responderCancelacionAportacion(409, [
            'error' => 'La aportación ya tiene una captura registrada y no se puede cancelar.'
        ]);
    }

    if (
        !in_array($pago['estatus'], ['creado', 'aprobado'], true)
        || $pago['moneda'] !== 'MXN'
        || $pago['entorno'] !== 'sandbox'
        || centavosCancelacionAportacion((string)$pago['monto'])
            !== $centavosEsperados
    ) {
        responderCancelacionAportacion(409, [
            'error' => 'El estado o los datos de esta aportación no coinciden.'
        ]);
    }

    $apiBase = 'https://api-m.sandbox.paypal.com';

    $respuestaToken = solicitudHttpCancelacionAportacion(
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
            'PayPal no autorizó la consulta. HTTP '
            . $respuestaToken['estado_http']
        );
    }

    $respuestaOrden = solicitudHttpCancelacionAportacion(
        'GET',
        $apiBase . '/v2/checkout/orders/' . rawurlencode($idOrden),
        [
            'Accept: application/json',
            'Authorization: Bearer ' . $token
        ]
    );

    if (
        $respuestaOrden['estado_http'] < 200
        || $respuestaOrden['estado_http'] >= 300
    ) {
        throw new RuntimeException(
            'PayPal no pudo consultar la orden. HTTP '
            . $respuestaOrden['estado_http']
        );
    }

    $ordenPaypal = $respuestaOrden['datos'];
    $unidad = validarOrdenCancelacionAportacion(
        $ordenPaypal,
        $idOrden,
        $montoEsperado,
        $merchantId
    );

    $capturas = $unidad['payments']['captures'] ?? [];

    if (!is_array($capturas)) {
        throw new RuntimeException(
            'PayPal devolvió datos de captura inválidos.'
        );
    }

    foreach ($capturas as $captura) {
        if (
            is_array($captura)
            && in_array(
                $captura['status'] ?? null,
                ['PENDING', 'COMPLETED'],
                true
            )
        ) {
            responderCancelacionAportacion(409, [
                'error' => 'PayPal muestra una captura iniciada. No se cambiará el estado a cancelado.'
            ]);
        }
    }

    $estadoPaypal = $ordenPaypal['status'] ?? null;

    if ($estadoPaypal === 'CREATED' || $estadoPaypal === 'VOIDED') {
        $nuevoEstado = 'cancelado';
    } elseif ($estadoPaypal === 'APPROVED') {
        $nuevoEstado = 'aprobado';
    } elseif ($estadoPaypal === 'COMPLETED') {
        responderCancelacionAportacion(409, [
            'error' => 'PayPal ya completó la orden. Debe confirmarse en el endpoint de captura.'
        ]);
    } else {
        responderCancelacionAportacion(409, [
            'error' => 'PayPal no permite confirmar la cancelación de esta orden.'
        ]);
    }

    $mysqli->begin_transaction();

    try {
        $consultaBloqueo = $mysqli->prepare(
            "SELECT estatus, paypal_capture_id
             FROM pagos
             WHERE paypal_order_id = ?
               AND tipo = 'aportacion'
               AND promocion_id IS NULL
             LIMIT 1
             FOR UPDATE"
        );

        $consultaBloqueo->bind_param('s', $idOrden);
        $consultaBloqueo->execute();
        $pagoActual = $consultaBloqueo->get_result()->fetch_assoc();
        $consultaBloqueo->close();

        if (!$pagoActual) {
            throw new RuntimeException(
                'El registro local de la aportación dejó de estar disponible.'
            );
        }

        if (
            $pagoActual['estatus'] === 'completado'
            || $pagoActual['paypal_capture_id'] !== null
        ) {
            throw new RuntimeException(
                'La aportación fue capturada durante la solicitud de cancelación.'
            );
        }

        if ($pagoActual['estatus'] === 'cancelado') {
            $nuevoEstado = 'cancelado';
        } elseif (
            !in_array($pagoActual['estatus'], ['creado', 'aprobado'], true)
        ) {
            throw new RuntimeException(
                'El estado local no permite cancelar esta aportación.'
            );
        } else {
            $actualizar = $mysqli->prepare(
                "UPDATE pagos
                 SET estatus = ?
                 WHERE paypal_order_id = ?
                   AND tipo = 'aportacion'
                   AND estatus IN ('creado', 'aprobado')
                   AND paypal_capture_id IS NULL"
            );

            $actualizar->bind_param('ss', $nuevoEstado, $idOrden);
            $actualizar->execute();
            $actualizar->close();
        }

        $mysqli->commit();
    } catch (Throwable $error) {
        $mysqli->rollback();
        throw $error;
    }

    $_SESSION['aportaciones_pendientes'][$idOrden]['estado'] = $nuevoEstado;
    session_write_close();

    responderCancelacionAportacion(200, [
        'ok' => true,
        'estado' => $nuevoEstado
    ]);
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo registrar la cancelación de una aportación. '
        . $error->getMessage()
    );

    responderCancelacionAportacion(502, [
        'error' => 'No se pudo confirmar el estado de la orden con PayPal.'
    ]);
}