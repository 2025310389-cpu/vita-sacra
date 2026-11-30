-- ============================================================
-- VITA SACRA 1.0.0 - ARCA
-- Base de datos compartida para web y movil
-- MariaDB 12.3.2
-- Version revisada para Aplicaciones Web y Moviles
-- ============================================================

create database `VitaSacra_blog_db`
character set utf8mb4
collate utf8mb4_unicode_ci;

use `VitaSacra_blog_db`;

-- ============================================================
-- 1. IDENTIDAD, USUARIOS Y AUTORIZACION
-- ============================================================

create table roles (
    id_rol int auto_increment primary key,
    nombre varchar(40) not null unique
) engine=innodb;

insert into roles (id_rol, nombre)
values
    (1, 'usuario'),
    (2, 'autor'),
    (3, 'administrador'),
    (4, 'anunciante');

-- tip_usu representa exclusivamente el rol principal.
-- Los roles adicionales se registran en usuario_roles.

create table usuario (
    id_usr int auto_increment primary key,
    nom_usr varchar(100) not null,
    mail varchar(150) not null unique,
    pass varchar(255) not null,
    dir_usr varchar(255) null,
    tip_usu int not null default 1,
    estatus enum('activo', 'suspendido', 'inactivo')
        not null default 'activo',
    fecha_registro datetime not null default current_timestamp,
    foreign key (tip_usu) references roles(id_rol)
) engine=innodb;

-- Esta tabla contiene solamente roles adicionales.
-- El rol principal no debe repetirse aqui.

create table usuario_roles (
    usr_id int not null,
    rol_id int not null,
    asignado_por int null,
    fecha datetime not null default current_timestamp,
    primary key (usr_id, rol_id),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (rol_id) references roles(id_rol),
    foreign key (asignado_por) references usuario(id_usr)
) engine=innodb;

create table solicitudes_rol (
    id_solicitud int auto_increment primary key,
    usr_id int not null,
    rol_id int not null,
    motivo text not null,
    estatus enum('pendiente', 'aprobada', 'rechazada')
        not null default 'pendiente',
    revisado_por int null,
    observacion text null,
    fecha datetime not null default current_timestamp,
    fecha_revision datetime null,
    foreign key (usr_id) references usuario(id_usr),
    foreign key (rol_id) references roles(id_rol),
    foreign key (revisado_por) references usuario(id_usr)
) engine=innodb;

create table historial_roles (
    id_cambio int auto_increment primary key,
    usr_id int not null,
    rol_id int not null,
    accion enum('asignar', 'revocar') not null,
    administrador_id int not null,
    fecha datetime not null default current_timestamp,
    foreign key (usr_id) references usuario(id_usr),
    foreign key (rol_id) references roles(id_rol),
    foreign key (administrador_id) references usuario(id_usr)
) engine=innodb;

create table recuperacion_cuenta (
    id_recuperacion int auto_increment primary key,
    usr_id int not null,
    token_hash char(64) not null unique,
    vence_en datetime not null,
    usado_en datetime null,
    foreign key (usr_id) references usuario(id_usr)
) engine=innodb;

create table passkeys (
    id_passkey int auto_increment primary key,
    usr_id int not null,
    credencial_id varbinary(1024) not null,
    credencial_hash binary(32) not null unique,
    clave_publica blob not null,
    contador bigint unsigned not null default 0,
    fecha datetime not null default current_timestamp,
    foreign key (usr_id) references usuario(id_usr)
) engine=innodb;

-- ============================================================
-- 2. CATEGORIAS, ETIQUETAS Y PUBLICACIONES
-- ============================================================

create table categorias (
    id_categoria int auto_increment primary key,
    nombre varchar(100) not null unique,
    descripcion varchar(255) null,
    activa boolean not null default true
) engine=innodb;

create table etiquetas (
    id_etiqueta int auto_increment primary key,
    nombre varchar(80) not null unique
) engine=innodb;

create table plantillas (
    id_plantilla int auto_increment primary key,
    nombre varchar(50) not null unique,
    descripcion varchar(255) null
) engine=innodb;

insert into plantillas (id_plantilla, nombre)
values
    (1, 'clasica'),
    (2, 'divulgativa'),
    (3, 'visual');

