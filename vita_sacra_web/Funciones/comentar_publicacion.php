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
    . '#comentarios';

if (!verificarUsuarioActual($mysqli)) {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'error',
        'mensaje' => 'Inicia sesión para publicar un comentario.'
    ];

    header('Location: ' . RUTA_WEB . '/Funciones/login.php', true, 303);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';

if (!verificarCSRF($csrf)) {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'error',
        'mensaje' => 'La solicitud venció. Actualiza la página e inténtalo nuevamente.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

$comentarioRecibido = $_POST['comentario'] ?? '';
$comentario = is_string($comentarioRecibido)
    ? trim($comentarioRecibido)
    : '';

if ($comentario === '') {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'error',
        'mensaje' => 'Escribe un comentario antes de enviarlo.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

if (mb_strlen($comentario, 'UTF-8') > 3000) {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'error',
        'mensaje' => 'El comentario no puede superar los 3000 caracteres.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

function obtenerVariableEntorno(string $nombre): ?string
{
    $valor = $_ENV[$nombre] ?? $_SERVER[$nombre] ?? getenv($nombre);

    return is_string($valor) && trim($valor) !== ''
        ? trim($valor)
        : null;
}

function evaluarComentarioTexto(string $texto): array
{
    if (!function_exists('curl_init')) {
        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => 'marcado',
            'detalle' => 'El cliente HTTP no está disponible.'
        ];
    }

    $url = obtenerVariableEntorno('MODERACION_API_URL')
        ?: 'http://127.0.0.1:8000/moderacion/evaluar';

    $clave = obtenerVariableEntorno('MODERACION_API_KEY');

    if ($clave === null || strlen($clave) < 32) {
        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => 'marcado',
            'detalle' => 'La moderación no está configurada.'
        ];
    }

    $curl = curl_init($url);

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(
            ['texto' => $texto],
            JSON_UNESCAPED_UNICODE
        ),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Moderacion-Key: ' . $clave
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 500,
        CURLOPT_TIMEOUT_MS => 1500
    ]);

    $respuesta = curl_exec($curl);
    $error = curl_error($curl);
    $codigo = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    if ($respuesta === false || $error !== '' || $codigo !== 200) {
        error_log(
            'Vita Sacra: falló la moderación de texto'
            . ($error !== '' ? ': ' . $error : '')
        );

        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => 'marcado',
            'detalle' => 'La moderación no respondió correctamente.'
        ];
    }

    $datos = json_decode($respuesta, true);

    if (
        !is_array($datos)
        || !isset(
            $datos['decision'],
            $datos['resultado'],
            $datos['texto_tratado'],
            $datos['motivo']
        )
    ) {
        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => 'marcado',
            'detalle' => 'La respuesta de moderación no es válida.'
        ];
    }

    $decision = $datos['decision'];
    $resultado = $datos['resultado'];
    $textoTratado = $datos['texto_tratado'];
    $motivo = $datos['motivo'];

    if (
        !is_string($decision)
        || !is_string($resultado)
        || !is_string($textoTratado)
        || !is_string($motivo)
    ) {
        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => 'marcado',
            'detalle' => 'La respuesta de moderación no es válida.'
        ];
    }

    if (
        $decision === 'aceptado'
        && $resultado === 'limpio'
    ) {
        return [
            'estatus' => 1,
            'comentario' => $texto,
            'resultado' => 'limpio',
            'detalle' => $motivo
        ];
    }

    if (
        $decision === 'censurado'
        && $resultado === 'censurado'
        && trim($textoTratado) !== ''
    ) {
        return [
            'estatus' => 1,
            'comentario' => $textoTratado,
            'resultado' => 'censurado',
            'detalle' => $motivo
        ];
    }

    if (
        in_array(
            $decision,
            ['pendiente'],
            true
        )
        && in_array(
            $resultado,
            ['marcado', 'bloqueado'],
            true
        )
    ) {
        return [
            'estatus' => 2,
            'comentario' => $texto,
            'resultado' => $resultado,
            'detalle' => $motivo
        ];
    }

    return [
        'estatus' => 2,
        'comentario' => $texto,
        'resultado' => 'marcado',
        'detalle' => 'La respuesta de moderación no es válida.'
    ];
}

$idUsuario = (int)$_SESSION['id_usr'];
$evaluacion = evaluarComentarioTexto($comentario);

$mysqli->begin_transaction();

try {
    $insertarComentario = $mysqli->prepare(
        "INSERT INTO comentarios (comentario, estatus, usr_id, blog_id)
         SELECT ?, ?, ?, bp.id_blog
         FROM blog_publico bp
         WHERE bp.id_blog = ?
         LIMIT 1"
    );

    $insertarComentario->bind_param(
        'siii',
        $evaluacion['comentario'],
        $evaluacion['estatus'],
        $idUsuario,
        $idBlog
    );

    $insertarComentario->execute();
    $insertado = $insertarComentario->affected_rows === 1;
    $idComentario = $insertado
        ? (int)$mysqli->insert_id
        : 0;

    $insertarComentario->close();

    if (!$insertado) {
        $mysqli->rollback();

        $_SESSION['flash_comentario'] = [
            'tipo' => 'error',
            'mensaje' => 'La publicación ya no está disponible para comentar.'
        ];

        header('Location: ' . $destino, true, 303);
        exit;
    }

    $registrarEvaluacion = $mysqli->prepare(
        "INSERT INTO evaluaciones_moderacion (
            com_id,
            version_id,
            resultado,
            detalle
         )
         VALUES (?, NULL, ?, ?)"
    );

    $registrarEvaluacion->bind_param(
        'iss',
        $idComentario,
        $evaluacion['resultado'],
        $evaluacion['detalle']
    );

    $registrarEvaluacion->execute();
    $registrarEvaluacion->close();

    $mysqli->commit();
} catch (mysqli_sql_exception $error) {
    $mysqli->rollback();

    error_log(
        'Vita Sacra: error al registrar comentario moderado'
    );

    $_SESSION['flash_comentario'] = [
        'tipo' => 'error',
        'mensaje' => 'No fue posible registrar el comentario.'
    ];

    header('Location: ' . $destino, true, 303);
    exit;
}

if ($evaluacion['estatus'] === 1) {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'exito',
        'mensaje' => $evaluacion['resultado'] === 'censurado'
            ? 'Tu comentario fue publicado con el texto censurado.'
            : 'Tu comentario fue publicado correctamente.'
    ];
} else {
    $_SESSION['flash_comentario'] = [
        'tipo' => 'exito',
        'mensaje' => 'Tu comentario está pendiente de revisión.'
    ];
}

header('Location: ' . $destino, true, 303);
exit;