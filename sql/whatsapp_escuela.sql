-- =====================================================================
-- Sistema: Chatbot WhatsApp Escuela + Panel de Atencion por Departamentos
-- Base de datos para XAMPP (MySQL / MariaDB) - Importar desde phpMyAdmin
-- Codificacion: utf8mb4 (soporta tildes y emojis)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS whatsapp_escuela
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE whatsapp_escuela;

-- ---------------------------------------------------------------------
-- Tabla: departamentos
-- Cada opcion del menu del bot corresponde a un departamento.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS departamentos (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  opcion_menu  INT NOT NULL UNIQUE,          -- numero que el usuario teclea en WhatsApp
  nombre       VARCHAR(100) NOT NULL,
  clave        VARCHAR(50) NOT NULL UNIQUE,  -- identificador interno
  activo       TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabla: usuarios (agentes del panel)
-- rol: 'admin' = ve todo + administra usuarios + metricas
--      'agente' = solo ve las conversaciones de SU departamento
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  nombre         VARCHAR(100) NOT NULL,
  usuario        VARCHAR(254) NOT NULL UNIQUE,
  email          VARCHAR(254) NULL UNIQUE,
  password_hash  VARCHAR(255) NOT NULL,
  rol            ENUM('admin','agente','soporte') NOT NULL DEFAULT 'agente',
  departamento_id INT NULL,
  activo         TINYINT(1) NOT NULL DEFAULT 1,
  orden          INT NULL,
  permisos       JSON NULL,
  invitation_token_hash CHAR(64) NULL,
  invitation_expires_at DATETIME NULL,
  password_reset_token_hash CHAR(64) NULL,
  password_reset_expires_at DATETIME NULL,
  foto_perfil     VARCHAR(80) NULL,
  creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usuario_depto FOREIGN KEY (departamento_id)
    REFERENCES departamentos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE usuarios MODIFY rol ENUM('admin','agente','soporte') NOT NULL DEFAULT 'agente';

-- ---------------------------------------------------------------------
-- Tabla: textos_sistema
-- Permite al administrador y al soporte de IT editar mensajes del bot.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS textos_sistema (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  clave          VARCHAR(120) NOT NULL UNIQUE,
  descripcion    VARCHAR(255) NOT NULL,
  valor          TEXT NOT NULL,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabla: conversaciones
-- Una por cada numero de WhatsApp que escribe. Se asigna a un depto
-- cuando el usuario elige una opcion del menu.
-- estado: 'menu'     = aun eligiendo opcion
--         'nuevo'    = asignado, sin atender
--         'atencion' = un agente lo esta atendiendo
--         'resuelto' = cerrado
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS conversaciones (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  wa_numero      VARCHAR(128) NOT NULL UNIQUE, -- teléfono o identificador de usuario de WhatsApp
  wa_jid         VARCHAR(128) NULL, -- identificador canónico de entrega de Meta
  wa_nombre      VARCHAR(120) NULL,
  aviso_fuera_horario_fecha DATE NULL,
  esperando_opcion_departamento TINYINT(1) NOT NULL DEFAULT 0,
  departamento_id INT NULL,
  estado         ENUM('menu','nuevo','atencion','resuelto') NOT NULL DEFAULT 'menu',
  agente_id      INT NULL,
  inicio_mensaje_id INT NULL,
  ultimo_aviso_demora_mensaje_id INT NULL,
  creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_conv_depto FOREIGN KEY (departamento_id)
    REFERENCES departamentos(id) ON DELETE SET NULL,
  CONSTRAINT fk_conv_agente FOREIGN KEY (agente_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Tabla: mensajes
-- direccion: 'in'  = lo envio el usuario de WhatsApp
--            'out' = respuesta del agente / bot hacia WhatsApp
-- estado (solo para 'out'): 'pendiente' -> el bot aun no lo manda
--                           'enviado'   -> ya se envio por WhatsApp
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS mensajes (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  conversacion_id INT NOT NULL,
  direccion      ENUM('in','out') NOT NULL,
  cuerpo         TEXT NOT NULL,
  media_path     VARCHAR(255) NULL,
  media_mime     VARCHAR(100) NULL,
  media_name     VARCHAR(255) NULL,
  estado         ENUM('recibido','pendiente','enviado','fallido') NOT NULL DEFAULT 'recibido',
  usuario_id     INT NULL,           -- que agente respondio (si aplica)
  wa_message_id  VARCHAR(255) NULL,
  wa_attempts    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  wa_error       VARCHAR(1000) NULL,
  eliminado_todos_en DATETIME NULL,
  wa_delete_status ENUM('no_aplica','pendiente','eliminado','fallido','cancelado') NOT NULL DEFAULT 'no_aplica',
  solicita_calificacion TINYINT(1) NOT NULL DEFAULT 0,
  creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_msg_conv FOREIGN KEY (conversacion_id)
    REFERENCES conversaciones(id) ON DELETE CASCADE,
  CONSTRAINT fk_msg_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_msg_conv ON mensajes (conversacion_id);
CREATE INDEX idx_msg_pend ON mensajes (direccion, estado);

CREATE TABLE IF NOT EXISTS whatsapp_webhook_events (
  event_id       VARCHAR(255) PRIMARY KEY,
  tipo           ENUM('mensaje','estado') NOT NULL,
  payload        LONGTEXT NOT NULL,
  estado         ENUM('pendiente','procesando','procesado','fallido') NOT NULL DEFAULT 'pendiente',
  intentos       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_error   VARCHAR(1000) NULL,
  creado_en      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  procesado_en   DATETIME NULL,
  INDEX idx_webhook_events_pending (estado, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS calificaciones (
  id INT AUTO_INCREMENT PRIMARY KEY,
  conversacion_id INT NOT NULL,
  mensaje_solicitud_id INT NOT NULL UNIQUE,
  mensaje_respuesta_id INT NULL,
  estrellas TINYINT UNSIGNED NOT NULL,
  departamento_id INT NULL,
  usuario_id INT NULL,
  creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT chk_calificacion_estrellas CHECK (estrellas BETWEEN 1 AND 5),
  CONSTRAINT fk_calificacion_conversacion FOREIGN KEY (conversacion_id)
    REFERENCES conversaciones(id) ON DELETE CASCADE,
  CONSTRAINT fk_calificacion_solicitud FOREIGN KEY (mensaje_solicitud_id)
    REFERENCES mensajes(id) ON DELETE CASCADE,
  CONSTRAINT fk_calificacion_respuesta FOREIGN KEY (mensaje_respuesta_id)
    REFERENCES mensajes(id) ON DELETE SET NULL,
  CONSTRAINT fk_calificacion_depto FOREIGN KEY (departamento_id)
    REFERENCES departamentos(id) ON DELETE SET NULL,
  CONSTRAINT fk_calificacion_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATOS INICIALES (idempotentes con INSERT IGNORE: se pueden reimportar)
-- =====================================================================

-- Departamentos (el numero es la opcion del menu del bot)
INSERT IGNORE INTO departamentos (opcion_menu, nombre, clave) VALUES
 (1, 'Depto de IT',              'it'),
 (2, 'Contabilidad',             'contabilidad'),
 (3, 'Mantenimiento y Logistica','mantenimiento'),
 (4, 'Mercadeo',                 'mercadeo'),
 (5, 'Quejas',                   'quejas'),
 (6, 'Super Intendente',         'superintendente'),
 (7, 'Secretaria',               'secretaria'),
 (8, 'Conserjeria',              'conserjeria'),
 (9, 'Transporte y Nineras',     'transporte');

-- Usuarios del panel.
-- Contrasenas de DEMO (CAMBIALAS antes de produccion). Hash = bcrypt.
-- admin / admin123   (Administrador: ve todo)
-- Cada departamento tiene su propio usuario (ver INSTALACION.txt)
INSERT IGNORE INTO usuarios (nombre, usuario, password_hash, rol, departamento_id) VALUES
 ('Administrador', 'admin', '$2y$10$rPmTI0ry/Q/BcPBTrT72hu9S/DDCZZtAjDqX2EqodDB/v6Ktsnq52', 'admin', NULL),
 ('Soporte de IT', 'soporte', '$2y$10$g0JzDAbf.Wcq/UGiokohP.trAbl3jlLNRuCimz235f5euXvNcl3qW', 'soporte', (SELECT id FROM departamentos WHERE clave='it')),
 ('Agente IT',                'it',              '$2y$10$iRgR1Gva5k0f97VOKGHXJOEEoaaD2cBOUleWHqOoRiCSk.qIe3rPa', 'agente', (SELECT id FROM departamentos WHERE clave='it')),
 ('Agente Contabilidad',      'contabilidad',    '$2y$10$Jb.P3gexikZEwnP9VsweUuvOGBgDr1HMjAB9RNcYlgRx5vWMyi5I.', 'agente', (SELECT id FROM departamentos WHERE clave='contabilidad')),
 ('Agente Mantenimiento',     'mantenimiento',   '$2y$10$rJX9YVL4y4aZPaUupXr0Y.jaPUwLABkPbtHQBUX7L4oEr00KaOqiu', 'agente', (SELECT id FROM departamentos WHERE clave='mantenimiento')),
 ('Agente Mercadeo',          'mercadeo',        '$2y$10$7tC8mvjbSAEwCnftvZ8JE.fsv2zitxJXaks2/yDNu.jcZrCG0kIdy', 'agente', (SELECT id FROM departamentos WHERE clave='mercadeo')),
 ('Agente Quejas',            'quejas',          '$2y$10$CmJVNu0f7WQEueelrzfsbOKP7qNh8cVThsscj7zNKhl/o3hNr9fTi', 'agente', (SELECT id FROM departamentos WHERE clave='quejas')),
 ('Super Intendente',         'superintendente', '$2y$10$wxVG/zaLo2twGVC0eMGaKu1/2HIwXC04.bMyM8EUQB69jZvYlLepO', 'agente', (SELECT id FROM departamentos WHERE clave='superintendente')),
 ('Agente Secretaria',        'secretaria',      '$2y$10$n0fmYKfstzUbFc43OgcgKukrauDzG4Cc3.UxbsT9fa4E.a9xL2Zfi', 'agente', (SELECT id FROM departamentos WHERE clave='secretaria')),
 ('Agente Conserjeria',       'conserjeria',     '$2y$10$SR3Zxwh0Exg5dJy9qNMOyeqZyI.aKKIgUhVzZ1QHtV.Qik5tlA056', 'agente', (SELECT id FROM departamentos WHERE clave='conserjeria')),
 ('Agente Transporte',        'transporte',      '$2y$10$c8FAdikUtKq1GRWoYc0eeezc0TbN0W6uHPD74shPSGtncqYZvOCT.', 'agente', (SELECT id FROM departamentos WHERE clave='transporte'));

INSERT IGNORE INTO textos_sistema (clave, descripcion, valor) VALUES
 ('bot_bienvenida', 'Bienvenida inicial del bot', '🏫 ¡Hola! Bienvenido(a) al asistente de {nombreEscuela}.'),
 ('bot_menu_pregunta', 'Pregunta del menú principal', '¿Con qué área deseas comunicarte? Responde con el *número*:'),
 ('bot_menu_leyenda', 'Texto de ayuda del menú', 'Escribe *menu* en cualquier momento para volver a ver estas opciones.'),
 ('bot_confirmacion_departamento', 'Confirmación al asignar un departamento', '✅ Te comunicamos con *{departamento}* para ayudarte con *{opcion}*.\nEscribe aquí tu consulta y en breve un miembro del área te responderá. 🙌'),
 ('bot_aviso_demora_agente', 'Disculpa automática si el departamento tarda en responder', 'Una disculpa por la demora. El equipo de {departamento} todavía no ha podido atenderte. Ya recibimos tu mensaje y te responderemos tan pronto como sea posible. Gracias por tu paciencia.');
