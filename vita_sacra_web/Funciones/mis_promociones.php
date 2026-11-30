<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'anunciante');

function escaparMisPromociones($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function destinoMisPromociones($url): string
{
    if (
        !is_string($url)
        || trim($url) === ''
        || strlen($url) > 1000
        || preg_match('/[\x00-\x20\x7f]/', $url)
        || !filter_var($url, FILTER_VALIDATE_URL)
    ) {
        return '';
    }

    $partes = parse_url($url);

    if (
        !is_array($partes)
        || !isset($partes['scheme'], $partes['host'])
        || strtolower($partes['scheme']) !== 'https'
        || $partes['host'] === ''
        || isset($partes['user'])
        || isset($partes['pass'])
    ) {
        return '';
    }

    return $url;
}

function fechaMisPromociones($fecha): string
{
    if (!is_string($fecha) || $fecha === '') {
        return 'Pendiente';
    }

    $marcaTiempo = strtotime($fecha);

    return $marcaTiempo === false
        ? 'No disponible'
        : date('d/m/Y H:i', $marcaTiempo);
}

$idAnunciante = (int)$_SESSION['id_usr'];

$consultaAnunciante = $mysqli->prepare(
    "SELECT nom_usr
     FROM usuario
     WHERE id_usr = ?
       AND estatus = 'activo'
     LIMIT 1"
);
$consultaAnunciante->bind_param('i', $idAnunciante);
$consultaAnunciante->execute();
$anunciante = $consultaAnunciante->get_result()->fetch_assoc();
$consultaAnunciante->close();

if (!$anunciante) {
    http_response_code(403);
    exit('No se pudo validar la cuenta de anunciante.');
}

$csrf = generarCSRF();

$paypalClientId = $_ENV['PAYPAL_CLIENT_ID']
    ?? $_SERVER['PAYPAL_CLIENT_ID']
    ?? getenv('PAYPAL_CLIENT_ID');

$paypalClientId = is_string($paypalClientId)
    ? trim($paypalClientId)
    : '';

$paypalConfigurado = $paypalClientId !== '';
$errorCarga = '';
$promociones = [];
$hayPromocionesPagables = false;

try {
    $consultaPromociones = $mysqli->prepare(
        "SELECT
            p.id_promocion,
            p.titulo,
            p.url_destino,
            p.estatus,
            p.fecha_solicitud,
            p.fecha_inicio,
            p.fecha_fin,
            p.observacion_revision,
            p.precio_snapshot,
            p.dias_snapshot,
            e.nombre AS establecimiento,
            s.nombre AS espacio,
            (
                SELECT pago.estatus
                FROM pagos pago
                WHERE pago.promocion_id = p.id_promocion
                  AND pago.tipo = 'promocion'
                ORDER BY pago.id_pago DESC
                LIMIT 1
            ) AS estatus_pago
         FROM promociones p
         LEFT JOIN establecimientos e
            ON e.id_establecimiento = p.establecimiento_id
         LEFT JOIN espacios_promocionales s
            ON s.id_espacio = p.espacio_id
         WHERE p.anunciante_id = ?
         ORDER BY p.fecha_solicitud DESC, p.id_promocion DESC"
    );
    $consultaPromociones->bind_param('i', $idAnunciante);
    $consultaPromociones->execute();
    $promociones = $consultaPromociones
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $consultaPromociones->close();

    foreach ($promociones as $promocion) {
        if (
            $promocion['estatus'] === 'aprobada'
            && !in_array(
                $promocion['estatus_pago'],
                ['completado', 'reembolsado'],
                true
            )
        ) {
            $hayPromocionesPagables = true;
            break;
        }
    }
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudieron consultar las promociones del anunciante. '
        . $error->getMessage()
    );

    http_response_code(500);
    $errorCarga = 'No se pudieron cargar tus promociones. Intenta nuevamente más tarde.';
}

$estadosPromocion = [
    'pendiente' => 'Pendiente de revisión',
    'aprobada' => 'Aprobada; pendiente de pago',
    'rechazada' => 'Rechazada',
    'activa' => 'Activa',
    'finalizada' => 'Finalizada',
    'cancelada' => 'Cancelada',
    'oculta' => 'Oculta'
];

