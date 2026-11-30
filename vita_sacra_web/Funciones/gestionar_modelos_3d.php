<?php

declare(strict_types=1);

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'administrador');

const MAXIMO_GLB_BYTES = 50 * 1024 * 1024;
const MAXIMO_MINIATURA_BYTES = 5 * 1024 * 1024;

$idAdministrador = (int)$_SESSION['id_usr'];
$csrf = generarCSRF();

function escaparModelosAnatomicos($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function longitudModelosAnatomicos(string $valor): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($valor, 'UTF-8')
        : strlen($valor);
}

function urlHttpsModelosAnatomicos(string $valor): bool
{
    if (!filter_var($valor, FILTER_VALIDATE_URL)) {
        return false;
    }

    $partes = parse_url($valor);

    return is_array($partes)
        && strtolower((string)($partes['scheme'] ?? '')) === 'https'
        && !isset($partes['user'])
        && !isset($partes['pass'])
        && isset($partes['host']);
}

function redirigirModelosAnatomicos(): void
{
    header(
        'Location: ' . RUTA_WEB
            . '/Funciones/gestionar_modelos_3d.php',
        true,
        303
    );
    exit;
}

function validarUrisGlbModelosAnatomicos($nodo): void
{
    if (!is_array($nodo)) {
        return;
    }

    foreach ($nodo as $clave => $valor) {
        if ($clave === 'uri') {
            if (
                !is_string($valor)
                || !str_starts_with(strtolower($valor), 'data:')
            ) {
                throw new DomainException(
                    'El GLB contiene una referencia externa no permitida.'
                );
            }
        }

        validarUrisGlbModelosAnatomicos($valor);
    }
}

function validarGlbModelosAnatomicos(string $ruta): void
{
    $tamano = filesize($ruta);

    if (
        $tamano === false
        || $tamano < 20
        || $tamano > MAXIMO_GLB_BYTES
    ) {
        throw new DomainException(
            'El GLB debe tener contenido y no superar 50 MB.'
        );
    }

    $archivo = fopen($ruta, 'rb');

    if ($archivo === false) {
        throw new DomainException('No se pudo leer el archivo GLB.');
    }

    try {
        $cabecera = fread($archivo, 12);

        if (
            !is_string($cabecera)
            || strlen($cabecera) !== 12
            || substr($cabecera, 0, 4) !== 'glTF'
        ) {
            throw new DomainException(
                'El archivo no tiene una cabecera GLB válida.'
            );
        }

        $datosCabecera = unpack(
            'Vversion/Vlongitud',
            substr($cabecera, 4, 8)
        );

        if (
            !is_array($datosCabecera)
            || $datosCabecera['version'] !== 2
            || $datosCabecera['longitud'] !== $tamano
        ) {
            throw new DomainException(
                'El GLB debe cumplir el formato binario glTF 2.0.'
            );
        }

        $desplazamiento = 12;
        $jsonEncontrado = false;
        $datosJson = null;

        while ($desplazamiento < $tamano) {
            if (fseek($archivo, $desplazamiento) !== 0) {
                throw new DomainException('El GLB está incompleto.');
            }

            $cabeceraChunk = fread($archivo, 8);

            if (!is_string($cabeceraChunk) || strlen($cabeceraChunk) !== 8) {
                throw new DomainException('El GLB contiene un bloque inválido.');
            }

            $chunk = unpack('Vlongitud/Vtipo', $cabeceraChunk);

            if (
                !is_array($chunk)
                || $chunk['longitud'] < 1
                || $chunk['longitud'] % 4 !== 0
                || $desplazamiento + 8 + $chunk['longitud'] > $tamano
            ) {
                throw new DomainException('El GLB contiene un bloque inválido.');
            }

            if ($chunk['tipo'] === 0x4E4F534A) {
                if ($jsonEncontrado || $desplazamiento !== 12) {
                    throw new DomainException(
                        'El GLB no tiene una estructura válida.'
                    );
                }

                if ($chunk['longitud'] > 2 * 1024 * 1024) {
                    throw new DomainException(
                        'La sección de metadatos del GLB es demasiado grande.'
                    );
                }

                $contenidoJson = fread($archivo, $chunk['longitud']);

                if (
                    !is_string($contenidoJson)
                    || strlen($contenidoJson) !== $chunk['longitud']
                ) {
                    throw new DomainException('El GLB está incompleto.');
                }

                try {
                    $datosJson = json_decode(
                        rtrim($contenidoJson, " \t\n\r\0"),
                        true,
                        64,
                        JSON_THROW_ON_ERROR
                    );
                } catch (JsonException $error) {
                    throw new DomainException(
                        'El GLB contiene metadatos JSON inválidos.'
                    );
                }

                $jsonEncontrado = true;
            }

            $desplazamiento += 8 + $chunk['longitud'];
        }

        if (
            !$jsonEncontrado
            || !is_array($datosJson)
            || ($datosJson['asset']['version'] ?? null) !== '2.0'
        ) {
            throw new DomainException(
                'El GLB no contiene una escena glTF 2.0 válida.'
            );
        }

        validarUrisGlbModelosAnatomicos($datosJson);
    } finally {
        fclose($archivo);
    }
}

