<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

if ($argc < 3) {
    fwrite(STDERR, "Se requiere el ID de la conversación y del mensaje.\n");
    exit(2);
}

$conversacionId = filter_var($argv[1], FILTER_VALIDATE_INT);
$mensajeId = filter_var($argv[2], FILTER_VALIDATE_INT);
if (!$conversacionId || !$mensajeId || $conversacionId < 1 || $mensajeId < 1) {
    fwrite(STDERR, "Los IDs de conversación y mensaje no son válidos.\n");
    exit(2);
}

$consultaMensaje = db()->prepare(
    'SELECT m.cuerpo,m.media_name,c.id AS conversacion_id,c.wa_numero,c.wa_nombre,
            c.departamento_id,d.nombre AS departamento,agente.nombre AS agente_nombre
       FROM mensajes m
       JOIN conversaciones c ON c.id=m.conversacion_id
       JOIN departamentos d ON d.id=c.departamento_id
       LEFT JOIN usuarios agente ON agente.id=c.agente_id
      WHERE m.id=? AND c.id=? AND m.direccion="in"
      LIMIT 1'
);
$consultaMensaje->execute([$mensajeId, $conversacionId]);
$mensaje = $consultaMensaje->fetch();
if (!$mensaje) {
    fwrite(STDERR, "No se encontró el mensaje entrante asignado a un departamento.\n");
    exit(1);
}

$consultaUsuarios = db()->prepare(
    'SELECT nombre,email FROM usuarios
      WHERE departamento_id=? AND activo=1 AND email IS NOT NULL AND email<>""'
);
$consultaUsuarios->execute([(int)$mensaje['departamento_id']]);
$usuarios = $consultaUsuarios->fetchAll();
if (!$usuarios) {
    fwrite(STDERR, 'No hay usuarios activos con correo en el departamento ' . $mensaje['departamento'] . ".\n");
    exit(0);
}

$archivoConfiguracion = __DIR__ . '/../mail_config.local.php';
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($archivoConfiguracion) || !is_file($autoload)) {
    fwrite(STDERR, "Falta la configuración de correo o PHPMailer para enviar notificaciones.\n");
    exit(1);
}

$configuracionCorreo = require $archivoConfiguracion;
$camposRequeridos = ['host', 'port', 'username', 'password', 'from_email', 'from_name'];
if (!is_array($configuracionCorreo)) {
    fwrite(STDERR, "La configuración local de correo no es válida.\n");
    exit(1);
}
foreach ($camposRequeridos as $campo) {
    if (empty($configuracionCorreo[$campo])) {
        fwrite(STDERR, "Falta completar la configuración SMTP local.\n");
        exit(1);
    }
}

require_once $autoload;
$texto = trim((string)$mensaje['cuerpo']);
if ($texto === '') {
    $texto = $mensaje['media_name'] ? 'La persona envió un archivo adjunto.' : 'La persona envió un mensaje.';
}
$textoPlano = mb_substr($texto, 0, 1000, 'UTF-8');
$nombreContacto = trim((string)$mensaje['wa_nombre']);
if ($nombreContacto === '') {
    $nombreContacto = (string)$mensaje['wa_numero'];
}
$nombreAgente = trim((string)($mensaje['agente_nombre'] ?? ''));
if ($nombreAgente === '') {
    $nombreAgente = 'Aún no asignado';
}
$enlace = rtrim(APP_BASE_URL, '/') . '/index.php?id=' . (int)$mensaje['conversacion_id'];
$asunto = 'Nuevo mensaje en ' . $mensaje['departamento'] . ' - ChatBoot';
$fallos = 0;

foreach ($usuarios as $usuario) {
    if (!filter_var($usuario['email'], FILTER_VALIDATE_EMAIL)) {
        error_log('Correo de usuario inválido para notificación de mensaje: usuario ' . $usuario['nombre']);
        $fallos++;
        continue;
    }

    $nombreHtml = htmlspecialchars((string)$usuario['nombre'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $contactoHtml = htmlspecialchars($nombreContacto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $telefonoHtml = htmlspecialchars((string)$mensaje['wa_numero'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $departamentoHtml = htmlspecialchars((string)$mensaje['departamento'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $agenteHtml = htmlspecialchars($nombreAgente, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $textoHtml = nl2br(htmlspecialchars($textoPlano, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    $enlaceHtml = htmlspecialchars($enlace, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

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
    $mail->addAddress((string)$usuario['email'], (string)$usuario['nombre']);
    $mail->Subject = $asunto;
    $mail->isHTML(true);
    $mail->Body = '<!doctype html><html lang="es"><meta charset="utf-8"><body style="font-family:Arial,sans-serif;color:#263247">'
        . '<h2>Nuevo mensaje para ' . $departamentoHtml . '</h2>'
        . '<p>Hola, ' . $nombreHtml . '. <strong>' . $contactoHtml . '</strong> (' . $telefonoHtml . ') envió:</p>'
        . '<p>Agente que atiende: <strong>' . $agenteHtml . '</strong></p>'
        . '<blockquote style="margin:16px 0;padding:12px 16px;border-left:4px solid #5140bd;background:#f3f5f9">'
        . $textoHtml . '</blockquote><p><a href="' . $enlaceHtml . '">Abrir conversación en ChatBoot</a></p>'
        . '</body></html>';
    $mail->AltBody = "Nuevo mensaje para {$mensaje['departamento']}\n"
        . "Agente que atiende: {$nombreAgente}\n"
        . "{$nombreContacto} ({$mensaje['wa_numero']}) envió:\n\n{$textoPlano}\n\n"
        . "Abrir conversación: {$enlace}";

    try {
        $mail->send();
    } catch (\PHPMailer\PHPMailer\Exception $ex) {
        error_log('No se pudo notificar por correo a ' . $usuario['email'] . ': ' . $mail->ErrorInfo);
        $fallos++;
    }
}

if ($fallos > 0) {
    fwrite(STDERR, "Una o más notificaciones de correo no pudieron enviarse.\n");
    exit(1);
}

echo 'Notificación enviada a ' . count($usuarios) . ' usuario(s) de ' . $mensaje['departamento'] . ".\n";
