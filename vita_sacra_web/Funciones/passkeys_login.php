<?php

declare(strict_types=1);

use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function responderPasskeyLogin(int $codigo, array $datos): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    exit;
}

function configurarPasskeyLogin(): array
{
    $leer = static function (string $nombre): string {
        $valor = $_ENV[$nombre] ?? $_SERVER[$nombre] ?? getenv($nombre);

        return is_string($valor) ? trim($valor) : '';
    };

    $origen = $leer('WEBAUTHN_ORIGIN');
    $rpId = strtolower($leer('WEBAUTHN_RP_ID'));
    $nombreRp = $leer('WEBAUTHN_RP_NAME');
    $partes = parse_url($origen);

    if (
        !is_array($partes)
        || !isset($partes['scheme'], $partes['host'])
        || isset($partes['user'])
        || isset($partes['pass'])
        || isset($partes['query'])
        || isset($partes['fragment'])
        || (
            isset($partes['path'])
            && $partes['path'] !== ''
            && $partes['path'] !== '/'
        )
        || $rpId === ''
        || $nombreRp === ''
    ) {
        throw new RuntimeException(
            'La configuración de WebAuthn está incompleta o no es válida.'
        );
    }

    $esquema = strtolower($partes['scheme']);
    $host = strtolower($partes['host']);

    if (
        $esquema !== 'https'
        && !(
            $esquema === 'http'
            && in_array($host, ['localhost', '127.0.0.1', '::1'], true)
        )
    ) {
        throw new RuntimeException(
            'WebAuthn requiere HTTPS; HTTP solo se permite en localhost.'
        );
    }

    if (
        $host !== $rpId
        && !str_ends_with($host, '.' . $rpId)
    ) {
        throw new RuntimeException(
            'El RP ID no corresponde al host configurado.'
        );
    }

    $hostOrigen = str_contains($host, ':')
        ? '[' . trim($host, '[]') . ']'
        : $host;

    $puerto = $partes['port'] ?? null;
    $puertosPredeterminados = [
        'http' => 80,
        'https' => 443
    ];

    $sufijoPuerto = (
        $puerto !== null
        && ($puertosPredeterminados[$esquema] ?? null) !== $puerto
    )
        ? ':' . $puerto
        : '';

    return [
        'origin' => $esquema . '://' . $hostOrigen . $sufijoPuerto,
        'rp_id' => $rpId,
        'host' => $host
    ];
}

function crearSerializadorPasskeyLogin(): \Symfony\Component\Serializer\SerializerInterface
{
    $soporteAttestation = AttestationStatementSupportManager::create();

    return (new WebauthnSerializerFactory(
        $soporteAttestation
    ))->create();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderPasskeyLogin(
        405,
        ['mensaje' => 'Método no permitido.']
    );
}

$cuerpo = file_get_contents(
    'php://input',
    false,
    null,
    0,
    262145
);

if (!is_string($cuerpo) || strlen($cuerpo) > 262144) {
    responderPasskeyLogin(
        413,
        ['mensaje' => 'La solicitud excede el tamaño permitido.']
    );
}