function validarMiniaturaModelosAnatomicos(array $archivo): string
{
    $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;

    if (!is_int($error) || $error !== UPLOAD_ERR_OK) {
        throw new DomainException(
            'Selecciona una miniatura JPG, PNG o WEBP de hasta 5 MB.'
        );
    }

    $rutaTemporal = $archivo['tmp_name'] ?? '';

    if (
        !is_string($rutaTemporal)
        || !is_uploaded_file($rutaTemporal)
    ) {
        throw new DomainException('La miniatura cargada no es válida.');
    }

    $tamano = filesize($rutaTemporal);

    if (
        $tamano === false
        || $tamano < 1
        || $tamano > MAXIMO_MINIATURA_BYTES
    ) {
        throw new DomainException(
            'La miniatura debe pesar como máximo 5 MB.'
        );
    }

    $informacionImagen = @getimagesize($rutaTemporal);

    if (!is_array($informacionImagen)) {
        throw new DomainException(
            'La miniatura debe ser una imagen JPG, PNG o WEBP válida.'
        );
    }

    $formatosPermitidos = [
        IMAGETYPE_JPEG => ['mime' => 'image/jpeg', 'extension' => 'jpg'],
        IMAGETYPE_PNG => ['mime' => 'image/png', 'extension' => 'png']
    ];

    if (defined('IMAGETYPE_WEBP')) {
        $formatosPermitidos[IMAGETYPE_WEBP] = [
            'mime' => 'image/webp',
            'extension' => 'webp'
        ];
    }

    $tipoImagen = $informacionImagen[2] ?? null;

    if (
        !is_int($tipoImagen)
        || !isset($formatosPermitidos[$tipoImagen])
        || ($informacionImagen['mime'] ?? '') !== $formatosPermitidos[$tipoImagen]['mime']
    ) {
        throw new DomainException(
            'La miniatura debe ser una imagen JPG, PNG o WEBP válida.'
        );
    }

    return $formatosPermitidos[$tipoImagen]['extension'];
}

