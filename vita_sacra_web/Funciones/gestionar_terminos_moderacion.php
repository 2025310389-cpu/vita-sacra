<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';

requiereRol($mysqli, 'administrador');

function escaparTerminosModeracion($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function redirigirTerminosModeracion(): void
{
    header(
        'Location: ' . RUTA_WEB
            . '/Funciones/gestionar_terminos_moderacion.php',
        true,
        303
    );
    exit;
}

$accionesPermitidas = [
    'marcar',
    'censurar',
    'bloquear'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash_terminos_moderacion'] = [
            'tipo' => 'error',
            'mensaje' => 'La solicitud venció. Actualiza la página e inténtalo nuevamente.'
        ];

        redirigirTerminosModeracion();
    }

    $accionFormularioRecibida = $_POST['accion_formulario'] ?? '';
    $accionFormulario = is_string($accionFormularioRecibida)
        ? $accionFormularioRecibida
        : '';

    $expresionRecibida = $_POST['expresion'] ?? '';
    $expresion = is_string($expresionRecibida)
        ? trim($expresionRecibida)
        : '';

    $accionReglaRecibida = $_POST['accion_regla'] ?? '';
    $accionRegla = is_string($accionReglaRecibida)
        ? $accionReglaRecibida
        : '';

    if (
        !in_array($accionFormulario, ['crear', 'actualizar'], true)
        || mb_strlen($expresion, 'UTF-8') < 2
        || mb_strlen($expresion, 'UTF-8') > 150
        || !in_array($accionRegla, $accionesPermitidas, true)
    ) {
        $_SESSION['flash_terminos_moderacion'] = [
            'tipo' => 'error',
            'mensaje' => 'Revisa la expresión y la acción seleccionada.'
        ];

        redirigirTerminosModeracion();
    }

    if ($accionFormulario === 'crear') {
        try {
            $insertar = $mysqli->prepare(
                "INSERT INTO terminos_moderacion (
                    expresion,
                    accion
                )
                VALUES (?, ?)"
            );

            $insertar->bind_param(
                'ss',
                $expresion,
                $accionRegla
            );

            $insertar->execute();
            $insertar->close();

            $_SESSION['flash_terminos_moderacion'] = [
                'tipo' => 'exito',
                'mensaje' => 'La regla de moderación fue agregada.'
            ];
        } catch (mysqli_sql_exception $error) {
            if ((int)$error->getCode() === 1062) {
                $_SESSION['flash_terminos_moderacion'] = [
                    'tipo' => 'error',
                    'mensaje' => 'Esa expresión ya existe en el catálogo.'
                ];
            } else {
                error_log(
                    'Vita Sacra: no se pudo agregar una regla de moderación.'
                );

                $_SESSION['flash_terminos_moderacion'] = [
                    'tipo' => 'error',
                    'mensaje' => 'No fue posible agregar la regla. Intenta nuevamente.'
                ];
            }
        }

        redirigirTerminosModeracion();
    }

    $idRecibido = $_POST['id_termino'] ?? null;
    $idTermino = is_scalar($idRecibido)
        ? filter_var(
            $idRecibido,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    $activoRecibido = $_POST['activo'] ?? null;
    $activoTexto = is_string($activoRecibido)
        ? $activoRecibido
        : '';

    if (
        $idTermino === false
        || !in_array($activoTexto, ['0', '1'], true)
    ) {
        $_SESSION['flash_terminos_moderacion'] = [
            'tipo' => 'error',
            'mensaje' => 'Los datos de la regla no son válidos.'
        ];

        redirigirTerminosModeracion();
    }

    $activo = (int)$activoTexto;

    try {
        $actualizar = $mysqli->prepare(
            "UPDATE terminos_moderacion
             SET expresion = ?,
                 accion = ?,
                 activo = ?
             WHERE id_termino = ?"
        );

        $actualizar->bind_param(
            'ssii',
            $expresion,
            $accionRegla,
            $activo,
            $idTermino
        );

        $actualizar->execute();
        $filasAfectadas = $actualizar->affected_rows;
        $actualizar->close();

        if ($filasAfectadas === 1) {
            $_SESSION['flash_terminos_moderacion'] = [
                'tipo' => 'exito',
                'mensaje' => 'La regla de moderación fue actualizada.'
            ];
        } else {
            $consultarExistencia = $mysqli->prepare(
                "SELECT id_termino
                 FROM terminos_moderacion
                 WHERE id_termino = ?
                 LIMIT 1"
            );

            $consultarExistencia->bind_param('i', $idTermino);
            $consultarExistencia->execute();
            $existe = $consultarExistencia
                ->get_result()
                ->fetch_assoc();
            $consultarExistencia->close();

            $_SESSION['flash_terminos_moderacion'] = $existe
                ? [
                    'tipo' => 'exito',
                    'mensaje' => 'La regla ya tenía esos valores.'
                ]
                : [
                    'tipo' => 'error',
                    'mensaje' => 'La regla ya no existe en el catálogo.'
                ];
        }
    } catch (mysqli_sql_exception $error) {
        if ((int)$error->getCode() === 1062) {
            $_SESSION['flash_terminos_moderacion'] = [
                'tipo' => 'error',
                'mensaje' => 'Esa expresión ya existe en el catálogo.'
            ];
        } else {
            error_log(
                'Vita Sacra: no se pudo actualizar una regla de moderación.'
            );

            $_SESSION['flash_terminos_moderacion'] = [
                'tipo' => 'error',
                'mensaje' => 'No fue posible actualizar la regla. Intenta nuevamente.'
            ];
        }
    }

    redirigirTerminosModeracion();
}