create table blog (
    id_blog int auto_increment primary key,
    usr_id int not null,
    categoria_id int not null,
    plantilla_id int not null default 1,
    titulo varchar(200) not null,
    `desc` varchar(500) null,
    img varchar(255) null,
    slug varchar(220) not null unique,
    tipo enum(
        'articulo',
        'ficha_medicamento',
        'ficha_producto'
    ) not null default 'articulo',
    estatus enum(
        'borrador',
        'revision',
        'correccion',
        'rechazado',
        'publicado',
        'oculto'
    ) not null default 'borrador',
    version_publica int null,
    fecha_creacion datetime not null default current_timestamp,
    fecha_publicacion datetime null,
    foreign key (usr_id) references usuario(id_usr),
    foreign key (categoria_id) references categorias(id_categoria),
    foreign key (plantilla_id) references plantillas(id_plantilla),
    index idx_blog_estado (estatus, fecha_publicacion),
    index idx_blog_categoria (categoria_id, estatus),
    fulltext key ft_blog (titulo, `desc`)
) engine=innodb;

create table blog_etiquetas (
    blog_id int not null,
    etiqueta_id int not null,
    primary key (blog_id, etiqueta_id),
    foreign key (blog_id) references blog(id_blog),
    foreign key (etiqueta_id) references etiquetas(id_etiqueta)
) engine=innodb;

create table versiones_blog (
    id_version int auto_increment primary key,
    blog_id int not null,
    numero int not null,
    advertencia text null,
    fecha datetime not null default current_timestamp,
    unique key uq_blog_numero (blog_id, numero),
    foreign key (blog_id) references blog(id_blog)
) engine=innodb;

alter table blog
add constraint fk_blog_version_publica
foreign key (id_blog, version_publica)
references versiones_blog(blog_id, numero);

create table revisiones_blog (
    id_revision int auto_increment primary key,
    version_id int not null,
    administrador_id int not null,
    decision enum(
        'aprobada',
        'correccion',
        'rechazada',
        'oculta'
    ) not null,
    observacion text null,
    fecha datetime not null default current_timestamp,
    foreign key (version_id) references versiones_blog(id_version),
    foreign key (administrador_id) references usuario(id_usr)
) engine=innodb;

create table fuentes (
    id_fuente int auto_increment primary key,
    titulo varchar(255) not null,
    autor varchar(255) null,
    url varchar(1000) null,
    anio smallint unsigned null
) engine=innodb;

create table version_fuentes (
    version_id int not null,
    fuente_id int not null,
    primary key (version_id, fuente_id),
    foreign key (version_id) references versiones_blog(id_version),
    foreign key (fuente_id) references fuentes(id_fuente)
) engine=innodb;

-- ============================================================
-- 3. RECURSOS MULTIMEDIA Y MODELOS 3D
-- ============================================================

create table recursos (
    id_recurso int auto_increment primary key,
    usr_id int not null,
    tipo enum(
        'imagen',
        'pdf',
        'video',
        'gif',
        'sticker',
        'modelo_3d'
    ) not null,
    url varchar(1000) not null,
    mime varchar(100) null,
    titulo varchar(180) null,
    licencia varchar(200) null,
    procedencia varchar(500) null,
    estatus enum(
        'pendiente',
        'aprobado',
        'rechazado',
        'oculto'
    ) not null default 'pendiente',
    revisado_por int null,
    fecha_revision datetime null,
    fecha datetime not null default current_timestamp,
    foreign key (usr_id) references usuario(id_usr),
    foreign key (revisado_por) references usuario(id_usr)
) engine=innodb;

create table bloques_version (
    id_bloque int auto_increment primary key,
    version_id int not null,
    orden smallint unsigned not null,
    tipo enum(
        'titulo',
        'parrafo',
        'lista',
        'cita',
        'imagen',
        'video',
        'modelo_3d'
    ) not null,
    contenido text null,
    recurso_id int null,
    unique key uq_bloque_orden (version_id, orden),
    foreign key (version_id) references versiones_blog(id_version),
    foreign key (recurso_id) references recursos(id_recurso)
) engine=innodb;

create table version_recursos (
    version_id int not null,
    recurso_id int not null,
    orden smallint unsigned not null default 0,
    primary key (version_id, recurso_id),
    foreign key (version_id) references versiones_blog(id_version),
    foreign key (recurso_id) references recursos(id_recurso)
) engine=innodb;

-- ============================================================
-- 4. COMENTARIOS E INTERACCION COMUNITARIA
-- ============================================================

create table comentarios (
    id_com int auto_increment primary key,
    comentario text not null,
    fecha datetime not null default current_timestamp,
    estatus int not null default 1,
    usr_id int not null,
    blog_id int not null,
    com_padre_id int null,
    foreign key (usr_id) references usuario(id_usr),
    foreign key (blog_id) references blog(id_blog),
    unique key uq_com_blog (id_com, blog_id),
    foreign key (com_padre_id, blog_id)
        references comentarios(id_com, blog_id),
    check (estatus in (0, 1, 2, 3)),
    index idx_comentarios_blog (blog_id, estatus, fecha)
) engine=innodb;

