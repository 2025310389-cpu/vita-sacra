<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function responderCapturaAportacion(int $estadoHttp, array $respuesta): void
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

function leerConfiguracionCapturaAportacion(string $nombre): ?string
{
    $valor = $_ENV[$nombre]
        ?? $_SERVER[$nombre]
        ?? getenv($nombre);

    if (!is_string($valor) || trim($valor) === '') {
        return null;
    }

    return trim($valor);
}

function solicitudHttpCapturaAportacion(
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

function centavosCapturaAportacion($valor): ?int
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

function validarOrdenCapturaAportacion(
    array $orden,
    string $idOrdenEsperado,
    string $montoEsperado,
    string $merchantId
): array {
    $unidades = $orden['purchase_units'] ?? null;

    if (
        ($orden['id'] ?? null) !== $idOrdenEsperado
        || !is_array($unidades)
        || count($unidades) !== 1
    ) {
        throw new RuntimeException(
            'La respuesta de PayPal no corresponde con la orden esperada.'
        );
    }

    $unidad = $unidades[0];
    $importe = $unidad['amount']['value'] ?? null;
    $moneda = $unidad['amount']['currency_code'] ?? null;
    $beneficiario = $unidad['payee']['merchant_id'] ?? null;

    if (
        !is_string($importe)
        || centavosCapturaAportacion($importe)
            !== centavosCapturaAportacion($montoEsperado)
    ) {
        throw new RuntimeException(
            'El importe de la orden de PayPal no coincide con la aportación.'
        );
    }

    if ($moneda !== 'MXN') {
        throw new RuntimeException(
            'La moneda de la orden de PayPal no es MXN.'
        );
    }

    if (
        $beneficiario !== null
        && (
            !is_string($beneficiario)
            || !hash_equals($merchantId, $beneficiario)
        )
    ) {
        throw new RuntimeException(
            'El beneficiario informado por PayPal no coincide con Vita Sacra.'
        );
    }

    return $unidad;
}

function validarOrdenCompletadaAportacion(
    array $orden,
    string $idOrdenEsperado,
    string $montoEsperado,
    string $merchantId
): array {
    $unidades = $orden['purchase_units'] ?? null;

    if (
        ($orden['id'] ?? null) !== $idOrdenEsperado
        || ($orden['status'] ?? null) !== 'COMPLETED'
        || !is_array($unidades)
        || count($unidades) !== 1
    ) {
        throw new RuntimeException(
            'PayPal no devolvió la orden esperada como completada.'
        );
    }

    $unidad = $unidades[0];
    $importe = $unidad['amount']['value'] ?? null;
    $moneda = $unidad['amount']['currency_code'] ?? null;
    $beneficiario = $unidad['payee']['merchant_id'] ?? null;

    if (
        $importe !== null
        && (
            !is_string($importe)
            || centavosCapturaAportacion($importe)
                !== centavosCapturaAportacion($montoEsperado)
        )
    ) {
        throw new RuntimeException(
            'El importe de la orden completada no coincide con la aportación.'
        );
    }

    if ($moneda !== null && $moneda !== 'MXN') {
        throw new RuntimeException(
            'La moneda de la orden completada no es MXN.'
        );
    }

    if (
        $beneficiario !== null
        && (
            !is_string($beneficiario)
            || !hash_equals($merchantId, $beneficiario)
        )
    ) {
        throw new RuntimeException(
            'El beneficiario de la orden completada no coincide con Vita Sacra.'
        );
    }

    return $unidad;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');

    responderCapturaAportacion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

if (!verificarCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    responderCapturaAportacion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderCapturaAportacion(400, [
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
    responderCapturaAportacion(400, [
        'error' => 'El contenido de la solicitud no es JSON válido.'
    ]);
}

if (!is_array($entrada)) {
    responderCapturaAportacion(400, [
        'error' => 'La solicitud no tiene el formato esperado.'
    ]);
}

$idOrden = $entrada['orderID'] ?? null;

if (
    !is_string($idOrden)
    || !preg_match('/\A[A-Za-z0-9-]{1,150}\z/', $idOrden)
) {
    responderCapturaAportacion(422, [
        'error' => 'El identificador de la orden no es válido.'
    ]);
}

$ordenPendiente = $_SESSION['aportaciones_pendientes'][$idOrden] ?? null;

if (
    !is_array($ordenPendiente)
    || !isset($ordenPendiente['monto'], $ordenPendiente['creado_en'])
    || (int)$ordenPendiente['creado_en'] < time() - 1800
) {
    responderCapturaAportacion(403, [
        'error' => 'La orden no pertenece a esta sesión o ya expiró. Inicia una nueva aportación.'
    ]);
}

$montoEsperado = $ordenPendiente['monto'];
$centavosEsperados = centavosCapturaAportacion($montoEsperado);

if (
    $centavosEsperados === null
    || $centavosEsperados < 1000
    || $centavosEsperados > 1000000
) {
    responderCapturaAportacion(422, [
        'error' => 'El importe asociado a la orden no es válido.'
    ]);
}

$clientId = leerConfiguracionCapturaAportacion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionCapturaAportacion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionCapturaAportacion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderCapturaAportacion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

try {
    $consultaPago = $mysqli->prepare(
        "SELECT id_pago, monto, moneda, entorno, estatus, paypal_capture_id
         FROM pagos
         WHERE paypal_order_id = ?
           AND tipo = 'aportacion'
           AND promocion_id IS NULL
         LIMIT 1"
    );

    $consultaPago->bind_param('s', $idOrden);
    $consultaPago->execute();
    $pago = $consultaPago->get_result()->fetch_assoc();
    $consultaPago->close();

    if (!$pago) {
        responderCapturaAportacion(404, [
            'error' => 'No se encontró el registro de esta aportación.'
        ]);
    }

    $centavosRegistrados = centavosCapturaAportacion((string)$pago['monto']);

    if (
        $centavosRegistrados !== $centavosEsperados
        || $pago['moneda'] !== 'MXN'
        || $pago['entorno'] !== 'sandbox'
    ) {
        throw new RuntimeException(
            'Los datos del registro local no coinciden con la orden.'
        );
    }

    if (
        !in_array($pago['estatus'], ['creado', 'aprobado', 'completado'], true)
    ) {
        responderCapturaAportacion(409, [
            'error' => 'Esta aportación no está en un estado que permita capturarla.'
        ]);
    }

    $apiBase = 'https://api-m.sandbox.paypal.com';

    $respuestaToken = solicitudHttpCapturaAportacion(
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
            'PayPal no autorizó la captura. HTTP '
            . $respuestaToken['estado_http']
        );
    }

    $encabezadosPaypal = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Bearer ' . $token
    ];

    $respuestaOrden = solicitudHttpCapturaAportacion(
        'GET',
        $apiBase . '/v2/checkout/orders/' . rawurlencode($idOrden),
        $encabezadosPaypal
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

    validarOrdenCapturaAportacion(
        $ordenPaypal,
        $idOrden,
        $montoEsperado,
        $merchantId
    );

    if (($ordenPaypal['status'] ?? null) === 'APPROVED') {
        $idempotenciaCaptura = substr(
            hash('sha256', 'vita-sacra-aportacion:' . $idOrden),
            0,
            32
        );

        $respuestaCaptura = solicitudHttpCapturaAportacion(
            'POST',
            $apiBase
                . '/v2/checkout/orders/'
                . rawurlencode($idOrden)
                . '/capture',
            array_merge(
                $encabezadosPaypal,
                [
                    'PayPal-Request-Id: ' . $idempotenciaCaptura,
                    'Prefer: return=representation'
                ]
            ),
            '{}'
        );

        if (
            $respuestaCaptura['estado_http'] >= 200
            && $respuestaCaptura['estado_http'] < 300
        ) {
            $ordenPaypal = $respuestaCaptura['datos'];
        } else {
            // Si otra solicitud capturó primero, se vuelve a consultar el estado oficial.
            $respuestaOrdenFinal = solicitudHttpCapturaAportacion(
                'GET',
                $apiBase . '/v2/checkout/orders/' . rawurlencode($idOrden),
                $encabezadosPaypal
            );

            if (
                $respuestaOrdenFinal['estado_http'] < 200
                || $respuestaOrdenFinal['estado_http'] >= 300
            ) {
                throw new RuntimeException(
                    'PayPal no confirmó el resultado de la captura. HTTP '
                    . $respuestaCaptura['estado_http']
                );
            }

            $ordenPaypal = $respuestaOrdenFinal['datos'];
        }
    }

    $unidadFinal = validarOrdenCompletadaAportacion(
        $ordenPaypal,
        $idOrden,
        $montoEsperado,
        $merchantId
    );

    $capturas = $unidadFinal['payments']['captures'] ?? null;

    if (!is_array($capturas) || count($capturas) !== 1) {
        throw new RuntimeException(
            'PayPal no devolvió exactamente una captura para la orden.'
        );
    }

    $captura = $capturas[0];
    $idCaptura = $captura['id'] ?? null;
    $estadoCaptura = $captura['status'] ?? null;
    $montoCapturado = $captura['amount']['value'] ?? null;
    $monedaCapturada = $captura['amount']['currency_code'] ?? null;

    if (
        !is_string($idCaptura)
        || $idCaptura === ''
        || $estadoCaptura !== 'COMPLETED'
        || !is_string($montoCapturado)
        || centavosCapturaAportacion($montoCapturado) !== $centavosEsperados
        || $monedaCapturada !== 'MXN'
    ) {
        throw new RuntimeException(
            'Los datos de la captura de PayPal no coinciden con la orden.'
        );
    }

    $mysqli->begin_transaction();

    try {
        $consultaBloqueo = $mysqli->prepare(
            "SELECT id_pago, monto, moneda, entorno, estatus, paypal_capture_id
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

        if ($pagoActual['estatus'] === 'completado') {
            if (
                !is_string($pagoActual['paypal_capture_id'])
                || !hash_equals(
                    $pagoActual['paypal_capture_id'],
                    $idCaptura
                )
            ) {
                throw new RuntimeException(
                    'El registro local ya tiene otra captura asociada.'
                );
            }
        } else {
            if (
                !in_array(
                    $pagoActual['estatus'],
                    ['creado', 'aprobado'],
                    true
                )
                || $pagoActual['paypal_capture_id'] !== null
            ) {
                throw new RuntimeException(
                    'El estado local del pago no permite confirmar esta captura.'
                );
            }

            $idPago = (int)$pagoActual['id_pago'];

            $actualizarPago = $mysqli->prepare(
                "UPDATE pagos
                 SET paypal_capture_id = ?,
                     estatus = 'completado',
                     fecha_confirmacion = CURRENT_TIMESTAMP
                 WHERE id_pago = ?
                   AND estatus IN ('creado', 'aprobado')
                   AND paypal_capture_id IS NULL"
            );

            $actualizarPago->bind_param('si', $idCaptura, $idPago);
            $actualizarPago->execute();

            if ($actualizarPago->affected_rows !== 1) {
                $actualizarPago->close();

                throw new RuntimeException(
                    'No se pudo guardar la confirmación de la captura.'
                );
            }

            $actualizarPago->close();
        }

        $mysqli->commit();
    } catch (Throwable $error) {
        $mysqli->rollback();
        throw $error;
    }

    $_SESSION['aportaciones_pendientes'][$idOrden]['completado'] = true;
    session_write_close();

    responderCapturaAportacion(200, [
        'ok' => true,
        'estado' => 'completado',
        'monto' => $montoEsperado,
        'moneda' => 'MXN'
    ]);
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo confirmar una aportación. '
        . $error->getMessage()
    );

    responderCapturaAportacion(502, [
        'error' => 'El servidor no pudo confirmar el pago con PayPal. No se marcará como completado.'
    ]);
}