$flash = $_SESSION['flash_terminos_moderacion'] ?? null;
unset($_SESSION['flash_terminos_moderacion']);

try {
    $consulta = $mysqli->prepare(
        "SELECT id_termino, expresion, accion, activo
         FROM terminos_moderacion
         ORDER BY expresion ASC, id_termino ASC"
    );

    $consulta->execute();
    $terminos = $consulta
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $consulta->close();
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: no se pudo consultar el catálogo de moderación.'
    );

    http_response_code(500);
    exit('No fue posible cargar el catálogo de moderación.');
}

$csrf = generarCSRF();

require_once __DIR__ . '/componentes/cabecera.php';

?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Configura las reglas de moderación de comentarios de Vita Sacra."
    >
    <title>Catálogo de moderación | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparTerminosModeracion(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        'Administración',
        'administrador',
        'terminos-moderacion',
        $csrf
    );
    ?>

    <main class="contenedor-admin">
        <section class="presentacion-admin">
            <div>
                <h1>Catálogo de moderación</h1>
                <p>
                    Configura términos que deben revisarse, censurarse o
                    mantenerse pendientes para revisión humana.
                </p>
            </div>

            <span class="insignia-admin">
                <?php echo count($terminos); ?> reglas
            </span>
        </section>

        <?php if (is_array($flash)): ?>
            <div
                class="<?php echo ($flash['tipo'] ?? '') === 'exito' ? 'mensaje-exito' : 'mensaje-error'; ?>"
                role="status"
            >
                <?php
                echo escaparTerminosModeracion(
                    $flash['mensaje'] ?? ''
                );
                ?>
            </div>
        <?php endif; ?>

        <section class="seccion-admin" aria-labelledby="titulo-nueva-regla">
            <div class="encabezado-seccion-admin">
                <div>
                    <h2 id="titulo-nueva-regla">Agregar una regla</h2>
                    <p>
                        Las expresiones se comparan como texto literal, sin
                        distinguir entre mayúsculas y minúsculas.
                    </p>
                </div>
            </div>

            <form method="POST" class="tarjeta-actividad">
                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo escaparTerminosModeracion($csrf); ?>"
                >
                <input
                    type="hidden"
                    name="accion_formulario"
                    value="crear"
                >

                <p>
                    <label for="nueva-expresion">Expresión</label><br>
                    <input
                        id="nueva-expresion"
                        name="expresion"
                        type="text"
                        minlength="2"
                        maxlength="150"
                        required
                    >
                </p>

                <p>
                    <label for="nueva-accion">Acción</label><br>
                    <select id="nueva-accion" name="accion_regla" required>
                        <option value="marcar">
                            Marcar para revisión humana
                        </option>
                        <option value="censurar">
                            Censurar la expresión si el modelo permite publicar
                        </option>
                        <option value="bloquear">
                            Mantener pendiente de revisión
                        </option>
                    </select>
                </p>

                <button class="boton" type="submit">
                    Agregar regla
                </button>
            </form>
        </section>

        <section class="seccion-admin" aria-labelledby="titulo-reglas">
            <div class="encabezado-seccion-admin">
                <div>
                    <h2 id="titulo-reglas">Reglas configuradas</h2>
                    <p>
                        Desactivar una regla la conserva en el catálogo, pero
                        evita que se aplique a nuevos comentarios.
                    </p>
                </div>
            </div>

            <?php if ($terminos === []): ?>
                <div class="tarjeta-actividad">
                    <h3>El catálogo está vacío</h3>
                    <p>Agrega una regla para comenzar.</p>
                </div>
            <?php else: ?>
                <div class="actividad-admin">
                    <?php foreach ($terminos as $termino): ?>
                        <?php
                        $idTerminoVista = (int)$termino['id_termino'];
                        $activoVista = (int)$termino['activo'] === 1;
                        ?>
                        <article class="tarjeta-actividad">
                            <p>
                                <span class="estado <?php echo $activoVista ? 'estado-activo' : 'estado-pendiente'; ?>">
                                    <?php echo $activoVista ? 'Activa' : 'Inactiva'; ?>
                                </span>
                            </p>

                            <form method="POST">
                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php echo escaparTerminosModeracion($csrf); ?>"
                                >
                                <input
                                    type="hidden"
                                    name="accion_formulario"
                                    value="actualizar"
                                >
                                <input
                                    type="hidden"
                                    name="id_termino"
                                    value="<?php echo $idTerminoVista; ?>"
                                >

                                <p>
                                    <label for="expresion-<?php echo $idTerminoVista; ?>">
                                        Expresión
                                    </label><br>
                                    <input
                                        id="expresion-<?php echo $idTerminoVista; ?>"
                                        name="expresion"
                                        type="text"
                                        minlength="2"
                                        maxlength="150"
                                        required
                                        value="<?php echo escaparTerminosModeracion($termino['expresion']); ?>"
                                    >
                                </p>

                                <p>
                                    <label for="accion-<?php echo $idTerminoVista; ?>">
                                        Acción
                                    </label><br>
                                    <select
                                        id="accion-<?php echo $idTerminoVista; ?>"
                                        name="accion_regla"
                                        required
                                    >
                                        <?php foreach ($accionesPermitidas as $accionOpcion): ?>
                                            <option
                                                value="<?php echo escaparTerminosModeracion($accionOpcion); ?>"
                                                <?php echo $termino['accion'] === $accionOpcion ? 'selected' : ''; ?>
                                            >
                                                <?php
                                                echo escaparTerminosModeracion(
                                                    ucfirst($accionOpcion)
                                                );
                                                ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </p>

                                <p>
                                    <label for="activo-<?php echo $idTerminoVista; ?>">
                                        Estado
                                    </label><br>
                                    <select
                                        id="activo-<?php echo $idTerminoVista; ?>"
                                        name="activo"
                                        required
                                    >
                                        <option
                                            value="1"
                                            <?php echo $activoVista ? 'selected' : ''; ?>
                                        >
                                            Activa
                                        </option>
                                        <option
                                            value="0"
                                            <?php echo !$activoVista ? 'selected' : ''; ?>
                                        >
                                            Inactiva
                                        </option>
                                    </select>
                                </p>

                                <button class="boton" type="submit">
                                    Guardar cambios
                                </button>
                            </form>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="pie-admin">
        <p>Vita Sacra · Moderación responsable de la comunidad.</p>
    </footer>

    <script
        src="<?php echo escaparTerminosModeracion(RUTA_WEB); ?>/Recursos/Scripts/tema.js"
        defer
    ></script>
</body>
</html>