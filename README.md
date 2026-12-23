=======================================================================
 CHATBOT WHATSAPP PARA ESCUELA + PANEL DE ATENCION POR DEPARTAMENTOS
 WhatsApp Business Platform Cloud API de Meta + base de datos MySQL
=======================================================================

QUE INCLUYE ESTE PAQUETE
------------------------
1) El PANEL web (PHP) con bandeja de tres paneles, filtros e historial mensual,
   disponible en español e inglés mediante el selector de idioma.
   Cada usuario también puede subir su foto de perfil desde su nombre en la barra superior.
2) El BOT de WhatsApp (carpeta "bot") que recibe los mensajes, muestra el
   menu y envia las respuestas que los agentes escriben en el panel.
3) La base de datos lista para importar (carpeta "sql").
4) Envio y recepcion de imagenes, calificacion de 1 a 5 estrellas y metricas
   de calificaciones por departamento y usuario.

Como funciona todo junto:
   Usuario WhatsApp  ->  BOT (menu)  ->  MySQL (XAMPP)  ->  PANEL (PHP)
   y las respuestas del panel regresan por el BOT al WhatsApp del usuario.


=======================================================================
 PARTE 1 - INSTALAR EL PANEL Y LA BASE DE DATOS (XAMPP)
=======================================================================

PASO 1. Copia la carpeta del proyecto a XAMPP.
   Copia TODA la carpeta "ChatBoot" dentro de:
        C:\xampp\htdocs\
   Debe quedar:  C:\xampp\htdocs\ChatBoot\

PASO 2. Enciende XAMPP.
   Abre "XAMPP Control Panel" y pulsa START en Apache y en MySQL.

PASO 3. Crea la base de datos (importar el .sql).
   a) Abre el navegador en:  http://localhost/phpmyadmin
   b) Arriba pulsa la pestana "Importar".
   c) Pulsa "Elegir archivo" y selecciona:
          ChatBoot\sql\whatsapp_escuela.sql
   d) Pulsa "Continuar" (abajo).
   Se creara la base "whatsapp_escuela" con los departamentos y usuarios.

PASO 4. Entra al panel.
   Abre:  http://localhost/ChatBoot/
   Ingresa con el administrador:
          Usuario:  admin
          Clave:    admin123

ACCESO POR CORREO E INVITACIONES
---------------------------------
En "Usuarios", las cuentas nuevas se crean con correo y puedes elegir entre
asignar una contraseña o enviar una invitacion para que la persona la defina.
Las invitaciones vencen a las 48 horas y solo se pueden usar una vez.

Las cuentas anteriores siguen aceptando su nombre de usuario. Para migrarlas,
edita cada cuenta, agrega su correo y guarda; desde entonces podrá iniciar
sesion con ese correo.

Si una persona olvida su contraseña, puede seleccionar "¿Olvidaste tu
contraseña?" en el inicio de sesión. Recibirá por correo un enlace de un solo
uso que vence en una hora. Esta función requiere que el correo SMTP descrito
abajo esté configurado y que la cuenta tenga un correo asociado.

Para enviar invitaciones por Gmail:
   1. Activa la verificacion en dos pasos de la cuenta remitente y genera una
      contraseña de aplicacion en la configuracion de seguridad de Google.
      No uses ni compartas la contraseña normal de Gmail.
   2. Copia mail_config.local.php.example como mail_config.local.php.
   3. En mail_config.local.php, escribe el correo remitente en "username" y
      "from_email", y pega la contraseña de aplicacion en "password".
   4. En config.php, confirma que APP_BASE_URL sea la direccion que usaran
      los destinatarios para abrir el panel.
   5. Ejecuta "composer install" dentro de C:\xampp\htdocs\ChatBoot para
      instalar PHPMailer.

El archivo mail_config.local.php esta bloqueado para acceso web. No lo
compartas ni lo subas a respaldos publicos. Si aun no configuras Gmail, puedes
crear usuarios asignandoles una contraseña desde el formulario.


=======================================================================
 USUARIOS DE DEMO (uno por departamento) - CAMBIALOS EN PRODUCCION
=======================================================================
   Administrador (ve todo):   admin            / admin123
   Soporte de IT:             soporte          / soporte123
   Depto de IT:               it               / it123
   Contabilidad:              contabilidad     / conta123
   Mantenimiento y Logistica: mantenimiento    / mant123
   Mercadeo:                  mercadeo         / merca123
   Quejas:                    quejas           / quejas123
   Super Intendente:          superintendente  / super123
   Secretaria:                secretaria       / secre123
   Conserjeria:               conserjeria      / conse123
   Transporte y Nineras:      transporte       / trans123

   * El administrador configura el alcance, historial, respuestas y metricas
     de cada usuario en "Usuarios".
   * Los mensajes anteriores a una nueva atencion quedan ocultos a los agentes.
   * El rol "soporte" es para personal de IT: puede entrar a "Textos" para
     editar los mensajes del bot y del sistema.


=======================================================================
 PARTE 2 - CONFIGURAR WHATSAPP CLOUD API DE META (sin QR de dispositivo)
=======================================================================

La integración oficial no vincula el bot como dispositivo y no usa el QR de
"Dispositivos vinculados". Meta entrega los mensajes a un webhook HTTPS y el
bot responde usando la Graph API. La configuración de Meta y la disponibilidad
del número deben completarse antes de activar el servicio.

