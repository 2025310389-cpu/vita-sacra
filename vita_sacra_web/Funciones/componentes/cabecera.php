<?php

function vitaSacraEscaparCabecera($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function vitaSacraRenderCabecera(
    string $nombreUsuario,
    string $rol,
    string $paginaActual,
    string $csrf
): void {
    $base = rtrim(RUTA_WEB, '/');
    $idPreferencias = isset($_SESSION['id_usr'])
        ? (string)(int)$_SESSION['id_usr']
        : '';
    $correoPreferencias = isset($_SESSION['mail'])
        ? hash('sha256', strtolower(trim((string)$_SESSION['mail'])))
        : '';

    $menus = [
        'administrador' => [
            ['id' => 'inicio', 'texto' => 'Administración', 'ruta' => '/Dashboards/dashboard_admin.php'],
            ['id' => 'crear', 'texto' => 'Crear publicación', 'ruta' => '/Funciones/publicaciones.php'],
            ['id' => 'usuarios', 'texto' => 'Usuarios y roles', 'ruta' => '/Funciones/gestionar_usuarios.php'],
            ['id' => 'solicitudes-rol', 'texto' => 'Solicitudes de rol', 'ruta' => '/Funciones/revisar_solicitudes_rol.php'],
            ['id' => 'revision', 'texto' => 'Revisión editorial', 'ruta' => '/Funciones/revisar_publicaciones.php'],
            ['id' => 'biblioteca-3d', 'texto' => 'Biblioteca anatómica 3D', 'ruta' => '/Funciones/gestionar_modelos_3d.php'],
            ['id' => 'biblioteca-3d-publica', 'texto' => 'Catálogo 3D público', 'ruta' => '/Funciones/biblioteca_modelos_3d.php'],
            ['id' => 'comentarios', 'texto' => 'Comentarios', 'ruta' => '/Funciones/moderar_comentarios.php'],
            ['id' => 'terminos-moderacion', 'texto' => 'Términos de moderación', 'ruta' => '/Funciones/gestionar_terminos_moderacion.php'],
            ['id' => 'reportes', 'texto' => 'Reportes', 'ruta' => '/Funciones/gestionar_reportes.php'],
            ['id' => 'gestionar', 'texto' => 'Publicaciones', 'ruta' => '/Funciones/gestionar_publicaciones.php'],
            ['id' => 'directorio', 'texto' => 'Directorio', 'ruta' => '/Funciones/establecimientos.php'],
            ['id' => 'pagos', 'texto' => 'Aportaciones', 'ruta' => '/Funciones/revisar_aportaciones.php'],
            ['id' => 'promociones', 'texto' => 'Revisión de promociones', 'ruta' => '/Funciones/revisar_promociones.php']
        ],
        'autor' => [
            ['id' => 'inicio', 'texto' => 'Mi panel', 'ruta' => '/Dashboards/dashboard_autor.php'],
            ['id' => 'crear', 'texto' => 'Crear borrador', 'ruta' => '/Funciones/publicaciones.php'],
            ['id' => 'gestionar', 'texto' => 'Mis publicaciones', 'ruta' => '/Funciones/gestionar_publicaciones.php'],
            ['id' => 'solicitar-rol', 'texto' => 'Solicitar rol', 'ruta' => '/Funciones/solicitar_rol.php'],
            ['id' => 'visor', 'texto' => 'Explorar', 'ruta' => '/Dashboards/dashboard_visor.php'],
            ['id' => 'directorio', 'texto' => 'Directorio', 'ruta' => '/Funciones/establecimientos.php'],
            ['id' => 'biblioteca-3d-publica', 'texto' => 'Modelos anatómicos', 'ruta' => '/Funciones/biblioteca_modelos_3d.php']
        ],
        'anunciante' => [
            ['id' => 'inicio', 'texto' => 'Inicio', 'ruta' => '/Dashboards/dashboard_visor.php'],
            ['id' => 'categorias', 'texto' => 'Categorías', 'ruta' => '#categorias'],
            ['id' => 'publicaciones', 'texto' => 'Publicaciones', 'ruta' => '#publicaciones'],
            ['id' => 'directorio', 'texto' => 'Directorio', 'ruta' => '/Funciones/establecimientos.php'],
            ['id' => 'biblioteca-3d-publica', 'texto' => 'Modelos anatómicos', 'ruta' => '/Funciones/biblioteca_modelos_3d.php'],
            ['id' => 'promociones', 'texto' => 'Mis promociones', 'ruta' => '/Funciones/mis_promociones.php']
        ],
        'visor' => [
            ['id' => 'inicio', 'texto' => 'Inicio', 'ruta' => '/Dashboards/dashboard_visor.php'],
            ['id' => 'categorias', 'texto' => 'Categorías', 'ruta' => '#categorias'],
            ['id' => 'publicaciones', 'texto' => 'Publicaciones', 'ruta' => '#publicaciones'],
            ['id' => 'directorio', 'texto' => 'Directorio', 'ruta' => '/Funciones/establecimientos.php'],
            ['id' => 'biblioteca-3d-publica', 'texto' => 'Modelos anatómicos', 'ruta' => '/Funciones/biblioteca_modelos_3d.php'],
            ['id' => 'solicitar-rol', 'texto' => 'Solicitar rol', 'ruta' => '/Funciones/solicitar_rol.php']
        ],
        'visitante' => [
            ['id' => 'inicio', 'texto' => 'Inicio', 'ruta' => '/Dashboards/dashboard_visor.php'],
            ['id' => 'categorias', 'texto' => 'Categorías', 'ruta' => '#categorias'],
            ['id' => 'publicaciones', 'texto' => 'Publicaciones', 'ruta' => '#publicaciones'],
            ['id' => 'directorio', 'texto' => 'Directorio', 'ruta' => '/Funciones/establecimientos.php'],
            ['id' => 'biblioteca-3d-publica', 'texto' => 'Modelos anatómicos', 'ruta' => '/Funciones/biblioteca_modelos_3d.php']
        ]
    ];

    if (!isset($menus[$rol])) {
        throw new InvalidArgumentException(
            'Rol de navegación no reconocido.'
        );
    }

    $enlaceAportaciones = [
        'id' => 'aportaciones',
        'texto' => 'Aportar',
        'ruta' => '/Funciones/aportaciones.php'
    ];

    foreach (['autor', 'anunciante', 'visor', 'visitante'] as $rolPublico) {
        $menus[$rolPublico][] = $enlaceAportaciones;
    }

    $etiquetasRol = [
        'administrador' => 'Administrador',
        'autor' => 'Autor',
        'anunciante' => 'Anunciante',
        'visor' => 'Lector',
        'visitante' => 'Explorando como visitante'
    ];

    $logo = $base . '/Recursos/Vita_Sacra/vita_sacra_logo.png';
    $esVisitante = $rol === 'visitante';
    ?>
    <header
        class="cabecera-global"
        data-preferencias-usuario="<?php echo vitaSacraEscaparCabecera($idPreferencias); ?>"
        data-preferencias-correo-hash="<?php echo vitaSacraEscaparCabecera($correoPreferencias); ?>"
    >
        <a
            class="marca-global"
            href="<?php echo vitaSacraEscaparCabecera($base . '/Dashboards/dashboard_visor.php'); ?>"
            aria-label="Vita Sacra, ir al inicio"
        >
            <img
                src="<?php echo vitaSacraEscaparCabecera($logo); ?>"
                alt="Vita Sacra"
                width="130"
                height="86"
            >
        </a>

        <nav class="navegacion-global" aria-label="Navegación principal">
            <?php foreach ($menus[$rol] as $elemento): ?>
                <a
                    href="<?php echo vitaSacraEscaparCabecera($base . $elemento['ruta']); ?>"
                    <?php if ($paginaActual === $elemento['id']): ?>
                        class="activo"
                        aria-current="page"
                    <?php endif; ?>
                >
                    <?php echo vitaSacraEscaparCabecera($elemento['texto']); ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="acciones-global">
            <?php if ($esVisitante): ?>
                <div class="identidad-global identidad-visitante">
                    <span class="nombre-global">
                        <?php echo vitaSacraEscaparCabecera($nombreUsuario); ?>
                    </span>
                    <span class="rol-global">
                        <?php echo vitaSacraEscaparCabecera($etiquetasRol[$rol]); ?>
                    </span>
                </div>

                <a
                    class="boton boton-secundario"
                    href="<?php echo vitaSacraEscaparCabecera($base . '/Funciones/login.php'); ?>"
                >
                    Iniciar sesión
                </a>
                <a
                    class="boton"
                    href="<?php echo vitaSacraEscaparCabecera($base . '/Funciones/registro.php'); ?>"
                >
                    Crear cuenta
                </a>
            <?php else: ?>
                <div class="menu-cuenta-global">
                    <button
                        type="button"
                        class="identidad-global resumen-cuenta-global"
                        id="abrir-menu-cuenta"
                        aria-haspopup="dialog"
                        aria-controls="menu-cuenta-dialog"
                    >
                        <span class="nombre-global">
                            <?php echo vitaSacraEscaparCabecera($nombreUsuario); ?>
                        </span>
                        <span class="rol-global">
                            <?php echo vitaSacraEscaparCabecera($etiquetasRol[$rol]); ?>
                        </span>
                    </button>

                    <dialog class="panel-cuenta-global" id="menu-cuenta-dialog" aria-labelledby="titulo-menu-cuenta">
                        <div class="encabezado-panel-cuenta">
                            <h2 id="titulo-menu-cuenta">Mi cuenta y accesibilidad</h2>
                            <button type="button" class="cerrar-panel-cuenta" id="cerrar-menu-cuenta" aria-label="Cerrar menú de cuenta">×</button>
                        </div>
                        <div class="datos-cuenta-global">
                            <strong>
                                <?php echo vitaSacraEscaparCabecera($nombreUsuario); ?>
                            </strong>
                            <span>
                                <?php echo vitaSacraEscaparCabecera($etiquetasRol[$rol]); ?>
                            </span>
                        </div>

                        <div class="panel-accesibilidad-cuenta" aria-label="Preferencias de apariencia y voz">
                            <button type="button" id="cambiarTema" data-tema aria-pressed="false">Modo oscuro</button>
                            <button type="button" data-accesibilidad="daltonico" aria-pressed="false">Tema daltonismo</button>
                            <button type="button" data-accesibilidad="contraste" aria-pressed="false">Alto contraste</button>
                            <button type="button" data-accesibilidad="texto-normal" aria-pressed="true">Texto normal</button>
                            <button type="button" data-accesibilidad="texto-grande" aria-pressed="false">Texto grande</button>
                            <button type="button" data-accesibilidad="texto-muy-grande" aria-pressed="false">Texto muy grande</button>
                            <button type="button" data-accesibilidad="lectura" aria-pressed="false">Lectura en voz alta</button>
                            <button type="button" data-accesibilidad="dictado" aria-pressed="false">Dictado por voz</button>
                            <button type="button" data-accesibilidad="ocular" aria-pressed="false">
                                Activar seguimiento ocular
                            </button>
                            <p class="estado-ocular" role="status" aria-live="polite">Seguimiento desactivado.</p>
                        </div>

                        <a
                            class="boton boton-secundario"
                            href="<?php echo vitaSacraEscaparCabecera($base . '/Funciones/gestionar_passkeys.php'); ?>"
                        >
                            Administrar passkeys
                        </a>

                        <?php if ($rol === 'autor'): ?>
                            <a
                                class="boton boton-secundario"
                                href="<?php echo vitaSacraEscaparCabecera($base . '/Funciones/configurar_enlace_apoyo.php'); ?>"
                            >
                                Configurar apoyo externo
                            </a>
                        <?php endif; ?>

                        <form
                            action="<?php echo vitaSacraEscaparCabecera($base . '/Conexiones/cerrar_sesion.php'); ?>"
                            method="POST"
                        >
                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo vitaSacraEscaparCabecera($csrf); ?>"
                            >
                            <button type="submit" class="boton-cerrar-sesion">
                                Cerrar sesión
                            </button>
                        </form>
                    </dialog>
                </div>
            <?php endif; ?>
        </div>
    </header>
    <?php
}