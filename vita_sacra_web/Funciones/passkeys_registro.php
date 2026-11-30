<?php

declare(strict_types=1);

use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

function responderRegistroPasskey(int $codigo, array $datos): void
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

function obtenerConfiguracionPasskey(): array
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
        'rp_name' => $nombreRp,
        'host' => $host
    ];
}

function crearSerializadorPasskey(): \Symfony\Component\Serializer\SerializerInterface
{
    $soporteAttestation = AttestationStatementSupportManager::create();

    return (new WebauthnSerializerFactory(
        $soporteAttestation
    ))->create();
}

function obtenerOCrearHandlePasskey(
    mysqli $mysqli,
    int $idUsuario
): string {
    $mysqli->begin_transaction();

    try {
        $consultaUsuario = $mysqli->prepare(
            "SELECT id_usr
             FROM usuario
             WHERE id_usr = ?
               AND estatus = 'activo'
             FOR UPDATE"
        );

        $consultaUsuario->bind_param('i', $idUsuario);
        $consultaUsuario->execute();
        $usuario = $consultaUsuario
            ->get_result()
            ->fetch_assoc();
        $consultaUsuario->close();

        if (!$usuario) {
            throw new DomainException(
                'La cuenta no está disponible para registrar passkeys.'
            );
        }

        $consultaHandle = $mysqli->prepare(
            "SELECT user_handle
             FROM passkey_usuarios
             WHERE usr_id = ?
             LIMIT 1"
        );

        $consultaHandle->bind_param('i', $idUsuario);
        $consultaHandle->execute();
        $filaHandle = $consultaHandle
            ->get_result()
            ->fetch_assoc();
        $consultaHandle->close();

        if ($filaHandle) {
            $handle = $filaHandle['user_handle'];
        } else {
            $handle = random_bytes(32);

            $insertarHandle = $mysqli->prepare(
                "INSERT INTO passkey_usuarios (
                    usr_id,
                    user_handle
                )
                VALUES (?, ?)"
            );

            $insertarHandle->bind_param(
                'is',
                $idUsuario,
                $handle
            );
            $insertarHandle->execute();
            $insertarHandle->close();
        }

        $mysqli->commit();

        return $handle;
    } catch (Throwable $error) {
        $mysqli->rollback();
        throw $error;
    }
}

