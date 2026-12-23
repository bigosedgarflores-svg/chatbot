<?php
require_once __DIR__ . '/auth.php';
requerir_login();

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT m.media_path,m.media_mime,m.media_name,c.* FROM mensajes m
    INNER JOIN conversaciones c ON c.id=m.conversacion_id
    WHERE m.id=? AND m.media_path IS NOT NULL AND m.eliminado_todos_en IS NULL LIMIT 1');
$stmt->execute([$id]);
$mensaje = $stmt->fetch();
if (!$mensaje || !puede_ver_conversacion($mensaje)
    || (!es_admin() && (int)$mensaje['departamento_id'] === (int)(usuario_actual()['depto'] ?? 0)
        && !empty($mensaje['inicio_mensaje_id']) && $id < (int)$mensaje['inicio_mensaje_id'])) {
    http_response_code(404);
    exit;
}
if (!es_admin() && (int)$mensaje['departamento_id'] !== (int)(usuario_actual()['depto'] ?? 0)) {
    $mensajesDepartamento = db()->prepare('SELECT id,direccion,cuerpo FROM mensajes WHERE conversacion_id=? ORDER BY id ASC');
    $mensajesDepartamento->execute([(int)$mensaje['conversacion_id']]);
    $mensajesVisibles = filtrar_mensajes_departamento(
        $mensajesDepartamento->fetchAll(),
        (int)$mensaje['conversacion_id'],
        (int)(usuario_actual()['depto'] ?? 0)
    );
    $idsVisibles = array_map('intval', array_column($mensajesVisibles, 'id'));
    if (!in_array($id, $idsVisibles, true)) {
        http_response_code(404);
        exit;
    }
}

$tiposPermitidos = ['image/jpeg','image/png','image/webp'];
if (!in_array($mensaje['media_mime'], $tiposPermitidos, true)) {
    http_response_code(415);
    exit('Formato de imagen no permitido.');
}
$directorio = realpath(__DIR__ . '/uploads/messages');
$nombreArchivo = basename((string)$mensaje['media_path']);
$ruta = $directorio ? realpath($directorio . DIRECTORY_SEPARATOR . $nombreArchivo) : false;
if (!$directorio || !$ruta || strpos($ruta, $directorio . DIRECTORY_SEPARATOR) !== 0 || !is_file($ruta)) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mensaje['media_mime']);
header('Content-Length: ' . (string)filesize($ruta));
header('Content-Disposition: inline; filename="' . rawurlencode((string)($mensaje['media_name'] ?: 'imagen')) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($ruta);
