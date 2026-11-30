<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'administrador');

function escaparRevisionPromocion($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function destinoRevisionPromocion($url): string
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

function rutaImagenRevisionPromocion($ruta): string
{
    if (
        !is_string($ruta)
        || !preg_match(
            '/\ARecursos\/uploads\/promociones\/[a-f0-9]{32}\.(jpg|png|webp)\z/i',
            $ruta
        )
    ) {
        return '';
    }

    $rutaDisco = __DIR__ . '/../' . $ruta;

    if (!is_file($rutaDisco)) {
        return '';
    }

    return rtrim(RUTA_WEB, '/')
        . '/'
        . implode('/', array_map('rawurlencode', explode('/', $ruta)));
}

function fechaRevisionPromocion($fecha): string
{
    if (!is_string($fecha) || $fecha === '') {
        return 'No disponible';
    }

    $marcaTiempo = strtotime($fecha);

    return $marcaTiempo === false
        ? 'No disponible'
        : date('d/m/Y H:i', $marcaTiempo);
}

$idAdministrador = (int)$_SESSION['id_usr'];
$consultaAdministrador = $mysqli->prepare(
    "SELECT nom_usr
     FROM usuario
     WHERE id_usr = ?
       AND estatus = 'activo'
     LIMIT 1"
);
$consultaAdministrador->bind_param('i', $idAdministrador);
$consultaAdministrador->execute();
$administrador = $consultaAdministrador->get_result()->fetch_assoc();
$consultaAdministrador->close();

if (!$administrador) {
    http_response_code(403);
    exit('No se pudo validar la cuenta de administración.');
}

$csrf = generarCSRF();
$errorFormulario = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errorFormulario =
            'La sesión expiró o la solicitud no es válida. Recarga la página.';
    } else {
        $idRecibido = $_POST['id_promocion'] ?? null;
        $idPromocion = is_scalar($idRecibido)
            ? filter_var(
                $idRecibido,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            )
            : false;

        $accionRecibida = $_POST['accion'] ?? '';
        $accion = is_string($accionRecibida)
            ? $accionRecibida
            : '';

        $observacionRecibida = $_POST['observacion'] ?? '';
        $observacion = is_string($observacionRecibida)
            ? trim($observacionRecibida)
            : '';

        if ($idPromocion === false) {
            $errorFormulario = 'La solicitud promocional no es válida.';
        } elseif (!in_array($accion, ['aprobar', 'rechazar'], true)) {
            $errorFormulario = 'Selecciona una decisión válida.';
        } elseif (mb_strlen($observacion, 'UTF-8') > 2000) {
            $errorFormulario =
                'La observación no puede superar los 2000 caracteres.';
        } elseif ($accion === 'rechazar' && $observacion === '') {
            $errorFormulario =
                'Escribe el motivo del rechazo para informar al anunciante.';
        } else {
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
                     LIMIT 1
                     FOR UPDATE"
                );
                $consultaPromocion->bind_param('i', $idPromocion);
                $consultaPromocion->execute();
                $promocion = $consultaPromocion
                    ->get_result()
                    ->fetch_assoc();
                $consultaPromocion->close();

                if (!$promocion || $promocion['estatus'] !== 'pendiente') {
                    throw new DomainException(
                        'La solicitud ya no está pendiente de revisión.'
                    );
                }

                if (
                    trim((string)$promocion['titulo']) === ''
                    || mb_strlen(
                        (string)$promocion['titulo'],
                        'UTF-8'
                    ) > 150
                    || destinoRevisionPromocion(
                        $promocion['url_destino'] ?? ''
                    ) === ''
                ) {
                    throw new DomainException(
                        'El anuncio no tiene un título o destino HTTPS válido.'
                    );
                }

                if (
                    $promocion['precio_snapshot'] === null
                    || $promocion['dias_snapshot'] === null
                    || (float)$promocion['precio_snapshot'] <= 0
                    || (int)$promocion['dias_snapshot'] <= 0
                ) {
                    throw new DomainException(
                        'La solicitud no tiene una tarifa y vigencia válidas.'
                    );
                }

                $consultaAnunciante = $mysqli->prepare(
                    "SELECT
                        u.estatus,
                        r.nombre AS rol_principal,
                        EXISTS (
                            SELECT 1
                            FROM usuario_roles ur
                            INNER JOIN roles rol_adicional
                                ON rol_adicional.id_rol = ur.rol_id
                            WHERE ur.usr_id = u.id_usr
                              AND rol_adicional.nombre = 'anunciante'
                        ) AS tiene_rol_anunciante
                     FROM usuario u
                     LEFT JOIN roles r
                        ON r.id_rol = u.tip_usu
                     WHERE u.id_usr = ?
                     LIMIT 1
                     FOR UPDATE"
                );
                $consultaAnunciante->bind_param(
                    'i',
                    $promocion['anunciante_id']
                );
                $consultaAnunciante->execute();
                $anunciante = $consultaAnunciante
                    ->get_result()
                    ->fetch_assoc();
                $consultaAnunciante->close();

                $tieneRolAnunciante = $anunciante
                    && (
                        $anunciante['rol_principal'] === 'anunciante'
                        || (int)$anunciante['tiene_rol_anunciante'] === 1
                    );

                if (
                    !$anunciante
                    || $anunciante['estatus'] !== 'activo'
                    || !$tieneRolAnunciante
                ) {
                    throw new DomainException(
                        'La cuenta anunciante no está activa o ya no tiene el rol requerido.'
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
                    || (int)$establecimiento['solicitante_id']
                        !== (int)$promocion['anunciante_id']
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
                $consultaEspacio->bind_param(
                    'i',
                    $promocion['espacio_id']
                );
                $consultaEspacio->execute();
                $espacio = $consultaEspacio->get_result()->fetch_assoc();
                $consultaEspacio->close();

                if (!$espacio || (int)$espacio['activo'] !== 1) {
                    throw new DomainException(
                        'El espacio promocional ya no está disponible.'
                    );
                }

                $recursoPromocion = null;

                if ($promocion['recurso_id'] !== null) {
                    $consultaRecurso = $mysqli->prepare(
                        "SELECT
                            id_recurso,
                            tipo,
                            url,
                            mime,
                            estatus,
                            usr_id
                         FROM recursos
                         WHERE id_recurso = ?
                         LIMIT 1
                         FOR UPDATE"
                    );
                    $consultaRecurso->bind_param(
                        'i',
                        $promocion['recurso_id']
                    );
                    $consultaRecurso->execute();
                    $recursoPromocion = $consultaRecurso
                        ->get_result()
                        ->fetch_assoc();
                    $consultaRecurso->close();

                    if (
                        !$recursoPromocion
                        || $recursoPromocion['tipo'] !== 'imagen'
                        || !in_array(
                            $recursoPromocion['estatus'],
                            ['pendiente', 'aprobado'],
                            true
                        )
                        || (int)$recursoPromocion['usr_id']
                            !== (int)$promocion['anunciante_id']
                        || rutaImagenRevisionPromocion(
                            $recursoPromocion['url']
                        ) === ''
                    ) {
                        throw new DomainException(
                            'La imagen debe ser propia del anunciante, estar disponible y ser válida.'
                        );
                    }

                    if (
                        !in_array(
                            $recursoPromocion['mime'],
                            ['image/jpeg', 'image/png', 'image/webp'],
                            true
                        )
                    ) {
                        throw new DomainException(
                            'El formato registrado para la imagen no es válido.'
                        );
                    }
                }

                $consultaPagoCompletado = $mysqli->prepare(
                    "SELECT id_pago
                     FROM pagos
                     WHERE promocion_id = ?
                       AND tipo = 'promocion'
                       AND estatus = 'completado'
                     LIMIT 1
                     FOR UPDATE"
                );
                $consultaPagoCompletado->bind_param(
                    'i',
                    $idPromocion
                );
                $consultaPagoCompletado->execute();
                $pagoCompletado = $consultaPagoCompletado
                    ->get_result()
                    ->fetch_assoc();
                $consultaPagoCompletado->close();

                if ($pagoCompletado) {
                    throw new DomainException(
                        'La promoción tiene un pago completado; no se puede revisar como una solicitud pendiente.'
                    );
                }

                $nuevoEstado = $accion === 'aprobar'
                    ? 'aprobada'
                    : 'rechazada';

                if (
                    $recursoPromocion
                    && $recursoPromocion['estatus'] === 'pendiente'
                ) {
                    $nuevoEstadoRecurso = $accion === 'aprobar'
                        ? 'aprobado'
                        : 'rechazado';

                    $actualizarRecurso = $mysqli->prepare(
                        "UPDATE recursos
                         SET estatus = ?,
                             revisado_por = ?,
                             fecha_revision = CURRENT_TIMESTAMP
                         WHERE id_recurso = ?
                           AND usr_id = ?
                           AND tipo = 'imagen'
                           AND estatus = 'pendiente'"
                    );
                    $idRecurso = (int)$recursoPromocion['id_recurso'];
                    $idAnunciante = (int)$promocion['anunciante_id'];
                    $actualizarRecurso->bind_param(
                        'siii',
                        $nuevoEstadoRecurso,
                        $idAdministrador,
                        $idRecurso,
                        $idAnunciante
                    );
                    $actualizarRecurso->execute();

                    if ($actualizarRecurso->affected_rows !== 1) {
                        $actualizarRecurso->close();
                        throw new RuntimeException(
                            'No se pudo guardar la revisión de la imagen.'
                        );
                    }

                    $actualizarRecurso->close();
                }

                $actualizarPromocion = $mysqli->prepare(
                    "UPDATE promociones
                     SET estatus = ?,
                         administrador_id = ?,
                         fecha_revision = CURRENT_TIMESTAMP,
                         observacion_revision = ?
                     WHERE id_promocion = ?
                       AND estatus = 'pendiente'"
                );
                $actualizarPromocion->bind_param(
                    'sisi',
                    $nuevoEstado,
                    $idAdministrador,
                    $observacion,
                    $idPromocion
                );
                $actualizarPromocion->execute();

                if ($actualizarPromocion->affected_rows !== 1) {
                    $actualizarPromocion->close();
                    throw new RuntimeException(
                        'No se pudo guardar la decisión administrativa.'
                    );
                }

                $actualizarPromocion->close();
                $mysqli->commit();
                $transaccionIniciada = false;

                header(
                    'Location: '
                    . RUTA_WEB
                    . '/Funciones/revisar_promociones.php?resultado='
                    . $nuevoEstado,
                    true,
                    303
                );
                exit;
            } catch (DomainException $error) {
                if ($transaccionIniciada) {
                    $mysqli->rollback();
                }

                $errorFormulario = $error->getMessage();
            } catch (Throwable $error) {
                if ($transaccionIniciada) {
                    $mysqli->rollback();
                }

                error_log(
                    'Vita Sacra: no se pudo revisar la promoción. '
                    . $error->getMessage()
                );

                http_response_code(500);
                $errorFormulario =
                    'No se pudo guardar la decisión. Intenta nuevamente más tarde.';
            }
        }
    }
}

