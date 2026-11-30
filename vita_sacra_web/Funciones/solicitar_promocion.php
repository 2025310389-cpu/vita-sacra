<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'anunciante');

function escaparSolicitudPromocion($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function validarDestinoPromocion(string $url): bool
{
    if (
        $url === ''
        || strlen($url) > 1000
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

function guardarImagenPromocion(
    $archivo,
    ?string &$rutaArchivoGuardado
): ?array {
    $rutaArchivoGuardado = null;

    if (!is_array($archivo)) {
        throw new DomainException('El archivo de imagen no es válido.');
    }

    $errorArchivo = (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorArchivo === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($errorArchivo !== UPLOAD_ERR_OK) {
        throw new DomainException(
            'No se pudo recibir la imagen. Intenta seleccionarla nuevamente.'
        );
    }

    $tamano = (int)($archivo['size'] ?? 0);
    $temporal = $archivo['tmp_name'] ?? '';

    if ($tamano <= 0 || $tamano > 5 * 1024 * 1024) {
        throw new DomainException(
            'La imagen debe pesar más de 0 y no superar los 5 MB.'
        );
    }

    if (!is_string($temporal) || !is_uploaded_file($temporal)) {
        throw new DomainException(
            'El archivo recibido no es una carga válida.'
        );
    }

    $datosImagen = @getimagesize($temporal);

    if (
        !is_array($datosImagen)
        || !isset($datosImagen[0], $datosImagen[1], $datosImagen['mime'])
    ) {
        throw new DomainException(
            'El archivo seleccionado no es una imagen válida.'
        );
    }

    $ancho = (int)$datosImagen[0];
    $alto = (int)$datosImagen[1];

    if (
        $ancho <= 0
        || $alto <= 0
        || $ancho > 8000
        || $alto > 8000
        || $ancho * $alto > 40000000
    ) {
        throw new DomainException(
            'La imagen excede las dimensiones permitidas.'
        );
    }

    $extensiones = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    $mimeImagen = (string)$datosImagen['mime'];

    if (!isset($extensiones[$mimeImagen])) {
        throw new DomainException(
            'La imagen debe estar en formato JPG, PNG o WEBP.'
        );
    }

    $informacionArchivo = finfo_open(FILEINFO_MIME_TYPE);

    if ($informacionArchivo === false) {
        throw new RuntimeException(
            'No se pudo verificar el formato de la imagen.'
        );
    }

    $mimeArchivo = finfo_file($informacionArchivo, $temporal);
    finfo_close($informacionArchivo);

    if (!is_string($mimeArchivo) || $mimeArchivo !== $mimeImagen) {
        throw new DomainException(
            'El contenido del archivo no coincide con su formato de imagen.'
        );
    }

    $carpeta = __DIR__ . '/../Recursos/uploads/promociones/';

    if (
        !is_dir($carpeta)
        && !mkdir($carpeta, 0755, true)
        && !is_dir($carpeta)
    ) {
        throw new RuntimeException(
            'No se pudo preparar la carpeta de imágenes promocionales.'
        );
    }

    if (!is_writable($carpeta)) {
        throw new RuntimeException(
            'No se puede guardar la imagen en el servidor.'
        );
    }

    $nombre = bin2hex(random_bytes(16))
        . '.'
        . $extensiones[$mimeImagen];
    $destino = $carpeta . $nombre;

    if (!move_uploaded_file($temporal, $destino)) {
        throw new RuntimeException(
            'No fue posible guardar la imagen promocional.'
        );
    }

    $rutaArchivoGuardado = $destino;

    return [
        'url' => 'Recursos/uploads/promociones/' . $nombre,
        'mime' => $mimeImagen
    ];
}

function eliminarImagenPromocionTemporal(?string $ruta): void
{
    if ($ruta === null || !is_file($ruta)) {
        return;
    }

    if (!unlink($ruta)) {
        error_log(
            'Vita Sacra: no se pudo eliminar una imagen promocional '
            . 'tras fallar el registro.'
        );
    }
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

$establecimientos = [];
$espacios = [];
$errorCarga = '';

try {
    $consultaEstablecimientos = $mysqli->prepare(
        "SELECT id_establecimiento, nombre
         FROM establecimientos
         WHERE solicitante_id = ?
           AND estatus = 'aprobado'
         ORDER BY nombre"
    );
    $consultaEstablecimientos->bind_param('i', $idAnunciante);
    $consultaEstablecimientos->execute();
    $establecimientos = $consultaEstablecimientos
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $consultaEstablecimientos->close();

    $resultadoEspacios = $mysqli->query(
        "SELECT id_espacio, nombre, precio, dias
         FROM espacios_promocionales
         WHERE activo = TRUE
           AND precio > 0
           AND dias > 0
         ORDER BY precio ASC, nombre ASC"
    );
    $espacios = $resultadoEspacios->fetch_all(MYSQLI_ASSOC);
    $resultadoEspacios->free();
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo cargar el formulario promocional. '
        . $error->getMessage()
    );

    http_response_code(500);
    $errorCarga =
        'No se pudieron cargar los establecimientos y espacios disponibles.';
}

$csrf = generarCSRF();
$errorFormulario = '';
$tituloFormulario = '';
$destinoFormulario = '';
$idEstablecimientoFormulario = 0;
$idEspacioFormulario = 0;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $errorCarga === '') {
    if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errorFormulario =
            'La sesión expiró o la solicitud no es válida. Recarga la página.';
    } else {
        $tituloRecibido = $_POST['titulo'] ?? '';
        $destinoRecibido = $_POST['url_destino'] ?? '';
        $establecimientoRecibido = $_POST['id_establecimiento'] ?? null;
        $espacioRecibido = $_POST['id_espacio'] ?? null;

        $tituloFormulario = is_string($tituloRecibido)
            ? trim($tituloRecibido)
            : '';

        $destinoFormulario = is_string($destinoRecibido)
            ? trim($destinoRecibido)
            : '';

        $idEstablecimientoValidado = is_scalar($establecimientoRecibido)
            ? filter_var(
                $establecimientoRecibido,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            )
            : false;

        $idEspacioValidado = is_scalar($espacioRecibido)
            ? filter_var(
                $espacioRecibido,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            )
            : false;

        $idEstablecimientoFormulario =
            $idEstablecimientoValidado === false
                ? 0
                : (int)$idEstablecimientoValidado;

        $idEspacioFormulario = $idEspacioValidado === false
            ? 0
            : (int)$idEspacioValidado;

        if (
            $tituloFormulario === ''
            || mb_strlen($tituloFormulario, 'UTF-8') > 150
            || preg_match(
                '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7f]/',
                $tituloFormulario
            )
        ) {
            $errorFormulario =
                'Escribe un título de anuncio de hasta 150 caracteres.';
        } elseif (!validarDestinoPromocion($destinoFormulario)) {
            $errorFormulario =
                'El destino debe ser una URL HTTPS válida de hasta 1000 caracteres.';
        } elseif (
            $idEstablecimientoValidado === false
            || $idEspacioValidado === false
        ) {
            $errorFormulario =
                'Selecciona un establecimiento y un espacio válidos.';
        } else {
            $rutaImagenGuardada = null;
            $transaccionIniciada = false;

            try {
                $imagenPromocion = guardarImagenPromocion(
                    $_FILES['imagen_promocion'] ?? null,
                    $rutaImagenGuardada
                );

                $mysqli->begin_transaction();
                $transaccionIniciada = true;

                $consultaEstablecimiento = $mysqli->prepare(
                    "SELECT id_establecimiento
                     FROM establecimientos
                     WHERE id_establecimiento = ?
                       AND solicitante_id = ?
                       AND estatus = 'aprobado'
                     LIMIT 1
                     FOR UPDATE"
                );
                $consultaEstablecimiento->bind_param(
                    'ii',
                    $idEstablecimientoFormulario,
                    $idAnunciante
                );
                $consultaEstablecimiento->execute();
                $establecimientoAprobado = $consultaEstablecimiento
                    ->get_result()
                    ->fetch_assoc();
                $consultaEstablecimiento->close();

                if (!$establecimientoAprobado) {
                    throw new DomainException(
                        'Solo puedes solicitar promociones para un establecimiento propio aprobado.'
                    );
                }

                $consultaEspacio = $mysqli->prepare(
                    "SELECT precio, dias
                     FROM espacios_promocionales
                     WHERE id_espacio = ?
                       AND activo = TRUE
                       AND precio > 0
                       AND dias > 0
                     LIMIT 1
                     FOR UPDATE"
                );
                $consultaEspacio->bind_param(
                    'i',
                    $idEspacioFormulario
                );
                $consultaEspacio->execute();
                $espacioSeleccionado = $consultaEspacio
                    ->get_result()
                    ->fetch_assoc();
                $consultaEspacio->close();

                if (!$espacioSeleccionado) {
                    throw new DomainException(
                        'El espacio seleccionado ya no está disponible.'
                    );
                }

                $precioSnapshot = (string)$espacioSeleccionado['precio'];
                $diasSnapshot = (int)$espacioSeleccionado['dias'];

                if (
                    !preg_match(
                        '/\A\d{1,8}(?:\.\d{1,2})?\z/',
                        $precioSnapshot
                    )
                    || (float)$precioSnapshot <= 0
                    || $diasSnapshot <= 0
                ) {
                    throw new RuntimeException(
                        'El espacio promocional tiene una tarifa inválida.'
                    );
                }

                $idRecurso = null;

                if ($imagenPromocion !== null) {
                    $tipoRecurso = 'imagen';
                    $estatusRecurso = 'pendiente';
                    $urlRecurso = $imagenPromocion['url'];
                    $mimeRecurso = $imagenPromocion['mime'];
                    $tituloRecurso = $tituloFormulario;

                    $insertarRecurso = $mysqli->prepare(
                        "INSERT INTO recursos (
                            usr_id,
                            tipo,
                            url,
                            mime,
                            titulo,
                            estatus
                        ) VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $insertarRecurso->bind_param(
                        'isssss',
                        $idAnunciante,
                        $tipoRecurso,
                        $urlRecurso,
                        $mimeRecurso,
                        $tituloRecurso,
                        $estatusRecurso
                    );
                    $insertarRecurso->execute();
                    $idRecurso = (int)$mysqli->insert_id;
                    $insertarRecurso->close();
                }

                if ($idRecurso === null) {
                    $insertarPromocion = $mysqli->prepare(
                        "INSERT INTO promociones (
                            anunciante_id,
                            establecimiento_id,
                            espacio_id,
                            recurso_id,
                            titulo,
                            url_destino,
                            estatus,
                            administrador_id,
                            fecha_inicio,
                            fecha_fin,
                            fecha_solicitud,
                            fecha_revision,
                            observacion_revision,
                            precio_snapshot,
                            dias_snapshot
                        ) VALUES (
                            ?, ?, ?, NULL, ?, ?, 'pendiente', NULL, NULL, NULL,
                            CURRENT_TIMESTAMP, NULL, NULL, ?, ?
                        )"
                    );
                    $insertarPromocion->bind_param(
                        'iiisssi',
                        $idAnunciante,
                        $idEstablecimientoFormulario,
                        $idEspacioFormulario,
                        $tituloFormulario,
                        $destinoFormulario,
                        $precioSnapshot,
                        $diasSnapshot
                    );
                } else {
                    $insertarPromocion = $mysqli->prepare(
                        "INSERT INTO promociones (
                            anunciante_id,
                            establecimiento_id,
                            espacio_id,
                            recurso_id,
                            titulo,
                            url_destino,
                            estatus,
                            administrador_id,
                            fecha_inicio,
                            fecha_fin,
                            fecha_solicitud,
                            fecha_revision,
                            observacion_revision,
                            precio_snapshot,
                            dias_snapshot
                        ) VALUES (
                            ?, ?, ?, ?, ?, ?, 'pendiente', NULL, NULL, NULL,
                            CURRENT_TIMESTAMP, NULL, NULL, ?, ?
                        )"
                    );
                    $insertarPromocion->bind_param(
                        'iiiisssi',
                        $idAnunciante,
                        $idEstablecimientoFormulario,
                        $idEspacioFormulario,
                        $idRecurso,
                        $tituloFormulario,
                        $destinoFormulario,
                        $precioSnapshot,
                        $diasSnapshot
                    );
                }

                $insertarPromocion->execute();
                $insertarPromocion->close();

                $mysqli->commit();
                $transaccionIniciada = false;

                header(
                    'Location: '
                    . RUTA_WEB
                    . '/Funciones/solicitar_promocion.php?resultado=creada',
                    true,
                    303
                );
                exit;
            } catch (DomainException $error) {
                if ($transaccionIniciada) {
                    $mysqli->rollback();
                }

                eliminarImagenPromocionTemporal($rutaImagenGuardada);
                $errorFormulario = $error->getMessage();
            } catch (Throwable $error) {
                if ($transaccionIniciada) {
                    $mysqli->rollback();
                }

                eliminarImagenPromocionTemporal($rutaImagenGuardada);

                error_log(
                    'Vita Sacra: no se pudo crear una solicitud promocional. '
                    . $error->getMessage()
                );

                http_response_code(500);
                $errorFormulario =
                    'No se pudo registrar la solicitud. Intenta nuevamente más tarde.';
            }
        }
    }
}

