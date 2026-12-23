<?php
require_once __DIR__ . '/auth.php';
requerir_login();

if (($_GET['ajax'] ?? '') !== '1') {
    $id = (int)($_GET['id'] ?? 0);
    header('Location: index.php?' . http_build_query(['id'=>$id]), true, 303);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
$id = (int)($_GET['id'] ?? 0);
$ultimoId = max(0,(int)($_GET['last_id'] ?? 0));
$inicioSolicitado = max(0,(int)($_GET['start_id'] ?? 0));
$estadoSolicitado = (string)($_GET['state'] ?? '');
$responder = false;

try {
    $condicionMenu = es_admin() ? '' : ' AND c.estado<>"menu"';
    $stmt = db()->prepare('SELECT c.*,d.nombre AS depto_nombre,agente.nombre AS agente_nombre
        FROM conversaciones c LEFT JOIN departamentos d ON d.id=c.departamento_id
        LEFT JOIN usuarios agente ON agente.id=c.agente_id WHERE c.id=?'.$condicionMenu.' LIMIT 1');
    $stmt->execute([$id]);
    $conv = $stmt->fetch();
    if (!$conv || !puede_ver_conversacion($conv)) {
        http_response_code(404);
        echo json_encode(['error'=>'Conversación no encontrada.']);
        exit;
    }
    if (!es_admin() && (int)$conv['departamento_id'] !== (int)(usuario_actual()['depto'] ?? 0)) {
        http_response_code(403);
        echo json_encode(['error'=>'La atención histórica es de solo lectura.']);
        exit;
    }

    $inicioActual = (int)($conv['inicio_mensaje_id'] ?? 0);
    if (!es_admin() && $inicioActual !== $inicioSolicitado) {
        echo json_encode(['reset'=>true]);
        exit;
    }
    if ($estadoSolicitado !== '' && $estadoSolicitado !== $conv['estado']) {
        echo json_encode(['reset'=>true]);
        exit;
    }
    $uid = (int)(usuario_actual()['id'] ?? 0);
    $responder = $conv['estado'] !== 'menu' && (es_admin() || tiene_permiso('responder_cualquier_conversacion')
        || (tiene_permiso('responder_conversaciones_propias') && (empty($conv['agente_id']) || (int)$conv['agente_id'] === $uid)));

    $condicionInicio = !es_admin() && $inicioActual>0 ? ' AND m.id>=?' : '';
    $parametros = [$id,$ultimoId];
    if ($condicionInicio !== '') $parametros[]=$inicioActual;
    $stmt = db()->prepare('SELECT m.*,agente.nombre AS agente FROM mensajes m
        LEFT JOIN usuarios agente ON agente.id=m.usuario_id
        WHERE m.conversacion_id=? AND m.id>?'.$condicionInicio.' ORDER BY m.id ASC LIMIT 100');
    $stmt->execute($parametros);
    $mensajes = $stmt->fetchAll();

    $bodies = '';
    $nuevoUltimoId = $ultimoId;
    foreach ($mensajes as $m) {
        $messageId=(int)$m['id'];
        $nuevoUltimoId=max($nuevoUltimoId,$messageId);
        $dir=$m['direccion']==='in'?'in':'out';
        $bodies.='<div class="msg '.$dir.'" data-id="'.$messageId.'"><div class="bubble">';
        if ($m['eliminado_todos_en']!==null) {
            $bodies.='<div class="message-deleted-notice">Este mensaje se quitó del panel.</div>';
            if ($m['wa_delete_status']==='fallido') $bodies.='<div class="message-delete-status">La API oficial no permite borrarlo de WhatsApp.</div>';
        } else {
            if (!empty($m['media_path'])) {
                $bodies.='<a class="message-image-link" href="mensaje_media.php?id='.$messageId.'" target="_blank" rel="noopener"><img class="message-image" src="mensaje_media.php?id='.$messageId.'" alt="'.e($m['media_name']?:'Imagen adjunta').'" loading="lazy"></a>';
            }
            if ($m['cuerpo']!=='') $bodies.='<div class="message-caption">'.nl2br(e($m['cuerpo'])).'</div>';
        }
        $bodies.='<div class="meta">';
        if ($dir==='out') $bodies.=e($m['agente']?:'Sistema').' · <span class="message-send-status" title="'.e($m['wa_error']??'').'">'.($m['estado']==='pendiente'?'En cola':($m['estado']==='fallido'?'Error de envío':'Enviado')).'</span> · ';
        $bodies.=e(date('d/m/Y H:i',strtotime($m['creado_en']))).'</div>';
        if ($responder && $m['eliminado_todos_en']===null) {
            $bodies.='<form method="post" class="message-delete-form" onsubmit="return confirm(\'¿Quitar este mensaje del panel? La API oficial no borra mensajes ya enviados en WhatsApp.\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="mensaje_id" value="'.$messageId.'"><button type="submit" name="accion" value="eliminar_mensaje" class="message-delete-button">Quitar del panel</button></form>';
        }
        $bodies.='</div></div>';
    }

    $deletedCondicion = !es_admin() && $inicioActual>0 ? ' AND id>=?' : '';
    $deletedParams = [$id];
    if ($deletedCondicion !== '') $deletedParams[]=$inicioActual;
    $stmt = db()->prepare('SELECT id,wa_delete_status FROM mensajes WHERE conversacion_id=? AND eliminado_todos_en IS NOT NULL'.$deletedCondicion);
    $stmt->execute($deletedParams);
    $statusCondicion=!es_admin() && $inicioActual>0?' AND id>=?':'';
    $statusParams=[$id];
    if ($statusCondicion!=='') $statusParams[]=$inicioActual;
    $stmtStatus=db()->prepare('SELECT id,estado,wa_error FROM mensajes WHERE conversacion_id=? AND direccion="out"'.$statusCondicion);
    $stmtStatus->execute($statusParams);
    echo json_encode([
        'html'=>$bodies,
        'last_id'=>$nuevoUltimoId,
        'deleted_messages'=>$stmt->fetchAll(),
        'message_statuses'=>$stmtStatus->fetchAll(),
        'state'=>$conv['estado'],
    ],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $ex) {
    error_log('Error al actualizar conversación ' . $id . ': ' . $ex->getMessage());
    http_response_code(500);
    echo json_encode(['error'=>'No se pudieron actualizar los mensajes.']);
}