function prepararDirectorioModelosAnatomicos(): string
{
    $directorio = dirname(__DIR__)
        . DIRECTORY_SEPARATOR
        . 'Recursos'
        . DIRECTORY_SEPARATOR
        . 'uploads'
        . DIRECTORY_SEPARATOR
        . 'modelos_anatomicos';

    if (
        !is_dir($directorio)
        && !mkdir($directorio, 0750, true)
        && !is_dir($directorio)
    ) {
        throw new RuntimeException(
            'No se pudo preparar el almacenamiento de modelos.'
        );
    }

    if (is_link($directorio)) {
        throw new RuntimeException(
            'El almacenamiento de modelos no puede ser un enlace simbólico.'
        );
    }

    $proteccion = <<<'HTACCESS'
Options -Indexes -ExecCGI
<FilesMatch "\.glb$">
    Require all denied
</FilesMatch>
<FilesMatch "\.(php[0-9]?|phtml|phar|pht|cgi|pl|py|sh)$">
    Require all denied
</FilesMatch>
HTACCESS;

    $rutaHtaccess = $directorio . DIRECTORY_SEPARATOR . '.htaccess';

    if (file_put_contents($rutaHtaccess, $proteccion, LOCK_EX) === false) {
        throw new RuntimeException(
            'No se pudo proteger el almacenamiento de modelos.'
        );
    }

    return $directorio;
}

function guardarUploadModeloAnatomico(
    array $archivo,
    string $directorio,
    string $extension
): array {
    $temporal = $archivo['tmp_name'] ?? '';

    if (!is_string($temporal) || !is_uploaded_file($temporal)) {
        throw new DomainException('El archivo cargado no es válido.');
    }

    $nombre = bin2hex(random_bytes(20)) . '.' . $extension;
    $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;

    if (!move_uploaded_file($temporal, $destino)) {
        throw new RuntimeException(
            'No fue posible guardar el archivo cargado.'
        );
    }

    return [
        'ruta' => $destino,
        'url' => 'Recursos/uploads/modelos_anatomicos/' . $nombre
    ];
}

function limpiarUploadsModelosAnatomicos(array $rutas): void
{
    foreach ($rutas as $ruta) {
        if (is_string($ruta) && is_file($ruta) && !unlink($ruta)) {
            error_log(
                'Vita Sacra: no se pudo limpiar un archivo temporal de modelo 3D.'
            );
        }
    }
}