try {
    $datos = json_decode(
        $cuerpo,
        true,
        32,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $error) {
    responderPasskeyLogin(
        400,
        ['mensaje' => 'La solicitud JSON no es válida.']
    );
}

if (!is_array($datos) || !is_string($datos['accion'] ?? null)) {
    responderPasskeyLogin(
        400,
        ['mensaje' => 'Falta una acción válida.']
    );
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($datos['csrf_token'] ?? '');

if (!verificarCSRF($csrf)) {
    responderPasskeyLogin(
        403,
        ['mensaje' => 'La solicitud venció. Actualiza la página.']
    );
}

$accion = $datos['accion'];
$transaccionActiva = false;

try {
    $config = configurarPasskeyLogin();
    $serializador = crearSerializadorPasskeyLogin();

    if ($accion === 'opciones_login') {
        $desafio = random_bytes(32);

        $opciones = PublicKeyCredentialRequestOptions::create(
            $desafio,
            $config['rp_id'],
            [],
            PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            60000
        );

        $opcionesJson = $serializador->serialize(
            $opciones,
            'json'
        );

        $_SESSION['passkey_login'] = [
            'opciones_json' => $opcionesJson,
            'expira_en' => time() + 300
        ];

        $opcionesPublicas = json_decode(
            $opcionesJson,
            true,
            32,
            JSON_THROW_ON_ERROR
        );

        responderPasskeyLogin(
            200,
            ['publicKey' => $opcionesPublicas]
        );
    }

    if ($accion !== 'verificar_login') {
        responderPasskeyLogin(
            400,
            ['mensaje' => 'La acción solicitada no es válida.']
        );
    }

    $ceremonia = $_SESSION['passkey_login'] ?? null;
    unset($_SESSION['passkey_login']);

    if (
        !is_array($ceremonia)
        || !is_string($ceremonia['opciones_json'] ?? null)
        || !is_int($ceremonia['expira_en'] ?? null)
        || $ceremonia['expira_en'] < time()
    ) {
        throw new DomainException('Desafío inválido o vencido.');
    }

    if (!is_array($datos['credencial'] ?? null)) {
        throw new DomainException('Respuesta inválida.');
    }

    $credencialJson = json_encode(
        $datos['credencial'],
        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );

    $credencial = $serializador->deserialize(
        $credencialJson,
        PublicKeyCredential::class,
        'json'
    );

    if (
        !$credencial instanceof PublicKeyCredential
        || !$credencial->response instanceof AuthenticatorAssertionResponse
        || $credencial->type !== 'public-key'
        || $credencial->rawId === ''
    ) {
        throw new DomainException('Respuesta WebAuthn inválida.');
    }

    $mysqli->begin_transaction();
    $transaccionActiva = true;

    $idCredencialSolicitada = $credencial->rawId;

    $consulta = $mysqli->prepare(
        "SELECT
            p.id_passkey,
            p.usr_id,
            p.credencial_id,
            p.registro_credencial_json,
            pu.user_handle,
            u.nom_usr,
            u.mail,
            u.tip_usu,
            u.version_sesion
         FROM passkeys p
         INNER JOIN usuario u
            ON u.id_usr = p.usr_id
         INNER JOIN passkey_usuarios pu
            ON pu.usr_id = p.usr_id
         WHERE p.credencial_id = ?
           AND p.revocada_en IS NULL
           AND u.estatus = 'activo'
         LIMIT 1
         FOR UPDATE"
    );

    $consulta->bind_param('s', $idCredencialSolicitada);
    $consulta->execute();
    $fila = $consulta->get_result()->fetch_assoc();
    $consulta->close();

    if (
        !$fila
        || !is_string($fila['registro_credencial_json'])
        || $fila['registro_credencial_json'] === ''
        || !is_string($fila['user_handle'])
    ) {
        throw new DomainException('Credencial no disponible.');
    }

    $registro = $serializador->deserialize(
        $fila['registro_credencial_json'],
        CredentialRecord::class,
        'json'
    );

    if (
        !$registro instanceof CredentialRecord
        || !hash_equals($fila['credencial_id'], $credencial->rawId)
        || !hash_equals(
            $registro->publicKeyCredentialId,
            $credencial->rawId
        )
        || !hash_equals($registro->userHandle, $fila['user_handle'])
        || !is_string($credencial->response->userHandle)
        || !hash_equals(
            $fila['user_handle'],
            $credencial->response->userHandle
        )
    ) {
        throw new DomainException('La credencial no es válida.');
    }

    $opciones = $serializador->deserialize(
        $ceremonia['opciones_json'],
        PublicKeyCredentialRequestOptions::class,
        'json'
    );

    $pasos = new CeremonyStepManagerFactory();
    $pasos->setAllowedOrigins([$config['origin']]);

    $validador = AuthenticatorAssertionResponseValidator::create(
        $pasos->requestCeremony()
    );

    $registroActualizado = $validador->check(
        $registro,
        $credencial->response,
        $opciones,
        $config['host'],
        $credencial->response->userHandle
    );

    $idPasskey = (int)$fila['id_passkey'];
    $idUsuario = (int)$fila['usr_id'];
    $contador = $registroActualizado->counter;
    $registroJson = $serializador->serialize(
        $registroActualizado,
        'json'
    );

    $actualizar = $mysqli->prepare(
        "UPDATE passkeys
         SET contador = ?,
             ultimo_uso = NOW(),
             registro_credencial_json = ?
         WHERE id_passkey = ?
           AND usr_id = ?
           AND revocada_en IS NULL"
    );

    $actualizar->bind_param(
        'isii',
        $contador,
        $registroJson,
        $idPasskey,
        $idUsuario
    );

    $actualizar->execute();

    if ($actualizar->affected_rows !== 1) {
        $actualizar->close();
        throw new DomainException('La credencial ya no está disponible.');
    }

    $actualizar->close();

    $idRolPrincipal = (int)$fila['tip_usu'];
    $roles = [$idRolPrincipal];

    $consultaRoles = $mysqli->prepare(
        "SELECT rol_id
         FROM usuario_roles
         WHERE usr_id = ?"
    );

    $consultaRoles->bind_param('i', $idUsuario);
    $consultaRoles->execute();
    $resultadoRoles = $consultaRoles->get_result();

    while ($rol = $resultadoRoles->fetch_assoc()) {
        $idRol = (int)$rol['rol_id'];

        if (!in_array($idRol, $roles, true)) {
            $roles[] = $idRol;
        }
    }

    $consultaRoles->close();
    $mysqli->commit();
    $transaccionActiva = false;

    if (!session_regenerate_id(true)) {
        throw new RuntimeException(
            'No se pudo regenerar el identificador de sesión.'
        );
    }

    regenerarCSRF();

    $_SESSION['id_usr'] = $idUsuario;
    $_SESSION['nom_usr'] = $fila['nom_usr'];
    $_SESSION['mail'] = $fila['mail'];
    $_SESSION['tip_usu'] = $idRolPrincipal;
    $_SESSION['version_sesion'] = (int)$fila['version_sesion'];
    $_SESSION['ultima_actividad'] = time();
    $_SESSION['roles'] = $roles;

    responderPasskeyLogin(
        200,
        [
            'mensaje' => 'Sesión iniciada correctamente.',
            'redirect' => RUTA_WEB . '/Funciones/inicio.php'
        ]
    );
} catch (DomainException $error) {
    if ($transaccionActiva) {
        $mysqli->rollback();
    }

    responderPasskeyLogin(
        401,
        [
            'mensaje' =>
                'No se pudo iniciar sesión con esa passkey. '
                . 'Inténtalo otra vez o usa tu contraseña.'
        ]
    );
} catch (mysqli_sql_exception $error) {
    if ($transaccionActiva) {
        $mysqli->rollback();
    }

    error_log(
        'Vita Sacra: error SQL al iniciar sesión con passkey, código '
        . $error->getCode()
    );

    responderPasskeyLogin(
        500,
        ['mensaje' => 'No fue posible iniciar sesión. Intenta nuevamente.']
    );
} catch (Throwable $error) {
    if ($transaccionActiva) {
        $mysqli->rollback();
    }

    error_log(
        'Vita Sacra: error WebAuthn al iniciar sesión: '
        . get_class($error)
        . ': '
        . $error->getMessage()
        . ' en '
        . basename($error->getFile())
        . ':'
        . $error->getLine()
    );

    responderPasskeyLogin(
        400,
        [
            'mensaje' =>
                'No se pudo validar la passkey. Solicita un nuevo desafío '
                . 'e inténtalo otra vez.'
        ]
    );
}