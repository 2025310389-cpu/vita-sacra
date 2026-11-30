<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'autor');

function escaparEnlaceApoyo($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function validarEnlaceApoyo(string $url): bool
{
    if (
        $url === ''
        || strlen($url) > 500
        || preg_match('/[\x00-\x20\x7f]/', $url)
        || !filter_var($url, FILTER_VALIDATE_URL)
    ) {
        return false;
    }

    $partes = parse_url($url);

    return is_array($partes)
        && isset($partes['scheme'], $partes['host'])
        && strtolower($partes['scheme']) === 'https'
        && $partes['host'] !== ''
        && !isset($partes['user'])
        && !isset($partes['pass']);
}

$idUsuario = (int)$_SESSION['id_usr'];

$consultaUsuario = $mysqli->prepare(
    "SELECT nom_usr, enlace_apoyo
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
    http_response_code(403);
    exit('No se pudo validar la cuenta de autor.');
}

$csrf = generarCSRF();
$enlaceGuardado = is_string($usuario['enlace_apoyo'])
    ? $usuario['enlace_apoyo']
    : '';
$enlaceFormulario = $enlaceGuardado;
$errorFormulario = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $csrfRecibido = $_POST['csrf_token'] ?? '';

    if (!verificarCSRF($csrfRecibido)) {
        http_response_code(403);
        $errorFormulario =
            'La sesión expiró o la solicitud no es válida. Recarga la página.';
    } else {
        $accionRecibida = $_POST['accion'] ?? 'guardar';
        $accion = is_string($accionRecibida)
            ? $accionRecibida
            : '';

        if (!in_array($accion, ['guardar', 'eliminar'], true)) {
            $errorFormulario = 'La acción solicitada no es válida.';
        } else {
            if ($accion === 'eliminar') {
                $enlaceNuevo = null;
                $enlaceFormulario = '';
                $resultado = 'eliminado';
            } else {
                $valorRecibido = $_POST['enlace_apoyo'] ?? '';
                $enlaceFormulario = is_string($valorRecibido)
                    ? trim($valorRecibido)
                    : '';

                if (strlen($enlaceFormulario) > 500) {
                    $errorFormulario =
                        'El enlace no puede superar los 500 caracteres.';
                } elseif (
                    $enlaceFormulario !== ''
                    && !validarEnlaceApoyo($enlaceFormulario)
                ) {
                    $errorFormulario =
                        'Pega una URL HTTPS válida, por ejemplo https://patreon.com/tu-perfil.';
                }

                $enlaceNuevo = $enlaceFormulario === ''
                    ? null
                    : $enlaceFormulario;
                $resultado = 'guardado';
            }

            if ($errorFormulario === '') {
                try {
                    $actualizar = $mysqli->prepare(
                        "UPDATE usuario
                         SET enlace_apoyo = ?
                         WHERE id_usr = ?
                           AND estatus = 'activo'"
                    );
                    $actualizar->bind_param(
                        'si',
                        $enlaceNuevo,
                        $idUsuario
                    );

                    if (!$actualizar->execute()) {
                        throw new RuntimeException(
                            'No se pudo ejecutar la actualización del enlace.'
                        );
                    }

                    $actualizar->close();

                    header(
                        'Location: '
                        . RUTA_WEB
                        . '/Funciones/configurar_enlace_apoyo.php?resultado='
                        . $resultado,
                        true,
                        303
                    );
                    exit;
                } catch (Throwable $error) {
                    if (isset($actualizar) && $actualizar instanceof mysqli_stmt) {
                        $actualizar->close();
                    }

                    error_log(
                        'Vita Sacra: no se pudo actualizar el enlace de apoyo. '
                        . $error->getMessage()
                    );

                    http_response_code(500);
                    $errorFormulario =
                        'No se pudo guardar el cambio. Intenta nuevamente más tarde.';
                }
            }
        }
    }
}

$resultadoRecibido = $_GET['resultado'] ?? '';
$mensajeResultado = match ($resultadoRecibido) {
    'guardado' => 'El enlace de apoyo se guardó.',
    'eliminado' => 'El enlace de apoyo se eliminó.',
    default => ''
};

$enlaceVistaPrevia = $enlaceGuardado !== ''
    && validarEnlaceApoyo($enlaceGuardado)
        ? $enlaceGuardado
        : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurar apoyo externo | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparEnlaceApoyo(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .enlace-apoyo-panel {
            max-width: 760px;
            margin: 2rem auto;
        }

        .enlace-apoyo-campo {
            display: block;
            width: 100%;
            max-width: 620px;
            margin-top: 0.5rem;
        }

        .enlace-apoyo-acciones {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        .enlace-apoyo-previa {
            overflow-wrap: anywhere;
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $usuario['nom_usr'],
        'autor',
        '',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="tarjeta enlace-apoyo-panel">
            <h1>Configurar apoyo externo</h1>

            <p>
                Si tienes Patreon, PayPal.Me, Ko-fi u otra página de apoyo,
                copia desde ese servicio la URL pública de tu perfil y pégala
                aquí. Vita Sacra no crea ni adivina ese enlace.
            </p>

            <p>
                Cuando guardes una URL válida, tus publicaciones mostrarán un
                botón para visitar ese servicio y apoyar al autor.
            </p>

            <p class="mensaje">
                El pago se realiza fuera de Vita Sacra. La plataforma no lo
                procesa, no lo confirma ni lo registra como una aportación
                recibida por Vita Sacra.
            </p>

            <?php if ($mensajeResultado !== ''): ?>
                <p class="mensaje-exito" role="status">
                    <?php echo escaparEnlaceApoyo($mensajeResultado); ?>
                </p>
            <?php endif; ?>

            <?php if ($errorFormulario !== ''): ?>
                <p class="mensaje-error" role="alert">
                    <?php echo escaparEnlaceApoyo($errorFormulario); ?>
                </p>
            <?php endif; ?>

            <form
                action="<?php echo escaparEnlaceApoyo(RUTA_WEB); ?>/Funciones/configurar_enlace_apoyo.php"
                method="POST"
            >
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo escaparEnlaceApoyo($csrf); ?>"
                >

                <label for="enlace_apoyo">
                    Pega aquí tu URL pública de apoyo (opcional)
                </label>
                <input
                    class="enlace-apoyo-campo"
                    id="enlace_apoyo"
                    name="enlace_apoyo"
                    type="url"
                    inputmode="url"
                    maxlength="500"
                    placeholder="https://patreon.com/tu-perfil"
                    value="<?php echo escaparEnlaceApoyo($enlaceFormulario); ?>"
                    autocomplete="url"
                >

                <div class="enlace-apoyo-acciones">
                    <button
                        class="boton"
                        type="submit"
                        name="accion"
                        value="guardar"
                    >
                        Guardar enlace
                    </button>

                    <?php if ($enlaceGuardado !== ''): ?>
                        <button
                            class="boton boton-secundario"
                            type="submit"
                            name="accion"
                            value="eliminar"
                        >
                            Quitar enlace guardado
                        </button>
                    <?php endif; ?>
                </div>
            </form>

            <?php if ($enlaceVistaPrevia !== null): ?>
                <section class="enlace-apoyo-previa" aria-label="Vista previa">
                    <h2>Vista previa del enlace</h2>
                    <p>
                        <a
                            href="<?php echo escaparEnlaceApoyo($enlaceVistaPrevia); ?>"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                        >
                            Abrir mi página externa de apoyo
                        </a>
                    </p>
                </section>
            <?php endif; ?>
        </section>
    </main>

    <script src="<?php echo escaparEnlaceApoyo(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>
</body>
</html>