create table comentario_recursos (
    com_id int not null,
    recurso_id int not null,
    primary key (com_id, recurso_id),
    foreign key (com_id) references comentarios(id_com),
    foreign key (recurso_id) references recursos(id_recurso)
) engine=innodb;

create table valoraciones (
    usr_id int not null,
    blog_id int not null,
    estrellas tinyint not null,
    primary key (usr_id, blog_id),
    check (estrellas between 1 and 5),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (blog_id) references blog(id_blog)
) engine=innodb;

create table guardados (
    usr_id int not null,
    blog_id int not null,
    fecha datetime not null default current_timestamp,
    primary key (usr_id, blog_id),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (blog_id) references blog(id_blog)
) engine=innodb;

create table intereses (
    usr_id int not null,
    categoria_id int not null,
    primary key (usr_id, categoria_id),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (categoria_id) references categorias(id_categoria)
) engine=innodb;

create table preferencias (
    usr_id int primary key,
    tema enum('claro', 'oscuro', 'automatico')
        not null default 'automatico',
    foreign key (usr_id) references usuario(id_usr)
) engine=innodb;

create table reportes (
    id_reporte int auto_increment primary key,
    usr_id int not null,
    blog_id int null,
    com_id int null,
    motivo varchar(255) not null,
    estatus enum(
        'pendiente',
        'resuelto',
        'descartado'
    ) not null default 'pendiente',
    administrador_id int null,
    resolucion text null,
    fecha datetime not null default current_timestamp,
    check ((blog_id is not null) <> (com_id is not null)),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (blog_id) references blog(id_blog),
    foreign key (com_id) references comentarios(id_com),
    foreign key (administrador_id) references usuario(id_usr)
) engine=innodb;

create table terminos_moderacion (
    id_termino int auto_increment primary key,
    expresion varchar(150) not null unique,
    accion enum(
        'marcar',
        'censurar',
        'bloquear'
    ) not null default 'marcar',
    activo boolean not null default true
) engine=innodb;

create table evaluaciones_moderacion (
    id_evaluacion int auto_increment primary key,
    com_id int null,
    version_id int null,
    resultado enum(
        'limpio',
        'marcado',
        'censurado',
        'bloqueado'
    ) not null,
    detalle varchar(500) null,
    fecha datetime not null default current_timestamp,
    check ((com_id is not null) <> (version_id is not null)),
    foreign key (com_id) references comentarios(id_com),
    foreign key (version_id) references versiones_blog(id_version)
) engine=innodb;

-- ============================================================
-- 5. ESTABLECIMIENTOS, PROMOCIONES Y PAGOS
-- ============================================================

create table establecimientos (
    id_establecimiento int auto_increment primary key,
    solicitante_id int not null,
    nombre varchar(180) not null,
    tipo varchar(80) not null,
    descripcion text null,
    direccion varchar(300) not null,
    latitud decimal(10,7) null,
    longitud decimal(10,7) null,
    telefono varchar(30) null,
    sitio_web varchar(500) null,
    estatus enum(
        'pendiente',
        'aprobado',
        'rechazado',
        'oculto'
    ) not null default 'pendiente',
    administrador_id int null,
    fecha_revision datetime null,
    foreign key (solicitante_id) references usuario(id_usr),
    foreign key (administrador_id) references usuario(id_usr),
    check (latitud is null or latitud between -90 and 90),
    check (longitud is null or longitud between -180 and 180)
) engine=innodb;

create table espacios_promocionales (
    id_espacio int auto_increment primary key,
    nombre varchar(100) not null unique,
    precio decimal(10,2) not null,
    dias smallint unsigned not null,
    activo boolean not null default true,
    check (precio >= 0 and dias > 0)
) engine=innodb;

create table promociones (
    id_promocion int auto_increment primary key,
    anunciante_id int not null,
    establecimiento_id int null,
    espacio_id int not null,
    recurso_id int null,
    titulo varchar(150) not null,
    url_destino varchar(1000) null,
    estatus enum(
        'pendiente',
        'aprobada',
        'rechazada',
        'activa',
        'finalizada'
    ) not null default 'pendiente',
    administrador_id int null,
    fecha_inicio datetime null,
    fecha_fin datetime null,
    foreign key (anunciante_id) references usuario(id_usr),
    foreign key (establecimiento_id)
        references establecimientos(id_establecimiento),
    foreign key (espacio_id)
        references espacios_promocionales(id_espacio),
    foreign key (recurso_id) references recursos(id_recurso),
    foreign key (administrador_id) references usuario(id_usr),
    check (
        fecha_fin is null
        or fecha_inicio is null
        or fecha_fin > fecha_inicio
    )
) engine=innodb;