$resultadoRecibido = $_GET['resultado'] ?? '';
$mensajeResultado = $resultadoRecibido === 'creada'
    ? 'La solicitud se envió a revisión. El material aún no está aprobado ni la campaña activa.'
    : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis promociones | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparSolicitudPromocion(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .promocion-formulario {
            max-width: 820px;
            margin: 2rem auto;
        }

        .promocion-campo {
            display: block;
            width: 100%;
            margin-top: 0.4rem;
        }

        .promocion-formulario .campo {
            margin-bottom: 1.1rem;
        }

        .promocion-aviso {
            margin: 1rem 0;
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

    <main class="contenedor-admin">
        <section class="tarjeta promocion-formulario">
            <h1>Solicitar espacio promocional</h1>

            <p>
                Las solicitudes son revisadas por administración. El material
                puede incluir una imagen JPG, PNG o WEBP. El pago solo se
                habilitará después de aprobar la solicitud; la campaña no se
                activa hasta que el servidor confirme la captura de PayPal.
            </p>

            <?php if ($mensajeResultado !== ''): ?>
                <p class="mensaje-exito" role="status">
                    <?php echo escaparSolicitudPromocion($mensajeResultado); ?>
                </p>
            <?php endif; ?>

            <?php if ($errorCarga !== ''): ?>
                <p class="mensaje-error" role="alert">
                    <?php echo escaparSolicitudPromocion($errorCarga); ?>
                </p>
            <?php elseif ($errorFormulario !== ''): ?>
                <p class="mensaje-error" role="alert">
                    <?php echo escaparSolicitudPromocion($errorFormulario); ?>
                </p>
            <?php endif; ?>

            <?php if ($establecimientos === []): ?>
                <div class="mensaje">
                    Para solicitar un espacio promocional necesitas un
                    establecimiento propio aprobado.
                </div>
                <p>
                    <a
                        class="boton boton-secundario"
                        href="<?php echo escaparSolicitudPromocion(RUTA_WEB); ?>/Funciones/solicitar_establecimiento.php"
                    >
                        Consultar o solicitar un establecimiento
                    </a>
                </p>
            <?php elseif ($espacios === []): ?>
                <p class="mensaje">
                    No hay espacios promocionales disponibles en este momento.
                </p>
            <?php elseif ($errorCarga === ''): ?>
                <form
                    action="<?php echo escaparSolicitudPromocion(RUTA_WEB); ?>/Funciones/solicitar_promocion.php"
                    method="POST"
                    enctype="multipart/form-data"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo escaparSolicitudPromocion($csrf); ?>"
                    >

                    <div class="campo">
                        <label for="id_establecimiento">
                            Establecimiento aprobado
                        </label>
                        <select
                            class="promocion-campo"
                            id="id_establecimiento"
                            name="id_establecimiento"
                            required
                        >
                            <option value="">Selecciona un establecimiento</option>
                            <?php foreach ($establecimientos as $establecimiento): ?>
                                <option
                                    value="<?php echo (int)$establecimiento['id_establecimiento']; ?>"
                                    <?php echo $idEstablecimientoFormulario === (int)$establecimiento['id_establecimiento'] ? 'selected' : ''; ?>
                                >
                                    <?php echo escaparSolicitudPromocion($establecimiento['nombre']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="campo">
                        <label for="id_espacio">Modalidad y vigencia</label>
                        <select
                            class="promocion-campo"
                            id="id_espacio"
                            name="id_espacio"
                            required
                        >
                            <option value="">Selecciona un espacio</option>
                            <?php foreach ($espacios as $espacio): ?>
                                <option
                                    value="<?php echo (int)$espacio['id_espacio']; ?>"
                                    <?php echo $idEspacioFormulario === (int)$espacio['id_espacio'] ? 'selected' : ''; ?>
                                >
                                    <?php
                                    echo escaparSolicitudPromocion(
                                        $espacio['nombre']
                                    );
                                    ?>
                                    — $<?php
                                    echo number_format(
                                        (float)$espacio['precio'],
                                        2,
                                        '.',
                                        ','
                                    );
                                    ?> MXN /
                                    <?php echo (int)$espacio['dias']; ?>
                                    días
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="campo">
                        <label for="titulo">Texto o título del anuncio</label>
                        <input
                            class="promocion-campo"
                            id="titulo"
                            name="titulo"
                            type="text"
                            maxlength="150"
                            required
                            value="<?php echo escaparSolicitudPromocion($tituloFormulario); ?>"
                        >
                    </div>

                    <div class="campo">
                        <label for="imagen_promocion">
                            Imagen publicitaria (opcional)
                        </label>
                        <input
                            class="promocion-campo"
                            id="imagen_promocion"
                            name="imagen_promocion"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                        >
                        <small>
                            Formatos JPG, PNG o WEBP; máximo 5 MB. La imagen
                            será revisada antes de habilitar el pago.
                        </small>
                    </div>

                    <div class="campo">
                        <label for="url_destino">
                            Destino del anuncio (URL HTTPS)
                        </label>
                        <input
                            class="promocion-campo"
                            id="url_destino"
                            name="url_destino"
                            type="url"
                            maxlength="1000"
                            inputmode="url"
                            placeholder="https://ejemplo.com"
                            required
                            value="<?php echo escaparSolicitudPromocion($destinoFormulario); ?>"
                        >
                    </div>

                    <p class="mensaje promocion-aviso">
                        Vita Sacra marcará la campaña como patrocinada si
                        administración la aprueba y el servidor confirma el
                        pago. No se permiten anuncios de venta de medicamentos,
                        promesas de diagnóstico ni contratación de consultas
                        desde la plataforma.
                    </p>

                    <button class="boton" type="submit">
                        Enviar a revisión
                    </button>
                </form>
            <?php endif; ?>
        </section>
    </main>

    <script src="<?php echo escaparSolicitudPromocion(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>
</body>
</html>