$paginaRecibida = $_GET['pagina'] ?? '1';
$paginaValidada = filter_var(
    $paginaRecibida,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$pagina = $paginaValidada === false ? 1 : (int)$paginaValidada;
$porPagina = 20;
$totalPendientes = 0;
$totalPaginas = 1;
$promociones = [];
$errorCarga = '';

try {
    $resultadoTotal = $mysqli->query(
        "SELECT COUNT(*) AS total
         FROM promociones
         WHERE estatus = 'pendiente'"
    );
    $totalPendientes = (int)(
        $resultadoTotal->fetch_assoc()['total'] ?? 0
    );
    $resultadoTotal->free();

    $totalPaginas = max(
        1,
        (int)ceil($totalPendientes / $porPagina)
    );
    $pagina = min($pagina, $totalPaginas);
    $offset = ($pagina - 1) * $porPagina;

    $consultaLista = $mysqli->prepare(
        "SELECT
            p.id_promocion,
            p.anunciante_id,
            p.establecimiento_id,
            p.espacio_id,
            p.recurso_id,
            p.titulo,
            p.url_destino,
            p.fecha_solicitud,
            p.precio_snapshot,
            p.dias_snapshot,
            u.nom_usr AS anunciante,
            e.nombre AS establecimiento,
            s.nombre AS espacio,
            r.titulo AS imagen_titulo,
            r.url AS imagen_url,
            r.mime AS imagen_mime,
            r.estatus AS imagen_estatus
         FROM promociones p
         LEFT JOIN usuario u
            ON u.id_usr = p.anunciante_id
         LEFT JOIN establecimientos e
            ON e.id_establecimiento = p.establecimiento_id
         LEFT JOIN espacios_promocionales s
            ON s.id_espacio = p.espacio_id
         LEFT JOIN recursos r
            ON r.id_recurso = p.recurso_id
         WHERE p.estatus = 'pendiente'
         ORDER BY p.fecha_solicitud ASC, p.id_promocion ASC
         LIMIT ? OFFSET ?"
    );
    $consultaLista->bind_param('ii', $porPagina, $offset);
    $consultaLista->execute();
    $promociones = $consultaLista
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $consultaLista->close();
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo cargar la bandeja de promociones. '
        . $error->getMessage()
    );

    http_response_code(500);
    $errorCarga =
        'No se pudo cargar la bandeja de solicitudes promocionales.';
}