-- PayPal se utiliza para aportaciones y promociones.
-- No se registran compras de medicamentos.
-- Los identificadores de orden y captura son unicos.
-- Un pago completado requiere captura y fecha confirmada.

create table pagos (
    id_pago int auto_increment primary key,
    usr_id int not null,
    promocion_id int null,
    tipo enum('aportacion', 'promocion') not null,
    paypal_order_id varchar(150) not null unique,
    paypal_capture_id varchar(150) null unique,
    monto decimal(10,2) not null,
    moneda char(3) not null default 'MXN',
    entorno enum('sandbox', 'produccion')
        not null default 'sandbox',
    estatus enum(
        'creado',
        'aprobado',
        'completado',
        'cancelado',
        'fallido',
        'reembolsado'
    ) not null default 'creado',
    fecha datetime not null default current_timestamp,
    fecha_confirmacion datetime null,
    fecha_actualizacion datetime not null
        default current_timestamp
        on update current_timestamp,
    check (monto > 0),
    check (
        (tipo = 'aportacion' and promocion_id is null)
        or
        (tipo = 'promocion' and promocion_id is not null)
    ),
    check (
        estatus not in ('completado', 'reembolsado')
        or (
            paypal_capture_id is not null
            and fecha_confirmacion is not null
        )
    ),
    foreign key (usr_id) references usuario(id_usr),
    foreign key (promocion_id) references promociones(id_promocion),
    index idx_pagos_usuario (usr_id, fecha),
    index idx_pagos_estado (estatus, fecha)
) engine=innodb;

-- Los eventos de PayPal permiten registrar notificaciones.
-- paypal_event_id evita procesar dos veces el mismo evento.
-- La autenticidad de cada webhook se verifica desde PHP.

create table eventos_pago (
    id_evento bigint auto_increment primary key,
    paypal_event_id varchar(150) not null unique,
    pago_id int null,
    tipo_evento varchar(120) not null,
    recibido_en datetime not null default current_timestamp,
    procesado_en datetime null,
    resultado enum(
        'pendiente',
        'procesado',
        'ignorado',
        'error'
    ) not null default 'pendiente',
    foreign key (pago_id) references pagos(id_pago),
    index idx_eventos_estado (resultado, recibido_en)
) engine=innodb;

-- ============================================================
-- 6. VISTAS DE CONSULTA PUBLICA
-- ============================================================

create or replace view blog_publico as
select
    b.id_blog,
    b.usr_id,
    b.categoria_id,
    b.titulo,
    b.`desc`,
    b.img,
    b.slug,
    b.tipo,
    b.fecha_publicacion,
    v.advertencia,
    v.id_version
from blog b
join versiones_blog v
    on v.blog_id = b.id_blog
    and v.numero = b.version_publica
where b.estatus = 'publicado';

create or replace view comentarios_publicos as
select
    c.id_com,
    c.blog_id,
    c.usr_id,
    c.comentario,
    c.fecha,
    c.com_padre_id
from comentarios c
join blog b
    on b.id_blog = c.blog_id
where c.estatus = 1
and b.estatus = 'publicado';

create or replace view establecimientos_publicos as
select
    id_establecimiento,
    nombre,
    tipo,
    descripcion,
    direccion,
    latitud,
    longitud,
    telefono,
    sitio_web
from establecimientos
where estatus = 'aprobado';

-- ============================================================
-- 7. VALIDACION DE ROLES PRINCIPALES Y ADICIONALES
-- ============================================================

-- Los siguientes triggers impiden repetir el rol principal
-- dentro de la tabla de roles adicionales.
-- Tambien impiden cambiar el rol principal a uno que
-- ya este registrado como adicional.

delimiter $$

create trigger validar_usuario_rol_insert
before insert on usuario_roles
for each row
begin
    declare rol_principal int;

    select tip_usu
    into rol_principal
    from usuario
    where id_usr = new.usr_id;

    if new.rol_id = rol_principal then
        signal sqlstate '45000'
        set message_text =
            'El rol adicional no puede ser el rol principal';
    end if;
end$$

create trigger validar_usuario_rol_update
before update on usuario_roles
for each row
begin
    declare rol_principal int;

    select tip_usu
    into rol_principal
    from usuario
    where id_usr = new.usr_id;

    if new.rol_id = rol_principal then
        signal sqlstate '45000'
        set message_text =
            'El rol adicional no puede ser el rol principal';
    end if;
end$$

