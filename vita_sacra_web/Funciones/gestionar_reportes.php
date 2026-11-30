<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereRol($mysqli, 'administrador');

function escaparGestionReportes($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function redirigirGestionReportes(): void
{
    header(
        'Location: ' . RUTA_WEB . '/Funciones/gestionar_reportes.php',
        true,
        303
    );
    exit;
}

$administradorId = (int)$_SESSION['id_usr'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'error',
            'mensaje' => 'La solicitud venció. Actualiza la página e inténtalo nuevamente.'
        ];

        redirigirGestionReportes();
    }

    $accionRecibida = $_POST['accion'] ?? '';
    $accion = is_string($accionRecibida) ? $accionRecibida : '';

    $idRecibido = $_POST['id_reporte'] ?? null;
    $idReporte = is_scalar($idRecibido)
        ? filter_var(
            $idRecibido,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    $accionesPermitidas = [
        'resolver',
        'descartar',
        'ocultar_comentario'
    ];

    if (
        !in_array($accion, $accionesPermitidas, true)
        || $idReporte === false
    ) {
        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'error',
            'mensaje' => 'La acción solicitada no es válida.'
        ];

        redirigirGestionReportes();
    }

    $resolucionRecibida = $_POST['resolucion'] ?? '';
    $resolucion = is_string($resolucionRecibida)
        ? trim($resolucionRecibida)
        : '';

    if (mb_strlen($resolucion, 'UTF-8') > 2000) {
        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'error',
            'mensaje' => 'La resolución no puede superar los 2000 caracteres.'
        ];

        redirigirGestionReportes();
    }

    $mysqli->begin_transaction();

    try {
        $consultaReporte = $mysqli->prepare(
            "SELECT com_id, estatus
             FROM reportes
             WHERE id_reporte = ?
             FOR UPDATE"
        );
        $consultaReporte->bind_param('i', $idReporte);
        $consultaReporte->execute();
        $reporte = $consultaReporte
            ->get_result()
            ->fetch_assoc();
        $consultaReporte->close();

        if (
            !$reporte
            || $reporte['estatus'] !== 'pendiente'
        ) {
            throw new DomainException(
                'El reporte ya no está pendiente o no se encontró.'
            );
        }

        $nuevoEstado = $accion === 'descartar'
            ? 'descartado'
            : 'resuelto';

        $mensajeExito = $accion === 'descartar'
            ? 'El reporte fue descartado.'
            : 'El reporte fue marcado como resuelto.';

        if ($accion === 'ocultar_comentario') {
            if ($reporte['com_id'] === null) {
                throw new DomainException(
                    'Este reporte no corresponde a un comentario.'
                );
            }

            $idComentario = (int)$reporte['com_id'];

            $consultaComentario = $mysqli->prepare(
                "SELECT estatus
                 FROM comentarios
                 WHERE id_com = ?
                 FOR UPDATE"
            );
            $consultaComentario->bind_param('i', $idComentario);
            $consultaComentario->execute();
            $comentario = $consultaComentario
                ->get_result()
                ->fetch_assoc();
            $consultaComentario->close();

            if (!$comentario) {
                throw new DomainException(
                    'El comentario reportado ya no existe.'
                );
            }

            $estadoComentario = (int)$comentario['estatus'];

            if (in_array($estadoComentario, [1, 2], true)) {
                $ocultarComentario = $mysqli->prepare(
                    "UPDATE comentarios
                     SET estatus = 3
                     WHERE id_com = ?
                       AND estatus IN (1, 2)"
                );
                $ocultarComentario->bind_param('i', $idComentario);
                $ocultarComentario->execute();
                $comentarioOculto = $ocultarComentario->affected_rows === 1;
                $ocultarComentario->close();

                if (!$comentarioOculto) {
                    throw new DomainException(
                        'No se pudo ocultar el comentario. Actualiza la página e inténtalo nuevamente.'
                    );
                }

                $mensajeExito =
                    'El comentario fue ocultado y el reporte quedó resuelto.';
            } elseif ($estadoComentario === 3) {
                $mensajeExito =
                    'El comentario ya estaba oculto y el reporte quedó resuelto.';
            } elseif ($estadoComentario === 0) {
                $mensajeExito =
                    'El comentario ya no está publicado y el reporte quedó resuelto.';
            } else {
                throw new DomainException(
                    'El comentario tiene un estado no válido y no se pudo resolver el reporte.'
                );
            }

            if ($resolucion === '') {
                $resolucion = 'Comentario ocultado tras revisar el reporte.';
            }
        }

        $actualizarReporte = $mysqli->prepare(
            "UPDATE reportes
             SET estatus = ?,
                 administrador_id = ?,
                 resolucion = ?
             WHERE id_reporte = ?
               AND estatus = 'pendiente'"
        );
        $actualizarReporte->bind_param(
            'sisi',
            $nuevoEstado,
            $administradorId,
            $resolucion,
            $idReporte
        );
        $actualizarReporte->execute();
        $reporteActualizado = $actualizarReporte->affected_rows === 1;
        $actualizarReporte->close();

        if (!$reporteActualizado) {
            throw new DomainException(
                'El reporte ya no está pendiente o no se encontró.'
            );
        }

        $mysqli->commit();

        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'exito',
            'mensaje' => $mensajeExito
        ];
    } catch (DomainException $error) {
        $mysqli->rollback();

        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'error',
            'mensaje' => $error->getMessage()
        ];
    } catch (Throwable $error) {
        $mysqli->rollback();

        error_log(
            'Vita Sacra: error al gestionar reporte, código '
            . $error->getCode()
        );

        $_SESSION['flash_gestion_reportes'] = [
            'tipo' => 'error',
            'mensaje' => 'No fue posible gestionar el reporte. Intenta nuevamente.'
        ];
    }

    redirigirGestionReportes();
}

