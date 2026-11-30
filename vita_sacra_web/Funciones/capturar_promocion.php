<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereRol($mysqli, 'anunciante');

function responderCapturaPromocion(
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

function leerConfiguracionCapturaPromocion(string $nombre): ?string
{
    $valor = $_ENV[$nombre]
        ?? $_SERVER[$nombre]
        ?? getenv($nombre);

    if (!is_string($valor) || trim($valor) === '') {
        return null;
    }

    return trim($valor);
}

function solicitudHttpCapturaPromocion(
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

function centavosCapturaPromocion($valor): ?int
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

function validarOrdenCapturaPromocion(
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
        || centavosCapturaPromocion($importe)
            !== centavosCapturaPromocion($monto)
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

    responderCapturaPromocion(405, [
        'error' => 'Este endpoint solo acepta solicitudes POST.'
    ]);
}

if (!verificarCSRF($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
    responderCapturaPromocion(403, [
        'error' => 'La sesión expiró o la solicitud no es válida. Recarga la página.'
    ]);
}

$contenidoEntrada = file_get_contents('php://input');

if (!is_string($contenidoEntrada) || strlen($contenidoEntrada) > 4096) {
    responderCapturaPromocion(400, [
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
    responderCapturaPromocion(400, [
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
    responderCapturaPromocion(422, [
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
    responderCapturaPromocion(403, [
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
$centavosSesion = centavosCapturaPromocion($montoSesion);

if (
    $idPromocion === false
    || $centavosSesion === null
    || $centavosSesion <= 0
    || ($pendiente['moneda'] ?? null) !== 'MXN'
) {
    responderCapturaPromocion(422, [
        'error' => 'Los datos asociados a la orden no son válidos.'
    ]);
}

$idAnunciante = (int)$_SESSION['id_usr'];

$clientId = leerConfiguracionCapturaPromocion('PAYPAL_CLIENT_ID');
$clientSecret = leerConfiguracionCapturaPromocion('PAYPAL_CLIENT_SECRET');
$merchantId = leerConfiguracionCapturaPromocion('PAYPAL_MERCHANT_ID');

if (
    $clientId === null
    || $clientSecret === null
    || $merchantId === null
) {
    error_log(
        'Vita Sacra: falta configurar las credenciales o el comercio de PayPal Sandbox.'
    );

    responderCapturaPromocion(503, [
        'error' => 'PayPal Sandbox no está configurado correctamente.'
    ]);
}

$transaccionIniciada = false;

try {
    $apiBase = 'https://api-m.sandbox.paypal.com';

    $respuestaToken = solicitudHttpCapturaPromocion(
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

    $mysqli->begin_transaction();
    $transaccionIniciada = true;

    $consultaPago = $mysqli->prepare(
        "SELECT
            p.id_pago,
            p.usr_id,
            p.promocion_id,
            p.monto,
            p.moneda,
            p.entorno,
            p.estatus AS estatus_pago,
            p.paypal_capture_id,
            pr.anunciante_id,
            pr.establecimiento_id,
            pr.espacio_id,
            pr.titulo,
            pr.url_destino,
            pr.estatus AS estatus_promocion,
            pr.precio_snapshot,
            pr.dias_snapshot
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
    $centavosRegistrados = centavosCapturaPromocion($montoRegistrado);
    $centavosSnapshot = centavosCapturaPromocion($montoSnapshot);

    if (
        $pago['moneda'] !== 'MXN'
        || $pago['estatus_pago'] === 'reembolsado'
        || $centavosRegistrados !== $centavosSesion
        || $centavosSnapshot !== $centavosSesion
        || (int)$pago['dias_snapshot'] <= 0
    ) {
        throw new DomainException(
            'El importe, la moneda o la vigencia no coinciden con la orden.'
        );
    }

    $esPagoYaCompletado = $pago['estatus_pago'] === 'completado';

    if ($esPagoYaCompletado) {
        if (
            !in_array(
                $pago['estatus_promocion'],
                ['activa', 'finalizada'],
                true
            )
            || !is_string($pago['paypal_capture_id'])
            || $pago['paypal_capture_id'] === ''
        ) {
            throw new DomainException(
                'El registro completado no tiene el estado de campaña esperado.'
            );
        }
    } elseif (
        !in_array($pago['estatus_pago'], ['creado', 'aprobado'], true)
        || $pago['estatus_promocion'] !== 'aprobada'
    ) {
        throw new DomainException(
            'La promoción o su pago ya no están pendientes de captura.'
        );
    }

    if (
        trim((string)$pago['titulo']) === ''
        || strlen((string)$pago['url_destino']) > 1000
    ) {
        throw new DomainException(
            'Los datos del anuncio no son válidos.'
        );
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
        $pago['establecimiento_id']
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
        throw new DomainException(
            'El establecimiento ya no está aprobado o no pertenece al anunciante.'
        );
    }

    $consultaEspacio = $mysqli->prepare(
        "SELECT activo
         FROM espacios_promocionales
         WHERE id_espacio = ?
         LIMIT 1
         FOR UPDATE"
    );
    $consultaEspacio->bind_param('i', $pago['espacio_id']);
    $consultaEspacio->execute();
    $espacio = $consultaEspacio->get_result()->fetch_assoc();
    $consultaEspacio->close();

    if (!$espacio || (int)$espacio['activo'] !== 1) {
        throw new DomainException(
            'El espacio promocional ya no está disponible.'
        );
    }

    $idPago = (int)$pago['id_pago'];

    if ($esPagoYaCompletado) {
        $respuestaOrden = solicitudHttpCapturaPromocion(
            'GET',
            $apiBase . '/v2/checkout/orders/' . rawurlencode($idOrden),
            $encabezadosPaypal
        );

        if (
            $respuestaOrden['estado_http'] < 200
            || $respuestaOrden['estado_http'] >= 300
        ) {
            throw new RuntimeException(
                'PayPal no pudo verificar la orden completada. HTTP '
                . $respuestaOrden['estado_http']
            );
        }

        $ordenPaypal = $respuestaOrden['datos'];
    } else {
        $consultaOtroPago = $mysqli->prepare(
            "SELECT id_pago
             FROM pagos
             WHERE promocion_id = ?
               AND tipo = 'promocion'
               AND estatus = 'completado'
               AND id_pago <> ?
             LIMIT 1
             FOR UPDATE"
        );
        $consultaOtroPago->bind_param(
            'ii',
            $idPromocion,
            $idPago
        );
        $consultaOtroPago->execute();
        $otroPago = $consultaOtroPago
            ->get_result()
            ->fetch_assoc();
        $consultaOtroPago->close();

        if ($otroPago) {
            throw new DomainException(
                'La promoción ya tiene otro pago completado.'
            );
        }

        $respuestaOrden = solicitudHttpCapturaPromocion(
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
    }

    $unidad = validarOrdenCapturaPromocion(
        $ordenPaypal,
        $idOrden,
        (int)$idPromocion,
        $montoRegistrado,
        $merchantId
    );

    if (!$esPagoYaCompletado && ($ordenPaypal['status'] ?? null) === 'APPROVED') {
        $idempotenciaCaptura = substr(
            hash('sha256', 'vita-sacra-promocion:' . $idOrden),
            0,
            32
        );

        $respuestaCaptura = solicitudHttpCapturaPromocion(
            'POST',
            $apiBase
                . '/v2/checkout/orders/'
                . rawurlencode($idOrden)
                . '/capture',
            array_merge(
                $encabezadosPaypal,
                ['PayPal-Request-Id: ' . $idempotenciaCaptura]
            ),
            '{}'
        );

        if (
            $respuestaCaptura['estado_http'] >= 200
            && $respuestaCaptura['estado_http'] < 300
        ) {
            $ordenPaypal = $respuestaCaptura['datos'];
        } else {
            $respuestaOrdenFinal = solicitudHttpCapturaPromocion(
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

    if (($ordenPaypal['status'] ?? null) !== 'COMPLETED') {
        throw new DomainException(
            'PayPal no confirmó la orden como completada.'
        );
    }

    $unidadFinal = validarOrdenCapturaPromocion(
        $ordenPaypal,
        $idOrden,
        (int)$idPromocion,
        $montoRegistrado,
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
        || centavosCapturaPromocion($montoCapturado) !== $centavosSesion
        || $monedaCapturada !== 'MXN'
    ) {
        throw new RuntimeException(
            'Los datos de la captura no coinciden con la promoción.'
        );
    }

    if ($esPagoYaCompletado) {
        if (!hash_equals($pago['paypal_capture_id'], $idCaptura)) {
            throw new DomainException(
                'La captura de PayPal no coincide con la registrada.'
            );
        }

        $mysqli->commit();
        $transaccionIniciada = false;

        $_SESSION['promociones_pendientes'][$idOrden]['completado'] = true;
        session_write_close();

        responderCapturaPromocion(200, [
            'ok' => true,
            'estado' => 'completado',
            'campana' => $pago['estatus_promocion'],
            'promocion_id' => (int)$idPromocion,
            'monto' => $montoRegistrado,
            'moneda' => 'MXN'
        ]);
    }

    $consultaActualizacionPago = $mysqli->prepare(
        "UPDATE pagos
         SET paypal_capture_id = ?,
             estatus = 'completado',
             fecha_confirmacion = CURRENT_TIMESTAMP
         WHERE id_pago = ?
           AND estatus IN ('creado', 'aprobado')
           AND paypal_capture_id IS NULL"
    );
    $consultaActualizacionPago->bind_param(
        'si',
        $idCaptura,
        $idPago
    );
    $consultaActualizacionPago->execute();

    if ($consultaActualizacionPago->affected_rows !== 1) {
        $consultaActualizacionPago->close();
        throw new RuntimeException(
            'No se pudo guardar la confirmación del pago.'
        );
    }

    $consultaActualizacionPago->close();

    $dias = (int)$pago['dias_snapshot'];

    if ($dias <= 0 || $dias > 65535) {
        throw new DomainException(
            'La vigencia guardada para la promoción no es válida.'
        );
    }

    $actualizarPromocion = $mysqli->prepare(
        "UPDATE promociones
         SET estatus = 'activa',
             fecha_inicio = CURRENT_TIMESTAMP,
             fecha_fin = DATE_ADD(
                 CURRENT_TIMESTAMP,
                 INTERVAL {$dias} DAY
             )
         WHERE id_promocion = ?
           AND anunciante_id = ?
           AND estatus = 'aprobada'"
    );
    $actualizarPromocion->bind_param(
        'ii',
        $idPromocion,
        $idAnunciante
    );
    $actualizarPromocion->execute();

    if ($actualizarPromocion->affected_rows !== 1) {
        $actualizarPromocion->close();
        throw new RuntimeException(
            'No se pudo activar la promoción después de la captura.'
        );
    }

    $actualizarPromocion->close();
    $mysqli->commit();
    $transaccionIniciada = false;

    $_SESSION['promociones_pendientes'][$idOrden]['completado'] = true;
    session_write_close();

    responderCapturaPromocion(200, [
        'ok' => true,
        'estado' => 'completado',
        'campana' => 'activa',
        'promocion_id' => (int)$idPromocion,
        'monto' => $montoRegistrado,
        'moneda' => 'MXN'
    ]);
} catch (DomainException $error) {
    if ($transaccionIniciada) {
        $mysqli->rollback();
    }

    responderCapturaPromocion(409, [
        'error' => $error->getMessage()
    ]);
} catch (Throwable $error) {
    if ($transaccionIniciada) {
        $mysqli->rollback();
    }

    error_log(
        'Vita Sacra: no se pudo confirmar el pago de una promoción. '
        . $error->getMessage()
    );

    responderCapturaPromocion(502, [
        'error' => 'El servidor no pudo confirmar y activar la campaña con PayPal.'
    ]);
}