$flash = $_SESSION['flash_modelos_anatomicos'] ?? null;
unset($_SESSION['flash_modelos_anatomicos']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $archivosGuardados = [];
    $transaccionActiva = false;

    try {
        if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
            throw new DomainException(
                'La solicitud venció. Actualiza la página e inténtalo nuevamente.'
            );
        }

        $accionRecibida = $_POST['accion'] ?? '';
        $accion = is_string($accionRecibida) ? $accionRecibida : '';

        if ($accion === 'retirar') {
            $idRecibido = $_POST['id_recurso'] ?? null;
            $idRecurso = is_scalar($idRecibido)
                ? filter_var(
                    $idRecibido,
                    FILTER_VALIDATE_INT,
                    ['options' => ['min_range' => 1]]
                )
                : false;

            if ($idRecurso === false) {
                throw new DomainException(
                    'El modelo seleccionado no es válido.'
                );
            }

            $retirar = $mysqli->prepare(
                "UPDATE recursos
                 SET estatus = 'oculto',
                     revisado_por = ?,
                     fecha_revision = CURRENT_TIMESTAMP
                 WHERE id_recurso = ?
                   AND tipo = 'modelo_3d'
                   AND estatus = 'aprobado'"
            );

            $retirar->bind_param(
                'ii',
                $idAdministrador,
                $idRecurso
            );
            $retirar->execute();
            $retirado = $retirar->affected_rows === 1;
            $retirar->close();

            $_SESSION['flash_modelos_anatomicos'] = $retirado
                ? [
                    'tipo' => 'mensaje',
                    'texto' => 'Modelo retirado de la biblioteca. Su registro se conserva.'
                ]
                : [
                    'tipo' => 'mensaje-error',
                    'texto' => 'No se encontró un modelo activo para retirar.'
                ];

            redirigirModelosAnatomicos();
        }

        if ($accion !== 'crear') {
            throw new DomainException('La acción solicitada no es válida.');
        }

        $titulo = trim((string)($_POST['titulo'] ?? ''));
        $organo = (string)($_POST['organo'] ?? '');
        $descripcion = trim((string)($_POST['descripcion'] ?? ''));
        $fuenteNombre = trim((string)($_POST['fuente_nombre'] ?? ''));
        $fuenteUrl = trim((string)($_POST['fuente_url'] ?? ''));
        $autorAtribucion = trim((string)($_POST['autor_atribucion'] ?? ''));
        $licencia = trim((string)($_POST['licencia'] ?? ''));
        $licenciaUrl = trim((string)($_POST['licencia_url'] ?? ''));
        $permisoConfirmado = $_POST['permiso_confirmado'] ?? '';

        $organosPermitidos = [
            'corazon',
            'pulmones',
            'cerebro'
        ];

        if (
            longitudModelosAnatomicos($titulo) < 2
            || longitudModelosAnatomicos($titulo) > 180
            || !in_array($organo, $organosPermitidos, true)
            || longitudModelosAnatomicos($descripcion) < 10
            || longitudModelosAnatomicos($descripcion) > 2000
            || longitudModelosAnatomicos($fuenteNombre) < 2
            || longitudModelosAnatomicos($fuenteNombre) > 180
            || !urlHttpsModelosAnatomicos($fuenteUrl)
            || longitudModelosAnatomicos($autorAtribucion) < 2
            || longitudModelosAnatomicos($autorAtribucion) > 180
            || longitudModelosAnatomicos($licencia) < 2
            || longitudModelosAnatomicos($licencia) > 200
            || !urlHttpsModelosAnatomicos($licenciaUrl)
            || $permisoConfirmado !== '1'
        ) {
            throw new DomainException(
                'Completa los metadatos y confirma que la licencia permite el uso previsto.'
            );
        }

        $archivoGlb = $_FILES['modelo_glb'] ?? null;

        if (
            !is_array($archivoGlb)
            || ($archivoGlb['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        ) {
            throw new DomainException(
                'Selecciona un archivo GLB válido de hasta 50 MB.'
            );
        }

        $rutaTemporalGlb = $archivoGlb['tmp_name'] ?? '';

        if (
            !is_string($rutaTemporalGlb)
            || !is_uploaded_file($rutaTemporalGlb)
        ) {
            throw new DomainException('El archivo GLB cargado no es válido.');
        }

        validarGlbModelosAnatomicos($rutaTemporalGlb);

        $miniatura = $_FILES['miniatura'] ?? null;

        if (!is_array($miniatura)) {
            throw new DomainException('Selecciona una miniatura válida.');
        }

        $extensionMiniatura = validarMiniaturaModelosAnatomicos($miniatura);
        $directorio = prepararDirectorioModelosAnatomicos();

        $glbGuardado = guardarUploadModeloAnatomico(
            $archivoGlb,
            $directorio,
            'glb'
        );
        $archivosGuardados[] = $glbGuardado['ruta'];

        $miniaturaGuardada = guardarUploadModeloAnatomico(
            $miniatura,
            $directorio,
            $extensionMiniatura
        );
        $archivosGuardados[] = $miniaturaGuardada['ruta'];

        $mysqli->begin_transaction();
        $transaccionActiva = true;

        $insertarRecurso = $mysqli->prepare(
            "INSERT INTO recursos (
                usr_id,
                tipo,
                url,
                mime,
                titulo,
                licencia,
                procedencia,
                estatus,
                revisado_por,
                fecha_revision
            )
            VALUES (
                ?,
                'modelo_3d',
                ?,
                'model/gltf-binary',
                ?,
                ?,
                ?,
                'aprobado',
                ?,
                CURRENT_TIMESTAMP
            )"
        );

        $insertarRecurso->bind_param(
            'issssi',
            $idAdministrador,
            $glbGuardado['url'],
            $titulo,
            $licencia,
            $fuenteNombre,
            $idAdministrador
        );

        $insertarRecurso->execute();
        $idRecurso = (int)$mysqli->insert_id;
        $insertarRecurso->close();

        $insertarModelo = $mysqli->prepare(
            "INSERT INTO modelos_anatomicos (
                id_recurso,
                organo,
                descripcion,
                miniatura_url,
                fuente_nombre,
                fuente_url,
                autor_atribucion,
                licencia_url
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $insertarModelo->bind_param(
            'isssssss',
            $idRecurso,
            $organo,
            $descripcion,
            $miniaturaGuardada['url'],
            $fuenteNombre,
            $fuenteUrl,
            $autorAtribucion,
            $licenciaUrl
        );

        $insertarModelo->execute();
        $insertarModelo->close();

        $mysqli->commit();
        $transaccionActiva = false;
        $archivosGuardados = [];

        $_SESSION['flash_modelos_anatomicos'] = [
            'tipo' => 'mensaje',
            'texto' => 'Modelo agregado y habilitado para el editor.'
        ];
    } catch (DomainException $error) {
        if ($transaccionActiva) {
            $mysqli->rollback();
        }

        limpiarUploadsModelosAnatomicos($archivosGuardados);

        $_SESSION['flash_modelos_anatomicos'] = [
            'tipo' => 'mensaje-error',
            'texto' => $error->getMessage()
        ];
    } catch (Throwable $error) {
        if ($transaccionActiva) {
            $mysqli->rollback();
        }

        limpiarUploadsModelosAnatomicos($archivosGuardados);

        error_log(
            'Vita Sacra: error al administrar la biblioteca anatómica 3D, tipo '
            . get_class($error)
        );

        $_SESSION['flash_modelos_anatomicos'] = [
            'tipo' => 'mensaje-error',
            'texto' => 'No fue posible guardar el modelo. Revisa los archivos e inténtalo nuevamente.'
        ];
    }

    redirigirModelosAnatomicos();
}

$consultaAdministrador = $mysqli->prepare(
    "SELECT nom_usr
     FROM usuario
     WHERE id_usr = ?
       AND estatus = 'activo'
     LIMIT 1"
);

$consultaAdministrador->bind_param('i', $idAdministrador);
$consultaAdministrador->execute();
$administrador = $consultaAdministrador
    ->get_result()
    ->fetch_assoc();
$consultaAdministrador->close();

if (!$administrador) {
    cerrarSesion();
    header('Location: ' . RUTA_WEB . '/Funciones/login.php');
    exit;
}

try {
    $modelos = $mysqli->query(
        "SELECT
            r.id_recurso,
            r.titulo,
            r.url,
            r.licencia,
            r.estatus,
            r.fecha,
            m.organo,
            m.descripcion,
            m.miniatura_url,
            m.fuente_nombre,
            m.fuente_url,
            m.autor_atribucion,
            m.licencia_url
         FROM recursos r
         INNER JOIN modelos_anatomicos m
            ON m.id_recurso = r.id_recurso
         WHERE r.tipo = 'modelo_3d'
         ORDER BY r.fecha DESC, r.id_recurso DESC"
    )->fetch_all(MYSQLI_ASSOC);
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: no se pudo consultar la biblioteca anatómica 3D.'
    );
    http_response_code(500);
    exit(
        'No se pudo cargar la biblioteca. Confirma que ejecutaste la migración SQL.'
    );
}

