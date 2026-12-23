// Chatbot de WhatsApp Cloud API: menú por departamentos y respuestas del panel PHP.
const mysql = require('mysql2/promise');
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { execFile } = require('child_process');
const CFG = require('./config');
const { WhatsAppCloudApi, MetaApiError, MAX_IMAGE_BYTES } = require('./meta_api');
const { createWebhookServer } = require('./webhook_server');

const uploadsDir = path.resolve(__dirname, '..', 'uploads', 'messages');
const tiposImagen = new Set(['image/jpeg', 'image/png', 'image/webp']);
const maxImagenBytes = MAX_IMAGE_BYTES;
let pool;
let webhookServer;
let whatsappApi;
let temporizadorPendientes;
let temporizadorWebhooks;
let temporizadorAvisosDemora;
let procesandoPendientes = false;
let procesandoWebhooks = false;
let procesandoAvisosDemora = false;

async function initDb() {
  pool = await mysql.createPool({ ...CFG.db, waitForConnections: true, connectionLimit: 5 });
  await asegurarEsquema();
  fs.mkdirSync(uploadsDir, { recursive: true });
  console.log('✔ Conectado a MySQL (' + CFG.db.database + ')');
}

async function asegurarEsquema() {
  const [columnaAvisoHorario] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "aviso_fuera_horario_fecha"');
  if (!columnaAvisoHorario.length) {
    await pool.query('ALTER TABLE conversaciones ADD COLUMN aviso_fuera_horario_fecha DATE NULL AFTER wa_nombre');
  }
  const [columnaOpcionDepartamento] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "esperando_opcion_departamento"');
  if (!columnaOpcionDepartamento.length) {
    await pool.query('ALTER TABLE conversaciones ADD COLUMN esperando_opcion_departamento TINYINT(1) NOT NULL DEFAULT 0 AFTER aviso_fuera_horario_fecha');
  }

  const [conversaciones] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "wa_jid"');
  if (!conversaciones.length) {
    await pool.query('ALTER TABLE conversaciones ADD COLUMN wa_jid VARCHAR(100) NULL AFTER wa_numero');
  }
  const [columnaNumero] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "wa_numero"');
  if (columnaNumero[0] && Number((columnaNumero[0].Type.match(/\d+/) || [0])[0]) < 128) {
    await pool.query('ALTER TABLE conversaciones MODIFY wa_numero VARCHAR(128) NOT NULL');
  }
  const [columnaJid] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "wa_jid"');
  if (columnaJid[0] && Number((columnaJid[0].Type.match(/\d+/) || [0])[0]) < 128) {
    await pool.query('ALTER TABLE conversaciones MODIFY wa_jid VARCHAR(128) NULL');
  }
  const [columnasSesion] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "inicio_mensaje_id"');
  if (!columnasSesion.length) {
    await pool.query('ALTER TABLE conversaciones ADD COLUMN inicio_mensaje_id INT NULL AFTER agente_id');
  }
  const [columnaAvisoDemora] = await pool.query('SHOW COLUMNS FROM conversaciones LIKE "ultimo_aviso_demora_mensaje_id"');
  if (!columnaAvisoDemora.length) {
    await pool.query('ALTER TABLE conversaciones ADD COLUMN ultimo_aviso_demora_mensaje_id INT NULL AFTER inicio_mensaje_id');
  }

  const columnasMensajes = [
    ['media_path', 'VARCHAR(255) NULL AFTER cuerpo'],
    ['media_mime', 'VARCHAR(100) NULL AFTER media_path'],
    ['media_name', 'VARCHAR(255) NULL AFTER media_mime'],
    ['wa_attempts', 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER wa_message_id'],
    ['wa_error', 'VARCHAR(1000) NULL AFTER wa_attempts'],
    ['eliminado_todos_en', 'DATETIME NULL AFTER wa_message_id'],
    ['wa_delete_status', "ENUM('no_aplica','pendiente','eliminado','fallido','cancelado') NOT NULL DEFAULT 'no_aplica' AFTER eliminado_todos_en"],
    ['solicita_calificacion', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER wa_delete_status']
  ];
  const [existentes] = await pool.query('SHOW COLUMNS FROM mensajes');
  const nombres = new Set(existentes.map(columna => columna.Field));
  for (const [nombre, definicion] of columnasMensajes) {
    if (!nombres.has(nombre)) {
      await pool.query('ALTER TABLE mensajes ADD COLUMN ' + nombre + ' ' + definicion);
    }
  }

  const [columnaWaId] = await pool.query('SHOW COLUMNS FROM mensajes LIKE "wa_message_id"');
  if (columnaWaId[0] && Number((columnaWaId[0].Type.match(/\d+/) || [0])[0]) < 255) {
    await pool.query('ALTER TABLE mensajes MODIFY wa_message_id VARCHAR(255) NULL');
  }
  const [columnaEstadoMensaje] = await pool.query('SHOW COLUMNS FROM mensajes LIKE "estado"');
  if (columnaEstadoMensaje[0] && !columnaEstadoMensaje[0].Type.includes("'fallido'")) {
    await pool.query('ALTER TABLE mensajes MODIFY estado ENUM("recibido","pendiente","enviado","fallido") NOT NULL DEFAULT "recibido"');
  }

  await pool.query(`CREATE TABLE IF NOT EXISTS whatsapp_webhook_events (
    event_id VARCHAR(255) PRIMARY KEY,
    tipo ENUM('mensaje','estado') NOT NULL,
    payload LONGTEXT NOT NULL,
    estado ENUM('pendiente','procesando','procesado','fallido') NOT NULL DEFAULT 'pendiente',
    intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ultimo_error VARCHAR(1000) NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    procesado_en DATETIME NULL,
    INDEX idx_webhook_events_pending (estado, creado_en)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`);
  await pool.query(
    'UPDATE mensajes SET wa_delete_status="cancelado" WHERE wa_delete_status="pendiente" AND eliminado_todos_en IS NOT NULL AND estado="pendiente"');
  await pool.query(
    'UPDATE mensajes SET wa_delete_status="fallido" WHERE wa_delete_status="pendiente" AND eliminado_todos_en IS NOT NULL AND estado<>"pendiente"');

  await pool.query(`CREATE TABLE IF NOT EXISTS calificaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversacion_id INT NOT NULL,
    mensaje_solicitud_id INT NOT NULL UNIQUE,
    mensaje_respuesta_id INT NULL,
    estrellas TINYINT UNSIGNED NOT NULL,
    departamento_id INT NULL,
    usuario_id INT NULL,
    creado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_calificacion_estrellas CHECK (estrellas BETWEEN 1 AND 5),
    CONSTRAINT fk_calificacion_conversacion FOREIGN KEY (conversacion_id) REFERENCES conversaciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_calificacion_solicitud FOREIGN KEY (mensaje_solicitud_id) REFERENCES mensajes(id) ON DELETE CASCADE,
    CONSTRAINT fk_calificacion_respuesta FOREIGN KEY (mensaje_respuesta_id) REFERENCES mensajes(id) ON DELETE SET NULL,
    CONSTRAINT fk_calificacion_depto FOREIGN KEY (departamento_id) REFERENCES departamentos(id) ON DELETE SET NULL,
    CONSTRAINT fk_calificacion_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`);

  const [ratingColumns] = await pool.query('SHOW COLUMNS FROM calificaciones');
  const ratingNames = new Set(ratingColumns.map(columna => columna.Field));
  if (!ratingNames.has('departamento_id')) {
    await pool.query('ALTER TABLE calificaciones ADD COLUMN departamento_id INT NULL AFTER estrellas');
  }
  if (!ratingNames.has('usuario_id')) {
    await pool.query('ALTER TABLE calificaciones ADD COLUMN usuario_id INT NULL AFTER departamento_id');
  }
}

async function getDepartamentos() {
  const [rows] = await pool.query('SELECT id, opcion_menu, nombre FROM departamentos WHERE activo=1 ORDER BY opcion_menu');
  return rows;
}

async function getTextos() {
  const [rows] = await pool.query('SELECT clave,valor FROM textos_sistema');
  return Object.fromEntries(rows.map(row => [row.clave, row.valor]));
}

function textoMenu(deptos, textos = {}) {
  const departamentos = deptos.map(d => d.opcion_menu + '. ' + d.nombre).join('\n');
  if (textos.bot_menu_completo) {
    return textos.bot_menu_completo
      .replaceAll('{nombreEscuela}', CFG.nombreEscuela)
      .replaceAll('{departamentos}', departamentos);
  }
  const bienvenida = textos.bot_bienvenida || '🏫 ¡Hola! Bienvenido(a) al asistente de {nombreEscuela}.';
  const pregunta = textos.bot_menu_pregunta || '¿Con qué área deseas comunicarte? Responde con el *número*:';
  const ayuda = textos.bot_menu_leyenda || 'Escribe *menu* en cualquier momento para volver a ver estas opciones.';
  return bienvenida.replaceAll('{nombreEscuela}', CFG.nombreEscuela) + '\n'
    + pregunta + '\n\n' + departamentos + '\n\n' + ayuda;
}

function opcionesDepartamento(departamentoId, textos) {
  const valor = textos['bot_departamento_opciones_' + departamentoId];
  if (!valor) {
    return [{ etiqueta: 'Hablar con un agente', tipo: 'agente', respuesta: '' }];
  }
  const opciones = JSON.parse(valor);
  if (!Array.isArray(opciones) || opciones.length === 0) {
    throw new Error('Las opciones configuradas para el departamento ' + departamentoId + ' no son válidas.');
  }
  return opciones;
}

function textoOpcionesDepartamento(depto, opciones) {
  const lista = opciones.map((opcion, indice) => `${indice + 1}. ${opcion.etiqueta}`).join('\n');
  return `Selecciona lo que deseas hacer en ${depto.nombre}:\n\n${lista}\n\nResponde con el número de la opción.`;
}

function estadoHorarioAtencion(fecha = new Date()) {
  const horario = CFG.horarioAtencion;
  const partes = new Intl.DateTimeFormat('en-US', {
    timeZone: horario.zonaHoraria,
    weekday: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23'
  }).formatToParts(fecha);
  const obtenerParte = tipo => partes.find(parte => parte.type === tipo)?.value;
  const dias = { Sun: 0, Mon: 1, Tue: 2, Wed: 3, Thu: 4, Fri: 5, Sat: 6 };
  const dia = dias[obtenerParte('weekday')];
  const minutos = Number(obtenerParte('hour')) * 60 + Number(obtenerParte('minute'));
  const convertirHora = hora => {
    const [horas, minutosHora] = hora.split(':').map(Number);
    return horas * 60 + minutosHora;
  };
  const inicio = convertirHora(horario.horaInicio);
  const fin = convertirHora(horario.horaFin);
  const abierto = horario.dias.includes(dia) && minutos >= inicio && minutos < fin;
  const fechaLocal = new Intl.DateTimeFormat('en-CA', {
    timeZone: horario.zonaHoraria,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit'
  }).formatToParts(fecha);
  const obtenerFecha = tipo => fechaLocal.find(parte => parte.type === tipo)?.value;

  return {
    abierto,
    fecha: `${obtenerFecha('year')}-${obtenerFecha('month')}-${obtenerFecha('day')}`
  };
}

async function marcarAvisoFueraHorario(convId, fecha) {
  const [resultado] = await pool.query(
    `UPDATE conversaciones
        SET aviso_fuera_horario_fecha=?
      WHERE id=?
        AND (aviso_fuera_horario_fecha IS NULL OR aviso_fuera_horario_fecha<>?)`,
    [fecha, convId, fecha]);
  return resultado.affectedRows === 1;
}

function avisoFueraHorario() {
  const horario = CFG.horarioAtencion;
  return `⏰ Estamos fuera de nuestro horario de atención. Atendemos ${horario.descripcionDias}, de ${horario.horaInicio} a ${horario.horaFin} (${horario.etiquetaZona}). Puedes dejar tu mensaje por aquí; lo atenderemos al reanudar la atención.`;
}

async function getConversacion(numero, recipientId) {
  const [rows] = await pool.query(
    'SELECT * FROM conversaciones WHERE wa_jid=? OR wa_numero=? LIMIT 1',
    [recipientId, numero]);
  return rows[0] || null;
}

async function crearConversacion(numero, nombre, recipientId) {
  const [r] = await pool.query(
    'INSERT INTO conversaciones (wa_numero, wa_jid, wa_nombre, estado) VALUES (?,?,?,"menu")',
    [numero, recipientId || null, nombre || null]);
  return r.insertId;
}

async function guardarEntrante(convId, texto, waId, media = null) {
  const [result] = await pool.query(
    'INSERT INTO mensajes (conversacion_id,direccion,cuerpo,media_path,media_mime,media_name,estado,wa_message_id) VALUES (?,"in",?,?,?,?, "recibido",?)',
    [convId, texto, media?.path || null, media?.mime || null, media?.name || null, waId || null]);
  await pool.query('UPDATE conversaciones SET actualizado_en=NOW() WHERE id=?', [convId]);
  return result.insertId;
}

function notificarUsuariosDepartamento(convId, mensajeId) {
  const ejecutablePhp = CFG.phpExecutable || 'php';
  const script = path.join(__dirname, 'notificar_mensaje.php');
  execFile(ejecutablePhp, [script, String(convId), String(mensajeId)], {
    timeout: 30000,
    windowsHide: true
  }, (error, stdout, stderr) => {
    if (error) {
      console.error('No se pudo enviar la notificación por correo del mensaje ' + mensajeId + ': '
        + (stderr.trim() || error.message));
      return;
    }
    if (stdout.trim()) console.log(stdout.trim());
  });
}

async function enviarTextoBot(convId, texto, solicitarCalificacion = false) {
  const [result] = await pool.query(
    'INSERT INTO mensajes (conversacion_id,direccion,cuerpo,estado,solicita_calificacion) VALUES (?,"out",?,"pendiente",?)',
    [convId, texto, solicitarCalificacion ? 1 : 0]);
  return result.insertId;
}

async function guardarImagenEntrante(content) {
  const image = await whatsappApi.downloadImage(content?.id);
  const mime = String(image.mime || '').split(';')[0].toLowerCase();
  if (!tiposImagen.has(mime)) {
    throw new Error('Tipo de imagen entrante no permitido: ' + (mime || 'desconocido'));
  }
  if (!image.buffer.length) {
    throw new Error('La imagen entrante está vacía.');
  }
  if (image.buffer.length > maxImagenBytes) {
    throw new Error('La imagen entrante excede el máximo permitido de 5 MB.');
  }
  const extension = mime === 'image/jpeg' ? 'jpg' : mime.slice('image/'.length);
  const filename = crypto.randomBytes(16).toString('hex') + '.' + extension;
  await fs.promises.writeFile(path.join(uploadsDir, filename), image.buffer, { flag: 'wx', mode: 0o640 });
  return { path: filename, mime, name: filename };
}

async function calificacionPendiente(convId) {
  const [rows] = await pool.query(
    `SELECT m.id,m.usuario_id,c.departamento_id
       FROM mensajes m
       JOIN conversaciones c ON c.id=m.conversacion_id
      WHERE m.conversacion_id=? AND m.solicita_calificacion=1
        AND NOT EXISTS (SELECT 1 FROM calificaciones cal WHERE cal.mensaje_solicitud_id=m.id)
      ORDER BY m.id DESC LIMIT 1`, [convId]);
  return rows[0] || null;
}

async function procesarCalificacion(conv, texto, textos = {}, avisoHorario = '') {
  const pendiente = await calificacionPendiente(conv.id);
  if (!pendiente) return false;
  const match = String(texto || '').trim().match(/^[1-5]$/);
  if (!match) {
    await enviarTextoBot(conv.id, (textos.bot_calificacion_invalida
      || 'Para calificar la atención, responde con un número del 1 al 5.') + avisoHorario);
    return true;
  }
  await pool.query(
    'INSERT IGNORE INTO calificaciones (conversacion_id,mensaje_solicitud_id,estrellas,departamento_id,usuario_id) VALUES (?,?,?,?,?)',
    [conv.id, pendiente.id, Number(match[0]), pendiente.departamento_id, pendiente.usuario_id]);
  await enviarTextoBot(conv.id, (textos.bot_calificacion_gracias
    || '¡Gracias por tu calificación! Agradecemos mucho tu opinión. 💚') + avisoHorario);
  return true;
}

// --- Logica del menu ---------------------------------------------------
async function procesarMensaje(recipient, numero, nombre, texto, media = null, waId = null) {
  const recipientId = recipient.type === 'bsuid' ? 'bsuid:' + recipient.value : recipient.value;
  if (waId) {
    const [existing] = await pool.query(
      'SELECT id FROM mensajes WHERE wa_message_id=? AND direccion="in" LIMIT 1',
      [waId]);
    if (existing.length) return;
  }
  const deptos = await getDepartamentos();
  const textos = await getTextos();
  let conv = await getConversacion(numero, recipientId);
  if (!conv) {
    await crearConversacion(numero, nombre, recipientId);
    conv = await getConversacion(numero, recipientId);
  }
  if (conv.wa_jid !== recipientId) {
    await pool.query('UPDATE conversaciones SET wa_jid=? WHERE id=?', [recipientId, conv.id]);
    conv.wa_jid = recipientId;
  }
  if (nombre && conv.wa_nombre !== nombre) {
    await pool.query('UPDATE conversaciones SET wa_nombre=? WHERE id=?', [nombre, conv.id]);
  }
  const textoNormalizado = texto || (media ? 'Imagen recibida' : '');
  const mensajeId = await guardarEntrante(conv.id, textoNormalizado, waId, media);
  const horario = estadoHorarioAtencion();
  const incluirAvisoHorario = !horario.abierto && await marcarAvisoFueraHorario(conv.id, horario.fecha);
  const sufijoHorario = incluirAvisoHorario ? '\n\n' + avisoFueraHorario() : '';

  if (await procesarCalificacion(conv, texto, textos, sufijoHorario)) return;
  const limpio = String(texto || '').trim().toLowerCase();
  const esComandoMenu = limpio === 'menu' || limpio === 'menú' || limpio === 'inicio' || limpio === 'hola';
  if (!esComandoMenu && conv.departamento_id && conv.estado !== 'menu' && conv.estado !== 'resuelto') {
    notificarUsuariosDepartamento(conv.id, mensajeId);
  }

  if (esComandoMenu) {
    await pool.query('UPDATE conversaciones SET estado="menu", departamento_id=NULL, agente_id=NULL, inicio_mensaje_id=NULL, esperando_opcion_departamento=0 WHERE id=?', [conv.id]);
    const menu = textoMenu(deptos, textos) + sufijoHorario;
    await enviarTextoBot(conv.id, menu);
    return;
  }

  if (Number(conv.esperando_opcion_departamento) === 1 && conv.departamento_id) {
    const departamento = deptos.find(item => item.id === Number(conv.departamento_id));
    if (!departamento) {
      await pool.query('UPDATE conversaciones SET estado="menu",departamento_id=NULL,esperando_opcion_departamento=0 WHERE id=?', [conv.id]);
      await enviarTextoBot(conv.id, textoMenu(deptos, textos) + sufijoHorario);
      return;
    }
    const opciones = opcionesDepartamento(departamento.id, textos);
    const seleccion = String(texto || '').trim().match(/^([1-9]\d*)$/);
    const indiceSeleccionado = seleccion ? Number(seleccion[1]) - 1 : -1;
    const opcionElegida = Number.isSafeInteger(indiceSeleccionado) ? opciones[indiceSeleccionado] : null;
    if (!opcionElegida) {
      await enviarTextoBot(conv.id, textoOpcionesDepartamento(departamento, opciones) + sufijoHorario);
      return;
    }

    await pool.query(
      'UPDATE mensajes SET cuerpo=? WHERE id=? AND direccion="in"',
      [`Opción elegida: ${opcionElegida.etiqueta}`, mensajeId]);
    if (opcionElegida.tipo === 'respuesta') {
      const respuesta = `${opcionElegida.respuesta}\n\n${textoOpcionesDepartamento(departamento, opciones)}${sufijoHorario}`;
      await enviarTextoBot(conv.id, respuesta);
      return;
    }

    await pool.query(
      'UPDATE conversaciones SET estado="nuevo",agente_id=NULL,inicio_mensaje_id=NULL,esperando_opcion_departamento=0 WHERE id=?',
      [conv.id]);
    notificarUsuariosDepartamento(conv.id, mensajeId);
    const confirmacion = (textos.bot_confirmacion_departamento || '✅ Te comunicamos con *{departamento}* para ayudarte con *{opcion}*.\nEscribe aquí tu consulta y un miembro del área te responderá. 🙌')
      .replaceAll('{departamento}', departamento.nombre)
      .replaceAll('{opcion}', opcionElegida.etiqueta)
      .replaceAll('{nombreEscuela}', CFG.nombreEscuela) + sufijoHorario;
    const idInicio = await enviarTextoBot(conv.id, confirmacion);
    await pool.query('UPDATE conversaciones SET inicio_mensaje_id=? WHERE id=?', [idInicio, conv.id]);
    return;
  }

  if (conv.estado === 'menu' || !conv.departamento_id) {
    const opcion = Number.parseInt(limpio, 10);
    const dep = deptos.find(d => d.opcion_menu === opcion);
    if (dep) {
      const opciones = opcionesDepartamento(dep.id, textos);
      await pool.query('UPDATE conversaciones SET departamento_id=?, estado="menu", agente_id=NULL, inicio_mensaje_id=NULL, esperando_opcion_departamento=1 WHERE id=?', [dep.id, conv.id]);
      await enviarTextoBot(conv.id, textoOpcionesDepartamento(dep, opciones) + sufijoHorario);
    } else {
      await enviarTextoBot(conv.id, textoMenu(deptos, textos) + sufijoHorario);
    }
    return;
  }

  if (conv.estado === 'resuelto') {
    await pool.query('UPDATE conversaciones SET estado="menu", departamento_id=NULL, agente_id=NULL, inicio_mensaje_id=NULL, esperando_opcion_departamento=0 WHERE id=?', [conv.id]);
    await enviarTextoBot(conv.id, textoMenu(deptos, textos) + sufijoHorario);
    return;
  }
  if (sufijoHorario) await enviarTextoBot(conv.id, sufijoHorario.trim());
}

function recipientFromConversation(row) {
  const identifier = String(row.wa_jid || '');
  if (identifier.startsWith('bsuid:')) {
    return { type: 'bsuid', value: identifier.slice('bsuid:'.length) };
  }
  if (identifier && !identifier.includes('@')) {
    return { type: 'phone', value: identifier };
  }
  return { type: 'phone', value: row.wa_numero };
}

async function enviarPendientes() {
  const [rows] = await pool.query(
    `SELECT m.id,m.cuerpo,m.media_path,m.media_mime,m.media_name,m.wa_attempts,c.wa_numero,c.wa_jid
       FROM mensajes m JOIN conversaciones c ON c.id=m.conversacion_id
      WHERE m.direccion='out' AND m.estado='pendiente'
        AND m.eliminado_todos_en IS NULL AND m.wa_delete_status<>'cancelado'
        AND m.wa_attempts<5
      ORDER BY m.id ASC LIMIT 20`);
  for (const row of rows) {
    const recipient = recipientFromConversation(row);
    const intento = Number(row.wa_attempts) + 1;
    await pool.query(
      'UPDATE mensajes SET wa_attempts=? WHERE id=? AND estado="pendiente"',
      [intento, row.id]);
    try {
      let waMessageId;
      if (row.media_path) {
        const ruta = path.resolve(uploadsDir, path.basename(row.media_path));
        if (!ruta.startsWith(uploadsDir + path.sep) || !fs.existsSync(ruta)) {
          throw new Error('No se encontró el archivo adjunto.');
        }
        const mime = String(row.media_mime || '').toLowerCase();
        if (!tiposImagen.has(mime)) throw new Error('Tipo de imagen no permitido.');
        waMessageId = await whatsappApi.sendImage(recipient, {
          buffer: fs.readFileSync(ruta),
          mime,
          caption: row.cuerpo || '',
          filename: row.media_name || path.basename(ruta)
        });
      } else {
        waMessageId = await whatsappApi.sendText(recipient, row.cuerpo);
      }
      await pool.query(
        'UPDATE mensajes SET estado="enviado",wa_message_id=?,wa_error=NULL WHERE id=? AND estado="pendiente"',
        [waMessageId, row.id]);
      console.log('➡ Enviado a ' + row.wa_numero);
    } catch (error) {
      console.error('Error enviando mensaje ' + row.id + ':', error.message);
      const estado = error instanceof MetaApiError && error.retryable && intento < 5
        ? 'pendiente'
        : 'fallido';
      await pool.query(
        'UPDATE mensajes SET estado=?,wa_error=? WHERE id=? AND estado="pendiente"',
        [estado, String(error.message).slice(0, 1000), row.id]);
    }
  }
}

async function enviarAvisosDemora() {
  if (!estadoHorarioAtencion().abierto) return;

  const [candidatos] = await pool.query(
    `SELECT c.id
       FROM conversaciones c
       JOIN departamentos d ON d.id=c.departamento_id
       JOIN mensajes entrada ON entrada.id=(
         SELECT MAX(m.id) FROM mensajes m
          WHERE m.conversacion_id=c.id AND m.direccion='in' AND m.id>=c.inicio_mensaje_id
       )
      WHERE c.estado IN ('nuevo','atencion')
        AND c.inicio_mensaje_id IS NOT NULL
        AND entrada.creado_en<=DATE_SUB(NOW(), INTERVAL ? MINUTE)
        AND (c.ultimo_aviso_demora_mensaje_id IS NULL OR c.ultimo_aviso_demora_mensaje_id<entrada.id)
        AND NOT EXISTS (
          SELECT 1 FROM mensajes respuesta
           WHERE respuesta.conversacion_id=c.id AND respuesta.direccion='out'
             AND respuesta.usuario_id IS NOT NULL AND respuesta.eliminado_todos_en IS NULL
             AND respuesta.estado IN ('pendiente','enviado')
             AND respuesta.id>entrada.id
        )
      ORDER BY entrada.id ASC LIMIT 50`,
    [CFG.demoraAvisoAgenteMinutos]);
  if (!candidatos.length) return;

  const textos = await getTextos();
  const plantilla = textos.bot_aviso_demora_agente
    || 'Una disculpa por la demora. El equipo de {departamento} todavía no ha podido atenderte. Ya recibimos tu mensaje y te responderemos tan pronto como sea posible. Gracias por tu paciencia.';

  for (const candidato of candidatos) {
    const conexion = await pool.getConnection();
    try {
      await conexion.beginTransaction();
      const [conversaciones] = await conexion.query(
        `SELECT c.estado,c.departamento_id,c.inicio_mensaje_id,c.ultimo_aviso_demora_mensaje_id,d.nombre AS departamento
           FROM conversaciones c
           JOIN departamentos d ON d.id=c.departamento_id
          WHERE c.id=? FOR UPDATE`,
        [candidato.id]);
      const conversacion = conversaciones[0];
      if (!conversacion || !['nuevo', 'atencion'].includes(conversacion.estado)
          || !conversacion.inicio_mensaje_id) {
        await conexion.commit();
        continue;
      }

      const [entradas] = await conexion.query(
        `SELECT id FROM mensajes
          WHERE conversacion_id=? AND direccion='in' AND id>=?
          ORDER BY id DESC LIMIT 1`,
        [candidato.id, conversacion.inicio_mensaje_id]);
      const entrada = entradas[0];
      if (!entrada || (conversacion.ultimo_aviso_demora_mensaje_id !== null
          && Number(conversacion.ultimo_aviso_demora_mensaje_id) >= Number(entrada.id))) {
        await conexion.commit();
        continue;
      }

      const [vencida] = await conexion.query(
        'SELECT 1 FROM mensajes WHERE id=? AND creado_en<=DATE_SUB(NOW(), INTERVAL ? MINUTE)',
        [entrada.id, CFG.demoraAvisoAgenteMinutos]);
      if (!vencida.length) {
        await conexion.commit();
        continue;
      }

      const [respuestas] = await conexion.query(
        `SELECT id FROM mensajes
          WHERE conversacion_id=? AND direccion='out' AND usuario_id IS NOT NULL
            AND estado IN ('pendiente','enviado') AND eliminado_todos_en IS NULL
            AND id>? LIMIT 1`,
        [candidato.id, entrada.id]);
      if (respuestas.length) {
        await conexion.commit();
        continue;
      }

      const mensaje = plantilla.replaceAll('{departamento}', conversacion.departamento);
      await conexion.query(
        'INSERT INTO mensajes (conversacion_id,direccion,cuerpo,estado) VALUES (?,"out",?,"pendiente")',
        [candidato.id, mensaje]);
      await conexion.query(
        'UPDATE conversaciones SET ultimo_aviso_demora_mensaje_id=? WHERE id=?',
        [entrada.id, candidato.id]);
      await conexion.commit();
      console.log('➡ Aviso de demora en conversación ' + candidato.id);
    } catch (error) {
      if (conexion) await conexion.rollback();
      throw error;
    } finally {
      conexion.release();
    }
  }
}

async function encolarWebhook(payload) {
  if (payload?.object !== 'whatsapp_business_account' || !Array.isArray(payload.entry)) return;
  for (const entry of payload.entry) {
    for (const change of entry.changes || []) {
      if (change.field !== 'messages') continue;
      const value = change.value || {};
      if (value.metadata?.phone_number_id !== CFG.whatsapp.phoneNumberId) continue;
      const contacts = Array.isArray(value.contacts) ? value.contacts : [];
      for (const message of value.messages || []) {
        if (!message.id) continue;
        const eventId = 'message:' + message.id;
        await pool.query(
          'INSERT IGNORE INTO whatsapp_webhook_events (event_id,tipo,payload) VALUES (?,"mensaje",?)',
          [eventId, JSON.stringify({ message, contacts })]);
      }
      for (const status of value.statuses || []) {
        if (!status.id || !status.status) continue;
        const eventId = `status:${status.id}:${status.status}:${status.timestamp || ''}`;
        await pool.query(
          'INSERT IGNORE INTO whatsapp_webhook_events (event_id,tipo,payload) VALUES (?,"estado",?)',
          [eventId, JSON.stringify(status)]);
      }
    }
  }
}

function recipientFromWebhook(message, contacts) {
  const contact = contacts.find(item =>
    (message.from && item.wa_id === message.from)
    || (message.from_user_id && item.user_id === message.from_user_id)) || contacts[0] || {};
  const phone = String(message.from || contact.wa_id || '').replace(/\D/g, '');
  const bsuid = message.from_user_id || contact.user_id || '';
  if (bsuid) {
    return {
      recipient: { type: 'bsuid', value: String(bsuid) },
      recipientId: 'bsuid:' + String(bsuid),
      numero: phone || 'id:' + String(bsuid),
      nombre: contact.profile?.name || null
    };
  }
  if (phone) {
    return {
      recipient: { type: 'phone', value: phone },
      recipientId: phone,
      numero: phone,
      nombre: contact.profile?.name || null
    };
  }
  return null;
}

async function procesarWebhookMensaje(payload) {
  const message = payload.message || {};
  if (message.id) {
    const [existing] = await pool.query(
      'SELECT id FROM mensajes WHERE wa_message_id=? AND direccion="in" LIMIT 1',
      [message.id]);
    if (existing.length) return;
  }
  const recipientInfo = recipientFromWebhook(message, payload.contacts || []);
  if (!recipientInfo) {
    throw new Error('El webhook no incluye un teléfono ni un identificador de usuario.');
  }

  const text = message.text?.body
    || message.image?.caption
    || message.interactive?.button_reply?.title
    || message.interactive?.list_reply?.title
    || '';
  const media = message.type === 'image' ? await guardarImagenEntrante(message.image) : null;
  if (!text && !media) {
    console.log('Mensaje de tipo no compatible recibido:', message.type || 'desconocido');
    return;
  }
  await procesarMensaje(
    recipientInfo.recipient,
    recipientInfo.numero,
    recipientInfo.nombre,
    text,
    media,
    message.id
  );
}

async function procesarEstadoWebhook(status) {
  if (status.status === 'failed') {
    const detalle = status.errors?.[0]?.title || status.errors?.[0]?.message || 'Error reportado por Meta.';
    console.error('Meta reportó fallo de envío para ' + status.id + ': ' + detalle);
    await pool.query(
      'UPDATE mensajes SET estado="fallido",wa_error=? WHERE wa_message_id=? AND direccion="out"',
      [String(detalle).slice(0, 1000), status.id]);
    return;
  }
  if (['sent', 'delivered', 'read'].includes(status.status)) {
    await pool.query(
      'UPDATE mensajes SET estado="enviado",wa_error=NULL WHERE wa_message_id=? AND direccion="out" AND estado="pendiente"',
      [status.id]);
  }
}

async function procesarWebhooksPendientes() {
  const [events] = await pool.query(
    `SELECT event_id,tipo,payload,intentos
       FROM whatsapp_webhook_events
      WHERE estado='pendiente'
      ORDER BY creado_en ASC LIMIT 10`);
  for (const event of events) {
    const [claimed] = await pool.query(
      'UPDATE whatsapp_webhook_events SET estado="procesando" WHERE event_id=? AND estado="pendiente"',
      [event.event_id]);
    if (claimed.affectedRows !== 1) continue;
    try {
      const payload = JSON.parse(event.payload);
      if (event.tipo === 'mensaje') {
        await procesarWebhookMensaje(payload);
      } else {
        await procesarEstadoWebhook(payload);
      }
      await pool.query(
        'UPDATE whatsapp_webhook_events SET estado="procesado",procesado_en=NOW(),ultimo_error=NULL WHERE event_id=?',
        [event.event_id]);
    } catch (error) {
      const reintentos = Number(event.intentos) + 1;
      const estado = error instanceof MetaApiError && error.retryable && reintentos < 3
        ? 'pendiente'
        : 'fallido';
      await pool.query(
        'UPDATE whatsapp_webhook_events SET estado=?,intentos=?,ultimo_error=? WHERE event_id=?',
        [estado, reintentos, String(error.message).slice(0, 1000), event.event_id]);
      console.error('Error procesando webhook ' + event.event_id + ':', error.message);
    }
  }
}

function validarConfiguracionMeta() {
  const requeridas = [
    ['META_ACCESS_TOKEN', CFG.whatsapp.accessToken],
    ['META_PHONE_NUMBER_ID', CFG.whatsapp.phoneNumberId],
    ['META_APP_SECRET', CFG.whatsapp.appSecret],
    ['META_WEBHOOK_VERIFY_TOKEN', CFG.whatsapp.verifyToken]
  ];
  const faltantes = requeridas.filter(([, value]) => !value).map(([name]) => name);
  if (faltantes.length) {
    throw new Error('Faltan variables locales de Meta: ' + faltantes.join(', ') + '.');
  }
  if (Number(process.versions.node.split('.')[0]) < 18) {
    throw new Error('WhatsApp Cloud API requiere Node.js 18 o posterior.');
  }
  if (!/^v\d+\.\d+$/.test(CFG.whatsapp.apiVersion)) {
    throw new Error('META_API_VERSION debe tener el formato vNN.N.');
  }
  if (!Number.isInteger(CFG.demoraAvisoAgenteMinutos) || CFG.demoraAvisoAgenteMinutos < 1) {
    throw new Error('demoraAvisoAgenteMinutos debe ser un entero de al menos 1.');
  }
  if (!CFG.whatsapp.webhookPath.startsWith('/') || CFG.whatsapp.webhookPath.includes('..')) {
    throw new Error('META_WEBHOOK_PATH debe ser una ruta local absoluta válida.');
  }
  if (!Number.isInteger(CFG.whatsapp.webhookPort) || CFG.whatsapp.webhookPort < 1 || CFG.whatsapp.webhookPort > 65535) {
    throw new Error('META_WEBHOOK_PORT debe ser un puerto válido entre 1 y 65535.');
  }
}

async function iniciar() {
  validarConfiguracionMeta();
  whatsappApi = new WhatsAppCloudApi(CFG.whatsapp);
  await initDb();
  await pool.query(
    'UPDATE whatsapp_webhook_events SET estado="pendiente" WHERE estado="procesando"');
  await pool.query(
    'DELETE FROM whatsapp_webhook_events WHERE estado IN ("procesado","fallido") AND creado_en < DATE_SUB(NOW(), INTERVAL 90 DAY)');

  webhookServer = createWebhookServer({
    path: CFG.whatsapp.webhookPath,
    verifyToken: CFG.whatsapp.verifyToken,
    appSecret: CFG.whatsapp.appSecret,
    onEvent: encolarWebhook
  });
  await new Promise((resolve, reject) => {
    webhookServer.once('error', reject);
    webhookServer.listen(CFG.whatsapp.webhookPort, CFG.whatsapp.webhookHost, resolve);
  });
  console.log(`✔ Webhook Meta escuchando en http://${CFG.whatsapp.webhookHost}:${CFG.whatsapp.webhookPort}${CFG.whatsapp.webhookPath}`);

  temporizadorPendientes = setInterval(async () => {
    if (procesandoPendientes) return;
    procesandoPendientes = true;
    try {
      await enviarPendientes();
    } catch (error) {
      console.error('Error procesando mensajes pendientes:', error.message);
    } finally {
      procesandoPendientes = false;
    }
  }, CFG.intervaloEnvioMs);

  temporizadorWebhooks = setInterval(async () => {
    if (procesandoWebhooks) return;
    procesandoWebhooks = true;
    try {
      await procesarWebhooksPendientes();
    } catch (error) {
      console.error('Error procesando webhooks pendientes:', error.message);
    } finally {
      procesandoWebhooks = false;
    }
  }, 1000);

  temporizadorAvisosDemora = setInterval(async () => {
    if (procesandoAvisosDemora) return;
    procesandoAvisosDemora = true;
    try {
      await enviarAvisosDemora();
    } catch (error) {
      console.error('Error enviando avisos de demora:', error.message);
    } finally {
      procesandoAvisosDemora = false;
    }
  }, 30000);
}

async function cerrar() {
  clearInterval(temporizadorPendientes);
  clearInterval(temporizadorWebhooks);
  clearInterval(temporizadorAvisosDemora);
  if (webhookServer) {
    await new Promise(resolve => webhookServer.close(resolve));
  }
  if (pool) await pool.end();
}

process.once('SIGINT', () => cerrar().finally(() => process.exit(0)));
process.once('SIGTERM', () => cerrar().finally(() => process.exit(0)));

iniciar().catch(error => {
  console.error('Fallo al iniciar la integración de WhatsApp Cloud API:', error.message);
  process.exit(1);
});