PASO 1. Prepara la cuenta en Meta.
   1. En Meta for Developers crea una aplicación y agrega WhatsApp.
   2. Configura una cuenta de WhatsApp Business y agrega el número de pruebas
      o el número de la escuela.
   3. Guarda de forma privada el ID del número de teléfono, un token de acceso
      de larga duración y el secreto de la aplicación.
   4. Si el número ya está en la app WhatsApp Business, confirma en el flujo
      de Meta si es elegible para Coexistence antes de desvincularlo o migrarlo.
   5. El token debe tener el permiso whatsapp_business_messaging. Para
      producción usa un token de usuario del sistema y guárdalo de forma segura.

PASO 2. Configura los secretos localmente en Windows.
   Abre Inicio > "Editar las variables de entorno de esta cuenta" > Variables
   de usuario > Nueva. No pongas los valores secretos en archivos públicos ni
   los envíes por chat. Crea:
      META_ACCESS_TOKEN
      META_PHONE_NUMBER_ID
      META_APP_SECRET
      META_WEBHOOK_VERIFY_TOKEN
   META_WEBHOOK_VERIFY_TOKEN es un valor aleatorio que eliges tú y también
   escribirás en la configuración del webhook de Meta. META_API_VERSION y
   META_WEBHOOK_PORT son opcionales (por defecto v27.0 y 3001).

PASO 3. Publica el webhook por HTTPS.
   El bot escucha en http://127.0.0.1:3001/webhook. Meta no puede llamar a una
   IP privada ni a una dirección HTTP de XAMPP. Para pruebas necesitas un
   túnel HTTPS seguro hacia el puerto local 3001; para producción, un servidor
   con dominio y certificado HTTPS. En Meta configura esa URL, el token de
   verificación y suscribe el campo "messages".

PASO 4. Instala y arranca el servicio.
   Instala Node.js 18 o posterior desde https://nodejs.org. En una terminal:
       cd C:\xampp\htdocs\chatbot\bot
       npm.cmd install
       npm.cmd start
   Después de cambiar las variables de entorno, cierra sesión en Windows e
   inicia sesión de nuevo para que la tarea programada las reciba.

REGLAS Y LIMITES IMPORTANTES
   - Las respuestas libres solo se pueden enviar dentro de la ventana de
     atención de 24 horas desde el último mensaje del usuario. Fuera de ella
     se requieren plantillas aprobadas por Meta; el panel actual no gestiona
     plantillas.
   - El envío y recepción de imágenes admite JPG, PNG y WebP de hasta 5 MB.
   - La API oficial no ofrece borrar mensajes ya enviados desde este panel.
     "Quitar del panel" solo los oculta localmente.
   - Cambiar al número de producción requiere registrarlo en Meta y actualizar
     su Phone Number ID y credenciales; no requiere escanear un QR.
   - No cambies ni desvincules el número de la app WhatsApp Business hasta
     confirmar el flujo admitido por Meta para esa cuenta.


=======================================================================
 COMO PROBAR QUE TODO FUNCIONA
=======================================================================
1) Desde otro teléfono, escribe un "Hola" al número de pruebas.
2) El bot responde con el menu de los departamentos activos.
3) Responde con un numero (ej: 5 para Quejas).
4) El bot confirma y guarda la conversacion.
5) Entra al panel con un usuario autorizado para ese departamento, abre la
   conversacion en Inbox y escribe una respuesta.
6) Se puede adjuntar una imagen; al resolver, el bot solicita calificar la
   atencion con 1 a 5 y agradece la respuesta.
7) Las imagenes privadas se guardan bajo "uploads/messages". No quites los
   archivos .htaccess de las carpetas uploads, bot y sql.
8) Al iniciar el panel o el bot se agregan automaticamente las columnas nuevas
   que necesita la base de datos; haz una copia de seguridad antes de actualizar.

NOTA: la tarea programada inicia el bot al iniciar sesión en Windows. El
     webhook debe seguir disponible por HTTPS para que Meta pueda entregar
     los mensajes.

HORARIO DE ATENCION DEL BOT
---------------------------
El bot atiende de lunes a viernes, de 07:00 a 17:00, hora de Guatemala.
Fuera de ese horario continúa recibiendo y guardando mensajes, e informa al
contacto cuál es el horario. El aviso se envía una vez por conversación al
día. Puedes cambiar días, horas y zona horaria en bot/config.js.

AVISO AUTOMATICO POR DEMORA
---------------------------
Si un agente no responde, el bot envía una disculpa automática después de
cinco minutos desde el último mensaje de la persona, durante el horario de
atención. Fuera de ese horario se conserva el aviso de horario habitual. La
disculpa solo se envía una vez por cada mensaje pendiente y no se envía si un
agente ya respondió. Puedes cambiar el tiempo en bot/config.js y editar el
texto en "Textos".

OPCIONES DESPUES DE ELEGIR DEPARTAMENTO
---------------------------------------
En "Textos", configura un menú de hasta nueve opciones para cada departamento.
Cada opción puede pasar la conversación a un agente o mostrar una respuesta
automática; después de una respuesta automática, el bot vuelve a mostrar ese
menú. Si la conversación pasa a un agente, el panel registra cuál fue la opción
elegida. Los departamentos nuevos comienzan con "Hablar con un agente".


=======================================================================
 ANTES DE SACARLO A PRODUCCION (recomendado)
=======================================================================
 - Cambia TODAS las contrasenas de demo (desde el panel, seccion Usuarios).
 - Crea un usuario de MySQL que NO sea "root" y ponlo en config.php y en
   bot/config.js.
 - Mantén privados los tokens de Meta y usa un token de sistema de larga
   duración para producción.
 - Edita bot/config.js para poner el nombre real de la escuela en el saludo.
