// =====================================================================
// Configuración del bot (los secretos de Meta se leen del entorno local)
// =====================================================================
module.exports = {
  db: {
    host: '127.0.0.1',
    user: 'root',        // usuario por defecto de XAMPP
    password: '',        // clave por defecto de XAMPP (vacia)
    database: 'whatsapp_escuela',
    charset: 'utf8mb4'
  },
  // PHP CLI usa la misma configuración SMTP local del panel.
  phpExecutable: 'C:\\xampp\\php\\php.exe',
  // Cada cuantos milisegundos revisa si hay respuestas pendientes que enviar
  intervaloEnvioMs: 4000,
  // Minutos de espera antes de disculparse por una respuesta pendiente del departamento
  demoraAvisoAgenteMinutos: 5,
  whatsapp: {
    apiVersion: process.env.META_API_VERSION || 'v27.0',
    phoneNumberId: process.env.META_PHONE_NUMBER_ID || '',
    accessToken: process.env.META_ACCESS_TOKEN || '',
    appSecret: process.env.META_APP_SECRET || '',
    verifyToken: process.env.META_WEBHOOK_VERIFY_TOKEN || '',
    webhookHost: process.env.META_WEBHOOK_HOST || '127.0.0.1',
    webhookPort: Number(process.env.META_WEBHOOK_PORT || 3001),
    webhookPath: process.env.META_WEBHOOK_PATH || '/webhook'
  },

  horarioAtencion: {
    dias: [1, 2, 3, 4, 5],
    descripcionDias: 'lunes a viernes',
    horaInicio: '07:00',
    horaFin: '17:00',
    zonaHoraria: 'America/Guatemala',
    etiquetaZona: 'hora de Guatemala'
  },

  // Nombre de la escuela que aparece en el saludo del bot
  nombreEscuela: 'nuestra Escuela'
};
