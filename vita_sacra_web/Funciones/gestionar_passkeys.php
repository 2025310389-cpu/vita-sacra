<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereUsuarioActual($mysqli);

$idUsuario = (int)$_SESSION['id_usr'];

$consultaUsuario = $mysqli->prepare(
    "SELECT id_usr, nom_usr
     FROM usuario
     WHERE id_usr = ?
       AND estatus = 'activo'
     LIMIT 1"
);

$consultaUsuario->bind_param('i', $idUsuario);
$consultaUsuario->execute();
$usuario = $consultaUsuario->get_result()->fetch_assoc();
$consultaUsuario->close();

if (!$usuario) {
    cerrarSesion();
    header('Location: ' . RUTA_WEB . '/Funciones/login.php');
    exit;
}

$rolesActuales = obtenerRolesActuales($mysqli);
$rolesPrioridad = [
    'administrador',
    'autor',
    'anunciante',
    'visor'
];
$rolCabecera = 'visor';

foreach ($rolesPrioridad as $rolPosible) {
    if (in_array($rolPosible, $rolesActuales, true)) {
        $rolCabecera = $rolPosible;
        break;
    }
}

$consultaPasskeys = $mysqli->prepare(
    "SELECT
        id_passkey,
        nombre,
        fecha,
        ultimo_uso,
        revocada_en
     FROM passkeys
     WHERE usr_id = ?
     ORDER BY fecha DESC, id_passkey DESC
     LIMIT 100"
);

$consultaPasskeys->bind_param('i', $idUsuario);
$consultaPasskeys->execute();
$passkeys = $consultaPasskeys
    ->get_result()
    ->fetch_all(MYSQLI_ASSOC);
$consultaPasskeys->close();

$csrf = generarCSRF();

$webauthnHabilitado =
    !empty($_ENV['WEBAUTHN_RP_ID'])
    && !empty($_ENV['WEBAUTHN_ORIGIN'])
    && !empty($_ENV['WEBAUTHN_RP_NAME']);

$mensajePasskey = $_SESSION['mensaje_passkey'] ?? null;
unset($_SESSION['mensaje_passkey']);

