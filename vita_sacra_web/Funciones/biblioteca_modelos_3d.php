<?php

require_once __DIR__ . '/../Conexiones/auth.php';
require_once __DIR__ . '/../Conexiones/conexion.php';
require_once __DIR__ . '/componentes/cabecera.php';

$usuario = null;
$rolesActuales = [];

if (isset($_SESSION['id_usr']) && verificarUsuarioActual($mysqli)) {
    $idUsuario = (int)$_SESSION['id_usr'];
    $rolesActuales = obtenerRolesActuales($mysqli);

    $consultaUsuario = $mysqli->prepare(
        "SELECT nom_usr
         FROM usuario
         WHERE id_usr = ?
           AND estatus = 'activo'
         LIMIT 1"
    );
    $consultaUsuario->bind_param('i', $idUsuario);
    $consultaUsuario->execute();
    $usuario = $consultaUsuario->get_result()->fetch_assoc();
    $consultaUsuario->close();

    if (!$usuario) {
        cerrarSesion();
        $rolesActuales = [];
    }
}

$rolCabecera = !$usuario
    ? 'visitante'
    : (
        in_array('administrador', $rolesActuales, true)
            ? 'administrador'
            : (
                in_array('autor', $rolesActuales, true)
                    ? 'autor'
                    : (
                        in_array('anunciante', $rolesActuales, true)
                            ? 'anunciante'
                            : 'visor'
                    )
            )
    );
$nombreCabecera = $usuario
    ? (string)$usuario['nom_usr']
    : 'Invitado';