$resultadoRecibido = $_GET['resultado'] ?? '';
$mensajeResultado = match ($resultadoRecibido) {
    'aprobada' => 'La solicitud y su imagen quedaron aprobadas. El anunciante podrá continuar al flujo de pago.',
    'rechazada' => 'La solicitud quedó rechazada.',
    default => ''
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisión de promociones | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .promociones-pendientes {
            max-width: 1100px;
            margin: 2rem auto;
        }

        .promocion-revision {
            margin: 1rem 0;
        }

        .promocion-datos {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0.75rem;
            margin: 1rem 0;
        }

        .promocion-observacion {
            display: block;
            width: 100%;
            min-height: 90px;
            margin: 0.5rem 0 1rem;
        }

        .promocion-acciones {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .promocion-url {
            overflow-wrap: anywhere;
        }

        .promocion-imagen-revision {
            display: block;
            width: 100%;
            max-width: 680px;
            max-height: 480px;
            margin: 0.75rem 0;
            object-fit: contain;
            object-position: left center;
            background: #f3f4f6;
        }

        .promociones-paginacion {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-top: 1rem;
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $administrador['nom_usr'],
        'administrador',
        'promociones',
        $csrf
    );
    ?>

    <main class="contenedor-admin promociones-pendientes">
        <a
            class="boton boton-secundario"
            href="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Dashboards/dashboard_admin.php"
        >
            Volver a administración
        </a>

        <header class="presentacion-admin">
            <h1>Revisión de promociones</h1>
            <p>
                Revisa el texto, el destino y la imagen. Aprobar la solicitud
                solo habilita el siguiente paso de pago; la campaña no se activa
                hasta que PayPal confirme la captura.
            </p>
        </header>

        <?php if ($mensajeResultado !== ''): ?>
            <p class="mensaje-exito" role="status">
                <?php echo escaparRevisionPromocion($mensajeResultado); ?>
            </p>
        <?php endif; ?>

        <?php if ($errorFormulario !== ''): ?>
            <p class="mensaje-error" role="alert">
                <?php echo escaparRevisionPromocion($errorFormulario); ?>
            </p>
        <?php endif; ?>

        <?php if ($errorCarga !== ''): ?>
            <p class="mensaje-error" role="alert">
                <?php echo escaparRevisionPromocion($errorCarga); ?>
            </p>
        <?php elseif ($promociones === []): ?>
            <section class="tarjeta">
                <p>No hay solicitudes promocionales pendientes.</p>
            </section>
        <?php else: ?>
            <p>
                Solicitudes pendientes: <?php echo $totalPendientes; ?>
            </p>

            <?php foreach ($promociones as $promocion): ?>
                <?php
                $urlDestino = destinoRevisionPromocion(
                    $promocion['url_destino'] ?? ''
                );
                $urlImagen = rutaImagenRevisionPromocion(
                    $promocion['imagen_url'] ?? ''
                );
                ?>
                <article class="tarjeta promocion-revision">
                    <h2><?php echo escaparRevisionPromocion($promocion['titulo']); ?></h2>

                    <div class="promocion-datos">
                        <p>
                            <strong>Anunciante:</strong><br>
                            <?php
                            echo escaparRevisionPromocion(
                                $promocion['anunciante']
                                    ?? 'Cuenta no disponible'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Establecimiento:</strong><br>
                            <?php
                            echo escaparRevisionPromocion(
                                $promocion['establecimiento']
                                    ?? 'No disponible'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Espacio:</strong><br>
                            <?php
                            echo escaparRevisionPromocion(
                                $promocion['espacio']
                                    ?? 'No disponible'
                            );
                            ?>
                        </p>

                        <p>
                            <strong>Tarifa de prueba:</strong><br>
                            $<?php
                            echo number_format(
                                (float)$promocion['precio_snapshot'],
                                2,
                                '.',
                                ','
                            );
                            ?> MXN /
                            <?php echo (int)$promocion['dias_snapshot']; ?>
                            días
                        </p>

                        <p>
                            <strong>Fecha de solicitud:</strong><br>
                            <?php
                            echo escaparRevisionPromocion(
                                fechaRevisionPromocion(
                                    $promocion['fecha_solicitud']
                                )
                            );
                            ?>
                        </p>
                    </div>

                    <p class="promocion-url">
                        <strong>Destino:</strong>
                        <?php if ($urlDestino !== ''): ?>
                            <a
                                href="<?php echo escaparRevisionPromocion($urlDestino); ?>"
                                target="_blank"
                                rel="noopener noreferrer nofollow"
                            >
                                <?php echo escaparRevisionPromocion($urlDestino); ?>
                            </a>
                        <?php else: ?>
                            <span class="mensaje-error">
                                La URL no es HTTPS válida.
                            </span>
                        <?php endif; ?>
                    </p>

                    <?php if ($promocion['recurso_id'] !== null): ?>
                        <section aria-label="Imagen publicitaria enviada">
                            <h3>
                                Imagen publicitaria
                                (<?php
                                echo escaparRevisionPromocion(
                                    $promocion['imagen_estatus']
                                        ?? 'estado no disponible'
                                );
                                ?>)
                            </h3>

                            <?php if ($urlImagen !== ''): ?>
                                <img
                                    class="promocion-imagen-revision"
                                    src="<?php echo escaparRevisionPromocion($urlImagen); ?>"
                                    alt="Imagen enviada para la campaña: <?php echo escaparRevisionPromocion($promocion['titulo']); ?>"
                                    loading="lazy"
                                >
                            <?php else: ?>
                                <p class="mensaje-error">
                                    No se pudo cargar la imagen para su revisión.
                                    La solicitud no se podrá aprobar mientras
                                    falte el archivo.
                                </p>
                            <?php endif; ?>
                        </section>
                    <?php else: ?>
                        <p>Anuncio de texto, sin imagen asociada.</p>
                    <?php endif; ?>

                    <form
                        action="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Funciones/revisar_promociones.php"
                        method="POST"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo escaparRevisionPromocion($csrf); ?>"
                        >
                        <input
                            type="hidden"
                            name="id_promocion"
                            value="<?php echo (int)$promocion['id_promocion']; ?>"
                        >

                        <label for="observacion-<?php echo (int)$promocion['id_promocion']; ?>">
                            Observación; obligatoria para rechazar
                        </label>
                        <textarea
                            class="promocion-observacion"
                            id="observacion-<?php echo (int)$promocion['id_promocion']; ?>"
                            name="observacion"
                            maxlength="2000"
                        ></textarea>

                        <div class="promocion-acciones">
                            <button
                                class="boton"
                                type="submit"
                                name="accion"
                                value="aprobar"
                            >
                                Aprobar anuncio
                            </button>

                            <button
                                class="boton boton-secundario"
                                type="submit"
                                name="accion"
                                value="rechazar"
                            >
                                Rechazar anuncio
                            </button>
                        </div>
                    </form>
                </article>
            <?php endforeach; ?>

            <?php if ($totalPaginas > 1): ?>
                <nav
                    class="promociones-paginacion"
                    aria-label="Paginación de solicitudes promocionales"
                >
                    <?php if ($pagina > 1): ?>
                        <a
                            class="boton boton-secundario"
                            href="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Funciones/revisar_promociones.php?pagina=<?php echo $pagina - 1; ?>"
                        >
                            Anterior
                        </a>
                    <?php endif; ?>

                    <span>
                        Página <?php echo $pagina; ?>
                        de <?php echo $totalPaginas; ?>
                    </span>

                    <?php if ($pagina < $totalPaginas): ?>
                        <a
                            class="boton boton-secundario"
                            href="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Funciones/revisar_promociones.php?pagina=<?php echo $pagina + 1; ?>"
                        >
                            Siguiente
                        </a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script src="<?php echo escaparRevisionPromocion(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>
</body>
</html>