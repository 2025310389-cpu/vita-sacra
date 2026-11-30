<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

requiereRol($mysqli, 'administrador');

function escaparRevisionAportaciones($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$estadosPermitidos = [
    'creado',
    'aprobado',
    'completado',
    'cancelado',
    'fallido',
    'reembolsado'
];

$filtroRecibido = $_GET['estado'] ?? 'todos';
$filtroEstado = is_string($filtroRecibido)
    ? $filtroRecibido
    : 'todos';

if (
    $filtroEstado !== 'todos'
    && !in_array($filtroEstado, $estadosPermitidos, true)
) {
    $filtroEstado = 'todos';
}

$paginaRecibida = $_GET['pagina'] ?? '1';
$pagina = filter_var(
    $paginaRecibida,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$pagina = $pagina === false ? 1 : $pagina;
$porPagina = 25;

$consultaDisponible = true;
$errorConsulta = '';
$resumen = [
    'cantidad_completada' => 0,
    'monto_completado' => '0.00'
];
$totalRegistros = 0;
$pagos = [];
$nombreAdministrador = 'Administrador';

$consultaNombre = $mysqli->prepare(
    "SELECT nom_usr
     FROM usuario
     WHERE id_usr = ?
       AND estatus = 'activo'
     LIMIT 1"
);
$idAdministrador = (int)$_SESSION['id_usr'];
$consultaNombre->bind_param('i', $idAdministrador);
$consultaNombre->execute();
$datosAdministrador = $consultaNombre->get_result()->fetch_assoc();
$consultaNombre->close();

if ($datosAdministrador && is_string($datosAdministrador['nom_usr'])) {
    $nombreAdministrador = $datosAdministrador['nom_usr'];
}

try {
    $consultaResumen = $mysqli->prepare(
        "SELECT
            COALESCE(
                SUM(CASE WHEN estatus = 'completado' THEN 1 ELSE 0 END),
                0
            ) AS cantidad_completada,
            COALESCE(
                SUM(CASE WHEN estatus = 'completado' THEN monto ELSE 0 END),
                0
            ) AS monto_completado
         FROM pagos
         WHERE tipo = 'aportacion'
           AND promocion_id IS NULL"
    );
    $consultaResumen->execute();
    $resultadoResumen = $consultaResumen->get_result()->fetch_assoc();
    $consultaResumen->close();

    if ($resultadoResumen) {
        $resumen = $resultadoResumen;
    }

    if ($filtroEstado === 'todos') {
        $consultaTotal = $mysqli->prepare(
            "SELECT COUNT(*) AS total
             FROM pagos
             WHERE tipo = 'aportacion'
               AND promocion_id IS NULL"
        );
        $consultaTotal->execute();
    } else {
        $consultaTotal = $mysqli->prepare(
            "SELECT COUNT(*) AS total
             FROM pagos
             WHERE tipo = 'aportacion'
               AND promocion_id IS NULL
               AND estatus = ?"
        );
        $consultaTotal->bind_param('s', $filtroEstado);
        $consultaTotal->execute();
    }

    $resultadoTotal = $consultaTotal->get_result()->fetch_assoc();
    $consultaTotal->close();

    $totalRegistros = (int)($resultadoTotal['total'] ?? 0);
    $totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
    $pagina = min($pagina, $totalPaginas);
    $offset = ($pagina - 1) * $porPagina;

    $campos = "SELECT
                   id_pago,
                   paypal_order_id,
                   paypal_capture_id,
                   monto,
                   moneda,
                   entorno,
                   estatus,
                   fecha,
                   fecha_confirmacion
               FROM pagos
               WHERE tipo = 'aportacion'
                 AND promocion_id IS NULL";

    if ($filtroEstado === 'todos') {
        $consultaPagos = $mysqli->prepare(
            $campos . "
             ORDER BY fecha DESC, id_pago DESC
             LIMIT ? OFFSET ?"
        );
        $consultaPagos->bind_param('ii', $porPagina, $offset);
    } else {
        $consultaPagos = $mysqli->prepare(
            $campos . "
               AND estatus = ?
             ORDER BY fecha DESC, id_pago DESC
             LIMIT ? OFFSET ?"
        );
        $consultaPagos->bind_param(
            'sii',
            $filtroEstado,
            $porPagina,
            $offset
        );
    }

    $consultaPagos->execute();
    $resultadoPagos = $consultaPagos->get_result();

    while ($pago = $resultadoPagos->fetch_assoc()) {
        $pagos[] = $pago;
    }

    $consultaPagos->close();
} catch (Throwable $error) {
    error_log(
        'Vita Sacra: no se pudo consultar el historial de aportaciones. '
        . $error->getMessage()
    );

    http_response_code(500);
    $consultaDisponible = false;
    $errorConsulta = 'No se pudo cargar el historial de aportaciones. Intenta nuevamente más tarde.';
}

$csrf = generarCSRF();

$etiquetasEstado = [
    'creado' => 'Pendiente',
    'aprobado' => 'Aprobado por PayPal',
    'completado' => 'Completado',
    'cancelado' => 'Cancelado',
    'fallido' => 'Fallido',
    'reembolsado' => 'Reembolsado'
];

$totalPaginas = max(1, (int)ceil($totalRegistros / $porPagina));
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de aportaciones | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .aportaciones-admin {
            max-width: 1200px;
            margin: 2rem auto;
        }

        .aportaciones-resumen-admin {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 1rem;
            margin: 1.25rem 0;
        }

        .aportaciones-resumen-admin article {
            padding: 1rem;
            border: 1px solid currentColor;
            border-radius: 0.5rem;
        }

        .aportaciones-resumen-admin strong {
            display: block;
            margin-top: 0.4rem;
            font-size: 1.35rem;
        }

        .aportaciones-filtro {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 0.75rem;
            margin: 1.25rem 0;
        }

        .aportaciones-tabla-contenedor {
            overflow-x: auto;
        }

        .aportaciones-tabla {
            width: 100%;
            border-collapse: collapse;
        }

        .aportaciones-tabla th,
        .aportaciones-tabla td {
            padding: 0.75rem;
            border-bottom: 1px solid currentColor;
            text-align: left;
            vertical-align: top;
        }

        .aportaciones-identificador {
            overflow-wrap: anywhere;
            font-family: monospace;
            font-size: 0.9rem;
        }

        .aportaciones-paginacion {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.75rem;
            margin-top: 1rem;
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $nombreAdministrador,
        'administrador',
        'pagos',
        $csrf
    );
    ?>

    <main class="contenedor-admin aportaciones-admin">
        <a
            class="boton boton-secundario"
            href="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Dashboards/dashboard_admin.php"
        >
            Volver a administración
        </a>

        <header class="presentacion-admin">
            <h1>Historial de aportaciones</h1>
            <p>
                Esta vista es de consulta. Los estados y las referencias
                provienen de los registros del servidor y no se pueden
                modificar desde aquí.
            </p>
        </header>

        <?php if (!$consultaDisponible): ?>
            <p class="mensaje-error" role="alert">
                <?php echo escaparRevisionAportaciones($errorConsulta); ?>
            </p>
        <?php else: ?>
            <section
                class="aportaciones-resumen-admin"
                aria-label="Resumen de aportaciones completadas"
            >
                <article class="tarjeta">
                    Aportaciones completadas
                    <strong>
                        <?php echo (int)$resumen['cantidad_completada']; ?>
                    </strong>
                </article>

                <article class="tarjeta">
                    Total completado registrado
                    <strong>
                        $<?php
                        echo number_format(
                            (float)$resumen['monto_completado'],
                            2,
                            '.',
                            ','
                        );
                        ?>
                        MXN
                    </strong>
                </article>
            </section>

            <form
                class="tarjeta aportaciones-filtro"
                method="GET"
                action="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Funciones/revisar_aportaciones.php"
            >
                <div>
                    <label for="estado">Filtrar por estado</label>
                    <select id="estado" name="estado">
                        <option
                            value="todos"
                            <?php echo $filtroEstado === 'todos' ? 'selected' : ''; ?>
                        >
                            Todos
                        </option>
                        <?php foreach ($etiquetasEstado as $valor => $etiqueta): ?>
                            <option
                                value="<?php echo escaparRevisionAportaciones($valor); ?>"
                                <?php echo $filtroEstado === $valor ? 'selected' : ''; ?>
                            >
                                <?php echo escaparRevisionAportaciones($etiqueta); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="boton" type="submit">Aplicar filtro</button>
            </form>

            <p>
                <?php echo $totalRegistros; ?>
                registro<?php echo $totalRegistros === 1 ? '' : 's'; ?>
                en este filtro. Solo las operaciones con estado
                <strong>Completado</strong> se incluyen en el total.
            </p>

            <?php if ($pagos === []): ?>
                <section class="tarjeta">
                    <p>No hay aportaciones que coincidan con el filtro.</p>
                </section>
            <?php else: ?>
                <div class="tarjeta aportaciones-tabla-contenedor">
                    <table class="aportaciones-tabla">
                        <thead>
                            <tr>
                                <th scope="col">Fecha</th>
                                <th scope="col">Importe</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Entorno</th>
                                <th scope="col">Orden PayPal</th>
                                <th scope="col">Captura PayPal</th>
                                <th scope="col">Confirmación</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pagos as $pago): ?>
                                <tr>
                                    <td>
                                        <?php
                                        echo escaparRevisionAportaciones(
                                            $pago['fecha']
                                        );
                                        ?>
                                    </td>
                                    <td>
                                        $<?php
                                        echo number_format(
                                            (float)$pago['monto'],
                                            2,
                                            '.',
                                            ','
                                        );
                                        ?>
                                        <?php
                                        echo escaparRevisionAportaciones(
                                            $pago['moneda']
                                        );
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        echo escaparRevisionAportaciones(
                                            $etiquetasEstado[$pago['estatus']]
                                                ?? $pago['estatus']
                                        );
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        echo escaparRevisionAportaciones(
                                            ucfirst($pago['entorno'])
                                        );
                                        ?>
                                    </td>
                                    <td class="aportaciones-identificador">
                                        <?php
                                        echo escaparRevisionAportaciones(
                                            $pago['paypal_order_id']
                                        );
                                        ?>
                                    </td>
                                    <td class="aportaciones-identificador">
                                        <?php if ($pago['paypal_capture_id'] !== null): ?>
                                            <?php
                                            echo escaparRevisionAportaciones(
                                                $pago['paypal_capture_id']
                                            );
                                            ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($pago['fecha_confirmacion'] !== null): ?>
                                            <?php
                                            echo escaparRevisionAportaciones(
                                                $pago['fecha_confirmacion']
                                            );
                                            ?>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <nav
                    class="aportaciones-paginacion"
                    aria-label="Paginación del historial de aportaciones"
                >
                    <?php if ($pagina > 1): ?>
                        <a
                            class="boton boton-secundario"
                            href="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Funciones/revisar_aportaciones.php?estado=<?php echo rawurlencode($filtroEstado); ?>&amp;pagina=<?php echo $pagina - 1; ?>"
                        >
                            Anterior
                        </a>
                    <?php endif; ?>

                    <span>
                        Página <?php echo $pagina; ?>
                        de <?php echo $totalPaginas; ?>
                    </span>

                    <?php if ($pagina < $totalPaginas): ?>
                        <a
                            class="boton boton-secundario"
                            href="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Funciones/revisar_aportaciones.php?estado=<?php echo rawurlencode($filtroEstado); ?>&amp;pagina=<?php echo $pagina + 1; ?>"
                        >
                            Siguiente
                        </a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script src="<?php echo escaparRevisionAportaciones(RUTA_WEB); ?>/Recursos/Scripts/tema.js"></script>
</body>
</html>