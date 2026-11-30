<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

function escaparAportaciones($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$usuarioActual = null;
$rolesActuales = [];

if (isset($_SESSION['id_usr']) && verificarUsuarioActual($mysqli)) {
    $idUsuarioActual = (int)$_SESSION['id_usr'];
    $rolesActuales = obtenerRolesActuales($mysqli);

    $consultaUsuario = $mysqli->prepare(
        "SELECT nom_usr
         FROM usuario
         WHERE id_usr = ?
           AND estatus = 'activo'
         LIMIT 1"
    );
    $consultaUsuario->bind_param('i', $idUsuarioActual);
    $consultaUsuario->execute();
    $usuarioActual = $consultaUsuario->get_result()->fetch_assoc();
    $consultaUsuario->close();

    if (!$usuarioActual) {
        cerrarSesion();
        $rolesActuales = [];
    }
}

$rolCabecera = !$usuarioActual
    ? 'visitante'
    : (
        in_array('administrador', $rolesActuales, true)
            ? 'administrador'
            : (
                in_array('autor', $rolesActuales, true)
                    ? 'autor'
                    : 'visor'
            )
    );

$nombreCabecera = $usuarioActual
    ? $usuarioActual['nom_usr']
    : 'Invitado';

$csrf = generarCSRF();

$paypalClientId = $_ENV['PAYPAL_CLIENT_ID']
    ?? $_SERVER['PAYPAL_CLIENT_ID']
    ?? getenv('PAYPAL_CLIENT_ID');

$paypalClientId = is_string($paypalClientId)
    ? trim($paypalClientId)
    : '';

$paypalConfigurado = $paypalClientId !== '';
$rutaBase = rtrim(RUTA_WEB, '/');

$urlCrearOrden = $rutaBase
    . '/Funciones/crear_orden_aportacion.php';

$urlCapturarOrden = $rutaBase
    . '/Funciones/capturar_aportacion.php';

$urlCancelarOrden = $rutaBase
    . '/Funciones/cancelar_aportacion.php';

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
    <title>Aportaciones | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparAportaciones(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .aportaciones-panel {
            max-width: 760px;
            margin: 2rem auto;
        }

        .aportaciones-opciones {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(110px, 1fr));
            gap: 0.75rem;
            margin: 1rem 0;
        }

        .aportaciones-opcion {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            min-height: 48px;
            padding: 0.75rem;
            border: 1px solid currentColor;
            border-radius: 0.5rem;
            cursor: pointer;
        }

        .aportaciones-monto {
            display: block;
            width: 100%;
            max-width: 320px;
            margin-top: 0.5rem;
        }

        .aportaciones-aviso {
            margin: 1rem 0;
        }

        #paypal-button-container {
            max-width: 420px;
            margin-top: 1.25rem;
        }

        #estado-aportacion {
            min-height: 1.5rem;
        }

        .aportaciones-resumen {
            margin-top: 1rem;
            font-size: 1.15rem;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $nombreCabecera,
        $rolCabecera,
        'aportaciones',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="tarjeta aportaciones-panel">
            <h1>Aportaciones voluntarias</h1>

            <p>
                Tu aportación es voluntaria. El pago se procesa en PayPal
                Sandbox durante esta etapa de pruebas.
            </p>

            <p>
                <strong>Moneda:</strong> MXN<br>
                <strong>Beneficiario:</strong> antes de autorizar en PayPal,
                confirma que la cuenta receptora corresponda a Vita Sacra.
            </p>

            <form id="form-aportacion">
                <fieldset>
                    <legend>Elige un importe</legend>

                    <div class="aportaciones-opciones">
                        <label class="aportaciones-opcion">
                            <input
                                type="radio"
                                name="importe-sugerido"
                                value="50"
                            >
                            $50 MXN
                        </label>

                        <label class="aportaciones-opcion">
                            <input
                                type="radio"
                                name="importe-sugerido"
                                value="100"
                                checked
                            >
                            $100 MXN
                        </label>

                        <label class="aportaciones-opcion">
                            <input
                                type="radio"
                                name="importe-sugerido"
                                value="250"
                            >
                            $250 MXN
                        </label>

                        <label class="aportaciones-opcion">
                            <input
                                type="radio"
                                name="importe-sugerido"
                                value="500"
                            >
                            $500 MXN
                        </label>
                    </div>

                    <label for="importe-libre">
                        O escribe otro importe, de $10 a $10,000 MXN:
                    </label>
                    <input
                        class="aportaciones-monto"
                        id="importe-libre"
                        name="importe-libre"
                        type="number"
                        min="10"
                        max="10000"
                        step="0.01"
                        inputmode="decimal"
                        placeholder="Ejemplo: 150.00"
                    >

                    <p class="aportaciones-resumen">
                        Importe seleccionado:
                        <span id="importe-mostrado">$100.00 MXN</span>
                    </p>
                </fieldset>

                <p class="mensaje aportaciones-aviso">
                    El importe se validará nuevamente en el servidor.
                    No ingreses datos de tarjeta en Vita Sacra.
                </p>

                <?php if (!$paypalConfigurado): ?>
                    <p class="mensaje-error" role="alert">
                        PayPal Sandbox no está configurado. No se puede iniciar
                        una aportación en este momento.
                    </p>
                <?php else: ?>
                    <div id="paypal-button-container"></div>
                    <p
                        id="estado-aportacion"
                        class="mensaje"
                        role="status"
                        aria-live="polite"
                    ></p>
                <?php endif; ?>
            </form>
        </section>
    </main>

    <script src="<?php echo escaparAportaciones(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>

    <?php if ($paypalConfigurado): ?>
        <script src="<?php
            echo escaparAportaciones(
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

                const formulario = document.getElementById('form-aportacion');
                const importeLibre = document.getElementById('importe-libre');
                const importeMostrado = document.getElementById('importe-mostrado');
                const estado = document.getElementById('estado-aportacion');

                function obtenerImporte() {
                    const importeEscrito = importeLibre.value.trim();

                    if (importeEscrito !== '') {
                        return importeEscrito;
                    }

                    const opcionSeleccionada = formulario.querySelector(
                        'input[name="importe-sugerido"]:checked'
                    );

                    return opcionSeleccionada
                        ? opcionSeleccionada.value
                        : '';
                }

                function mostrarImporte() {
                    const importe = Number(obtenerImporte());

                    importeMostrado.textContent = Number.isFinite(importe)
                        ? '$' + importe.toFixed(2) + ' MXN'
                        : 'Importe inválido';
                }

                function validarImporte() {
                    const valor = obtenerImporte();
                    const importe = Number(valor);

                    if (
                        valor === ''
                        || !Number.isFinite(importe)
                        || importe < 10
                        || importe > 10000
                        || !/^\d+(\.\d{1,2})?$/.test(valor)
                    ) {
                        throw new Error(
                            'Elige un importe entre $10 y $10,000 MXN, con máximo dos decimales.'
                        );
                    }

                    return importe.toFixed(2);
                }

                function mostrarError(error) {
                    estado.textContent = error instanceof Error
                        ? error.message
                        : 'No se pudo completar la operación. Inténtalo nuevamente.';

                    estado.className = 'mensaje-error';
                }

                async function enviarOrden(url, datos) {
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
                                : 'El servidor no pudo completar la operación.'
                        );
                    }

                    return resultado;
                }

                importeLibre.addEventListener('input', mostrarImporte);

                formulario
                    .querySelectorAll('input[name="importe-sugerido"]')
                    .forEach((opcion) => {
                        opcion.addEventListener('change', () => {
                            importeLibre.value = '';
                            mostrarImporte();
                        });
                    });

                importeLibre.addEventListener('focus', () => {
                    formulario
                        .querySelectorAll('input[name="importe-sugerido"]')
                        .forEach((opcion) => {
                            opcion.checked = false;
                        });
                });

                mostrarImporte();

                paypal.Buttons({
                    style: {
                        layout: 'vertical',
                        shape: 'rect',
                        label: 'donate'
                    },

                    createOrder: async () => {
                        estado.textContent = '';
                        estado.className = 'mensaje';

                        let monto;

                        try {
                            monto = validarImporte();
                        } catch (error) {
                            mostrarError(error);
                            throw error;
                        }

                        const resultado = await enviarOrden(
                            crearOrdenUrl,
                            { monto }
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
                            'PayPal autorizó la orden. El servidor está verificando el pago…';
                        estado.className = 'mensaje';

                        try {
                            const resultado = await enviarOrden(
                                capturarOrdenUrl,
                                { orderID: datos.orderID }
                            );

                            if (
                                resultado.ok !== true
                                || resultado.estado !== 'completado'
                                || resultado.moneda !== 'MXN'
                                || !Number.isFinite(Number(resultado.monto))
                            ) {
                                throw new Error(
                                    'El servidor no confirmó el pago. No se marcará como completado.'
                                );
                            }

                            estado.textContent =
                                'Aportación confirmada por el servidor: $'
                                + Number(resultado.monto).toFixed(2)
                                + ' MXN. Gracias por tu apoyo.';

                            estado.className = 'mensaje-exito';
                        } catch (error) {
                            mostrarError(error);
                        }
                    },

                    onCancel: async (datos) => {
                        if (
                            !datos
                            || typeof datos.orderID !== 'string'
                            || datos.orderID === ''
                        ) {
                            mostrarError(
                                new Error(
                                    'PayPal no devolvió el identificador de la orden; no se pudo registrar la cancelación.'
                                )
                            );
                            return;
                        }

                        estado.textContent =
                            'Consultando el estado de la orden con PayPal…';
                        estado.className = 'mensaje';

                        try {
                            const resultado = await enviarOrden(
                                cancelarOrdenUrl,
                                { orderID: datos.orderID }
                            );

                            if (resultado.estado === 'cancelado') {
                                estado.textContent =
                                    'La orden quedó cancelada y no se registró como aportación completada.';
                                estado.className = 'mensaje';
                                return;
                            }

                            if (resultado.estado === 'aprobado') {
                                estado.textContent =
                                    'PayPal conserva la orden como aprobada, pero no hay una captura confirmada. No se registró como aportación completada.';
                                estado.className = 'mensaje';
                                return;
                            }

                            throw new Error(
                                'El servidor devolvió un estado inesperado para la orden.'
                            );
                        } catch (error) {
                            mostrarError(error);
                        }
                    },

                    onError: (error) => {
                        console.error('Error en el proceso PayPal:', error);

                        mostrarError(
                            new Error(
                                'PayPal no pudo completar el proceso. El servidor no confirmó el pago.'
                            )
                        );
                    }
                }).render('#paypal-button-container');
            })();
        </script>
    <?php endif; ?>
</body>
</html>