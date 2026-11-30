<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereRol($mysqli, 'anunciante');

function responderOrdenPromocion(int $estadoHttp, array $respuesta): void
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

function leerConfiguracionOrdenPromocion(string $nombre): ?string
{
    $valor = $_ENV[$nombre]
        ?? $_SERVER[$nombre]
        ?? getenv($nombre);

    if (!is_string($valor) || trim($valor) === '') {
        return null;
    }

    return trim($valor);
}

function solicitudHttpOrdenPromocion(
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

function centavosOrdenPromocion($valor): ?int
{
    if (!is_string($valor)) {
        return null;
    }

    $valor = trim($valor);

    if (!preg_match('/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/', $valor)) {
        return null;
    }

    $partes = explode('.', $valor, 2);
    $unidades = (int)$partes[0];
    $centavos = str_pad($partes[1] ?? '', 2, '0');

    return ($unidades * 100) + (int)$centavos;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');

    responderOrdenPromocion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

if (!verificarCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    responderOrdenPromocion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderOrdenPromocion(400, [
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
    responderOrdenPromocion(400, [
        'error' => 'El contenido de la solicitud no es JSON válido.'
    ]);
}

$idRecibido = is_array($entrada)
    ? ($entrada['promocion_id'] ?? null)
    : null;

$idPromocion = is_scalar($idRecibido)
    ? filter_var(
        $idRecibido,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    )
    : false;

if ($idPromocion === false) {
    responderOrdenPromocion(422, [
        'error' => 'El identificador de la promoción no es válido.'
    ]);
}

$idAnunciante = (int)$_SESSION['id_usr'];

$clientId = leerConfiguracionOrdenPromocion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionOrdenPromocion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionOrdenPromocion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderOrdenPromocion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

$transaccionIniciada = false;

try {
    $mysqli->begin_transaction();
    $transaccionIniciada = true;

    $consultaPromocion = $mysqli->prepare(
        "SELECT
            id_promocion,
            anunciante_id,
            establecimiento_id,
            espacio_id,
            recurso_id,
            titulo,
            url_destino,
            estatus,
            precio_snapshot,
            dias_snapshot
         FROM promociones
         WHERE id_promocion = ?
           AND anunciante_id = ?
         LIMIT 1
         FOR UPDATE"
    );
    $consultaPromocion->bind_param(
        'ii',
        $idPromocion,
        $idAnunciante
    );
    $consultaPromocion->execute();
    $promocion = $consultaPromocion
        ->get_result()
        ->fetch_assoc();
    $consultaPromocion->close();

    if (!$promocion || $promocion['estatus'] !== 'aprobada') {
        responderOrdenPromocion(409, [
            'error' => 'Solo puedes pagar una promoción propia que esté aprobada.'
        ]);
    }

    if (
        $promocion['precio_snapshot'] === null
        || $promocion['dias_snapshot'] === null
    ) {
        responderOrdenPromocion(409, [
            'error' => 'La promoción no tiene una tarifa y vigencia válidas.'
        ]);
    }

    $monto = number_format(
        (float)$promocion['precio_snapshot'],
        2,
        '.',
        ''
    );
    $centavos = centavosOrdenPromocion($monto);
    $dias = (int)$promocion['dias_snapshot'];

    if ($centavos === null || $centavos <= 0 || $dias <= 0) {
        responderOrdenPromocion(409, [
            'error' => 'La tarifa o vigencia de la promoción no es válida.'
        ]);
    }

    $consultaEstablecimiento = $mysqli->prepare(
        "SELECT solicitante_id, estatus
         FROM establecimientos
         WHERE id_establecimiento = ?
         LIMIT 1
         FOR UPDATE"
    );
    $consultaEstablecimiento->bind_param(
        'i',
        $promocion['establecimiento_id']
    );
    $consultaEstablecimiento->execute();
    $establecimiento = $consultaEstablecimiento
        ->get_result()
        ->fetch_assoc();
    $consultaEstablecimiento->close();

    if (
        !$establecimiento
        || $establecimiento['estatus'] !== 'aprobado'
        || (int)$establecimiento['solicitante_id'] !== $idAnunciante
    ) {
        responderOrdenPromocion(409, [
            'error' => 'El establecimiento ya no está aprobado o no te pertenece.'
        ]);
    }

    $consultaEspacio = $mysqli->prepare(
        "SELECT activo
         FROM espacios_promocionales
         WHERE id_espacio = ?
         LIMIT 1
         FOR UPDATE"
    );
    $consultaEspacio->bind_param('i', $promocion['espacio_id']);
    $consultaEspacio->execute();
    $espacio = $consultaEspacio->get_result()->fetch_assoc();
    $consultaEspacio->close();

    if (!$espacio || (int)$espacio['activo'] !== 1) {
        responderOrdenPromocion(409, [
            'error' => 'El espacio promocional ya no está disponible.'
        ]);
    }

    $consultaCompletado = $mysqli->prepare(
        "SELECT id_pago
         FROM pagos
         WHERE promocion_id = ?
           AND tipo = 'promocion'
           AND estatus = 'completado'
         LIMIT 1
         FOR UPDATE"
    );
    $consultaCompletado->bind_param('i', $idPromocion);
    $consultaCompletado->execute();
    $pagoCompletado = $consultaCompletado
        ->get_result()
        ->fetch_assoc();
    $consultaCompletado->close();

    if ($pagoCompletado) {
        responderOrdenPromocion(409, [
            'error' => 'Esta promoción ya tiene un pago completado.'
        ]);
    }

    $consultaPendiente = $mysqli->prepare(
        "SELECT paypal_order_id, monto, moneda
         FROM pagos
         WHERE promocion_id = ?
           AND tipo = 'promocion'
           AND estatus IN ('creado', 'aprobado')
           AND paypal_capture_id IS NULL
         ORDER BY id_pago DESC
         LIMIT 1
         FOR UPDATE"
    );
    $consultaPendiente->bind_param('i', $idPromocion);
    $consultaPendiente->execute();
    $pagoPendiente = $consultaPendiente
        ->get_result()
        ->fetch_assoc();
    $consultaPendiente->close();

    if ($pagoPendiente) {
        $centavosPendientes = centavosOrdenPromocion(
            (string)$pagoPendiente['monto']
        );

        if (
            $centavosPendientes !== $centavos
            || $pagoPendiente['moneda'] !== 'MXN'
        ) {
            responderOrdenPromocion(409, [
                'error' => 'Ya existe una orden pendiente con datos distintos. Contacta a administración.'
            ]);
        }

        $idOrden = (string)$pagoPendiente['paypal_order_id'];
        $mysqli->commit();
        $transaccionIniciada = false;
    } else {
        $apiBase = 'https://api-m.sandbox.paypal.com';

        $respuestaToken = solicitudHttpOrdenPromocion(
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
                'PayPal no autorizó la creación de la orden. HTTP '
                . $respuestaToken['estado_http']
            );
        }

        $ordenSolicitada = [
            'intent' => 'CAPTURE',
            'purchase_units' => [
                [
                    'reference_id' => (string)$idPromocion,
                    'custom_id' => (string)$idPromocion,
                    'description' => 'Espacio promocional Vita Sacra',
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
            $ordenSolicitada,
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_THROW_ON_ERROR
        );

        $respuestaOrden = solicitudHttpOrdenPromocion(
            'POST',
            $apiBase . '/v2/checkout/orders',
            [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
                'Prefer: return=representation',
                'PayPal-Request-Id: ' . bin2hex(random_bytes(16))
            ],
            $cuerpoOrden
        );

        $datosOrden = $respuestaOrden['datos'];
        $idOrden = $datosOrden['id'] ?? null;
        $unidades = $datosOrden['purchase_units'] ?? null;
        $unidad = is_array($unidades) && count($unidades) === 1
            ? $unidades[0]
            : null;

        if (
            $respuestaOrden['estado_http'] < 200
            || $respuestaOrden['estado_http'] >= 300
            || !is_string($idOrden)
            || $idOrden === ''
            || ($datosOrden['status'] ?? null) !== 'CREATED'
            || !is_array($unidad)
            || (string)($unidad['custom_id'] ?? '') !== (string)$idPromocion
            || ($unidad['amount']['value'] ?? null) !== $monto
            || ($unidad['amount']['currency_code'] ?? null) !== 'MXN'
            || !is_string($unidad['payee']['merchant_id'] ?? null)
            || !hash_equals(
                $merchantId,
                $unidad['payee']['merchant_id']
            )
        ) {
            throw new RuntimeException(
                'PayPal devolvió una orden que no coincide con la promoción. HTTP '
                . $respuestaOrden['estado_http']
            );
        }

        $tipoPago = 'promocion';
        $moneda = 'MXN';
        $entorno = 'sandbox';

        $insertarPago = $mysqli->prepare(
            "INSERT INTO pagos (
                usr_id,
                promocion_id,
                tipo,
                paypal_order_id,
                monto,
                moneda,
                entorno,
                estatus
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'creado')"
        );
        $insertarPago->bind_param(
            'iisssss',
            $idAnunciante,
            $idPromocion,
            $tipoPago,
            $idOrden,
            $monto,
            $moneda,
            $entorno
        );
        $insertarPago->execute();
        $insertarPago->close();

        $mysqli->commit();
        $transaccionIniciada = false;
    }

    if (
        !isset($_SESSION['promociones_pendientes'])
        || !is_array($_SESSION['promociones_pendientes'])
    ) {
        $_SESSION['promociones_pendientes'] = [];
    }

    $_SESSION['promociones_pendientes'][$idOrden] = [
        'promocion_id' => (int)$idPromocion,
        'monto' => $monto,
        'moneda' => 'MXN',
        'creado_en' => time()
    ];

    session_write_close();

    responderOrdenPromocion(200, [
        'id' => $idOrden,
        'promocion_id' => (int)$idPromocion,
        'monto' => $monto,
        'moneda' => 'MXN'
    ]);
} catch (Throwable $error) {
    if ($transaccionIniciada) {
        $mysqli->rollback();
    }

    error_log(
        'Vita Sacra: no se pudo crear la orden de una promoción. '
        . $error->getMessage()
    );

    responderOrdenPromocion(502, [
        'error' => 'No se pudo crear la orden de pago. Inténtalo nuevamente.'
    ]);
}