function escaparBibliotecaModelos($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function urlHttpsBibliotecaModelos($valor): string
{
    if (
        !is_string($valor)
        || trim($valor) === ''
        || strlen($valor) > 1000
        || preg_match('/[\x00-\x20\x7f]/', $valor)
        || !filter_var($valor, FILTER_VALIDATE_URL)
    ) {
        return '';
    }

    $partes = parse_url($valor);

    if (
        !is_array($partes)
        || strtolower((string)($partes['scheme'] ?? '')) !== 'https'
        || empty($partes['host'])
        || isset($partes['user'])
        || isset($partes['pass'])
    ) {
        return '';
    }

    return $valor;
}

function urlImagenBibliotecaModelos($ruta): string
{
    if (!is_string($ruta)) {
        return '';
    }

    $ruta = str_replace('\\', '/', trim($ruta));

    if (
        !preg_match(
            '/\ARecursos\/uploads\/modelos_anatomicos\/[a-f0-9]{40}\.(?:jpg|png|webp)\z/i',
            $ruta
        )
    ) {
        return '';
    }

    return rtrim(RUTA_WEB, '/')
        . '/'
        . implode('/', array_map('rawurlencode', explode('/', $ruta)));
}

$csrf = generarCSRF();
$busquedaRecibida = $_GET['q'] ?? '';
$busqueda = is_string($busquedaRecibida)
    ? trim($busquedaRecibida)
    : '';

if (function_exists('mb_substr')) {
    $busqueda = mb_substr($busqueda, 0, 100, 'UTF-8');
} else {
    $busqueda = substr($busqueda, 0, 100);
}

$modelos = [];
$errorCarga = false;

try {
    $consultaModelos = $mysqli->prepare(
        "SELECT
            r.id_recurso,
            r.titulo,
            r.url AS archivo_modelo,
            r.licencia,
            m.organo,
            m.descripcion,
            m.miniatura_url,
            m.fuente_nombre,
            m.fuente_url,
            m.autor_atribucion,
            m.licencia_url,
            bp.id_blog,
            bp.titulo AS titulo_publicacion,
            c.nombre AS categoria
         FROM blog_publico bp
         INNER JOIN bloques_version b
            ON b.version_id = bp.id_version
           AND b.tipo = 'modelo_3d'
         INNER JOIN recursos r
            ON r.id_recurso = b.recurso_id
           AND r.tipo = 'modelo_3d'
           AND r.estatus = 'aprobado'
         INNER JOIN modelos_anatomicos m
            ON m.id_recurso = r.id_recurso
         LEFT JOIN categorias c
            ON c.id_categoria = bp.categoria_id
         WHERE r.url REGEXP
               '^Recursos/uploads/modelos_anatomicos/[a-fA-F0-9]{40}[.]glb$'
           AND m.organo <> ''
           AND m.descripcion <> ''
           AND m.miniatura_url REGEXP
               '^Recursos/uploads/modelos_anatomicos/[a-fA-F0-9]{40}[.](jpg|png|webp)$'
           AND m.fuente_nombre <> ''
           AND m.fuente_url LIKE 'https://%'
           AND m.autor_atribucion <> ''
           AND m.licencia_url LIKE 'https://%'
           AND r.licencia <> ''
         ORDER BY r.titulo, bp.fecha_publicacion DESC, bp.id_blog DESC"
    );
    $consultaModelos->execute();
    $filasModelos = $consultaModelos
        ->get_result()
        ->fetch_all(MYSQLI_ASSOC);
    $consultaModelos->close();

    foreach ($filasModelos as $fila) {
        $idRecurso = (int)$fila['id_recurso'];

        if (!isset($modelos[$idRecurso])) {
            $modelos[$idRecurso] = [
                'id_recurso' => $idRecurso,
                'titulo' => (string)$fila['titulo'],
                'licencia' => (string)$fila['licencia'],
                'organo' => (string)$fila['organo'],
                'descripcion' => (string)$fila['descripcion'],
                'miniatura_url' => (string)$fila['miniatura_url'],
                'fuente_nombre' => (string)$fila['fuente_nombre'],
                'fuente_url' => (string)$fila['fuente_url'],
                'autor_atribucion' => (string)$fila['autor_atribucion'],
                'licencia_url' => (string)$fila['licencia_url'],
                'publicaciones' => []
            ];
        }

        $idBlog = (int)$fila['id_blog'];
        $modelos[$idRecurso]['publicaciones'][$idBlog] = [
            'id_blog' => $idBlog,
            'titulo' => (string)$fila['titulo_publicacion'],
            'categoria' => (string)($fila['categoria'] ?? '')
        ];
    }

    if ($busqueda !== '') {
        $busquedaNormalizada = function_exists('mb_strtolower')
            ? mb_strtolower($busqueda, 'UTF-8')
            : strtolower($busqueda);

        $modelos = array_filter(
            $modelos,
            static function (array $modelo) use ($busquedaNormalizada): bool {
                $campos = [
                    $modelo['titulo'],
                    $modelo['organo'],
                    $modelo['descripcion'],
                    $modelo['fuente_nombre'],
                    $modelo['autor_atribucion'],
                    $modelo['licencia']
                ];

                foreach ($modelo['publicaciones'] as $publicacion) {
                    $campos[] = $publicacion['titulo'];
                    $campos[] = $publicacion['categoria'];
                }

                $texto = implode(' ', $campos);
                $textoNormalizado = function_exists('mb_strtolower')
                    ? mb_strtolower($texto, 'UTF-8')
                    : strtolower($texto);

                return strpos($textoNormalizado, $busquedaNormalizada) !== false;
            }
        );
    }
} catch (mysqli_sql_exception $error) {
    error_log(
        'Vita Sacra: no se pudo consultar la biblioteca pública de modelos 3D.'
    );
    http_response_code(500);
    $errorCarga = true;
}

$modelos = array_values($modelos);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta
        name="description"
        content="Explora los modelos anatómicos 3D autorizados que forman parte de publicaciones educativas públicas de Vita Sacra."
    >
    <title>Biblioteca anatómica 3D | Vita Sacra</title>
    <link
        rel="stylesheet"
        href="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Recursos/Estilos/styles.css"
    >
    <style>
        .biblioteca-3d {
            width: min(1120px, calc(100% - 32px));
            margin: 32px auto 64px;
        }

        .biblioteca-3d__intro,
        .biblioteca-3d__filtros,
        .biblioteca-3d__tarjeta {
            border: 1px solid var(--bordes);
            border-radius: var(--radio, 16px);
            background: var(--superficie, #fff);
        }

        .biblioteca-3d__intro,
        .biblioteca-3d__filtros {
            padding: clamp(18px, 3vw, 30px);
            margin-bottom: 20px;
        }

        .biblioteca-3d__intro h1 {
            margin-top: 0;
        }

        .biblioteca-3d__aviso {
            padding: 14px 16px;
            border-left: 4px solid var(--azul, #28627b);
            background: var(--azul-claro, #edf5f8);
            border-radius: 8px;
        }

        .biblioteca-3d__formulario {
            display: flex;
            flex-wrap: wrap;
            align-items: end;
            gap: 12px;
        }

        .biblioteca-3d__campo {
            flex: 1 1 280px;
        }

        .biblioteca-3d__campo label {
            display: block;
            margin-bottom: 6px;
            font-weight: 700;
        }

        .biblioteca-3d__campo input {
            width: 100%;
            min-height: 44px;
        }

        .biblioteca-3d__rejilla {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 310px), 1fr));
            gap: 20px;
        }

        .biblioteca-3d__tarjeta {
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .biblioteca-3d__miniatura {
            width: 100%;
            aspect-ratio: 16 / 10;
            object-fit: contain;
            background: var(--fondo, #f3f6f8);
        }

        .biblioteca-3d__contenido {
            display: flex;
            flex: 1;
            flex-direction: column;
            gap: 10px;
            padding: 18px;
        }

        .biblioteca-3d__contenido h2 {
            margin: 0;
            font-size: 1.25rem;
        }

        .biblioteca-3d__dato {
            margin: 0;
            overflow-wrap: anywhere;
        }

        .biblioteca-3d__articulos {
            margin: 0;
            padding-left: 20px;
        }

        .biblioteca-3d__acciones {
            margin-top: auto;
            padding-top: 6px;
        }

        .biblioteca-3d__vacio {
            padding: 24px;
            border: 1px dashed var(--bordes);
            border-radius: 12px;
            text-align: center;
        }

        @media (max-width: 520px) {
            .biblioteca-3d {
                width: min(100% - 20px, 1120px);
                margin-top: 18px;
            }

            .biblioteca-3d__formulario > .boton {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <?php
    vitaSacraRenderCabecera(
        $nombreCabecera,
        $rolCabecera,
        'biblioteca-3d-publica',
        $csrf
    );
    ?>

    <main class="biblioteca-3d">
        <section class="biblioteca-3d__intro">
            <h1>Biblioteca anatómica 3D</h1>
            <p>
                Explora los modelos autorizados que aparecen en publicaciones
                educativas públicas. Abre una publicación para usar el visor
                interactivo y consultar su descripción completa.
            </p>
            <p class="biblioteca-3d__aviso">
                El contenido es educativo; los modelos no sirven para diagnosticar
                ni sustituyen la valoración de un profesional de la salud.
            </p>
        </section>

        <section class="biblioteca-3d__filtros" aria-label="Buscar modelos">
            <form
                class="biblioteca-3d__formulario"
                method="GET"
                action="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Funciones/biblioteca_modelos_3d.php"
            >
                <div class="biblioteca-3d__campo">
                    <label for="buscarModelo">Buscar en la biblioteca</label>
                    <input
                        id="buscarModelo"
                        type="search"
                        name="q"
                        maxlength="100"
                        value="<?php echo escaparBibliotecaModelos($busqueda); ?>"
                        placeholder="Nombre, órgano, autor o publicación"
                    >
                </div>
                <button class="boton" type="submit">Buscar</button>
                <?php if ($busqueda !== ''): ?>
                    <a
                        class="boton boton-secundario"
                        href="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Funciones/biblioteca_modelos_3d.php"
                    >Limpiar búsqueda</a>
                <?php endif; ?>
            </form>
        </section>

        <?php if ($errorCarga): ?>
            <div class="mensaje-error" role="alert">
                No se pudo cargar la biblioteca. Intenta nuevamente más tarde.
            </div>
        <?php elseif ($modelos === []): ?>
            <div class="biblioteca-3d__vacio" role="status">
                <?php if ($busqueda !== ''): ?>
                    No encontramos modelos públicos que coincidan con la búsqueda.
                <?php else: ?>
                    Aún no hay modelos anatómicos asociados a publicaciones públicas.
                    Cuando un artículo aprobado incluya un modelo autorizado,
                    aparecerá aquí.
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p role="status">
                <?php echo count($modelos); ?>
                <?php echo count($modelos) === 1 ? 'modelo disponible' : 'modelos disponibles'; ?>
            </p>

            <section
                class="biblioteca-3d__rejilla"
                aria-label="Modelos anatómicos disponibles"
            >
                <?php foreach ($modelos as $modelo): ?>
                    <?php
                    $miniatura = urlImagenBibliotecaModelos(
                        $modelo['miniatura_url']
                    );
                    $fuente = urlHttpsBibliotecaModelos(
                        $modelo['fuente_url']
                    );
                    $licenciaUrl = urlHttpsBibliotecaModelos(
                        $modelo['licencia_url']
                    );
                    ?>
                    <article class="biblioteca-3d__tarjeta">
                        <?php if ($miniatura !== ''): ?>
                            <img
                                class="biblioteca-3d__miniatura"
                                src="<?php echo escaparBibliotecaModelos($miniatura); ?>"
                                alt="Miniatura de <?php echo escaparBibliotecaModelos($modelo['titulo']); ?>: <?php echo escaparBibliotecaModelos($modelo['descripcion']); ?>"
                                loading="lazy"
                            >
                        <?php endif; ?>

                        <div class="biblioteca-3d__contenido">
                            <h2><?php echo escaparBibliotecaModelos($modelo['titulo']); ?></h2>
                            <p class="biblioteca-3d__dato">
                                <strong>Órgano:</strong>
                                <?php echo escaparBibliotecaModelos(ucfirst($modelo['organo'])); ?>
                            </p>
                            <p class="biblioteca-3d__dato">
                                <?php echo nl2br(escaparBibliotecaModelos($modelo['descripcion'])); ?>
                            </p>
                            <p class="biblioteca-3d__dato">
                                <strong>Autoría:</strong>
                                <?php echo escaparBibliotecaModelos($modelo['autor_atribucion']); ?>
                            </p>
                            <p class="biblioteca-3d__dato">
                                <strong>Fuente:</strong>
                                <?php if ($fuente !== ''): ?>
                                    <a
                                        href="<?php echo escaparBibliotecaModelos($fuente); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    ><?php echo escaparBibliotecaModelos($modelo['fuente_nombre']); ?></a>
                                <?php else: ?>
                                    <?php echo escaparBibliotecaModelos($modelo['fuente_nombre']); ?>
                                <?php endif; ?>
                            </p>
                            <p class="biblioteca-3d__dato">
                                <strong>Licencia:</strong>
                                <?php if ($licenciaUrl !== ''): ?>
                                    <a
                                        href="<?php echo escaparBibliotecaModelos($licenciaUrl); ?>"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    ><?php echo escaparBibliotecaModelos($modelo['licencia']); ?></a>
                                <?php else: ?>
                                    <?php echo escaparBibliotecaModelos($modelo['licencia']); ?>
                                <?php endif; ?>
                            </p>

                            <div>
                                <strong>Disponible en:</strong>
                                <ul class="biblioteca-3d__articulos">
                                    <?php foreach ($modelo['publicaciones'] as $publicacion): ?>
                                        <li>
                                            <a
                                                href="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Funciones/ver_publicacion.php?id=<?php echo (int)$publicacion['id_blog']; ?>"
                                            >
                                                <?php echo escaparBibliotecaModelos($publicacion['titulo']); ?>
                                            </a>
                                            <?php if ($publicacion['categoria'] !== ''): ?>
                                                <span>
                                                    · <?php echo escaparBibliotecaModelos($publicacion['categoria']); ?>
                                                </span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <div class="biblioteca-3d__acciones">
                                <?php
                                $primeraPublicacion = reset(
                                    $modelo['publicaciones']
                                );
                                ?>
                                <?php if (is_array($primeraPublicacion)): ?>
                                    <a
                                        class="boton"
                                        href="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Funciones/ver_publicacion.php?id=<?php echo (int)$primeraPublicacion['id_blog']; ?>"
                                    >Ver modelo en la publicación</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <footer class="pie-visor">
        <p>Vita Sacra · Educación y divulgación responsable en salud.</p>
        <p>
            La biblioteca solo incluye modelos vinculados a contenido público
            aprobado.
        </p>
    </footer>

    <script
        src="<?php echo escaparBibliotecaModelos(RUTA_WEB); ?>/Recursos/Scripts/tema.js"
        defer
    ></script>
</body>
</html>