create trigger validar_rol_principal_update
before update on usuario
for each row
begin
    if new.tip_usu <> old.tip_usu then
        if exists (
            select 1
            from usuario_roles
            where usr_id = new.id_usr
            and rol_id = new.tip_usu
        ) then
            signal sqlstate '45000'
            set message_text =
                'El nuevo rol principal ya existe como adicional';
        end if;
    end if;
end$$

delimiter ;

MariaDB [vitasacra_blog_db]> CREATE TABLE intentos_login (
    ->     id_intento INT AUTO_INCREMENT PRIMARY KEY,
    ->     clave VARCHAR(64) NOT NULL UNIQUE,
    ->     intentos INT NOT NULL DEFAULT 0,
    ->     bloqueado_hasta DATETIME NULL,
    ->     actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ->         ON UPDATE CURRENT_TIMESTAMP
    -> ) ENGINE=InnoDB;
ERROR 2006 (HY000): Server has gone away
No connection. Trying to reconnect...
Connection id:    4
Current database: vitasacra_blog_db

Query OK, 0 rows affected (0.156 sec)

MariaDB [vitasacra_blog_db]> ALTER TABLE usuario
    -> ADD COLUMN version_sesion INT NOT NULL DEFAULT 1;
Query OK, 0 rows affected (0.041 sec)
Records: 0  Duplicates: 0  Warnings: 0

MariaDB [vitasacra_blog_db]> CREATE TABLE recuperacion_password (
    ->     id_recuperacion INT AUTO_INCREMENT PRIMARY KEY,
    ->     usr_id INT NOT NULL,
    ->     token_hash CHAR(64) NOT NULL UNIQUE,
    ->     expira_en DATETIME NOT NULL,
    ->     utilizado TINYINT(1) NOT NULL DEFAULT 0,
    ->     creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ->
    ->     FOREIGN KEY (usr_id)
    ->         REFERENCES usuario(id_usr)
    ->         ON DELETE CASCADE
    -> ) ENGINE=InnoDB;
Query OK, 0 rows affected (0.018 sec)

MariaDB [vitasacra_blog_db]> CREATE TABLE IF NOT EXISTS intentos_login (
    ->     id_intento INT AUTO_INCREMENT PRIMARY KEY,
    ->     clave VARCHAR(64) NOT NULL UNIQUE,
    ->     intentos INT NOT NULL DEFAULT 0,
    ->     bloqueado_hasta DATETIME NULL,
    ->     actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ->         ON UPDATE CURRENT_TIMESTAMP
    -> ) ENGINE=InnoDB;
Query OK, 0 rows affected, 1 warning (0.002 sec)

MariaDB [vitasacra_blog_db]>


-- ============================================================
-- 8. COMPROBACION DE LA BASE DE DATOS
-- ============================================================

select database() as base_datos_actual;

select count(*) as total_tablas
from information_schema.tables
where table_schema = 'VitaSacra_blog_db'
and table_type = 'BASE TABLE';

select count(*) as total_vistas
from information_schema.views
where table_schema = 'VitaSacra_blog_db';

select count(*) as total_triggers
from information_schema.triggers
where trigger_schema = 'VitaSacra_blog_db';

show tables;

show triggers;

select id_rol, nombre
from roles
order by id_rol;

select id_plantilla, nombre
from plantillas
order by id_plantilla;

-- ============================================================
-- CREDENCIALES PARA ACCESO BIOMETRICO
-- ============================================================

