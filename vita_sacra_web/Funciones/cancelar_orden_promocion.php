<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereRol($mysqli, 'anunciante');

function responderCancelacionPromocion(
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

function leerConfiguracionCancelacionPromocion(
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

function solicitudHttpCancelacionPromocion(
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

function centavosCancelacionPromocion($valor): ?int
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

function validarOrdenCancelacionPromocion(
    array $orden,
    string $idOrden,
    int $idPromocion,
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
    $importe = $unidad['amount']['value'] ?? null;
    $moneda = $unidad['amount']['currency_code'] ?? null;
    $beneficiario = $unidad['payee']['merchant_id'] ?? null;
    $referencia = (string)($unidad['custom_id'] ?? '');

    if (
        $referencia !== (string)$idPromocion
        || !is_string($importe)
        || centavosCancelacionPromocion($importe)
            !== centavosCancelacionPromocion($monto)
        || $moneda !== 'MXN'
        || !is_string($beneficiario)
        || !hash_equals($merchantId, $beneficiario)
    ) {
        throw new RuntimeException(
            'Importe, moneda, promoción o beneficiario no coinciden con PayPal.'
        );
    }

    return $unidad;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');

    responderCancelacionPromocion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

if (!verificarCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    responderCancelacionPromocion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderCancelacionPromocion(400, [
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
    responderCancelacionPromocion(400, [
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
    responderCancelacionPromocion(422, [
        'error' => 'El identificador de la orden no es válido.'
    ]);
}

$pendiente = $_SESSION['promociones_pendientes'][$idOrden] ?? null;

if (
    !is_array($pendiente)
    || !isset(
        $pendiente['promocion_id'],
        $pendiente['monto'],
        $pendiente['creado_en']
    )
    || (int)$pendiente['creado_en'] < time() - 1800
) {
    responderCancelacionPromocion(403, [
        'error' => 'La orden no pertenece a esta sesión o ya expiró.'
    ]);
}

$idPromocion = filter_var(
    $pendiente['promocion_id'],
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$montoSesion = is_string($pendiente['monto'])
    ? $pendiente['monto']
    : '';
$centavosSesion = centavosCancelacionPromocion($montoSesion);

if (
    $idPromocion === false
    || $centavosSesion === null
    || $centavosSesion <= 0
    || ($pendiente['moneda'] ?? null) !== 'MXN'
) {
    responderCancelacionPromocion(422, [
        'error' => 'Los datos asociados a la orden no son válidos.'
    ]);
}

$idAnunciante = (int)$_SESSION['id_usr'];
$clientId = leerConfiguracionCancelacionPromocion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionCancelacionPromocion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionCancelacionPromocion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderCancelacionPromocion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

$transaccionIniciada = false;

try {
    $apiBase = 'https://api-m.sandbox.paypal.com';

    $respuestaToken = solicitudHttpCancelacionPromocion(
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

    $mysqli->begin_transaction();
    $transaccionIniciada = true;

    $consultaPago = $mysqli->prepare(
        "SELECT
            p.id_pago,
            p.monto,
            p.moneda,
            p.estatus,
            p.paypal_capture_id,
            pr.estatus AS estatus_promocion,
            pr.precio_snapshot
         FROM pagos p
         INNER JOIN promociones pr
            ON pr.id_promocion = p.promocion_id
         WHERE p.paypal_order_id = ?
           AND p.promocion_id = ?
           AND p.usr_id = ?
           AND p.tipo = 'promocion'
           AND p.entorno = 'sandbox'
         LIMIT 1
         FOR UPDATE"
    );
    $consultaPago->bind_param(
        'sii',
        $idOrden,
        $idPromocion,
        $idAnunciante
    );
    $consultaPago->execute();
    $pago = $consultaPago->get_result()->fetch_assoc();
    $consultaPago->close();

    if (!$pago) {
        throw new DomainException(
            'No se encontró una orden propia vinculada con esta promoción.'
        );
    }

    if (
        $pago['estatus'] === 'completado'
        || $pago['paypal_capture_id'] !== null
    ) {
        throw new DomainException(
            'La orden ya tiene una captura y no se puede cancelar.'
        );
    }

    $montoRegistrado = number_format(
        (float)$pago['monto'],
        2,
        '.',
        ''
    );
    $montoSnapshot = number_format(
        (float)$pago['precio_snapshot'],
        2,
        '.',
        ''
    );

    if (
        $pago['moneda'] !== 'MXN'
        || centavosCancelacionPromocion($montoRegistrado)
            !== $centavosSesion
        || centavosCancelacionPromocion($montoSnapshot)
            !== $centavosSesion
    ) {
        throw new DomainException(
            'El importe o moneda de la orden no coincide con el registro.'
        );
    }

    if (!in_array($pago['estatus'], ['creado', 'aprobado'], true)) {
        throw new DomainException(
            'El estado del pago ya no permite cancelar esta orden.'
        );
    }

    $respuestaOrden = solicitudHttpCancelacionPromocion(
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
    $unidad = validarOrdenCancelacionPromocion(
        $ordenPaypal,
        $idOrden,
        (int)$idPromocion,
        $montoRegistrado,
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
            throw new DomainException(
                'PayPal muestra una captura iniciada; no se marcará como cancelada.'
            );
        }
    }

    $estadoPaypal = $ordenPaypal['status'] ?? null;

    if ($estadoPaypal === 'CREATED' || $estadoPaypal === 'VOIDED') {
        $nuevoEstado = 'cancelado';
    } elseif ($estadoPaypal === 'APPROVED') {
        $nuevoEstado = 'aprobado';
    } elseif ($estadoPaypal === 'COMPLETED') {
        throw new DomainException(
            'PayPal ya completó la orden. Debe confirmarse en el endpoint de captura.'
        );
    } else {
        throw new DomainException(
            'PayPal no confirmó que la orden pueda cancelarse.'
        );
    }

    if ($nuevoEstado === 'cancelado') {
        $actualizarPago = $mysqli->prepare(
            "UPDATE pagos
             SET estatus = 'cancelado'
             WHERE id_pago = ?
               AND estatus IN ('creado', 'aprobado')
               AND paypal_capture_id IS NULL"
        );
        $idPago = (int)$pago['id_pago'];
        $actualizarPago->bind_param('i', $idPago);
        $actualizarPago->execute();

        if ($actualizarPago->affected_rows !== 1) {
            $actualizarPago->close();
            throw new RuntimeException(
                'No se pudo guardar la cancelación del pago.'
            );
        }

        $actualizarPago->close();
    } elseif ($pago['estatus'] === 'creado') {
        $actualizarPago = $mysqli->prepare(
            "UPDATE pagos
             SET estatus = 'aprobado'
             WHERE id_pago = ?
               AND estatus = 'creado'
               AND paypal_capture_id IS NULL"
        );
        $idPago = (int)$pago['id_pago'];
        $actualizarPago->bind_param('i', $idPago);
        $actualizarPago->execute();
        $actualizarPago->close();
    }

    $mysqli->commit();
    $transaccionIniciada = false;

    $_SESSION['promociones_pendientes'][$idOrden]['estado'] = $nuevoEstado;
    session_write_close();

    responderCancelacionPromocion(200, [
        'ok' => true,
        'estado' => $nuevoEstado
    ]);
} catch (DomainException $error) {
    if ($transaccionIniciada) {
        $mysqli->rollback();
    }

    responderCancelacionPromocion(409, [
        'error' => $error->getMessage()
    ]);
} catch (Throwable $error) {
    if ($transaccionIniciada) {
        $mysqli->rollback();
    }

    error_log(
        'Vita Sacra: no se pudo registrar la cancelación de una promoción. '
        . $error->getMessage()
    );

    responderCancelacionPromocion(502, [
        'error' => 'No se pudo confirmar el estado de la orden con PayPal.'
    ]);
}