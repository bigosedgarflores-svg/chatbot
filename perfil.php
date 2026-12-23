<?php
require_once __DIR__ . '/auth.php';
requerir_login();
asegurar_esquema_foto_perfil();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder_perfil(int $estado, array $respuesta) {
    http_response_code($estado);
    echo json_encode($respuesta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responder_perfil(405, ['error' => 'Método no permitido.']);
}

if (empty($_SESSION['csrf'])
    || !hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
    responder_perfil(403, ['error' => 'La sesión de seguridad venció. Recarga la página e intenta de nuevo.']);
}

$archivo = $_FILES['foto'] ?? null;
if (!is_array($archivo)) {
    responder_perfil(400, ['error' => 'Selecciona una foto para subir.']);
}

if (!isset($archivo['error']) || !is_int($archivo['error']) || $archivo['error'] !== UPLOAD_ERR_OK) {
    $mensajeError = match ((int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE)) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La foto no puede pesar más de 5 MB.',
        UPLOAD_ERR_NO_FILE => 'Selecciona una foto para subir.',
        default => 'No se pudo recibir la foto. Intenta de nuevo.',
    };
    responder_perfil(400, ['error' => $mensajeError]);
}

if (!isset($archivo['tmp_name'], $archivo['size'])
    || !is_string($archivo['tmp_name'])
    || !is_numeric($archivo['size'])
    || !is_uploaded_file($archivo['tmp_name'])
    || (int)$archivo['size'] <= 0
    || (int)$archivo['size'] > 5 * 1024 * 1024) {
    responder_perfil(400, ['error' => 'La foto no puede pesar más de 5 MB.']);
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($archivo['tmp_name']);
$tiposPermitidos = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
$detallesImagen = @getimagesize($archivo['tmp_name']);
if (!isset($tiposPermitidos[$mime])
    || !$detallesImagen
    || ($detallesImagen['mime'] ?? '') !== $mime) {
    responder_perfil(415, ['error' => 'Usa una imagen JPG, PNG o WebP válida.']);
}

$ancho = (int)$detallesImagen[0];
$alto = (int)$detallesImagen[1];
if ($ancho < 1 || $alto < 1 || $ancho > 8192 || $alto > 8192 || $ancho * $alto > 16777216) {
    responder_perfil(400, ['error' => 'La imagen tiene dimensiones demasiado grandes.']);
}

$directorio = __DIR__ . '/uploads/profiles';
if (!is_dir($directorio) && !@mkdir($directorio, 0750, true) && !is_dir($directorio)) {
    error_log('No se pudo crear el directorio de fotos de perfil.');
    responder_perfil(500, ['error' => 'No se pudo guardar la foto. Intenta de nuevo.']);
}

try {
    $nombreArchivo = bin2hex(random_bytes(16)) . '.' . $tiposPermitidos[$mime];
} catch (Throwable $ex) {
    error_log('No se pudo generar un nombre para la foto de perfil: ' . $ex->getMessage());
    responder_perfil(500, ['error' => 'No se pudo guardar la foto. Intenta de nuevo.']);
}

$rutaArchivo = $directorio . DIRECTORY_SEPARATOR . $nombreArchivo;
if (!move_uploaded_file($archivo['tmp_name'], $rutaArchivo)) {
    error_log('No se pudo guardar la foto de perfil del usuario ' . (int)$_SESSION['uid'] . '.');
    responder_perfil(500, ['error' => 'No se pudo guardar la foto. Intenta de nuevo.']);
}

try {
    $consultaAnterior = db()->prepare('SELECT foto_perfil FROM usuarios WHERE id=? LIMIT 1');
    $consultaAnterior->execute([(int)$_SESSION['uid']]);
    $fotoAnterior = $consultaAnterior->fetchColumn();
    $guardar = db()->prepare('UPDATE usuarios SET foto_perfil=? WHERE id=?');
    $guardar->execute([$nombreArchivo, (int)$_SESSION['uid']]);
} catch (Throwable $ex) {
    if (is_file($rutaArchivo) && !@unlink($rutaArchivo)) {
        error_log('No se pudo limpiar una foto de perfil que no quedó guardada en la base de datos.');
    }
    error_log('No se pudo actualizar la foto de perfil del usuario ' . (int)$_SESSION['uid'] . ': ' . $ex->getMessage());
    responder_perfil(500, ['error' => 'No se pudo actualizar la foto. Intenta de nuevo.']);
}

if (is_string($fotoAnterior) && preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $fotoAnterior)) {
    $rutaAnterior = $directorio . DIRECTORY_SEPARATOR . $fotoAnterior;
    if (is_file($rutaAnterior) && !@unlink($rutaAnterior)) {
        error_log('No se pudo limpiar la foto de perfil anterior del usuario ' . (int)$_SESSION['uid'] . '.');
    }
}

responder_perfil(200, ['url' => 'foto_perfil.php?v=' . rawurlencode($nombreArchivo)]);
