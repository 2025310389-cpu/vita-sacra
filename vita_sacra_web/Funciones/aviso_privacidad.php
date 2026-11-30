<?php

require_once __DIR__ . '/../Conexiones/auth.php';

function escaparAvisoPrivacidad($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$correoContacto = 'system.vitasacra@gmail.com';
$versionAviso = '1.0';

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Aviso de Privacidad de Vita Sacra, versión 1.0."
    >
    <title>Aviso de Privacidad | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparAvisoPrivacidad(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
</head>
<body>
    <main class="contenedor">
        <h1>Vita Sacra</h1>
        <p class="subtitulo">
            Aviso de Privacidad · Versión
            <?php echo escaparAvisoPrivacidad($versionAviso); ?>
        </p>

        <p>
            Este aviso explica qué datos personales puede recopilar Vita Sacra
            al crear una cuenta y usar sus funciones, para qué se utilizan y
            cómo puedes contactar al equipo del proyecto.
        </p>

        <h2>1. Responsable y contacto</h2>
        <p>
            El equipo del proyecto Vita Sacra es responsable del tratamiento
            de los datos personales proporcionados en la aplicación y el sitio
            web. Para consultas o solicitudes relacionadas con tus datos,
            escribe a
            <a href="mailto:<?php echo escaparAvisoPrivacidad($correoContacto); ?>">
                <?php echo escaparAvisoPrivacidad($correoContacto); ?>
            </a>.
        </p>

        <h2>2. Datos que podemos recopilar</h2>
        <p>
            Al registrarte se solicitan nombre, correo electrónico y
            contraseña. La contraseña se procesa para proteger la cuenta y no
            debe almacenarse como texto legible. Según las funciones que
            utilices, también pueden tratarse datos opcionales del perfil,
            como dirección o fotografía, y el contenido que envíes, como
            comentarios o reportes. El servicio puede generar datos técnicos
            de sesión y seguridad necesarios para autenticar y proteger la
            cuenta.
        </p>

        <h2>3. Finalidades</h2>
        <p>
            Los datos se utilizan para crear y administrar tu cuenta, verificar
            el correo electrónico, permitir el acceso a las funciones
            solicitadas, mantener la seguridad del servicio, moderar contenido
            y atender reportes o solicitudes sobre la cuenta.
        </p>

        <h2>4. Datos opcionales y contenido público</h2>
        <p>
            Los datos opcionales del perfil solo deben proporcionarse si
            decides usar esas funciones. Los comentarios que publiques pueden
            ser visibles para otras personas. Evita incluir en ellos datos
            personales tuyos o de terceros.
        </p>

        <h2>5. Conservación y seguridad</h2>
        <p>
            Los datos se conservarán mientras sean necesarios para operar la
            cuenta, prestar las funciones solicitadas y atender obligaciones
            aplicables. Vita Sacra aplica medidas razonables para protegerlos;
            ningún sistema puede garantizar seguridad absoluta.
        </p>

        <h2>6. Derechos y solicitudes</h2>
        <p>
            Puedes solicitar información sobre tus datos, pedir su corrección
            o eliminación, o retirar tu consentimiento cuando corresponda,
            escribiendo a
            <a href="mailto:<?php echo escaparAvisoPrivacidad($correoContacto); ?>">
                <?php echo escaparAvisoPrivacidad($correoContacto); ?>
            </a>.
            Para proteger tu cuenta, el equipo puede pedir información
            razonable para verificar tu identidad antes de atender la
            solicitud.
        </p>

        <h2>7. Cambios a este aviso</h2>
        <p>
            Si cambia el tratamiento de datos, se actualizará este aviso y su
            número de versión. La aceptación registrada corresponde a la
            versión que se mostró al crear la cuenta.
        </p>

        <p>
            Versión
            <?php echo escaparAvisoPrivacidad($versionAviso); ?>
            · Contacto:
            <a href="mailto:<?php echo escaparAvisoPrivacidad($correoContacto); ?>">
                <?php echo escaparAvisoPrivacidad($correoContacto); ?>
            </a>
        </p>

        <p>
            Aviso informativo preparado para el proyecto académico Vita Sacra.
            La institución responsable debe revisarlo y completar los datos
            legales correspondientes antes de utilizarlo como aviso oficial.
        </p>

        <p class="enlace">
            <a href="<?php echo escaparAvisoPrivacidad(RUTA_WEB); ?>/Funciones/registro.php">
                Volver al registro
            </a>
        </p>
    </main>
</body>
</html>