$estadosPago = [
    'creado' => 'Orden de pago pendiente',
    'aprobado' => 'Pago autorizado; captura pendiente',
    'completado' => 'Pago completado',
    'cancelado' => 'Pago cancelado',
    'fallido' => 'Pago fallido',
    'reembolsado' => 'Pago reembolsado'
];

$baseWeb = rtrim(RUTA_WEB, '/');
$urlCrearOrden = $baseWeb . '/Funciones/crear_orden_promocion.php';
$urlCapturarOrden = $baseWeb . '/Funciones/capturar_promocion.php';
$urlCancelarOrden = $baseWeb . '/Funciones/cancelar_orden_promocion.php';

$csrfJson = json_encode(
    $csrf,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$urlCrearOrdenJson = json_encode(
    $urlCrearOrden,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$urlCapturarOrdenJson = json_encode(
    $urlCapturarOrden,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);

$urlCancelarOrdenJson = json_encode(
    $urlCancelarOrden,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis promociones | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparMisPromociones(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .mis-promociones {
            max-width: 1000px;
            margin: 2rem auto;
        }

        .promocion-anunciante {
            margin: 1rem 0;
        }

        .promocion-anunciante-datos {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin: 1rem 0;
        }

        .promocion-destino {
            overflow-wrap: anywhere;
        }

        .promocion-pago {
            max-width: 420px;
            margin-top: 1rem;
        }

        .promocion-pago-estado {
            min-height: 1.5rem;
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $anunciante['nom_usr'],
        'anunciante',
        'promociones',
        $csrf
    );
    ?>

    <main class="contenedor-admin mis-promociones">
        <header class="presentacion-admin">
            <h1>Mis promociones</h1>
            <p>
                Las campañas se mostrarán públicamente solo después de la
                aprobación y la confirmación de pago en el servidor.
            </p>
            <a
                class="boton"
                href="<?php echo escaparMisPromociones(RUTA_WEB); ?>/Funciones/solicitar_promocion.php"
            >
                Solicitar otro espacio
            </a>
        </header>

        <p class="mensaje">
            Los pagos se realizan en PayPal Sandbox para pruebas. No representan
            cargos reales.
        </p>

        <?php if ($errorCarga !== ''): ?>
            <p class="mensaje-error" role="alert">
                <?php echo escaparMisPromociones($errorCarga); ?>
            </p>
        <?php elseif ($promociones === []): ?>
            <section class="tarjeta">
                <p>Aún no has enviado solicitudes promocionales.</p>
            </section>
        <?php else: ?>
            <?php foreach ($promociones as $promocion): ?>
                <?php
                $estatusPromocion = (string)$promocion['estatus'];
                $estatusPago = is_string($promocion['estatus_pago'])
                    ? $promocion['estatus_pago']
                    : '';
                $urlDestino = destinoMisPromociones(
                    $promocion['url_destino'] ?? ''
                );

                $puedePagar = $estatusPromocion === 'aprobada'
                    && !in_array(
                        $estatusPago,
                        ['completado', 'reembolsado'],
                        true
                    );
                ?>
                <article class="tarjeta promocion-anunciante">
                    <h2><?php echo escaparMisPromociones($promocion['titulo']); ?></h2>

                    <div class="promocion-anunciante-datos">
                        <p>
                            <strong>Estado de campaña:</strong><br>
                            <?php
                            echo escaparMisPromociones(
                                $estadosPromocion[$estatusPromocion]
                                    ?? $estatusPromocion
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Estado de pago:</strong><br>
                            <?php
                            echo escaparMisPromociones(
                                $estadosPago[$estatusPago]
                                    ?? 'Sin pago registrado'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Establecimiento:</strong><br>
                            <?php
                            echo escaparMisPromociones(
                                $promocion['establecimiento']
                                    ?? 'No disponible'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Espacio:</strong><br>
                            <?php
                            echo escaparMisPromociones(
                                $promocion['espacio'] ?? 'No disponible'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Importe:</strong><br>
                            $<?php
                            echo number_format(
                                (float)$promocion['precio_snapshot'],
                                2,
                                '.',
                                ','
                            );
                            ?> MXN
                        </p>

                        <p>
                            <strong>Vigencia:</strong><br>
                            <?php echo (int)$promocion['dias_snapshot']; ?> días
                        </p>

                        <p>
                            <strong>Solicitada:</strong><br>
                            <?php
                            echo escaparMisPromociones(
                                fechaMisPromociones(
                                    $promocion['fecha_solicitud']
                                )
                            );
                            ?>
                        </p>

                        <?php if ($promocion['fecha_inicio'] !== null): ?>
                            <p>
                                <strong>Inicio:</strong><br>
                                <?php
                                echo escaparMisPromociones(
                                    fechaMisPromociones(
                                        $promocion['fecha_inicio']
                                    )
                                );
                                ?>
                            </p>
                        <?php endif; ?>

                        <?php if ($promocion['fecha_fin'] !== null): ?>
                            <p>
                                <strong>Fin:</strong><br>
                                <?php
                                echo escaparMisPromociones(
                                    fechaMisPromociones(
                                        $promocion['fecha_fin']
                                    )
                                );
                                ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <p class="promocion-destino">
                        <strong>Destino:</strong>
                        <?php if ($urlDestino !== ''): ?>
                            <a
                                href="<?php echo escaparMisPromociones($urlDestino); ?>"
                                target="_blank"
                                rel="noopener noreferrer nofollow"
                            >
                                <?php echo escaparMisPromociones($urlDestino); ?>
                            </a>
                        <?php else: ?>
                            Destino no disponible.
                        <?php endif; ?>
                    </p>

                    <?php if ($estatusPromocion === 'rechazada' && !empty($promocion['observacion_revision'])): ?>
                        <p class="mensaje">
                            <strong>Observación administrativa:</strong>
                            <?php
                            echo nl2br(
                                escaparMisPromociones(
                                    $promocion['observacion_revision']
                                )
                            );
                            ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($puedePagar): ?>
                        <?php if ($paypalConfigurado): ?>
                            <div
                                class="promocion-pago"
                                id="paypal-promocion-<?php echo (int)$promocion['id_promocion']; ?>"
                                data-promocion-id="<?php echo (int)$promocion['id_promocion']; ?>"
                            ></div>
                            <p
                                class="promocion-pago-estado"
                                id="estado-promocion-<?php echo (int)$promocion['id_promocion']; ?>"
                                role="status"
                                aria-live="polite"
                            ></p>
                        <?php else: ?>
                            <p class="mensaje-error">
                                PayPal Sandbox no está configurado; no se puede
                                iniciar el pago.
                            </p>
                        <?php endif; ?>
                    <?php elseif ($estatusPromocion === 'aprobada'): ?>
                        <p class="mensaje">
                            Esta solicitud está aprobada, pero su pago ya figura
                            como completado o reembolsado.
                        </p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </main>

    <script src="<?php echo escaparMisPromociones(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>

    <?php if ($paypalConfigurado && $hayPromocionesPagables): ?>
        <script src="<?php
            echo escaparMisPromociones(
                'https://www.paypal.com/sdk/js?client-id='
                . rawurlencode($paypalClientId)
                . '&currency=MXN&intent=capture&locale=es_MX'
            );
        ?>"></script>

        <script>
            (() => {
                const csrfToken = <?php echo $csrfJson; ?>;
                const crearOrdenUrl = <?php echo $urlCrearOrdenJson; ?>;
                const capturarOrdenUrl = <?php echo $urlCapturarOrdenJson; ?>;
                const cancelarOrdenUrl = <?php echo $urlCancelarOrdenJson; ?>;

                async function enviarSolicitud(url, datos) {
                    const respuesta = await fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': csrfToken
                        },
                        body: JSON.stringify(datos)
                    });

                    let resultado;

                    try {
                        resultado = await respuesta.json();
                    } catch (error) {
                        throw new Error(
                            'El servidor devolvió una respuesta inválida.'
                        );
                    }

                    if (!respuesta.ok || !resultado) {
                        throw new Error(
                            resultado && typeof resultado.error === 'string'
                                ? resultado.error
                                : 'No se pudo completar la operación.'
                        );
                    }

                    return resultado;
                }

                document
                    .querySelectorAll('[data-promocion-id]')
                    .forEach((contenedor) => {
                        const idPromocion = Number(
                            contenedor.dataset.promocionId
                        );
                        const estado = document.getElementById(
                            'estado-promocion-' + idPromocion
                        );

                        function mostrarError(error) {
                            estado.textContent = error instanceof Error
                                ? error.message
                                : 'No se pudo completar el pago.';
                            estado.className =
                                'mensaje-error promocion-pago-estado';
                        }

                        paypal.Buttons({
                            style: {
                                layout: 'vertical',
                                shape: 'rect',
                                label: 'pay'
                            },

                            createOrder: async () => {
                                estado.textContent = '';
                                estado.className =
                                    'promocion-pago-estado';

                                const resultado = await enviarSolicitud(
                                    crearOrdenUrl,
                                    { promocion_id: idPromocion }
                                );

                                if (
                                    typeof resultado.id !== 'string'
                                    || resultado.id === ''
                                ) {
                                    throw new Error(
                                        'El servidor no devolvió el identificador de la orden.'
                                    );
                                }

                                return resultado.id;
                            },

                            onApprove: async (datos) => {
                                estado.textContent =
                                    'El servidor está verificando el pago y la campaña…';

                                try {
                                    const resultado = await enviarSolicitud(
                                        capturarOrdenUrl,
                                        { orderID: datos.orderID }
                                    );

                                    if (
                                        resultado.ok !== true
                                        || resultado.estado !== 'completado'
                                        || resultado.campana !== 'activa'
                                        || resultado.moneda !== 'MXN'
                                    ) {
                                        throw new Error(
                                            'El servidor no confirmó el pago y la activación.'
                                        );
                                    }

                                    estado.textContent =
                                        'Pago confirmado. La campaña está activa conforme a la vigencia aprobada.';

                                    estado.className =
                                        'mensaje-exito promocion-pago-estado';

                                    window.setTimeout(
                                        () => window.location.reload(),
                                        1500
                                    );
                                } catch (error) {
                                    mostrarError(error);
                                }
                            },

                            onCancel: async (datos) => {
                                estado.textContent =
                                    'Confirmando el estado de la orden con PayPal…';
                                estado.className =
                                    'promocion-pago-estado';

                                try {
                                    if (
                                        !datos
                                        || typeof datos.orderID !== 'string'
                                        || datos.orderID === ''
                                    ) {
                                        throw new Error(
                                            'PayPal no devolvió el identificador de la orden para confirmar la cancelación.'
                                        );
                                    }

                                    const resultado = await enviarSolicitud(
                                        cancelarOrdenUrl,
                                        { orderID: datos.orderID }
                                    );

                                    if (
                                        resultado.ok !== true
                                        || !['cancelado', 'aprobado'].includes(
                                            resultado.estado
                                        )
                                    ) {
                                        throw new Error(
                                            'El servidor no pudo confirmar el estado de la orden.'
                                        );
                                    }

                                    if (resultado.estado === 'cancelado') {
                                        estado.textContent =
                                            'Cancelación confirmada. La campaña sigue inactiva y puedes volver a intentar el pago.';
                                        estado.className =
                                            'promocion-pago-estado';

                                        window.setTimeout(
                                            () => window.location.reload(),
                                            1500
                                        );
                                    } else {
                                        estado.textContent =
                                            'PayPal mantiene la orden aprobada. No se marcó como cancelada; si el pago se completó, espera la confirmación del servidor.';
                                        estado.className =
                                            'promocion-pago-estado';
                                    }
                                } catch (error) {
                                    mostrarError(error);
                                }
                            },

                            onError: (error) => {
                                console.error(
                                    'Error al pagar la promoción:',
                                    error
                                );

                                mostrarError(
                                    new Error(
                                        'PayPal no pudo completar el proceso. El servidor no confirmó el pago.'
                                    )
                                );
                            }
                        }).render('#' + contenedor.id);
                    });
            })();
        </script>
    <?php endif; ?>
</body>
</html>