CREATE TABLE credenciales_biometricas (
    id_credencial BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usr INT NOT NULL,
    id_dispositivo VARCHAR(128) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_ultimo_uso TIMESTAMP NULL DEFAULT NULL,

    UNIQUE KEY uq_usuario_dispositivo (
        id_usr,
        id_dispositivo
    ),

    INDEX idx_credencial_usuario (id_usr)
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;

USE VitaSacra_blog_db;

SHOW COLUMNS FROM usuario LIKE 'version_sesion';
SHOW COLUMNS FROM usuario LIKE 'correo_verificado';

SHOW TABLES LIKE 'sesiones_auth';
SHOW TABLES LIKE 'verificaciones_email';
SHOW TABLES LIKE 'recuperacion_cuenta';

USE VitaSacra_blog_db;

ALTER TABLE usuario
    ADD COLUMN IF NOT EXISTS version_sesion INT UNSIGNED NOT NULL DEFAULT 1;

ALTER TABLE usuario
    ADD COLUMN IF NOT EXISTS correo_verificado TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS sesiones_auth (
    id_sesion CHAR(36) NOT NULL PRIMARY KEY,
    usr_id INT NOT NULL,
    refresh_token_hash CHAR(64) NOT NULL UNIQUE,
    id_dispositivo VARCHAR(128) NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_en DATETIME NOT NULL,
    revocada_en DATETIME NULL,
    ultimo_uso DATETIME NULL,
    CONSTRAINT fk_sesiones_auth_usuario
        FOREIGN KEY (usr_id) REFERENCES usuario(id_usr)
        ON DELETE CASCADE,
    INDEX idx_sesiones_auth_usuario (usr_id),
    INDEX idx_sesiones_auth_expira (expira_en)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS verificaciones_email (
    id_verificacion BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usr_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expira_en DATETIME NOT NULL,
    usada_en DATETIME NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_verificaciones_email_usuario
        FOREIGN KEY (usr_id) REFERENCES usuario(id_usr)
        ON DELETE CASCADE,
    INDEX idx_verificaciones_email_usuario (usr_id)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

USE vitasacra_blog_db;

ALTER TABLE versiones_blog
    ADD COLUMN estatus ENUM(
        'borrador',
        'revision',
        'correccion',
        'rechazado',
        'publicado'
    ) NOT NULL DEFAULT 'borrador',
    ADD COLUMN titulo_snapshot VARCHAR(200) NULL,
    ADD COLUMN descripcion_snapshot VARCHAR(500) NULL,
    ADD COLUMN categoria_id_snapshot INT NULL,
    ADD COLUMN imagen_snapshot VARCHAR(255) NULL,
    ADD COLUMN tipo_snapshot ENUM(
        'articulo',
        'ficha_medicamento',
        'ficha_producto'
    ) NULL;

UPDATE versiones_blog v
INNER JOIN blog b ON b.id_blog = v.blog_id
SET
    v.titulo_snapshot = b.titulo,
    v.descripcion_snapshot = b.`desc`,
    v.categoria_id_snapshot = b.categoria_id,
    v.imagen_snapshot = b.img,
    v.tipo_snapshot = b.tipo;

UPDATE versiones_blog v
INNER JOIN blog b ON b.id_blog = v.blog_id
SET v.estatus = 'publicado'
WHERE b.version_publica = v.numero;

DROP TEMPORARY TABLE IF EXISTS tmp_vs_ultima_version;

CREATE TEMPORARY TABLE tmp_vs_ultima_version AS
SELECT blog_id, MAX(numero) AS numero
FROM versiones_blog
GROUP BY blog_id;

UPDATE versiones_blog v
INNER JOIN tmp_vs_ultima_version ultima
    ON ultima.blog_id = v.blog_id
   AND ultima.numero = v.numero
INNER JOIN blog b ON b.id_blog = v.blog_id
SET v.estatus = CASE b.estatus
    WHEN 'borrador' THEN 'borrador'
    WHEN 'revision' THEN 'revision'
    WHEN 'correccion' THEN 'correccion'
    WHEN 'rechazado' THEN 'rechazado'
    ELSE v.estatus
END
WHERE b.version_publica IS NULL
  AND b.estatus IN (
      'borrador',
      'revision',
      'correccion',
      'rechazado'
  );

DROP TEMPORARY TABLE tmp_vs_ultima_version;

ALTER TABLE versiones_blog
    MODIFY COLUMN titulo_snapshot VARCHAR(200) NOT NULL,
    MODIFY COLUMN categoria_id_snapshot INT NOT NULL,
    MODIFY COLUMN tipo_snapshot ENUM(
        'articulo',
        'ficha_medicamento',
        'ficha_producto'
    ) NOT NULL DEFAULT 'articulo',
    ADD INDEX idx_versiones_blog_estado (blog_id, estatus, numero),
    ADD CONSTRAINT fk_versiones_categoria_snapshot
        FOREIGN KEY (categoria_id_snapshot)
        REFERENCES categorias(id_categoria);

CREATE OR REPLACE VIEW blog_publico AS
SELECT
    b.id_blog,
    b.usr_id,
    v.categoria_id_snapshot AS categoria_id,
    v.titulo_snapshot AS titulo,
    v.descripcion_snapshot AS `desc`,
    v.imagen_snapshot AS img,
    b.slug,
    v.tipo_snapshot AS tipo,
    b.fecha_publicacion,
    v.advertencia,
    v.id_version
FROM blog b
INNER JOIN versiones_blog v
    ON v.blog_id = b.id_blog
   AND v.numero = b.version_publica
WHERE b.estatus = 'publicado';

SELECT
    id_version,
    blog_id,
    numero,
    estatus,
    titulo_snapshot,
    tipo_snapshot
FROM versiones_blog
ORDER BY blog_id, numero;


ALTER TABLE solicitudes_rol
    ADD COLUMN IF NOT EXISTS acepta_normas TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN IF NOT EXISTS version_normas VARCHAR(20) NULL,
    ADD COLUMN IF NOT EXISTS fecha_aceptacion DATETIME NULL;

CREATE TABLE IF NOT EXISTS solicitudes_rol_temas (
    id_solicitud INT NOT NULL,
    id_categoria INT NOT NULL,
    PRIMARY KEY (id_solicitud, id_categoria),
    CONSTRAINT fk_solicitud_tema_solicitud
        FOREIGN KEY (id_solicitud)
        REFERENCES solicitudes_rol(id_solicitud)
        ON DELETE CASCADE,
    CONSTRAINT fk_solicitud_tema_categoria
        FOREIGN KEY (id_categoria)
        REFERENCES categorias(id_categoria)
        ON DELETE RESTRICT
) ENGINE=InnoDB;

-- RQF-W-15: ejecutar después del esquema base.
-- Las versiones antiguas recibirán la plantilla actualmente asignada
-- a su publicación; el esquema no guardaba la plantilla histórica.

ALTER TABLE versiones_blog
    ADD COLUMN plantilla_id_snapshot INT NULL
        AFTER tipo_snapshot;

UPDATE versiones_blog v
INNER JOIN blog b
    ON b.id_blog = v.blog_id
SET v.plantilla_id_snapshot = b.plantilla_id
WHERE v.plantilla_id_snapshot IS NULL;

ALTER TABLE versiones_blog
    MODIFY COLUMN plantilla_id_snapshot INT NOT NULL DEFAULT 1,
    ADD CONSTRAINT fk_versiones_plantilla_snapshot
        FOREIGN KEY (plantilla_id_snapshot)
        REFERENCES plantillas(id_plantilla);

ALTER TABLE bloques_version
    MODIFY COLUMN tipo ENUM(
        'titulo',
        'parrafo',
        'lista',
        'cita',
        'imagen',
        'video',
        'modelo_3d',
        'enlace',
        'pdf'
    ) NOT NULL;


    -- RQF-W-17: solicitudes y verificación de establecimientos.
-- La tabla establecimientos ya existe en el esquema base.

ALTER TABLE establecimientos
    MODIFY COLUMN estatus ENUM(
        'pendiente',
        'correccion',
        'aprobado',
        'rechazado',
        'oculto'
    ) NOT NULL DEFAULT 'pendiente',
    ADD COLUMN IF NOT EXISTS fecha_solicitud DATETIME
        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS actualizado_en DATETIME NULL,
    ADD COLUMN IF NOT EXISTS observacion_revision TEXT NULL;

CREATE TABLE IF NOT EXISTS documentos_establecimiento (
    id_documento INT AUTO_INCREMENT PRIMARY KEY,
    establecimiento_id INT NOT NULL,
    subido_por INT NOT NULL,
    tipo_documento VARCHAR(80) NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    clave_almacenamiento VARCHAR(255) NOT NULL UNIQUE,
    mime VARCHAR(100) NOT NULL,
    tamano_bytes INT UNSIGNED NOT NULL,
    sha256 CHAR(64) NOT NULL,
    estatus ENUM('recibido', 'validado', 'rechazado')
        NOT NULL DEFAULT 'recibido',
    validado_por INT NULL,
    observacion_validacion VARCHAR(1000) NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_revision DATETIME NULL,
    CONSTRAINT fk_documento_establecimiento
        FOREIGN KEY (establecimiento_id)
        REFERENCES establecimientos(id_establecimiento)
        ON DELETE CASCADE,
    CONSTRAINT fk_documento_solicitante
        FOREIGN KEY (subido_por)
        REFERENCES usuario(id_usr),
    CONSTRAINT fk_documento_validador
        FOREIGN KEY (validado_por)
        REFERENCES usuario(id_usr),
    INDEX idx_documentos_establecimiento_estado
        (establecimiento_id, estatus)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historial_establecimientos (
    id_evento INT AUTO_INCREMENT PRIMARY KEY,
    establecimiento_id INT NOT NULL,
    actor_id INT NOT NULL,
    accion ENUM(
        'solicitud_creada',
        'datos_actualizados',
        'correccion_solicitada',
        'aprobada',
        'rechazada',
        'ocultada'
    ) NOT NULL,
    estado_anterior VARCHAR(20) NULL,
    estado_nuevo VARCHAR(20) NOT NULL,
    observacion TEXT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_historial_establecimiento
        FOREIGN KEY (establecimiento_id)
        REFERENCES establecimientos(id_establecimiento)
        ON DELETE CASCADE,
    CONSTRAINT fk_historial_actor
        FOREIGN KEY (actor_id)
        REFERENCES usuario(id_usr),
    INDEX idx_historial_establecimiento_fecha
        (establecimiento_id, fecha)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

MariaDB [vitasacra_blog_db]> ALTER TABLE pagos
    ->     MODIFY COLUMN usr_id INT NULL;
Query OK, 0 rows affected (0.110 sec)
Records: 0  Duplicates: 0  Warnings: 0

MariaDB [vitasacra_blog_db]>

  ALTER TABLE usuario
    ADD COLUMN IF NOT EXISTS enlace_apoyo VARCHAR(500) NULL
    AFTER dir_usr;

INSERT INTO espacios_promocionales (nombre, precio, dias, activo)
VALUES
    ('Básico', 10.00, 7, TRUE),
    ('Estándar', 25.00, 15, TRUE),
    ('Destacado', 50.00, 30, TRUE)
ON DUPLICATE KEY UPDATE
    precio = VALUES(precio),
    dias = VALUES(dias),
    activo = TRUE;

ALTER TABLE promociones
    MODIFY COLUMN estatus ENUM(
        'pendiente',
        'aprobada',
        'rechazada',
        'activa',
        'finalizada',
        'cancelada',
        'oculta'
    ) NOT NULL DEFAULT 'pendiente',
    ADD COLUMN IF NOT EXISTS fecha_solicitud DATETIME
        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ADD COLUMN IF NOT EXISTS fecha_revision DATETIME NULL,
    ADD COLUMN IF NOT EXISTS observacion_revision TEXT NULL,
    ADD COLUMN IF NOT EXISTS precio_snapshot DECIMAL(10,2) NULL,
    ADD COLUMN IF NOT EXISTS dias_snapshot SMALLINT UNSIGNED NULL;

UPDATE promociones p
INNER JOIN espacios_promocionales e
    ON e.id_espacio = p.espacio_id
SET
    p.precio_snapshot = e.precio,
    p.dias_snapshot = e.dias
WHERE p.precio_snapshot IS NULL
   OR p.dias_snapshot IS NULL;


CREATE TABLE IF NOT EXISTS consentimientos_privacidad (
    id_consentimiento BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usr_id INT NOT NULL,
    version_aviso VARCHAR(20) NOT NULL,
    canal ENUM('web', 'movil') NOT NULL,
    aceptado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_consentimiento_usuario
        FOREIGN KEY (usr_id) REFERENCES usuario(id_usr),
    INDEX idx_consentimiento_usuario_fecha (usr_id, aceptado_en)
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS passkey_usuarios (
    usr_id INT NOT NULL PRIMARY KEY,
    user_handle BINARY(32) NOT NULL UNIQUE,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_passkey_usuarios_usuario
        FOREIGN KEY (usr_id) REFERENCES usuario(id_usr)
        ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS passkeys (
    id_passkey BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usr_id INT NOT NULL,
    credential_id VARBINARY(1024) NOT NULL,
    public_key_cose MEDIUMBLOB NOT NULL,
    sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
    transportes JSON NULL,
    nombre VARCHAR(80) NOT NULL DEFAULT 'Mi dispositivo',
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso DATETIME NULL,
    revocada_en DATETIME NULL,
    CONSTRAINT uq_passkeys_credential_id
        UNIQUE (credential_id),
    CONSTRAINT fk_passkeys_usuario
        FOREIGN KEY (usr_id) REFERENCES usuario(id_usr)
        ON DELETE CASCADE,
    INDEX idx_passkeys_usuario_activa (usr_id, revocada_en)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

ALTER TABLE passkeys
    ADD COLUMN IF NOT EXISTS nombre VARCHAR(80)
        NOT NULL DEFAULT 'Mi dispositivo',
    ADD COLUMN IF NOT EXISTS ultimo_uso DATETIME NULL,
    ADD COLUMN IF NOT EXISTS revocada_en DATETIME NULL,
    ADD COLUMN IF NOT EXISTS registro_credencial_json LONGTEXT NULL;

CREATE TABLE IF NOT EXISTS modelos_anatomicos (
    id_recurso INT NOT NULL PRIMARY KEY,
    organo VARCHAR(40) NOT NULL,
    descripcion TEXT NOT NULL,
    miniatura_url VARCHAR(1000) NOT NULL,
    fuente_nombre VARCHAR(180) NOT NULL,
    fuente_url VARCHAR(1000) NOT NULL,
    autor_atribucion VARCHAR(180) NOT NULL,
    licencia_url VARCHAR(1000) NOT NULL,
    CONSTRAINT fk_modelos_anatomicos_recurso
        FOREIGN KEY (id_recurso)
        REFERENCES recursos(id_recurso)
        ON DELETE CASCADE,
    INDEX idx_modelos_anatomicos_organo (organo)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;