$flash = $_SESSION['flash_modelos_anatomicos'] ?? null;
unset($_SESSION['flash_modelos_anatomicos']);

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Administración de modelos anatómicos 3D aprobados para Vita Sacra."
    >
    <title>Biblioteca anatómica 3D | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparModelosAnatomicos(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $administrador['nom_usr'],
        'administrador',
        '',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="presentacion-admin">
            <div>
                <h1>Biblioteca anatómica 3D</h1>
                <p>
                    Solo los modelos con licencia, procedencia y atribución
                    verificadas se habilitan para uso editorial. La carga
                    conserva una ficha del recurso; para sustituir un modelo,
                    registra el nuevo y retira el anterior.
                </p>
            </div>
        </section>

        <?php if (is_array($flash)): ?>
            <p
                class="<?php echo escaparModelosAnatomicos($flash['tipo'] ?? 'mensaje'); ?>"
                role="status"
                aria-live="polite"
            >
                <?php
                echo escaparModelosAnatomicos(
                    $flash['texto'] ?? ''
                );
                ?>
            </p>
        <?php endif; ?>

        <section class="seccion-admin">
            <div class="encabezado-seccion-admin">
                <div>
                    <h2>Agregar modelo autorizado</h2>
                    <p>
                        GLB 2.0, máximo 50 MB. Miniatura JPG, PNG o WEBP,
                        máximo 5 MB. No se admiten referencias externas dentro
                        del GLB.
                    </p>
                </div>
            </div>

            <div class="tarjeta-actividad">
                <form
                    method="POST"
                    action="<?php echo escaparModelosAnatomicos(RUTA_WEB); ?>/Funciones/gestionar_modelos_3d.php"
                    enctype="multipart/form-data"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo escaparModelosAnatomicos($csrf); ?>"
                    >
                    <input type="hidden" name="accion" value="crear">

                    <label for="tituloModelo">Nombre del modelo</label>
                    <input
                        id="tituloModelo"
                        name="titulo"
                        type="text"
                        maxlength="180"
                        required
                    >

                    <label for="organoModelo">Órgano</label>
                    <select id="organoModelo" name="organo" required>
                        <option value="">Selecciona un órgano</option>
                        <option value="corazon">Corazón</option>
                        <option value="pulmones">Pulmones</option>
                        <option value="cerebro">Cerebro</option>
                    </select>

                    <label for="descripcionModelo">
                        Descripción alternativa del modelo
                    </label>
                    <textarea
                        id="descripcionModelo"
                        name="descripcion"
                        rows="4"
                        maxlength="2000"
                        required
                    ></textarea>

                    <label for="fuenteNombre">Fuente o repositorio</label>
                    <input
                        id="fuenteNombre"
                        name="fuente_nombre"
                        type="text"
                        maxlength="180"
                        required
                    >

                    <label for="fuenteUrl">URL de la fuente</label>
                    <input
                        id="fuenteUrl"
                        name="fuente_url"
                        type="url"
                        maxlength="1000"
                        placeholder="https://..."
                        required
                    >

                    <label for="autorAtribucion">Autoría que se mostrará</label>
                    <input
                        id="autorAtribucion"
                        name="autor_atribucion"
                        type="text"
                        maxlength="180"
                        required
                    >

                    <label for="licenciaModelo">Nombre de la licencia</label>
                    <input
                        id="licenciaModelo"
                        name="licencia"
                        type="text"
                        maxlength="200"
                        placeholder="Por ejemplo: CC BY 4.0"
                        required
                    >

                    <label for="licenciaUrl">URL de los términos de licencia</label>
                    <input
                        id="licenciaUrl"
                        name="licencia_url"
                        type="url"
                        maxlength="1000"
                        placeholder="https://..."
                        required
                    >

                    <label for="archivoGlb">Archivo GLB</label>
                    <input
                        id="archivoGlb"
                        name="modelo_glb"
                        type="file"
                        accept=".glb,model/gltf-binary"
                        required
                    >

                    <label for="miniaturaModelo">Miniatura accesible</label>
                    <input
                        id="miniaturaModelo"
                        name="miniatura"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        required
                    >

                    <label>
                        <input
                            type="checkbox"
                            name="permiso_confirmado"
                            value="1"
                            required
                        >
                        Confirmo que revisé los términos y permiten el uso
                        previsto, incluida la atribución indicada.
                    </label>

                    <button class="boton" type="submit">
                        Guardar modelo autorizado
                    </button>
                </form>
            </div>
        </section>

        <section class="seccion-admin">
            <div class="encabezado-seccion-admin">
                <div>
                    <h2>Modelos registrados</h2>
                    <p>
                        Los modelos ocultos conservan su ficha y dejan de estar
                        disponibles para nuevas publicaciones.
                    </p>
                </div>
            </div>

            <?php if ($modelos === []): ?>
                <div class="tarjeta-actividad">
                    <p>Aún no hay modelos en la biblioteca.</p>
                </div>
            <?php else: ?>
                <div class="actividad-admin">
                    <?php foreach ($modelos as $modelo): ?>
                        <article class="tarjeta-actividad">
                            <p>
                                <span class="etiqueta">
                                    <?php
                                    echo escaparModelosAnatomicos(
                                        $modelo['estatus']
                                    );
                                    ?>
                                </span>
                            </p>

                            <h3>
                                <?php
                                echo escaparModelosAnatomicos(
                                    $modelo['titulo']
                                );
                                ?>
                            </h3>

                            <p>
                                Órgano:
                                <?php
                                echo escaparModelosAnatomicos(
                                    ucfirst($modelo['organo'])
                                );
                                ?>
                            </p>

                            <p>
                                <?php
                                echo escaparModelosAnatomicos(
                                    $modelo['descripcion']
                                );
                                ?>
                            </p>

                            <p>
                                Fuente:
                                <a
                                    href="<?php echo escaparModelosAnatomicos($modelo['fuente_url']); ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <?php
                                    echo escaparModelosAnatomicos(
                                        $modelo['fuente_nombre']
                                    );
                                    ?>
                                </a>
                            </p>

                            <p>
                                Autoría:
                                <?php
                                echo escaparModelosAnatomicos(
                                    $modelo['autor_atribucion']
                                );
                                ?>
                            </p>

                            <p>
                                Licencia:
                                <a
                                    href="<?php echo escaparModelosAnatomicos($modelo['licencia_url']); ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <?php
                                    echo escaparModelosAnatomicos(
                                        $modelo['licencia']
                                    );
                                    ?>
                                </a>
                            </p>

                            <p>
                                <a
                                    href="<?php echo escaparModelosAnatomicos(RUTA_WEB); ?>/Funciones/servir_modelo_3d.php?id=<?php echo (int)$modelo['id_recurso']; ?>&amp;admin=1"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    Abrir archivo GLB
                                </a>
                            </p>

                            <?php if ($modelo['estatus'] === 'aprobado'): ?>
                                <form
                                    method="POST"
                                    action="<?php echo escaparModelosAnatomicos(RUTA_WEB); ?>/Funciones/gestionar_modelos_3d.php"
                                    class="formulario-retirar-modelo"
                                >
                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo escaparModelosAnatomicos($csrf); ?>"
                                    >
                                    <input
                                        type="hidden"
                                        name="accion"
                                        value="retirar"
                                    >
                                    <input
                                        type="hidden"
                                        name="id_recurso"
                                        value="<?php echo (int)$modelo['id_recurso']; ?>"
                                    >
                                    <button
                                        class="boton boton-secundario"
                                        type="submit"
                                    >
                                        Retirar de la biblioteca
                                    </button>
                                </form>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script>
        document.querySelectorAll('.formulario-retirar-modelo')
            .forEach((formulario) => {
                formulario.addEventListener('submit', (evento) => {
                    if (!window.confirm(
                        '¿Retirar este modelo? Dejará de estar disponible para nuevas publicaciones.'
                    )) {
                        evento.preventDefault();
                    }
                });
            });
    </script>
    <script
        src="<?php echo escaparModelosAnatomicos(RUTA_WEB); ?>/Recursos/Scripts/tema.js"
        defer
    ></script>
</body>
</html>