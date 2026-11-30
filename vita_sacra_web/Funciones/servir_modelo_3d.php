<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function noDisponibleModelo3D(): void
{
    http_response_code(404);
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    exit('Modelo no disponible.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit('Método no permitido.');
}

$idRecibido = $_GET['id'] ?? null;
$idRecurso = is_scalar($idRecibido)
    ? filter_var(
        $idRecibido,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    )
    : false;

if ($idRecurso === false) {
    noDisponibleModelo3D();
}

$esAdministrador = false;

if (
    isset($_SESSION['id_usr'])
    && verificarUsuarioActual($mysqli)
) {
    $rolesActuales = obtenerRolesActuales($mysqli);
    $esAdministrador = in_array(
        'administrador',
        $rolesActuales,
        true
    );
}

if ($esAdministrador && ($_GET['admin'] ?? '') === '1') {
    $consulta = $mysqli->prepare(
        "SELECT
            r.url,
            r.mime
         FROM recursos r
         INNER JOIN modelos_anatomicos m
            ON m.id_recurso = r.id_recurso
         WHERE r.id_recurso = ?
           AND r.tipo = 'modelo_3d'
           AND r.estatus IN ('aprobado', 'oculto', 'rechazado')
           AND m.organo <> ''
           AND m.descripcion <> ''
           AND m.miniatura_url <> ''
           AND m.fuente_nombre <> ''
           AND m.fuente_url LIKE 'https://%'
           AND m.autor_atribucion <> ''
           AND m.licencia_url LIKE 'https://%'
           AND r.licencia <> ''
         LIMIT 1"
    );
    $consulta->bind_param('i', $idRecurso);
} else {
    $consulta = $mysqli->prepare(
        "SELECT
            r.url,
            r.mime
         FROM recursos r
         INNER JOIN modelos_anatomicos m
            ON m.id_recurso = r.id_recurso
         INNER JOIN bloques_version b
            ON b.recurso_id = r.id_recurso
           AND b.tipo = 'modelo_3d'
         INNER JOIN blog_publico bp
            ON bp.id_version = b.version_id
         WHERE r.id_recurso = ?
           AND r.tipo = 'modelo_3d'
           AND r.estatus = 'aprobado'
           AND m.organo <> ''
           AND m.descripcion <> ''
           AND m.miniatura_url <> ''
           AND m.fuente_nombre <> ''
           AND m.fuente_url LIKE 'https://%'
           AND m.autor_atribucion <> ''
           AND m.licencia_url LIKE 'https://%'
           AND r.licencia <> ''
         LIMIT 1"
    );
    $consulta->bind_param('i', $idRecurso);
}

try {
    $consulta->execute();
    $recurso = $consulta->get_result()->fetch_assoc();
    $consulta->close();
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: no se pudo validar el acceso a un modelo 3D.'
    );
    http_response_code(500);
    exit('No se pudo entregar el modelo en este momento.');
}

if (!$recurso || !is_string($recurso['url'] ?? null)) {
    noDisponibleModelo3D();
}

$rutaRelativa = str_replace('\\', '/', $recurso['url']);

if (
    !preg_match(
        '#\ARecursos/uploads/modelos_anatomicos/([a-f0-9]{40})\.glb\z#i',
        $rutaRelativa,
        $coincidencias
    )
) {
    noDisponibleModelo3D();
}

$directorioModelosSinResolver = dirname(__DIR__)
    . DIRECTORY_SEPARATOR
    . 'Recursos'
    . DIRECTORY_SEPARATOR
    . 'uploads'
    . DIRECTORY_SEPARATOR
    . 'modelos_anatomicos';
$rutaModeloSinResolver = $directorioModelosSinResolver
    . DIRECTORY_SEPARATOR
    . $coincidencias[1]
    . '.glb';
$directorioModelos = is_link($directorioModelosSinResolver)
    ? false
    : realpath($directorioModelosSinResolver);
$rutaModelo = is_link($rutaModeloSinResolver)
    ? false
    : realpath($rutaModeloSinResolver);

if (
    $directorioModelos === false
    || $rutaModelo === false
    || dirname($rutaModelo) !== $directorioModelos
    || !is_file($rutaModelo)
    || is_link($rutaModelo)
) {
    noDisponibleModelo3D();
}

$tamano = filesize($rutaModelo);

if (
    $tamano === false
    || $tamano < 20
    || $tamano > 50 * 1024 * 1024
) {
    noDisponibleModelo3D();
}

$archivo = fopen($rutaModelo, 'rb');

if ($archivo === false) {
    noDisponibleModelo3D();
}

$cabecera = fread($archivo, 12);
fclose($archivo);

if (
    !is_string($cabecera)
    || strlen($cabecera) !== 12
    || substr($cabecera, 0, 4) !== 'glTF'
) {
    noDisponibleModelo3D();
}

$datosGlb = unpack('Vversion/Vlongitud', substr($cabecera, 4, 8));

if (
    !is_array($datosGlb)
    || $datosGlb['version'] !== 2
    || $datosGlb['longitud'] !== $tamano
) {
    noDisponibleModelo3D();
}

if (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: model/gltf-binary');
header('Content-Length: ' . $tamano);
header('Content-Disposition: inline; filename="modelo-anatomico.glb"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');

if (!readfile($rutaModelo)) {
    error_log('Vita Sacra: fallo al transmitir un modelo GLB.');
}
exit;
