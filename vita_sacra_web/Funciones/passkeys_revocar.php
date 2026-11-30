<?php

declare(strict_types=1);

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Método no permitido.');
}

if (!verificarUsuarioActual($mysqli)) {
    header('Location: ' . RUTA_WEB . '/Funciones/login.php', true, 303);
    exit;
}

$csrf = $_POST['csrf_token'] ?? '';

if (!verificarCSRF($csrf)) {
    http_response_code(403);
    exit('La solicitud venció o no es válida. Vuelve a cargar la página.');
}

$idPasskey = filter_var(
    $_POST['id_passkey'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($idPasskey === false) {
    http_response_code(400);
    exit('La credencial indicada no es válida.');
}

$idUsuario = (int)$_SESSION['id_usr'];

try {
    $consulta = $mysqli->prepare(
        "UPDATE passkeys
         SET revocada_en = NOW()
         WHERE id_passkey = ?
           AND usr_id = ?
           AND revocada_en IS NULL"
    );

    $consulta->bind_param('ii', $idPasskey, $idUsuario);
    $consulta->execute();
    $revocada = $consulta->affected_rows === 1;
    $consulta->close();

    if ($revocada) {
        $_SESSION['mensaje_passkey'] = [
            'tipo' => 'mensaje',
            'texto' => 'Passkey revocada. Ya no podrá usarse para iniciar sesión.'
        ];
    } else {
        $_SESSION['mensaje_passkey'] = [
            'tipo' => 'mensaje-error',
            'texto' => 'No se encontró una passkey activa de tu cuenta para revocar.'
        ];
    }
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: error SQL al revocar passkey, código '
        . $error->getCode()
    );

    $_SESSION['mensaje_passkey'] = [
        'tipo' => 'mensaje-error',
        'texto' => 'No fue posible revocar la passkey. Intenta nuevamente.'
    ];
}

header(
    'Location: ' . RUTA_WEB . '/Funciones/gestionar_passkeys.php',
    true,
    303
);
exit;