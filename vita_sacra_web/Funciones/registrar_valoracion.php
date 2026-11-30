<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método no permitido.');
}

$idRecibido = $_POST['id_blog'] ?? null;
$idBlog = is_scalar($idRecibido)
    ? filter_var(
        $idRecibido,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    )
    : false;

if ($idBlog === false) {
    http_response_code(400);
    exit('La publicación indicada no es válida.');
}

$destino = RUTA_WEB
    . '/Funciones/ver_publicacion.php?id='
    . (int)$idBlog
    . '#valoracion';

if (!verificarUsuarioActual($mysqli)) {
    header(
        'Location: ' . RUTA_WEB . '/Funciones/login.php',
        true,
        303
    );
    exit;
}

if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
    $_SESSION['flash_valoracion'] = [
        'tipo' => 'error',
        'mensaje' => 'La solicitud venció. Actualiza la página e inténtalo nuevamente.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

$estrellasRecibidas = $_POST['estrellas'] ?? null;
$estrellas = is_scalar($estrellasRecibidas)
    ? filter_var(
        $estrellasRecibidas,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 5]]
    )
    : false;

if ($estrellas === false) {
    $_SESSION['flash_valoracion'] = [
        'tipo' => 'error',
        'mensaje' => 'Selecciona una valoración de 1 a 5 estrellas.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

$consultaPublicacion = $mysqli->prepare(
    "SELECT id_blog
     FROM blog_publico
     WHERE id_blog = ?
     LIMIT 1"
);
$consultaPublicacion->bind_param('i', $idBlog);
$consultaPublicacion->execute();
$publicacion = $consultaPublicacion->get_result()->fetch_assoc();
$consultaPublicacion->close();

if (!$publicacion) {
    $_SESSION['flash_valoracion'] = [
        'tipo' => 'error',
        'mensaje' => 'La publicación no existe o ya no está disponible para valorar.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

$idUsuario = (int)$_SESSION['id_usr'];
$consultaValoracion = $mysqli->prepare(
    "INSERT INTO valoraciones (usr_id, blog_id, estrellas)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE estrellas = VALUES(estrellas)"
);
$consultaValoracion->bind_param('iii', $idUsuario, $idBlog, $estrellas);
$consultaValoracion->execute();
$consultaValoracion->close();

$_SESSION['flash_valoracion'] = [
    'tipo' => 'exito',
    'mensaje' => 'Tu valoración se registró correctamente.'
];

header('Location: ' . $destino, true, 303);
exit;
