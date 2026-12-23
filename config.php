<?php
// =====================================================================
// Configuracion de conexion a la base de datos (XAMPP / MySQL)
// Ajusta estos valores si tu XAMPP usa otro usuario o clave.
// =====================================================================

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'whatsapp_escuela');
define('DB_USER', 'root');   // En XAMPP el usuario por defecto es root
define('DB_PASS', '');       // En XAMPP la clave por defecto esta vacia
define('DB_CHARSET', 'utf8mb4');

// Usa la URL a la que pueden acceder quienes reciban las invitaciones.
define('APP_BASE_URL', 'http://192.168.110.232/chatbot');

// Zona horaria (ajusta a tu pais)
date_default_timezone_set('America/Guatemala');

// --- Conexion PDO (segura, con prepared statements) ---
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $opt = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opt);
        } catch (PDOException $e) {
            die('Error de conexion a la base de datos. Revisa config.php y que MySQL de XAMPP este encendido.');
        }
    }
    return $pdo;
}

// --- Utilidades de seguridad ---

// Escapar texto para evitar XSS al mostrarlo en HTML
function e($txt) {
    return htmlspecialchars((string)$txt, ENT_QUOTES, 'UTF-8');
}

// Token CSRF para formularios
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_check() {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? 'x')) {
        http_response_code(403);
        die('Token de seguridad invalido. Recarga la pagina e intenta de nuevo.');
    }
}