function escaparGestionPasskeys($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function fechaGestionPasskeys($valor): string
{
    if (!is_string($valor) || $valor === '') {
        return 'Fecha no disponible';
    }

    $marcaTiempo = strtotime($valor);

    return $marcaTiempo === false
        ? 'Fecha no disponible'
        : date('d/m/Y H:i', $marcaTiempo);
}

require_once __DIR__ . '/componentes/cabecera.php';

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Administra las passkeys de tu cuenta de Vita Sacra."
    >
    <title>Mis passkeys | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparGestionPasskeys(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $usuario['nom_usr'],
        $rolCabecera,
        '',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="presentacion-admin">
            <div>
                <h1>Mis passkeys</h1>
                <p>
                    Una passkey usa la verificación de tu dispositivo.
                    Vita Sacra no recibe ni guarda tu huella, rostro o PIN.
                    Puedes seguir iniciando sesión con tu contraseña.
                </p>
            </div>
        </section>

        <?php if (is_array($mensajePasskey)): ?>
            <p
                class="<?php echo escaparGestionPasskeys($mensajePasskey['tipo'] ?? 'mensaje'); ?>"
                role="status"
                aria-live="polite"
            >
                <?php
                echo escaparGestionPasskeys(
                    $mensajePasskey['texto'] ?? ''
                );
                ?>
            </p>
        <?php endif; ?>

        <section class="seccion-admin" aria-labelledby="titulo-registro-passkey">
            <div class="encabezado-seccion-admin">
                <div>
                    <h2 id="titulo-registro-passkey">Registrar una passkey</h2>
                    <p>
                        Usa un navegador y un dispositivo compatibles. En
                        desarrollo local, abre el sitio desde
                        <code>http://localhost</code>.
                    </p>
                </div>
            </div>

            <div class="tarjeta-actividad">
                <?php if (!$webauthnHabilitado): ?>
                    <p role="status">
                        El registro de passkeys no está habilitado en la
                        configuración del servidor.
                    </p>
                <?php else: ?>
                    <form id="formularioPasskey">
                        <p>
                            <label for="nombrePasskey">
                                Nombre para identificar este dispositivo
                            </label><br>
                            <input
                                id="nombrePasskey"
                                name="nombre"
                                type="text"
                                minlength="1"
                                maxlength="80"
                                value="Mi dispositivo"
                                required
                            >
                        </p>

                        <button
                            id="botonRegistrarPasskey"
                            class="boton"
                            type="submit"
                            hidden
                        >
                            Registrar passkey
                        </button>

                        <p id="estadoPasskey" role="status" aria-live="polite">
                            Compruebo la compatibilidad del navegador…
                        </p>
                    </form>
                <?php endif; ?>
            </div>
        </section>

        <section
            class="seccion-admin"
            aria-labelledby="titulo-passkeys-registradas"
        >
            <div class="encabezado-seccion-admin">
                <div>
                    <h2 id="titulo-passkeys-registradas">
                        Credenciales registradas
                    </h2>
                    <p>
                        Solo se muestran las credenciales vinculadas a tu
                        cuenta actual. Revocar una credencial impide que vuelva
                        a iniciar sesión.
                    </p>
                </div>
            </div>

            <?php if ($passkeys === []): ?>
                <div class="tarjeta-actividad">
                    <h3>Aún no tienes passkeys</h3>
                    <p>
                        Puedes registrar una desde este navegador si es
                        compatible.
                    </p>
                </div>
            <?php else: ?>
                <div class="actividad-admin">
                    <?php foreach ($passkeys as $passkey): ?>
                        <?php $revocada = $passkey['revocada_en'] !== null; ?>

                        <article class="tarjeta-actividad">
                            <p>
                                <span class="etiqueta">
                                    <?php echo $revocada ? 'Revocada' : 'Activa'; ?>
                                </span>
                            </p>

                            <h3>
                                <?php
                                echo escaparGestionPasskeys(
                                    $passkey['nombre']
                                );
                                ?>
                            </h3>

                            <p>
                                Registrada:
                                <?php
                                echo escaparGestionPasskeys(
                                    fechaGestionPasskeys($passkey['fecha'])
                                );
                                ?>
                            </p>

                            <p>
                                Último uso:
                                <?php
                                echo $passkey['ultimo_uso'] === null
                                    ? 'Aún no utilizada'
                                    : escaparGestionPasskeys(
                                        fechaGestionPasskeys(
                                            $passkey['ultimo_uso']
                                        )
                                    );
                                ?>
                            </p>

                            <?php if (!$revocada): ?>
                                <form
                                    method="POST"
                                    action="<?php echo escaparGestionPasskeys(RUTA_WEB); ?>/Funciones/passkeys_revocar.php"
                                    class="formulario-revocar-passkey"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo escaparGestionPasskeys($csrf); ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="id_passkey"
                                        value="<?php echo escaparGestionPasskeys($passkey['id_passkey']); ?>"
                                    >
                                    <button
                                        type="submit"
                                        class="boton boton-secundario"
                                    >
                                        Revocar passkey
                                    </button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="pie-admin">
        <p>Vita Sacra · Acceso seguro y opcional con passkeys.</p>
    </footer>

    <?php if ($webauthnHabilitado): ?>
        <script>
            (() => {
                const formulario = document.getElementById('formularioPasskey');
                const boton = document.getElementById('botonRegistrarPasskey');
                const estado = document.getElementById('estadoPasskey');
                const nombre = document.getElementById('nombrePasskey');

                const endpoint = <?php
                    echo json_encode(
                        RUTA_WEB . '/Funciones/passkeys_registro.php',
                        JSON_HEX_TAG
                            | JSON_HEX_AMP
                            | JSON_HEX_APOS
                            | JSON_HEX_QUOT
                            | JSON_THROW_ON_ERROR
                    );
                ?>;

                const csrf = <?php
                    echo json_encode(
                        $csrf,
                        JSON_HEX_TAG
                            | JSON_HEX_AMP
                            | JSON_HEX_APOS
                            | JSON_HEX_QUOT
                            | JSON_THROW_ON_ERROR
                    );
                ?>;

                function bytesABase64Url(buffer) {
                    const bytes = new Uint8Array(buffer);
                    let binario = '';

                    for (const byte of bytes) {
                        binario += String.fromCharCode(byte);
                    }

                    return btoa(binario)
                        .replace(/\+/g, '-')
                        .replace(/\//g, '_')
                        .replace(/=+$/g, '');
                }

                function base64UrlABytes(valor) {
                    const base64 = valor
                        .replace(/-/g, '+')
                        .replace(/_/g, '/');

                    const relleno = '='.repeat(
                        (4 - (base64.length % 4)) % 4
                    );

                    const binario = atob(base64 + relleno);
                    const bytes = new Uint8Array(binario.length);

                    for (let indice = 0; indice < binario.length; indice++) {
                        bytes[indice] = binario.charCodeAt(indice);
                    }

                    return bytes;
                }

                async function enviarAccion(accion, adicionales = {}) {
                    const respuesta = await fetch(endpoint, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-Token': csrf
                        },
                        body: JSON.stringify({
                            accion,
                            csrf_token: csrf,
                            ...adicionales
                        })
                    });

                    let datos;

                    try {
                        datos = await respuesta.json();
                    } catch (error) {
                        throw new Error(
                            'El servidor devolvió una respuesta no válida.'
                        );
                    }

                    if (!respuesta.ok) {
                        throw new Error(
                            datos.mensaje
                            || 'No se pudo completar la solicitud.'
                        );
                    }

                    return datos;
                }

                const compatible =
                    window.isSecureContext
                    && 'PublicKeyCredential' in window
                    && navigator.credentials
                    && typeof navigator.credentials.create === 'function';

                if (!compatible) {
                    estado.textContent =
                        'Este navegador o contexto no admite el registro de passkeys. '
                        + 'Puedes continuar usando tu contraseña.';
                    boton.hidden = true;
                    return;
                }

                boton.hidden = false;
                estado.textContent =
                    'Este navegador admite passkeys. La verificación se realizará '
                    + 'en tu dispositivo.';

                formulario.addEventListener('submit', async (evento) => {
                    evento.preventDefault();
                    boton.disabled = true;
                    estado.textContent = 'Preparando el registro…';

                    try {
                        const resultadoOpciones = await enviarAccion(
                            'opciones_registro'
                        );

                        const opciones = resultadoOpciones.publicKey;
                        opciones.challenge = base64UrlABytes(
                            opciones.challenge
                        );
                        opciones.user.id = base64UrlABytes(
                            opciones.user.id
                        );

                        if (Array.isArray(opciones.excludeCredentials)) {
                            opciones.excludeCredentials =
                                opciones.excludeCredentials.map((elemento) => ({
                                    ...elemento,
                                    id: base64UrlABytes(elemento.id)
                                }));
                        }

                        const credencial =
                            await navigator.credentials.create({
                                publicKey: opciones
                            });

                        if (!credencial) {
                            throw new Error(
                                'El dispositivo no devolvió una passkey.'
                            );
                        }

                        const respuesta = credencial.response;
                        const datosCredencial = {
                            id: credencial.id,
                            rawId: bytesABase64Url(credencial.rawId),
                            type: credencial.type,
                            authenticatorAttachment:
                                credencial.authenticatorAttachment,
                            response: {
                                clientDataJSON: bytesABase64Url(
                                    respuesta.clientDataJSON
                                ),
                                attestationObject: bytesABase64Url(
                                    respuesta.attestationObject
                                ),
                                transports:
                                    typeof respuesta.getTransports === 'function'
                                        ? respuesta.getTransports()
                                        : []
                            },
                            clientExtensionResults:
                                credencial.getClientExtensionResults()
                        };

                        const resultado = await enviarAccion(
                            'verificar_registro',
                            {
                                nombre: nombre.value.trim(),
                                credencial: datosCredencial
                            }
                        );

                        estado.textContent =
                            resultado.mensaje
                            || 'Passkey registrada correctamente.';

                        window.location.reload();
                    } catch (error) {
                        if (error && error.name === 'NotAllowedError') {
                            estado.textContent =
                                'El registro se canceló o el dispositivo no autorizó la passkey.';
                        } else {
                            estado.textContent =
                                error instanceof Error
                                    ? error.message
                                    : 'No se pudo registrar la passkey.';
                        }
                    } finally {
                        boton.disabled = false;
                    }
                });
            })();
        </script>
    <?php endif; ?>

    <script>
        document.querySelectorAll('.formulario-revocar-passkey')
            .forEach((formulario) => {
                formulario.addEventListener('submit', (evento) => {
                    const confirmado = window.confirm(
                        '¿Revocar esta passkey? Ya no podrá usarse para iniciar sesión.'
                    );

                    if (!confirmado) {
                        evento.preventDefault();
                    }
                });
            });
    </script>

    <script
        src="<?php echo escaparGestionPasskeys(RUTA_WEB); ?>/Recursos/Scripts/tema.js"
        defer
    ></script>
</body>
</html>