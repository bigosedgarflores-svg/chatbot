<?php
require_once __DIR__ . '/auth.php';
requerir_login();
asegurar_esquema_foto_perfil();

$consulta = db()->prepare('SELECT foto_perfil FROM usuarios WHERE id=? LIMIT 1');
$consulta->execute([(int)$_SESSION['uid']]);
$nombreArchivo = (string)($consulta->fetchColumn() ?: '');
if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $nombreArchivo)) {
    http_response_code(404);
    exit;
}

$directorio = realpath(__DIR__ . '/uploads/profiles');
$ruta = $directorio ? realpath($directorio . DIRECTORY_SEPARATOR . $nombreArchivo) : false;
if (!$directorio || !$ruta || strpos($ruta, $directorio . DIRECTORY_SEPARATOR) !== 0 || !is_file($ruta)) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($ruta);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(415);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($ruta));
header('Content-Disposition: inline; filename="profile-photo"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($ruta);