function enviar_invitacion_usuario($email, $nombre, $url) {
    $archivoConfiguracion = __DIR__ . '/mail_config.local.php';
    if (!is_file($archivoConfiguracion)) {
        throw new RuntimeException('Falta configurar el correo. Copia mail_config.local.php.example como mail_config.local.php y agrega una contraseña de aplicación de Google. También puedes asignar una contraseña al crear el usuario.');
    }

    if (!is_file(__DIR__ . '/vendor/autoload.php')) {
        throw new RuntimeException('Falta instalar PHPMailer. Ejecuta composer install en la carpeta ChatBoot o asigna una contraseña al crear el usuario.');
    }

    $configuracionCorreo = require $archivoConfiguracion;
    $camposRequeridos = ['host', 'port', 'username', 'password', 'from_email', 'from_name'];
    if (!is_array($configuracionCorreo)) {
        throw new RuntimeException('La configuración de correo no es válida. Revisa mail_config.local.php.');
    }
    foreach ($camposRequeridos as $campo) {
        if (empty($configuracionCorreo[$campo])) {
            throw new RuntimeException('Completa todos los valores de mail_config.local.php para enviar invitaciones.');
        }
    }
    if (!filter_var($configuracionCorreo['username'], FILTER_VALIDATE_EMAIL)
        || !filter_var($configuracionCorreo['from_email'], FILTER_VALIDATE_EMAIL)
        || !is_numeric($configuracionCorreo['port'])) {
        throw new RuntimeException('El usuario, remitente o puerto SMTP de mail_config.local.php no es válido.');
    }
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        require_once __DIR__ . '/vendor/autoload.php';
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)$configuracionCorreo['host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string)$configuracionCorreo['username'];
    $mail->Password = (string)$configuracionCorreo['password'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$configuracionCorreo['port'];
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 20;
    $mail->setFrom((string)$configuracionCorreo['from_email'], (string)$configuracionCorreo['from_name']);
    $mail->addAddress($email, $nombre);
    $asunto = 'Tu invitación a ChatBoot Mayan School';
    $nombreHtml = htmlspecialchars($nombre, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $urlHtml = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $cuerpoHtml = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>';
    $cuerpoHtml .= '<body style="margin:0;padding:0;background:#f3f5f9;font-family:Arial,Helvetica,sans-serif;color:#263247">';
    $cuerpoHtml .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0">Tu cuenta está lista. Configura tu contraseña para comenzar.</div>';
    $cuerpoHtml .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f3f5f9;padding:32px 12px"><tr><td align="center">';
    $cuerpoHtml .= '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background:#ffffff;border:1px solid #e6eaf0;border-radius:14px;overflow:hidden">';
    $cuerpoHtml .= '<tr><td style="padding:25px 32px;background:#5140bd;color:#ffffff"><div style="font-size:12px;font-weight:bold;letter-spacing:1.5px">MAYAN SCHOOL</div><div style="padding-top:6px;font-size:23px;font-weight:bold">ChatBoot</div></td></tr>';
    $cuerpoHtml .= '<tr><td style="padding:32px"><div style="margin-bottom:10px;color:#5140bd;font-size:13px;font-weight:bold;letter-spacing:1px">INVITACIÓN</div>';
    $cuerpoHtml .= '<h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;color:#202b3c">¡Hola, ' . $nombreHtml . '!</h1>';
    $cuerpoHtml .= '<p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#526174">Se creó una cuenta para ti en el panel de atención de ChatBoot Mayan School.</p>';
    $cuerpoHtml .= '<p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#526174">Para comenzar, configura una contraseña segura con el botón:</p>';
    $cuerpoHtml .= '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 auto 24px"><tr><td align="center" bgcolor="#5140bd" style="border-radius:8px">';
    $cuerpoHtml .= '<a href="' . $urlHtml . '" style="display:inline-block;padding:14px 24px;border:1px solid #5140bd;border-radius:8px;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none">Configurar mi contraseña</a>';
    $cuerpoHtml .= '</td></tr></table>';
    $cuerpoHtml .= '<p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#6b7789">Este enlace es personal, se puede usar una sola vez y vence en 48 horas.</p>';
    $cuerpoHtml .= '<p style="margin:0;font-size:13px;line-height:1.6;color:#6b7789">Si el botón no funciona, copia y pega este enlace en tu navegador:</p>';
    $cuerpoHtml .= '<p style="margin:8px 0 0;word-break:break-all;font-size:12px;line-height:1.6"><a href="' . $urlHtml . '" style="color:#5140bd">' . $urlHtml . '</a></p>';
    $cuerpoHtml .= '</td></tr><tr><td style="padding:18px 32px;background:#f8f9fc;border-top:1px solid #edf0f5">';
    $cuerpoHtml .= '<p style="margin:0;font-size:12px;line-height:1.6;color:#7a8698">Si no esperabas esta invitación, puedes ignorar este correo. Tu cuenta no se activará hasta que configures tu contraseña.</p>';
    $cuerpoHtml .= '<p style="margin:12px 0 0;font-size:12px;color:#7a8698">ChatBoot · Mayan School</p></td></tr>';
    $cuerpoHtml .= '</table></td></tr></table></body></html>';

    $cuerpoTexto = "¡Hola, {$nombre}!\r\n\r\n";
    $cuerpoTexto .= "Se creó una cuenta para ti en el panel de atención de ChatBoot Mayan School.\r\n";
    $cuerpoTexto .= "Configura tu contraseña usando este enlace personal (un solo uso, vence en 48 horas):\r\n\r\n";
    $cuerpoTexto .= $url . "\r\n\r\n";
    $cuerpoTexto .= "Si no esperabas esta invitación, puedes ignorar este correo.\r\n";
    $mail->Subject = $asunto;
    $mail->isHTML(true);
    $mail->Body = $cuerpoHtml;
    $mail->AltBody = $cuerpoTexto;
    try {
        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $ex) {
        error_log('Error SMTP al enviar invitación: ' . $mail->ErrorInfo);
        throw new RuntimeException('No se pudo enviar la invitación. Verifica el usuario Gmail, la contraseña de aplicación y la conexión a Internet.');
    }
}

function enviar_correo_restaurar_contrasena($email, $nombre, $url) {
    $archivoConfiguracion = __DIR__ . '/mail_config.local.php';
    if (!is_file($archivoConfiguracion)) {
        throw new RuntimeException('Falta configurar el correo en mail_config.local.php.');
    }
    if (!is_file(__DIR__ . '/vendor/autoload.php')) {
        throw new RuntimeException('Falta instalar PHPMailer. Ejecuta composer install en la carpeta ChatBoot.');
    }

    $configuracionCorreo = require $archivoConfiguracion;
    $camposRequeridos = ['host', 'port', 'username', 'password', 'from_email', 'from_name'];
    if (!is_array($configuracionCorreo)) {
        throw new RuntimeException('La configuración de correo no es válida. Revisa mail_config.local.php.');
    }
    foreach ($camposRequeridos as $campo) {
        if (empty($configuracionCorreo[$campo])) {
            throw new RuntimeException('Completa todos los valores de mail_config.local.php para enviar correos.');
        }
    }
    if (!filter_var($configuracionCorreo['username'], FILTER_VALIDATE_EMAIL)
        || !filter_var($configuracionCorreo['from_email'], FILTER_VALIDATE_EMAIL)
        || !is_numeric($configuracionCorreo['port'])) {
        throw new RuntimeException('El usuario, remitente o puerto SMTP de mail_config.local.php no es válido.');
    }
    if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
        require_once __DIR__ . '/vendor/autoload.php';
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)$configuracionCorreo['host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string)$configuracionCorreo['username'];
    $mail->Password = (string)$configuracionCorreo['password'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$configuracionCorreo['port'];
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 20;
    $mail->setFrom((string)$configuracionCorreo['from_email'], (string)$configuracionCorreo['from_name']);
    $mail->addAddress($email, $nombre);
    $mail->Subject = 'Restablece tu contraseña de ChatBoot Mayan School';
    $nombreHtml = htmlspecialchars($nombre, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $urlHtml = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->isHTML(true);
    $mail->Body = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#f3f5f9;font-family:Arial,Helvetica,sans-serif;color:#263247">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">Recupera el acceso a tu cuenta de ChatBoot Mayan School.</div>'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background:#f3f5f9;padding:32px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background:#ffffff;border:1px solid #e6eaf0;border-radius:14px;overflow:hidden">'
        . '<tr><td style="padding:25px 32px;background:#5140bd;color:#ffffff"><div style="font-size:12px;font-weight:bold;letter-spacing:1.5px">MAYAN SCHOOL</div><div style="padding-top:6px;font-size:23px;font-weight:bold">ChatBoot</div></td></tr>'
        . '<tr><td style="padding:32px"><div style="margin-bottom:10px;color:#5140bd;font-size:13px;font-weight:bold;letter-spacing:1px">RECUPERACIÓN DE CUENTA</div>'
        . '<h1 style="margin:0 0 16px;font-size:24px;line-height:1.3;color:#202b3c">Hola, ' . $nombreHtml . '</h1>'
        . '<p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#526174">Recibimos una solicitud para restablecer la contraseña de tu cuenta.</p>'
        . '<p style="margin:0 0 24px;font-size:15px;line-height:1.7;color:#526174">Haz clic en el botón para elegir una contraseña nueva:</p>'
        . '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 auto 24px"><tr><td align="center" bgcolor="#5140bd" style="border-radius:8px">'
        . '<a href="' . $urlHtml . '" style="display:inline-block;padding:14px 24px;border:1px solid #5140bd;border-radius:8px;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none">Restablecer mi contraseña</a>'
        . '</td></tr></table>'
        . '<p style="margin:0 0 8px;font-size:13px;line-height:1.6;color:#6b7789">El enlace es personal, se puede usar una sola vez y vence en una hora.</p>'
        . '<p style="margin:0;font-size:13px;line-height:1.6;color:#6b7789">Si no solicitaste este cambio, puedes ignorar este correo; tu contraseña no cambiará.</p>'
        . '<p style="margin:20px 0 0;font-size:13px;line-height:1.6;color:#6b7789">¿No funciona el botón? Copia y pega este enlace en tu navegador:</p>'
        . '<p style="margin:8px 0 0;word-break:break-all;font-size:12px;line-height:1.6"><a href="' . $urlHtml . '" style="color:#5140bd">' . $urlHtml . '</a></p>'
        . '</td></tr><tr><td style="padding:18px 32px;background:#f8f9fc;border-top:1px solid #edf0f5">'
        . '<p style="margin:0;font-size:12px;line-height:1.6;color:#7a8698">ChatBoot · Mayan School</p>'
        . '</td></tr></table></td></tr></table></body></html>';
    $mail->AltBody = "RECUPERACIÓN DE CUENTA · CHATBOOT MAYAN SCHOOL\r\n\r\n"
        . "Hola, {$nombre}.\r\n\r\n"
        . "Recibimos una solicitud para restablecer la contraseña de tu cuenta.\r\n"
        . "Abre este enlace para elegir una contraseña nueva (es personal, se puede usar una vez y vence en una hora):\r\n\r\n"
        . "{$url}\r\n\r\n"
        . "Si no solicitaste este cambio, ignora este correo; tu contraseña no cambiará.\r\n\r\n"
        . "ChatBoot · Mayan School";
    try {
        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $ex) {
        error_log('Error SMTP al enviar restablecimiento de contraseña: ' . $mail->ErrorInfo);
        throw new RuntimeException('No se pudo enviar el correo de restablecimiento. Verifica la configuración SMTP.');
    }
}
