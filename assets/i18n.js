(function () {
  const translations = {
    'Panel de WhatsApp': 'WhatsApp Dashboard',
    'Panel WhatsApp': 'WhatsApp Dashboard',
    'Panel de Atención WhatsApp — Escuela': 'WhatsApp Support Panel — School',
    'Idioma': 'Language',
    'Bandeja': 'Inbox',
    'M&eacute;tricas': 'Metrics',
    'Métricas': 'Metrics',
    'Usuarios': 'Users',
    'Textos': 'Messages',
    'Opciones por departamento': 'Department options',
    'Probar sonido': 'Test sound',
    'Salir': 'Log out',
    'Cambiar tema': 'Change theme',
    'Activar modo claro': 'Switch to light mode',
    'Activar modo oscuro': 'Switch to dark mode',
    'Panel WhatsApp Escuela - Ingreso': 'WhatsApp School Dashboard - Sign in',
    'Panel de atención': 'Support dashboard',
    'Centro de conversaciones WhatsApp': 'WhatsApp conversation center',
    'THE MAYAN': 'THE MAYAN',
    'SCHOOL': 'SCHOOL',
    'Bienvenida': 'Welcome',
    'Robot asistente de The Mayan School': 'The Mayan School assistant robot',
    'ASISTENTE VIRTUAL': 'VIRTUAL ASSISTANT',
    '¡Hola! 👋': 'Hello! 👋',
    'Bienvenido(a) al asistente virtual de': 'Welcome to the virtual assistant at',
    'Conectando a nuestra comunidad': 'Connecting our community',
    'Usuario o contrasena incorrectos.': 'Incorrect username or password.',
    'Tu contraseña quedó configurada. Ya puedes iniciar sesión con tu correo.': 'Your password is set. You can now sign in with your email.',
    'Tu contraseña se restableció. Ya puedes iniciar sesión.': 'Your password has been reset. You can now sign in.',
    'Correo electrónico o usuario anterior': 'Email address or legacy username',
    'Correo electrónico o usuario': 'Email address or username',
    'Ingresa tu correo o usuario': 'Enter your email or username',
    'Ingresa tu contraseña': 'Enter your password',
    'Contrase&ntilde;a': 'Password',
    'Contraseña': 'Password',
    'Mostrar contraseña': 'Show password',
    'Ocultar contraseña': 'Hide password',
    'Ingresar': 'Sign in',
    '¿Olvidaste tu contraseña?': 'Forgot your password?',
    'Restablecer contraseña': 'Reset password',
    'Recuperar contraseña': 'Recover password',
    'Configurar contraseña': 'Set password',
    'Configura tu contraseña': 'Set your password',
    'Solicitar otro enlace': 'Request another link',
    'Elige una contraseña nueva para tu cuenta.': 'Choose a new password for your account.',
    'Confirmar contraseña': 'Confirm password',
    'Guardar contraseña': 'Save password',
    'Escribe el correo asociado a tu cuenta y te enviaremos un enlace para restablecerla.': 'Enter the email address linked to your account and we will send you a password reset link.',
    'Correo electrónico': 'Email address',
    'Enviar enlace': 'Send link',
    'Volver a iniciar sesión': 'Back to sign in',
    'Ir a iniciar sesión': 'Go to sign in',
    'Volver al inicio de sesión': 'Back to sign in',
    'La contraseña debe tener al menos 8 caracteres.': 'The password must be at least 8 characters long.',
    'Las contraseñas no coinciden.': 'The passwords do not match.',
    'El enlace no es válido, ya se utilizó o venció. Solicita otro para restablecer tu contraseña.': 'This link is invalid, already used, or expired. Request another password reset link.',
    'Si el correo está asociado a una cuenta activa, recibirás un enlace para restablecer la contraseña. Revisa también tu carpeta de correo no deseado.': 'If this email is linked to an active account, you will receive a password reset link. Check your spam folder too.',
    'La invitación no es válida, ya se utilizó o venció.': 'This invitation is invalid, already used, or expired.',
    'La invitación ya se utilizó o venció. Solicita otra al administrador.': 'This invitation was already used or expired. Ask the administrator for another.',
    'No se pudo guardar la contraseña. Intenta de nuevo.': 'Could not save the password. Try again.',
    'Tu cuenta está lista. Ya puedes ingresar con': 'Your account is ready. You can now sign in with',
    'Elige una contraseña para tu cuenta.': 'Choose a password for your account.',

    'Historial': 'History',
    'Inbox': 'Inbox',
    'Navegación principal': 'Main navigation',
    'Bandeja de mensajes': 'Message inbox',
    'Conversaciones': 'Conversations',
    'Buscar contacto...': 'Search contacts...',
    'Buscar contacto': 'Search contacts',
    'Filtrar por departamento': 'Filter by department',
    'Todos los departamentos': 'All departments',
    'Mostrar': 'Show',
    'Filtrar por estado': 'Filter by status',
    'Todos': 'All',
    'Nuevo': 'New',
    'En atención': 'In progress',
    'Resuelto': 'Resolved',
    'Menú': 'Menu',
    'No hay conversaciones con estos filtros.': 'No conversations match these filters.',
    'Sin departamento': 'No department',
    'En men&uacute;': 'In menu',
    'En menú': 'In menu',
    'Atención histórica · última calificación': 'Previous support · latest rating',
    'Mostrando': 'Showing',
    'Conversación': 'Conversation',
    'Información del contacto': 'Contact information',
    'Chat': 'Chat',
    'Salir de esta conversación': 'Leave this conversation',
    'Cerrar chat': 'Close chat',
    'Todavía no hay mensajes en esta conversación.': 'There are no messages in this conversation yet.',
    'Este mensaje se quitó del panel.': 'This message was removed from the dashboard.',
    'La API oficial no permite borrarlo de WhatsApp.': 'The official API does not allow deleting it from WhatsApp.',
    'Imagen adjunta': 'Attached image',
    'Sistema': 'System',
    'En cola': 'Queued',
    'Enviado': 'Sent',
    'Error de envío': 'Send failed',
    'Quitar del panel': 'Remove from dashboard',
    'Vista histórica de solo lectura. Los mensajes de otros departamentos no se muestran aquí.': 'Read-only history view. Messages from other departments are not shown here.',
    'El contacto aún no ha seleccionado un departamento. Puedes revisar sus mensajes aquí.': 'The contact has not selected a department yet. You can review their messages here.',
    'Adjuntar imagen JPG, PNG o WebP (máximo 5 MB)': 'Attach a JPG, PNG, or WebP image (5 MB max)',
    'Adjuntar imagen': 'Attach image',
    'Abrir emojis': 'Open emoji picker',
    'Selecciona un emoji': 'Select an emoji',
    'Insertar ': 'Insert ',
    'Escribe un mensaje...': 'Write a message...',
    'Escribe un mensaje': 'Write a message',
    'Enter para enviar · Shift + Enter para nueva línea': 'Press Enter to send · Shift + Enter for a new line',
    'Resolver conversación': 'Resolve conversation',
    'Enviar': 'Send',
    'Escribe para reabrir esta conversación...': 'Write a message to reopen this conversation...',
    'Chat cerrado · al enviar una respuesta, se reabrirá.': 'Chat closed · sending a reply will reopen it.',
    'Reabrir y enviar': 'Reopen and send',
    'Conversación resuelta. Para reabrirla necesitas permiso para cambiar su estado.': 'Conversation resolved. You need permission to change its status to reopen it.',
    'No tienes permiso para responder en esta conversación.': 'You do not have permission to reply to this conversation.',
    'Selecciona una conversación': 'Select a conversation',
    'Elige un contacto de la lista para ver sus mensajes.': 'Choose a contact from the list to view their messages.',
    'Contacto': 'Contact',
    'Información del cliente': 'Customer information',
    'Detalles de la conversación': 'Conversation details',
    'Agente asignado': 'Assigned agent',
    'Sin asignar': 'Unassigned',
    'Mensajes visibles': 'Visible messages',
    'Creada': 'Created',
    'Calificación de atención': 'Support rating',
    'Estado de atención': 'Support status',
    'El contacto todavía no selecciona un departamento.': 'The contact has not selected a department yet.',
    'Esta atención histórica es de solo lectura.': 'This historical support session is read-only.',
    'Cambiar estado': 'Change status',
    'Guardar estado': 'Save status',
    'La información del contacto aparecerá aquí.': 'Contact information will appear here.',
    'Vista histórica de': 'History for',
    'Solo se muestran los mensajes de esa atención.': 'Only messages from that support session are shown.',
    '¿Quitar este mensaje del panel? La API oficial no borra mensajes ya enviados en WhatsApp.': 'Remove this message from the dashboard? The official API cannot delete messages already sent on WhatsApp.',
    '¿Marcar esta conversación como resuelta?': 'Mark this conversation as resolved?',
    'No se pudieron actualizar los mensajes.': 'Could not refresh messages.',
    'Vista previa de la imagen': 'Image preview',
    'Quitar': 'Remove',
    'Quitar opción': 'Remove option',
    'Quitar opción ': 'Remove option ',

    'Métricas de atención': 'Support metrics',
    'Conversaciones y calificaciones por período, departamento y agente.': 'Conversations and ratings by period, department, and agent.',
    'Período': 'Period',
    'Últimos 30 días': 'Last 30 days',
    'Últimos 90 días': 'Last 90 days',
    'Últimos 12 meses': 'Last 12 months',
    'Departamento': 'Department',
    'Agente': 'Agent',
    'Todos los agentes': 'All agents',
    'Filtrar': 'Filter',
    'Exportar Excel': 'Export Excel',
    'Generar PDF': 'Generate PDF',
    'Resumen del período': 'Period summary',
    'Total del período': 'Period total',
    'Nuevas': 'New',
    'Conversaciones nuevas': 'New conversations',
    'Solicitudes en proceso': 'Requests in progress',
    'Resueltas': 'Resolved',
    'Atendidas correctamente': 'Successfully handled',
    'Satisfacción': 'Satisfaction',
    'Actividad de conversaciones': 'Conversation activity',
    'Últimos 7 días': 'Last 7 days',
    'Actividad de conversaciones de los últimos 7 días': 'Conversation activity over the last 7 days',
    'Comparación diaria de conversaciones recibidas y conversaciones resueltas.': 'Daily comparison of received and resolved conversations.',
    'Recibidas': 'Received',
    'Satisfacción de los usuarios': 'Customer satisfaction',
    'Calificación promedio': 'Average rating',
    'Satisfechos': 'Satisfied',
    'Rendimiento por departamento': 'Performance by department',
    'Primera respuesta': 'First response',
    'Calificaciones': 'Ratings',
    'Promedio': 'Average',
    'Cumplimiento': 'Completion',
    'No hay departamentos para mostrar.': 'No departments to display.',
    'Ranking de agentes': 'Agent rankings',
    'Todavía no hay actividad de agentes en este período.': 'There is no agent activity in this period yet.',
    'Sin calificaciones': 'No ratings',
    'Otros indicadores': 'Other indicators',
    'Promedio del período': 'Period average',
    'Mensajes del período': 'Messages in period',
    'Entrantes y salientes': 'Incoming and outgoing',
    'Tasa de resolución': 'Resolution rate',

    'Gestión de usuarios': 'User management',
    'Administra los usuarios y sus permisos desde un solo lugar.': 'Manage users and their permissions in one place.',
    '＋ Nuevo usuario': '＋ New user',
    'Crear nuevo usuario': 'Create new user',
    'Configura sus datos de acceso y permisos de atención.': 'Set up their sign-in details and support permissions.',
    'Nombre completo': 'Full name',
    'Correo para iniciar sesión': 'Sign-in email',
    'Rol': 'Role',
    'Administrador': 'Administrator',
    'Soporte': 'Support',
    'Método de acceso': 'Sign-in method',
    'Asignar contraseña ahora': 'Set password now',
    'Enviar invitación por correo': 'Send email invitation',
    'Contraseña (mínimo 8 caracteres)': 'Password (at least 8 characters)',
    'La invitación permite que el usuario defina su contraseña por correo. El envío requiere que el correo esté configurado en el servidor.': 'The invitation lets the user set a password by email. Email must be configured on the server to send it.',
    'La contraseña se guarda de forma segura.': 'The password is stored securely.',
    'Cuenta activa': 'Account active',
    'Crear usuario': 'Create user',
    'Editar usuario:': 'Edit user:',
    'Seleccionar usuario': 'Select user',
    'Volver a la lista': 'Back to list',
    'Sin correo (cuenta anterior)': 'No email (legacy account)',
    'Si el correo está vacío, esta cuenta conserva su acceso anterior por nombre de usuario. Al agregar un correo, iniciará sesión con ese correo. Configura también sus permisos de atención.': 'If the email is blank, this account keeps its legacy username sign-in. Add an email address to use it to sign in. You can also configure support permissions.',
    'Los administradores tienen acceso completo. Selecciona un agente o soporte para personalizar permisos.': 'Administrators have full access. Select an agent or support user to customize permissions.',
    'Nueva contraseña (opcional)': 'New password (optional)',
    'Guardar cambios': 'Save changes',
    'Lista de usuarios': 'User list',
    'Buscar usuarios': 'Search users',
    'Buscar usuario...': 'Search users...',
    'Filtrar por rol': 'Filter by role',
    'Todos los roles': 'All roles',
    'Recargar': 'Refresh',
    'Nombre': 'Name',
    'Correo / acceso': 'Email / sign-in',
    'Estado': 'Status',
    'Creado': 'Created',
    'Acciones': 'Actions',
    'Editar usuario': 'Edit user',
    'Acceso anterior:': 'Legacy sign-in:',
    'Invitación pendiente': 'Invitation pending',
    'Invitación pendiente · inactiva': 'Invitation pending · inactive',
    'Invitación vencida': 'Invitation expired',
    'Activo': 'Active',
    'Inactivo': 'Inactive',
    '¿Bloquear o desbloquear este usuario?': 'Block or unblock this user?',
    'Crear y enviar invitación': 'Create and send invitation',
    'Total de usuarios': 'Total users',
    'Usuarios activos': 'Active users',
    'Usuarios bloqueados': 'Blocked users',
    'Ver conversaciones asignadas a mí': 'View conversations assigned to me',
    'Ver todas las conversaciones del departamento': 'View all department conversations',
    'Ver conversaciones resueltas y el historial de meses anteriores': 'View resolved conversations and history from previous months',
    'Responder y eliminar mensajes de mis conversaciones asignadas': 'Reply to and delete messages in my assigned conversations',
    'Responder y eliminar mensajes de cualquier conversación visible': 'Reply to and delete messages in any visible conversation',
    'Cambiar estado y resolver conversaciones': 'Change status and resolve conversations',
    'Ver métricas': 'View metrics',

    'Textos del sistema': 'System messages',
    'Menú completo que recibe la persona': 'Full menu sent to the customer',
    'Confirmación al asignar el departamento': 'Department assignment confirmation',
    'Cierre de conversación y solicitud de calificación': 'Conversation closing and rating request',
    'Ayuda cuando la calificación no es válida': 'Help when a rating is invalid',
    'Agradecimiento después de calificar': 'Thank-you after rating',
    'Bienvenida inicial del bot': 'Bot welcome message',
    'Pregunta del menú principal': 'Main menu prompt',
    'Texto de ayuda para volver al menú': 'Help text for returning to the menu',
    'Edita aquí los mensajes completos que recibe la persona por WhatsApp. Las variables disponibles son': 'Edit the full messages people receive on WhatsApp here. Available variables are',
    'Departamentos del menú de WhatsApp': 'WhatsApp menu departments',
    'Agrega nuevas áreas o edita el nombre, la opción del menú, la clave interna y la disponibilidad de las existentes.': 'Add new departments or edit existing names, menu options, internal keys, and availability.',
    'Solo se pueden eliminar departamentos sin usuarios, conversaciones ni calificaciones asociadas. Para conservar su historial, desactívalos.': 'Only departments without users, conversations, or ratings can be deleted. Deactivate a department to preserve its history.',
    'Opción del menú': 'Menu option',
    'Nombre del departamento': 'Department name',
    'Clave interna': 'Internal key',
    '(opcional, se genera automáticamente)': '(optional, generated automatically)',
    'Agregar departamento': 'Add department',
    'Opción': 'Option',
    'Activo en el menú': 'Active in menu',
    'Acción': 'Action',
    'Eliminar': 'Delete',
    'Guardar departamentos': 'Save departments',
    'PERSONALIZA LA EXPERIENCIA': 'CUSTOMIZE THE EXPERIENCE',
    'Diseña el menú que verá cada persona al elegir un área. Puedes ofrecer respuestas rápidas o conectarla con un agente.': 'Design the menu people see when choosing a department. Offer quick replies or connect them with an agent.',
    'Departamento inactivo': 'Department inactive',
    'Menú de atención': 'Support menu',
    'opción': 'option',
    'opciones': 'options',
    'Nombre de la opción': 'Option name',
    'Al elegir esta opción': 'When this option is selected',
    'Pasar con un agente': 'Connect with an agent',
    'Mostrar respuesta automática': 'Show automatic reply',
    'Respuesta automática': 'Automatic reply',
    'Agregar opción': 'Add option',
    'Guardar texto': 'Save message',
    'Así recibirá el menú:': 'This is how the menu will appear:',
    'Vista previa:': 'Preview:',
    'Así recibirá el mensaje:': 'This is how the message will appear:',
    'La lista de áreas y sus números se inserta automáticamente donde escribas': 'The list of departments and their numbers is inserted automatically wherever you enter',
    'Las variables disponibles son': 'The available variables are',
    'Puedes usar {departamento}, {opcion} y {nombreEscuela}; vista previa con un departamento activo.': 'You can use {departamento}, {opcion}, and {nombreEscuela}; preview uses an active department.',
    'Escribe el texto...': 'Enter the message...',
    'Ej. Recursos Humanos': 'E.g. Human Resources',
    'recursos-humanos': 'human-resources',
    'Ej. Consultar horarios': 'E.g. Ask about hours',
    'Escribe la respuesta que recibirá la persona.': 'Enter the reply people will receive.',
    'Cada departamento puede tener hasta 9 opciones.': 'Each department can have up to 9 options.',

    'Conversación reabierta. El mensaje se enviará por WhatsApp.': 'Conversation reopened. The message will be sent on WhatsApp.',
    'Mensaje en cola. El bot lo enviará en unos segundos por WhatsApp.': 'Message queued. The bot will send it on WhatsApp shortly.',
    'Mensaje quitado del panel. La API oficial no permite borrarlo de WhatsApp.': 'Message removed from the dashboard. The official API does not allow deleting it from WhatsApp.',
    'Mensaje quitado del panel; no se borra de WhatsApp.': 'Message removed from the dashboard; it is not deleted from WhatsApp.',
    'Conversación resuelta y solicitud de calificación enviada.': 'Conversation resolved and rating request sent.',
    'Estado de la conversación actualizado.': 'Conversation status updated.',
    'No se pudo guardar la respuesta. Intenta de nuevo.': 'Could not save the reply. Try again.',
    'No se pudo actualizar el estado. Intenta de nuevo.': 'Could not update the status. Try again.',
    'Este mensaje ya fue quitado del panel.': 'This message was already removed from the dashboard.',
    'No tienes permiso para modificar esta conversación.': 'You do not have permission to modify this conversation.',
    'No se encontró la conversación seleccionada.': 'The selected conversation was not found.',
    'Esta es una vista histórica de otro departamento y no se puede modificar.': 'This is a historical view for another department and cannot be modified.',
    'No tienes permiso para eliminar mensajes de esta conversación.': 'You do not have permission to delete messages from this conversation.',
    'No se encontró el mensaje seleccionado.': 'The selected message was not found.',
    'No se puede cambiar el estado hasta que el contacto seleccione un departamento.': 'The status cannot be changed until the contact selects a department.',
    'No tienes permiso para cambiar el estado de esta conversación.': 'You do not have permission to change this conversation status.',
    'Cambiar foto de perfil': 'Change profile photo',
    'Foto de perfil': 'Profile photo',
    'La foto no puede pesar más de 5 MB.': 'The photo must be 5 MB or less.',
    'Selecciona una foto para subir.': 'Choose a photo to upload.',
    'No se pudo recibir la foto. Intenta de nuevo.': 'Could not receive the photo. Try again.',
    'Usa una imagen JPG, PNG o WebP válida.': 'Use a valid JPG, PNG, or WebP image.',
    'La imagen tiene dimensiones demasiado grandes.': 'The image dimensions are too large.',
    'No se pudo guardar la foto. Intenta de nuevo.': 'Could not save the photo. Try again.',
    'No se pudo actualizar la foto. Intenta de nuevo.': 'Could not update the photo. Try again.',
    'No se pudo mostrar la foto guardada. Recarga la página e intenta de nuevo.': 'Could not display the saved photo. Reload the page and try again.',
    'La sesión de seguridad venció. Recarga la página e intenta de nuevo.': 'The security session expired. Reload the page and try again.',
    'Método no permitido.': 'Method not allowed.'
  };

  const originalText = new WeakMap();
  const originalAttributes = new WeakMap();
  let language = 'es';

  function translateText(value) {
    const trimmed = value.trim();
    if (Object.prototype.hasOwnProperty.call(translations, trimmed)) {
      return value.replace(trimmed, translations[trimmed]);
    }

    let match = trimmed.match(/^(.+) - Panel WhatsApp$/);
    if (match) return value.replace(trimmed, translateText(match[1]) + ' - WhatsApp Dashboard');
    match = trimmed.match(/^Mostrando (\d+) conversaciones$/);
    if (match) return value.replace(trimmed, 'Showing ' + match[1] + ' conversations');
    match = trimmed.match(/^(\d+) opción$/);
    if (match) return value.replace(trimmed, match[1] + ' option');
    match = trimmed.match(/^(\d+) opciones$/);
    if (match) return value.replace(trimmed, match[1] + ' options');
    match = trimmed.match(/^Quitar opción (\d+)$/);
    if (match) return value.replace(trimmed, 'Remove option ' + match[1]);
    match = trimmed.match(/^Edita aquí los mensajes completos que recibe la persona por WhatsApp\./);
    if (match) return value.replace(trimmed, trimmed.replace('Edita aquí los mensajes completos que recibe la persona por WhatsApp.', 'Edit the full messages people receive on WhatsApp here.'));
    match = trimmed.match(/^Vista histórica de (.+) · Solo se muestran los mensajes de esa atención\.$/);
    if (match) return value.replace(trimmed, 'History for ' + match[1] + ' · Only messages from that support session are shown.');
    match = trimmed.match(/^Editar usuario: (.+)$/);
    if (match) return value.replace(trimmed, 'Edit user: ' + match[1]);
    match = trimmed.match(/^Atención histórica · última calificación (.+)$/);
    if (match) return value.replace(trimmed, 'Previous support · latest rating ' + match[1]);
    match = trimmed.match(/^(Dom|Lun|Mar|Mié|Jue|Vie|Sáb): (\d+) recibidas$/);
    if (match) {
      const days = { Dom: 'Sun', Lun: 'Mon', Mar: 'Tue', 'Mié': 'Wed', Jue: 'Thu', Vie: 'Fri', 'Sáb': 'Sat' };
      return value.replace(trimmed, days[match[1]] + ': ' + match[2] + ' received');
    }
    match = trimmed.match(/^(Dom|Lun|Mar|Mié|Jue|Vie|Sáb): (\d+) resueltas$/);
    if (match) {
      const days = { Dom: 'Sun', Lun: 'Mon', Mar: 'Tue', 'Mié': 'Wed', Jue: 'Thu', Vie: 'Fri', 'Sáb': 'Sat' };
      return value.replace(trimmed, days[match[1]] + ': ' + match[2] + ' resolved');
    }
    match = trimmed.match(/^Tu cuenta está lista\. Ya puedes ingresar con (.+)\.$/);
    if (match) return value.replace(trimmed, 'Your account is ready. You can now sign in with ' + match[1] + '.');
    match = trimmed.match(/^Hola (.+)\. Elige una contraseña para tu cuenta\.$/);
    if (match) return value.replace(trimmed, 'Hello ' + match[1] + '. Choose a password for your account.');
    return value;
  }

  function shouldSkipText(node) {
    const parent = node.parentElement;
    if (!parent || parent.closest('script,style,textarea,pre,code,[contenteditable="true"]')) return true;
    if (parent.tagName === 'OPTION') {
      const select = parent.closest('select');
      if (select && (
        select.matches('.permission-user-select')
        || (select.matches('[name="depto"],#metric-department,#metric-agent') && parent.value !== '0')
        || (select.name === 'departamento_id' && parent.value !== '')
      )) return true;
    }
    return Boolean(parent.closest(
      '.user-name-badge,.user-name,.user-email,.contact-profile,.chat-contact-title strong,' +
      '.conversation-topline strong,.conversation-department,.conversation-preview,.message-caption,' +
      '.message-preview pre,.department-title-wrap h3,.details-section dd,.agent-info strong,' +
      '.department-panel .metrics-data-table tbody td:first-child,.users-table tbody td:nth-child(6)'
    ));
  }

  function translateNode(node) {
    if (shouldSkipText(node)) return;
    if (!originalText.has(node)) originalText.set(node, node.nodeValue);
    const source = originalText.get(node);
    node.nodeValue = language === 'en' ? translateText(source) : source;
  }

  function translateAttributes(element) {
    ['title', 'aria-label', 'placeholder', 'alt'].forEach(function (name) {
      if (!element.hasAttribute(name)) return;
      let originals = originalAttributes.get(element);
      if (!originals) {
        originals = {};
        originalAttributes.set(element, originals);
      }
      if (!Object.prototype.hasOwnProperty.call(originals, name)) {
        originals[name] = element.getAttribute(name);
      }
      const source = originals[name];
      element.setAttribute(name, language === 'en' ? translateText(source) : source);
    });
  }

  function translateChangedAttribute(mutation) {
    const element = mutation.target;
    const name = mutation.attributeName;
    let originals = originalAttributes.get(element);
    if (!originals) {
      originals = {};
      originalAttributes.set(element, originals);
    }
    if (!Object.prototype.hasOwnProperty.call(originals, name)) {
      originals[name] = mutation.oldValue || element.getAttribute(name) || '';
    }
    const source = originals[name];
    const expected = language === 'en' ? translateText(source) : source;
    const current = element.getAttribute(name) || '';
    if (current !== expected && mutation.oldValue === expected) {
      originals[name] = current;
      const translated = language === 'en' ? translateText(current) : current;
      if (translated !== current) element.setAttribute(name, translated);
    }
  }

  function translateTree(root) {
    if (root.nodeType === Node.ELEMENT_NODE) {
      translateAttributes(root);
    }
    if (root.nodeType === Node.TEXT_NODE) {
      translateNode(root);
      return;
    }
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    let node;
    while ((node = walker.nextNode())) translateNode(node);
    if (root.querySelectorAll) {
      root.querySelectorAll('*').forEach(translateAttributes);
    }
  }

  function applyLanguage(nextLanguage) {
    language = nextLanguage === 'en' ? 'en' : 'es';
    document.documentElement.lang = language;
    translateTree(document.documentElement);
    const selector = document.getElementById('language-select');
    if (selector) selector.value = language;
    document.title = language === 'en'
      ? translateText(originalTitle)
      : originalTitle;
  }

  const originalTitle = document.title;
  const selector = document.getElementById('language-select');
  const savedLanguage = localStorage.getItem('language') || 'es';
  if (selector) {
    selector.addEventListener('change', function () {
      localStorage.setItem('language', selector.value);
      applyLanguage(selector.value);
    });
  }

  const nativeConfirm = window.confirm.bind(window);
  window.confirm = function (message) {
    return nativeConfirm(language === 'en' ? translateText(String(message)) : message);
  };
  const nativeAlert = window.alert.bind(window);
  window.alert = function (message) {
    nativeAlert(language === 'en' ? translateText(String(message)) : message);
  };

  const observer = new MutationObserver(function (mutations) {
    mutations.forEach(function (mutation) {
      if (mutation.type === 'attributes') {
        translateChangedAttribute(mutation);
      } else {
        mutation.addedNodes.forEach(function (node) {
          if (node.nodeType === Node.ELEMENT_NODE || node.nodeType === Node.TEXT_NODE) translateTree(node);
        });
      }
    });
  });
  observer.observe(document.documentElement, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeOldValue: true,
    attributeFilter: ['title', 'aria-label', 'placeholder', 'alt']
  });

  applyLanguage(savedLanguage);
})();