function obtenerDatosUsuarioPasskey(
    mysqli $mysqli,
    int $idUsuario
): array {
    $consulta = $mysqli->prepare(
        "SELECT mail, nom_usr
         FROM usuario
         WHERE id_usr = ?
           AND estatus = 'activo'
         LIMIT 1"
    );

    $consulta->bind_param('i', $idUsuario);
    $consulta->execute();
    $usuario = $consulta
        ->get_result()
        ->fetch_assoc();
    $consulta->close();

    if (
        !$usuario
        || !is_string($usuario['mail'])
        || trim($usuario['mail']) === ''
    ) {
        throw new DomainException(
            'No se encontró una cuenta activa para registrar la passkey.'
        );
    }

    return $usuario;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderRegistroPasskey(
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
    responderRegistroPasskey(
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
    responderRegistroPasskey(
        400,
        ['mensaje' => 'La solicitud JSON no es válida.']
    );
}

if (!is_array($datos) || !is_string($datos['accion'] ?? null)) {
    responderRegistroPasskey(
        400,
        ['mensaje' => 'Falta una acción válida.']
    );
}

if (!verificarUsuarioActual($mysqli)) {
    responderRegistroPasskey(
        401,
        ['mensaje' => 'Inicia sesión nuevamente para continuar.']
    );
}

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($datos['csrf_token'] ?? '');

if (!verificarCSRF($csrf)) {
    responderRegistroPasskey(
        403,
        ['mensaje' => 'La solicitud venció. Actualiza la página.']
    );
}

$idUsuario = (int)$_SESSION['id_usr'];
$accion = $datos['accion'];

try {
    $config = obtenerConfiguracionPasskey();
    $serializador = crearSerializadorPasskey();

    if ($accion === 'opciones_registro') {
        $usuario = obtenerDatosUsuarioPasskey($mysqli, $idUsuario);
        $userHandle = obtenerOCrearHandlePasskey($mysqli, $idUsuario);

        $rp = PublicKeyCredentialRpEntity::create(
            $config['rp_name'],
            $config['rp_id']
        );

        $usuarioWebAuthn = PublicKeyCredentialUserEntity::create(
            trim($usuario['mail']),
            $userHandle,
            trim($usuario['nom_usr']) ?: 'Usuario Vita Sacra'
        );

        $exclusiones = [];
        $consultaCredenciales = $mysqli->prepare(
            "SELECT credencial_id
             FROM passkeys
             WHERE usr_id = ?
               AND revocada_en IS NULL"
        );

        $consultaCredenciales->bind_param('i', $idUsuario);
        $consultaCredenciales->execute();
        $resultadoCredenciales = $consultaCredenciales->get_result();

        while ($fila = $resultadoCredenciales->fetch_assoc()) {
            if (is_string($fila['credencial_id'])) {
                $exclusiones[] = PublicKeyCredentialDescriptor::create(
                    PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
                    $fila['credencial_id']
                );
            }
        }

        $consultaCredenciales->close();

        $desafio = random_bytes(32);
        $opciones = PublicKeyCredentialCreationOptions::create(
            $rp,
            $usuarioWebAuthn,
            $desafio,
            [
                PublicKeyCredentialParameters::createPk(-7),
                PublicKeyCredentialParameters::createPk(-257)
            ],
            AuthenticatorSelectionCriteria::create(
                null,
                AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
                AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            $exclusiones,
            60000
        );

        $opcionesJson = $serializador->serialize(
            $opciones,
            'json'
        );

        $_SESSION['passkey_registro'] = [
            'id_usr' => $idUsuario,
            'user_handle' => $userHandle,
            'opciones_json' => $opcionesJson,
            'expira_en' => time() + 300
        ];

        $opcionesPublicas = json_decode(
            $opcionesJson,
            true,
            32,
            JSON_THROW_ON_ERROR
        );

        responderRegistroPasskey(
            200,
            ['publicKey' => $opcionesPublicas]
        );
    }

    if ($accion === 'verificar_registro') {
        $ceremonia = $_SESSION['passkey_registro'] ?? null;
        unset($_SESSION['passkey_registro']);

        if (
            !is_array($ceremonia)
            || ($ceremonia['id_usr'] ?? null) !== $idUsuario
            || !is_int($ceremonia['expira_en'] ?? null)
            || $ceremonia['expira_en'] < time()
            || !is_string($ceremonia['user_handle'] ?? null)
            || !is_string($ceremonia['opciones_json'] ?? null)
        ) {
            responderRegistroPasskey(
                400,
                ['mensaje' => 'El desafío venció o ya fue utilizado.']
            );
        }

        if (!is_array($datos['credencial'] ?? null)) {
            responderRegistroPasskey(
                400,
                ['mensaje' => 'La respuesta de la passkey no es válida.']
            );
        }

        $nombreRecibido = $datos['nombre'] ?? 'Mi dispositivo';
        $nombre = is_string($nombreRecibido)
            ? trim($nombreRecibido)
            : '';

        if (
            $nombre === ''
            || mb_strlen($nombre, 'UTF-8') > 80
        ) {
            responderRegistroPasskey(
                422,
                ['mensaje' => 'El nombre debe tener entre 1 y 80 caracteres.']
            );
        }

        $jsonCredencial = json_encode(
            $datos['credencial'],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        $opciones = $serializador->deserialize(
            $ceremonia['opciones_json'],
            PublicKeyCredentialCreationOptions::class,
            'json'
        );

        $credencial = $serializador->deserialize(
            $jsonCredencial,
            PublicKeyCredential::class,
            'json'
        );

        if (
            !$credencial instanceof PublicKeyCredential
            || !$credencial->response instanceof AuthenticatorAttestationResponse
        ) {
            responderRegistroPasskey(
                400,
                ['mensaje' => 'La respuesta no corresponde a un registro WebAuthn.']
            );
        }

        $pasos = new CeremonyStepManagerFactory();
        $pasos->setAllowedOrigins([$config['origin']]);

        $validador = AuthenticatorAttestationResponseValidator::create(
            $pasos->creationCeremony()
        );

        $registro = $validador->check(
            $credencial->response,
            $opciones,
            $config['host']
        );

        if (
            !hash_equals(
                $ceremonia['user_handle'],
                $registro->userHandle
            )
            || !hash_equals(
                $credencial->rawId,
                $registro->publicKeyCredentialId
            )
            || strlen($registro->publicKeyCredentialId) > 1024
        ) {
            responderRegistroPasskey(
                400,
                ['mensaje' => 'No se pudo validar la credencial.']
            );
        }

        $registroJson = $serializador->serialize(
            $registro,
            'json'
        );

        $hashCredencial = hash(
            'sha256',
            $registro->publicKeyCredentialId,
            true
        );

        $contador = $registro->counter;
        $idCredencial = $registro->publicKeyCredentialId;
        $clavePublica = $registro->credentialPublicKey;

        try {
            $insertar = $mysqli->prepare(
                "INSERT INTO passkeys (
                    usr_id,
                    credencial_id,
                    credencial_hash,
                    clave_publica,
                    contador,
                    nombre,
                    registro_credencial_json
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)"
            );

            $insertar->bind_param(
                'isssiss',
                $idUsuario,
                $idCredencial,
                $hashCredencial,
                $clavePublica,
                $contador,
                $nombre,
                $registroJson
            );

            $insertar->execute();
            $idPasskey = (int)$mysqli->insert_id;
            $insertar->close();
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() === 1062) {
                responderRegistroPasskey(
                    409,
                    ['mensaje' => 'Esa passkey ya está registrada.']
                );
            }

            throw $error;
        }

        responderRegistroPasskey(
            201,
            [
                'mensaje' => 'Passkey registrada correctamente.',
                'id_passkey' => $idPasskey
            ]
        );
    }

    responderRegistroPasskey(
        400,
        ['mensaje' => 'La acción solicitada no es válida.']
    );
} catch (DomainException $error) {
    responderRegistroPasskey(
        400,
        ['mensaje' => $error->getMessage()]
    );
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: error SQL al registrar passkey, código '
        . $error->getCode()
    );

    responderRegistroPasskey(
        500,
        ['mensaje' => 'No fue posible registrar la passkey.']
    );
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: error WebAuthn al registrar passkey, tipo '
        . get_class($error)
    );

    responderRegistroPasskey(
        400,
        ['mensaje' => 'No se pudo validar la passkey. Solicita un nuevo desafío e inténtalo otra vez.']
    );
}