$flash = $_SESSION['flash_gestion_reportes'] ?? null;
unset($_SESSION['flash_gestion_reportes']);

$consultaReportes = $mysqli->prepare(
    "SELECT
        r.id_reporte,
        r.blog_id,
        r.com_id,
        r.motivo,
        r.fecha,
        u.nom_usr AS reportero,
        b.titulo AS titulo_publicacion,
        c.comentario,
        c.blog_id AS blog_comentario,
        bp.titulo AS titulo_publicacion_comentario
     FROM reportes r
     INNER JOIN usuario u
        ON u.id_usr = r.usr_id
     LEFT JOIN blog b
        ON b.id_blog = r.blog_id
     LEFT JOIN comentarios c
        ON c.id_com = r.com_id
     LEFT JOIN blog bp
        ON bp.id_blog = c.blog_id
     WHERE r.estatus = 'pendiente'
     ORDER BY r.fecha ASC, r.id_reporte ASC
     LIMIT 100"
);

$consultaReportes->execute();
$reportes = $consultaReportes
    ->get_result()
    ->fetch_all(MYSQLI_ASSOC);
$consultaReportes->close();

$csrf = generarCSRF();

require_once __DIR__ . '/componentes/cabecera.php';

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Gestiona los reportes de contenido enviados a Vita Sacra."
    >
    <title>Gestión de reportes | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparGestionReportes(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        'Administración',
        'administrador',
        'reportes',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="presentacion-admin">
            <div>
                <h1>Reportes de la comunidad</h1>
                <p>
                    Revisa el motivo y el contenido señalado antes de resolver
                    o descartar cada reporte.
                </p>
            </div>
            <span class="insignia-admin">
                <?php echo count($reportes); ?> pendientes
            </span>
        </section>

        <?php if (is_array($flash)): ?>
            <div
                class="<?php echo ($flash['tipo'] ?? '') === 'exito' ? 'mensaje-exito' : 'mensaje-error'; ?>"
                role="status"
            >
                <?php echo escaparGestionReportes($flash['mensaje'] ?? ''); ?>
            </div>
        <?php endif; ?>

        <section class="seccion-admin">
            <?php if ($reportes === []): ?>
                <div class="tarjeta-actividad">
                    <h2>No hay reportes pendientes</h2>
                    <p>La bandeja de reportes está al día.</p>
                </div>
            <?php else: ?>
                <div class="actividad-admin">
                    <?php foreach ($reportes as $reporte): ?>
                        <?php
                        $esReporteComentario = $reporte['com_id'] !== null;
                        $idBlogDestino = $esReporteComentario
                            ? (int)$reporte['blog_comentario']
                            : (int)$reporte['blog_id'];

                        $tituloDestino = $esReporteComentario
                            ? (
                                $reporte['titulo_publicacion_comentario']
                                    ?? 'Publicación no disponible'
                            )
                            : (
                                $reporte['titulo_publicacion']
                                    ?? 'Publicación no disponible'
                            );

                        $idReporteVista = (int)$reporte['id_reporte'];
                        ?>
                        <article class="tarjeta-actividad">
                            <p>
                                <span class="estado estado-pendiente">
                                    Pendiente
                                </span>
                                <span class="etiqueta">
                                    <?php
                                    echo $esReporteComentario
                                        ? 'Comentario'
                                        : 'Publicación';
                                    ?>
                                </span>
                            </p>

                            <h2>
                                <?php
                                echo escaparGestionReportes($tituloDestino);
                                ?>
                            </h2>

                            <p>
                                Reportado por
                                <strong>
                                    <?php
                                    echo escaparGestionReportes(
                                        $reporte['reportero']
                                    );
                                    ?>
                                </strong>
                                ·
                                <?php
                                $marcaTiempo = strtotime($reporte['fecha']);
                                echo $marcaTiempo === false
                                    ? 'Fecha no disponible'
                                    : escaparGestionReportes(
                                        date('d/m/Y H:i', $marcaTiempo)
                                    );
                                ?>
                            </p>

                            <h3>Motivo del reporte</h3>
                            <p>
                                <?php
                                echo nl2br(
                                    escaparGestionReportes(
                                        $reporte['motivo']
                                    )
                                );
                                ?>
                            </p>

                            <?php if ($esReporteComentario): ?>
                                <h3>Comentario señalado</h3>
                                <blockquote class="bloque-cita">
                                    <?php
                                    echo nl2br(
                                        escaparGestionReportes(
                                            $reporte['comentario'] ?? ''
                                        )
                                    );
                                    ?>
                                </blockquote>
                            <?php endif; ?>

                            <?php if ($idBlogDestino > 0): ?>
                                <p>
                                    <a
                                        href="<?php echo escaparGestionReportes(RUTA_WEB); ?>/Funciones/ver_publicacion.php?id=<?php echo $idBlogDestino; ?>#comentarios"
                                    >
                                        Ver contenido
                                    </a>
                                    <?php if ($esReporteComentario): ?>
                                        ·
                                        <a
                                            href="<?php echo escaparGestionReportes(RUTA_WEB); ?>/Funciones/moderar_comentarios.php"
                                        >
                                            Abrir moderación de comentarios
                                        </a>
                                    <?php else: ?>
                                        ·
                                        <a
                                            href="<?php echo escaparGestionReportes(RUTA_WEB); ?>/Funciones/gestionar_publicaciones.php"
                                        >
                                            Abrir gestión de publicaciones
                                        </a>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>

                            <div class="enlaces">
                                <form method="POST">
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo escaparGestionReportes($csrf); ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="id_reporte"
                                        value="<?php echo $idReporteVista; ?>"
                                    >

                                    <label for="resolucion-<?php echo $idReporteVista; ?>">
                                        Nota de resolución (opcional)
                                    </label>
                                    <textarea
                                        id="resolucion-<?php echo $idReporteVista; ?>"
                                        name="resolucion"
                                        rows="2"
                                        maxlength="2000"
                                    ></textarea>

                                    <p>
                                        <button
                                            class="boton"
                                            type="submit"
                                            name="accion"
                                            value="resolver"
                                        >
                                            Marcar resuelto
                                        </button>

                                        <?php if ($esReporteComentario): ?>
                                            <button
                                                class="boton boton-secundario"
                                                type="submit"
                                                name="accion"
                                                value="ocultar_comentario"
                                                onclick="return confirm('¿Ocultar este comentario y resolver el reporte?');"
                                            >
                                                Ocultar comentario y resolver
                                            </button>
                                        <?php endif; ?>
                                    </p>
                                </form>

                                <form method="POST">
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo escaparGestionReportes($csrf); ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="id_reporte"
                                        value="<?php echo $idReporteVista; ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="accion"
                                        value="descartar"
                                    >
                                    <p>
                                        <button
                                            class="boton boton-secundario"
                                            type="submit"
                                        >
                                            Descartar reporte
                                        </button>
                                    </p>
                                </form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="pie-admin">
        <p>Vita Sacra · Moderación responsable de la comunidad.</p>
    </footer>
    <script
        src="<?php echo escaparGestionReportes(RUTA_WEB); ?>/Recursos/Scripts/tema.js"
        defer
    ></script>
</body>
</html>