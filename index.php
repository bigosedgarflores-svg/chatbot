<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials.php';
requerir_login();
asegurar_esquema_atencion();
$u = usuario_actual();

$filtroDepto = (int)($_GET['depto'] ?? 0);
$filtroEstado = (string)($_GET['estado'] ?? '');
$busqueda = trim((string)($_GET['q'] ?? ''));
$puedeVerHistorial = es_admin() || tiene_permiso('ver_historial_conversaciones');
$vistaHistorial = ($_GET['historial'] ?? '') === '1';
if ($vistaHistorial && !$puedeVerHistorial) {
    http_response_code(403);
    die('No tienes permiso para ver el historial de conversaciones.');
}
$cerrarChat = ($_GET['cerrar_chat'] ?? '') === '1';
$idSeleccionado = $cerrarChat ? 0 : (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
$deptoVisibilidad = es_admin() ? $filtroDepto : (int)($u['depto'] ?? 0);
$flash = $_SESSION['inbox_flash'] ?? null;
unset($_SESSION['inbox_flash']);
$inicioMes = date('Y-m-01');

$condiciones = es_admin() ? ['1=1'] : ['c.estado <> "menu"'];
$parametros = [];
if (!es_admin()) {
    $condiciones[] = '(c.departamento_id = ? OR EXISTS (
        SELECT 1 FROM calificaciones cal
        WHERE cal.conversacion_id = c.id AND cal.departamento_id = ?
            AND (cal.usuario_id = ? OR ? = 1)
    ))';
    $parametros[] = $deptoVisibilidad;
    $parametros[] = $deptoVisibilidad;
    $parametros[] = (int)$u['id'];
    $parametros[] = tiene_permiso('ver_todas_conversaciones_departamento') ? 1 : 0;
    if (!tiene_permiso('ver_todas_conversaciones_departamento')) {
        if (tiene_permiso('ver_conversaciones_propias')) {
            $condiciones[] = '(c.agente_id IS NULL OR c.agente_id = ? OR EXISTS (
                SELECT 1 FROM calificaciones cal
                WHERE cal.conversacion_id = c.id AND cal.departamento_id = ?
                    AND cal.usuario_id = ?
            ))';
            $parametros[] = (int)$u['id'];
            $parametros[] = $deptoVisibilidad;
            $parametros[] = (int)$u['id'];
        } else {
            $condiciones[] = '1=0';
        }
    }
}
if ($vistaHistorial) {
    $condiciones[] = 'c.estado = "resuelto" AND c.actualizado_en < ?';
    $parametros[] = $inicioMes;
} else {
    $condiciones[] = '(c.estado <> "resuelto" OR c.actualizado_en >= ?)';
    $parametros[] = $inicioMes;
}
if (es_admin() && $filtroDepto > 0) {
    $condiciones[] = '(c.departamento_id = ? OR EXISTS (
        SELECT 1 FROM calificaciones cal
        WHERE cal.conversacion_id = c.id AND cal.departamento_id = ?
    ))';
    $parametros[] = $filtroDepto;
    $parametros[] = $filtroDepto;
}
if (in_array($filtroEstado, ['nuevo', 'atencion', 'resuelto'], true)) {
    $condiciones[] = 'c.estado = ?';
    $parametros[] = $filtroEstado;
}
if ($busqueda !== '') {
    $condiciones[] = '(c.wa_nombre LIKE ? OR c.wa_numero LIKE ?)';
    $parametros[] = '%' . $busqueda . '%';
    $parametros[] = '%' . $busqueda . '%';
}
$condicionesSql = implode(' AND ', $condiciones);
$filtroMensajesSesion = es_admin() ? '' : ' AND (c.inicio_mensaje_id IS NULL OR m.id >= c.inicio_mensaje_id)';
$sql = 'SELECT c.*,d.nombre AS depto_nombre,agente.nombre AS agente_nombre,
        (SELECT CASE WHEN m.eliminado_todos_en IS NOT NULL THEN "Este mensaje se quitó del panel"
                     WHEN m.media_path IS NOT NULL AND m.cuerpo="" THEN "📷 Imagen"
                     ELSE m.cuerpo END
           FROM mensajes m WHERE m.conversacion_id=c.id ' . $filtroMensajesSesion . '
           ORDER BY m.id DESC LIMIT 1) AS ultimo,
        (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id=c.id ' . $filtroMensajesSesion . ') AS total_msg
        FROM conversaciones c
        LEFT JOIN departamentos d ON d.id=c.departamento_id
        LEFT JOIN usuarios agente ON agente.id=c.agente_id
        WHERE ' . $condicionesSql . ' ORDER BY c.actualizado_en DESC LIMIT 200';
$listaStmt = db()->prepare($sql);
$listaStmt->execute($parametros);
$conversaciones = $listaStmt->fetchAll();
if ($deptoVisibilidad > 0 && $conversaciones) {
    $idsConversaciones = array_map(static function ($conversacion) {
        return (int)$conversacion['id'];
    }, $conversaciones);
    $marcadores = implode(',', array_fill(0, count($idsConversaciones), '?'));
    $stmtCalificacionesDepartamento = db()->prepare(
        'SELECT cal.conversacion_id,COUNT(*) AS total,
            (SELECT cal2.estrellas FROM calificaciones cal2
             WHERE cal2.conversacion_id=cal.conversacion_id AND cal2.departamento_id=cal.departamento_id
             ORDER BY cal2.id DESC LIMIT 1) AS ultima
         FROM calificaciones cal
         WHERE cal.departamento_id=? AND cal.conversacion_id IN (' . $marcadores . ')
         GROUP BY cal.conversacion_id,cal.departamento_id'
    );
    $stmtCalificacionesDepartamento->execute(array_merge([$deptoVisibilidad], $idsConversaciones));
    foreach ($stmtCalificacionesDepartamento->fetchAll() as $filaCalificacion) {
        $idConversacion = (int)$filaCalificacion['conversacion_id'];
        foreach ($conversaciones as &$conversacion) {
            if ((int)$conversacion['id'] === $idConversacion
                && (int)$conversacion['departamento_id'] !== $deptoVisibilidad
                && (es_admin() || (int)$filaCalificacion['conversacion_id'] === $idConversacion)) {
                $conversacion['ultimo'] = 'Atención histórica · última calificación '
                    . (int)$filaCalificacion['ultima'] . '/5';
                break;
            }
        }
        unset($conversacion);
    }
}

$seleccionada = null;
if ($idSeleccionado > 0) {
    $condicionMenu = es_admin() ? '' : ' AND c.estado<>"menu"';
    $buscaConv = db()->prepare('SELECT c.*,d.nombre AS depto_nombre,agente.nombre AS agente_nombre,
        (SELECT COUNT(*) FROM mensajes m WHERE m.conversacion_id=c.id ' . $filtroMensajesSesion . ') AS total_msg
        FROM conversaciones c LEFT JOIN departamentos d ON d.id=c.departamento_id
        LEFT JOIN usuarios agente ON agente.id=c.agente_id
        WHERE c.id=?' . $condicionMenu . ' LIMIT 1');
    $buscaConv->execute([$idSeleccionado]);
    $candidata = $buscaConv->fetch();
    if ($candidata && puede_ver_conversacion($candidata)
        && (($vistaHistorial && $candidata['estado'] === 'resuelto' && $candidata['actualizado_en'] < $inicioMes)
            || (!$vistaHistorial && ($candidata['estado'] !== 'resuelto' || $candidata['actualizado_en'] >= $inicioMes)))) {
        $seleccionada = $candidata;
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(403);
        die('No tienes permiso para modificar esta conversación.');
    }
}

$puedeResponder = false;
$puedeCambiarEstado = es_admin() || tiene_permiso('cambiar_estado_conversaciones');
$vistaActividadAnterior = $seleccionada && $deptoVisibilidad > 0
    && (int)$seleccionada['departamento_id'] !== $deptoVisibilidad;
$mensajes = [];
$calificaciones = [];
$ultimaId = 0;
if ($seleccionada) {
    $puedeResponder = !$vistaActividadAnterior && $seleccionada['estado'] !== 'menu' && (es_admin()
        || tiene_permiso('responder_cualquier_conversacion')
        || (tiene_permiso('responder_conversaciones_propias') && (empty($seleccionada['agente_id']) || (int)$seleccionada['agente_id'] === (int)$u['id'])));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($vistaActividadAnterior) {
        http_response_code(403);
        die('Esta es una vista histórica de otro departamento y no se puede modificar.');
    }
    if (!$seleccionada) {
        http_response_code(404);
        die('No se encontró la conversación seleccionada.');
    }
    $accion = (string)($_POST['accion'] ?? '');
    $puedeResponder = $seleccionada['estado'] !== 'menu' && (es_admin()
        || tiene_permiso('responder_cualquier_conversacion')
        || (tiene_permiso('responder_conversaciones_propias') && (empty($seleccionada['agente_id']) || (int)$seleccionada['agente_id'] === (int)$u['id'])));

    if ($accion === 'responder' || $accion === 'reabrir_responder') {
        $reabriendo = $accion === 'reabrir_responder';
        if (!$puedeResponder || ($reabriendo && (!$puedeCambiarEstado || $seleccionada['estado'] !== 'resuelto'))
            || (!$reabriendo && $seleccionada['estado'] === 'resuelto')) {
            http_response_code(403);
            die('No tienes permiso para responder o reabrir esta conversación.');
        }
        $texto = trim((string)($_POST['texto'] ?? ''));
        $archivo = $_FILES['imagen'] ?? null;
        $mediaPath = null;
        $mediaMime = null;
        $mediaNombre = null;
        $archivoSubido = null;
        $errorArchivo = null;
        $errorCarga = is_array($archivo) ? (int)($archivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        if ($errorCarga !== UPLOAD_ERR_NO_FILE) {
            if ($errorCarga !== UPLOAD_ERR_OK) {
                $errorArchivo = 'No se pudo recibir la imagen. Intenta de nuevo.';
            } elseif ((int)$archivo['size'] <= 0 || (int)$archivo['size'] > 5 * 1024 * 1024) {
                $errorArchivo = 'La imagen debe pesar como máximo 5 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mediaMime = $finfo->file($archivo['tmp_name']);
                $extensiones = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                if (!isset($extensiones[$mediaMime])) {
                    $errorArchivo = 'Formato no permitido. Usa una imagen JPG, PNG o WebP.';
                } else {
                    $directorio = __DIR__ . '/uploads/messages';
                    if (!is_dir($directorio) && !mkdir($directorio, 0750, true) && !is_dir($directorio)) {
                        $errorArchivo = 'No se pudo preparar el almacenamiento de imágenes.';
                    } else {
                        try {
                            $mediaPath = bin2hex(random_bytes(16)) . '.' . $extensiones[$mediaMime];
                            $archivoSubido = $directorio . DIRECTORY_SEPARATOR . $mediaPath;
                            if (!move_uploaded_file($archivo['tmp_name'], $archivoSubido)) {
                                $errorArchivo = 'No se pudo guardar la imagen recibida.';
                            } else {
                                $mediaNombre = basename((string)$archivo['name']);
                                $mediaNombre = preg_replace('/[\x00-\x1F\x7F]/u', '', $mediaNombre) ?: 'imagen';
                                $mediaNombre = mb_strimwidth($mediaNombre, 0, 240, '', 'UTF-8');
                            }
                        } catch (Throwable $ex) {
                            error_log('No se pudo preparar imagen adjunta: ' . $ex->getMessage());
                            $errorArchivo = 'No se pudo preparar la imagen. Intenta de nuevo.';
                        }
                    }
                }
            }
        }
        if ($errorArchivo !== null || ($texto === '' && $mediaPath === null)) {
            $_SESSION['inbox_flash'] = ['error', $errorArchivo ?? 'Escribe un mensaje o selecciona una imagen.'];
            if ($archivoSubido && is_file($archivoSubido)) {
                unlink($archivoSubido);
            }
        } else {
            try {
                db()->beginTransaction();
                $lockConv=db()->prepare('SELECT * FROM conversaciones WHERE id=? FOR UPDATE');
                $lockConv->execute([$idSeleccionado]);
                $convActual=$lockConv->fetch();
                $puedeResponderActual=es_admin()
                    || tiene_permiso('responder_cualquier_conversacion')
                    || (tiene_permiso('responder_conversaciones_propias')
                        && $convActual
                        && (empty($convActual['agente_id']) || (int)$convActual['agente_id']===(int)$u['id']));
                if (!$convActual || !$puedeResponderActual
                    || ($reabriendo && (!$puedeCambiarEstado || $convActual['estado']!=='resuelto'))
                    || (!$reabriendo && $convActual['estado']==='resuelto')) {
                    throw new InvalidArgumentException('La conversación cambió o fue asignada a otro agente. Recarga e intenta de nuevo.');
                }
                db()->prepare('INSERT INTO mensajes (conversacion_id,direccion,cuerpo,media_path,media_mime,media_name,estado,usuario_id)
                    VALUES (?,"out",?,?,?,?, "pendiente",?)')
                    ->execute([$idSeleccionado,$texto,$mediaPath,$mediaMime,$mediaNombre,$u['id']]);
                db()->prepare('UPDATE conversaciones SET estado="atencion",agente_id=? WHERE id=?')
                    ->execute([$u['id'],$idSeleccionado]);
                db()->commit();
                $_SESSION['inbox_flash'] = ['ok', $reabriendo
                    ? 'Conversación reabierta. El mensaje se enviará por WhatsApp.'
                    : 'Mensaje en cola. El bot lo enviará en unos segundos por WhatsApp.'];
            } catch (Throwable $ex) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                if ($archivoSubido && is_file($archivoSubido)) {
                    unlink($archivoSubido);
                }
                if ($ex instanceof InvalidArgumentException) {
                    $_SESSION['inbox_flash'] = ['error',$ex->getMessage()];
                } else {
                    error_log('No se pudo guardar respuesta conversación ' . $idSeleccionado . ': ' . $ex->getMessage());
                    $_SESSION['inbox_flash'] = ['error','No se pudo guardar la respuesta. Intenta de nuevo.'];
                }
            }
        }
    } elseif ($accion === 'eliminar_mensaje') {
        if (!$puedeResponder) {
            http_response_code(403);
            die('No tienes permiso para eliminar mensajes de esta conversación.');
        }
        $idMensaje = (int)($_POST['mensaje_id'] ?? 0);
        $sqlMensaje = 'SELECT id,direccion,estado,wa_message_id,media_path,eliminado_todos_en FROM mensajes WHERE id=? AND conversacion_id=?';
        $paramsMensaje = [$idMensaje,$idSeleccionado];
        if (!$vistaActividadAnterior && !es_admin() && !empty($seleccionada['inicio_mensaje_id'])) {
            $sqlMensaje .= ' AND id>=?';
            $paramsMensaje[] = (int)$seleccionada['inicio_mensaje_id'];
        }
        $stMensaje = db()->prepare($sqlMensaje . ' LIMIT 1');
        $stMensaje->execute($paramsMensaje);
        $mensaje = $stMensaje->fetch();
        if (!$mensaje) {
            http_response_code(404);
            die('No se encontró el mensaje seleccionado.');
        }
        if ($mensaje['eliminado_todos_en'] !== null) {
            $_SESSION['inbox_flash'] = ['error','Este mensaje ya fue quitado del panel.'];
        } else {
            $eliminacion = $mensaje['direccion'] !== 'out' ? 'no_aplica'
                : ($mensaje['estado'] === 'pendiente' ? 'cancelado' : 'fallido');
            db()->prepare('UPDATE mensajes SET eliminado_todos_en=NOW(),wa_delete_status=?,cuerpo="",media_path=NULL,media_mime=NULL,media_name=NULL WHERE id=? AND eliminado_todos_en IS NULL')
                ->execute([$eliminacion,$idMensaje]);
            if ($mensaje['media_path']) {
                $ruta = __DIR__ . '/uploads/messages/' . basename((string)$mensaje['media_path']);
                if (is_file($ruta) && !unlink($ruta)) {
                    error_log('No se pudo limpiar archivo adjunto del mensaje eliminado ' . $idMensaje);
                }
            }
            $_SESSION['inbox_flash'] = ['ok', $eliminacion === 'fallido'
                ? 'Mensaje quitado del panel. La API oficial no permite borrarlo de WhatsApp.'
                : 'Mensaje quitado del panel; no se borra de WhatsApp.'];
        }
    } elseif ($accion === 'estado') {
        if ($seleccionada['estado'] === 'menu') {
            http_response_code(403);
            die('No se puede cambiar el estado hasta que el contacto seleccione un departamento.');
        }
        if (!$puedeCambiarEstado) {
            http_response_code(403);
            die('No tienes permiso para cambiar el estado de esta conversación.');
        }
        $nuevoEstado = (string)($_POST['nuevo_estado'] ?? '');
        if (in_array($nuevoEstado,['nuevo','atencion','resuelto'],true)) {
            try {
                db()->beginTransaction();
                db()->prepare('UPDATE conversaciones SET estado=? WHERE id=?')->execute([$nuevoEstado,$idSeleccionado]);
                if ($nuevoEstado === 'resuelto' && $seleccionada['estado'] !== 'resuelto') {
                    $textoCierre = db()->prepare('SELECT valor FROM textos_sistema WHERE clave=? LIMIT 1');
                    $textoCierre->execute(['bot_cierre_calificacion']);
                    $cierre = $textoCierre->fetchColumn();
                    if ($cierre === false) {
                        $cierre = "Gracias por contactarnos. Tu conversación ha sido marcada como resuelta. Si necesitas algo más, puedes escribir nuevamente.\n\n¿Cómo calificarías la atención? Responde con un número del 1 al 5:\n1 ⭐\n2 ⭐⭐\n3 ⭐⭐⭐\n4 ⭐⭐⭐⭐\n5 ⭐⭐⭐⭐⭐";
                    }
                    db()->prepare('INSERT INTO mensajes (conversacion_id,direccion,cuerpo,estado,usuario_id,solicita_calificacion) VALUES (?,"out",?,"pendiente",?,1)')
                        ->execute([$idSeleccionado,$cierre,$u['id']]);
                }
                db()->commit();
                $_SESSION['inbox_flash'] = ['ok',$nuevoEstado === 'resuelto' ? 'Conversación resuelta y solicitud de calificación enviada.' : 'Estado de la conversación actualizado.'];
            } catch (Throwable $ex) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                error_log('No se pudo actualizar conversación ' . $idSeleccionado . ': ' . $ex->getMessage());
                $_SESSION['inbox_flash'] = ['error','No se pudo actualizar el estado. Intenta de nuevo.'];
            }
        }
    }
    $query = http_build_query([
        'id' => $idSeleccionado,
        'depto' => $filtroDepto ?: null,
        'estado' => $filtroEstado ?: null,
        'q' => $busqueda ?: null,
        'historial' => $vistaHistorial ? 1 : null,
    ]);
    header('Location: index.php?' . $query, true, 303);
    exit;
}

if ($seleccionada) {
    $sqlMensajes = 'SELECT m.*,agente.nombre AS agente FROM mensajes m LEFT JOIN usuarios agente ON agente.id=m.usuario_id WHERE m.conversacion_id=?';
    $paramsMensajes = [$idSeleccionado];
    if (!$vistaActividadAnterior && !es_admin() && !empty($seleccionada['inicio_mensaje_id'])) {
        $sqlMensajes .= ' AND m.id>=?';
        $paramsMensajes[] = (int)$seleccionada['inicio_mensaje_id'];
    }
    $msgs = db()->prepare($sqlMensajes . ' ORDER BY m.id ASC');
    $msgs->execute($paramsMensajes);
    $mensajes = $msgs->fetchAll();
    $sqlCalificaciones = 'SELECT estrellas,creado_en FROM calificaciones WHERE conversacion_id=?';
    $paramsCalificaciones = [$idSeleccionado];
    if (!$vistaActividadAnterior && !es_admin() && !empty($seleccionada['inicio_mensaje_id'])) {
        $sqlCalificaciones .= ' AND mensaje_solicitud_id>=?';
        $paramsCalificaciones[] = (int)$seleccionada['inicio_mensaje_id'];
    }
    $cal = db()->prepare($sqlCalificaciones . ' ORDER BY id DESC LIMIT 10');
    $cal->execute($paramsCalificaciones);
    $calificaciones = $cal->fetchAll();

    if ($vistaActividadAnterior) {
        $mensajes = filtrar_mensajes_departamento($mensajes, $idSeleccionado, $deptoVisibilidad);
        $sqlCalificaciones .= ' AND departamento_id=?';
        $paramsCalificaciones[] = $deptoVisibilidad;
        $cal = db()->prepare($sqlCalificaciones . ' ORDER BY id DESC LIMIT 10');
        $cal->execute($paramsCalificaciones);
        $calificaciones = $cal->fetchAll();
    }
    if ($mensajes) {
        $ultimaId = (int)$mensajes[count($mensajes)-1]['id'];
    }
}

$deptos = db()->query('SELECT id,nombre FROM departamentos ORDER BY opcion_menu')->fetchAll();
$nombreFiltroDepto = '';
foreach ($deptos as $depto) {
    if ((int)$depto['id'] === $deptoVisibilidad) {
        $nombreFiltroDepto = $depto['nombre'];
        break;
    }
}
$departamentoSeleccionado = $seleccionada['depto_nombre'] ?? '';
if ($seleccionada && $vistaActividadAnterior) {
    $departamentoSeleccionado = $nombreFiltroDepto ?: $departamentoSeleccionado;
    $departamentoSeleccionado .= ' · atención anterior';
}
$estados = ['nuevo'=>'Nuevo','atencion'=>'En atención','resuelto'=>'Resuelto','menu'=>'Menú'];
$filtrosBase = ['depto'=>$filtroDepto ?: null,'estado'=>null,'q'=>$busqueda ?: null,'historial'=>$vistaHistorial?1:null,'cerrar_chat'=>1];

render_header('Bandeja de mensajes','inbox-page');
?>
<div class="inbox-workspace <?= $seleccionada?'has-chat':'' ?>">
  <nav class="inbox-rail" aria-label="Navegación principal">
    <a class="inbox-rail-link active" href="index.php?cerrar_chat=1" aria-label="Bandeja" title="Bandeja">💬</a>
    <?php if (es_admin() || tiene_permiso('ver_metricas')): ?><a class="inbox-rail-link" href="metricas.php" aria-label="Métricas" title="Métricas">▤</a><?php endif; ?>
    <?php if (es_admin() || tiene_permiso('ver_calificaciones_mensuales')): ?><a class="inbox-rail-link" href="calificaciones.php" aria-label="Calificaciones" title="Calificaciones">★</a><?php endif; ?>
    <?php if (es_admin()): ?><a class="inbox-rail-link" href="usuarios.php" aria-label="Usuarios" title="Usuarios">♙</a><?php endif; ?>
    <?php if (puede_editar_textos()): ?><a class="inbox-rail-link" href="textos.php#opciones-por-departamento" aria-label="Opciones por departamento" title="Opciones por departamento">⚙</a><?php endif; ?>
  </nav>
  <section class="inbox-list-panel" aria-label="Conversaciones">
    <div class="inbox-list-header">
      <div class="inbox-heading-row"><h1><?= $vistaHistorial?'Historial':'Inbox' ?></h1><span class="inbox-total"><?= count($conversaciones) ?></span></div>
      <form method="get" class="inbox-search">
        <?php if ($filtroDepto>0): ?><input type="hidden" name="depto" value="<?= $filtroDepto ?>"><?php endif; ?>
        <?php if ($filtroEstado!==''): ?><input type="hidden" name="estado" value="<?= e($filtroEstado) ?>"><?php endif; ?>
        <?php if ($vistaHistorial): ?><input type="hidden" name="historial" value="1"><?php endif; ?>
        <input type="hidden" name="cerrar_chat" value="1"><span aria-hidden="true">⌕</span>
        <input type="search" name="q" value="<?= e($busqueda) ?>" placeholder="Buscar contacto..." aria-label="Buscar contacto">
      </form>
      <?php if (es_admin()): ?>
      <form method="get" action="index.php" class="inbox-department-filter">
        <input type="hidden" name="estado" value="<?= e($filtroEstado) ?>"><input type="hidden" name="q" value="<?= e($busqueda) ?>"><input type="hidden" name="cerrar_chat" value="1">
        <?php if ($vistaHistorial): ?><input type="hidden" name="historial" value="1"><?php endif; ?>
        <select name="depto" aria-label="Filtrar por departamento"><option value="0">Todos los departamentos</option><?php foreach ($deptos as $depto): ?><option value="<?= (int)$depto['id'] ?>" <?= $filtroDepto===(int)$depto['id']?'selected':'' ?>><?= e($depto['nombre']) ?></option><?php endforeach; ?></select>
        <button type="submit" class="inbox-department-apply">Mostrar</button>
      </form>
      <?php endif; ?>
      <nav class="inbox-status-tabs" aria-label="Filtrar por estado">
        <?php if ($vistaHistorial): ?>
          <a href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['historial'=>null,'estado'=>null]))) ?>">Inbox</a>
          <a class="selected" href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['historial'=>1,'estado'=>null]))) ?>">Historial</a>
        <?php else: ?>
          <a class="<?= $filtroEstado===''?'selected':'' ?>" href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['id'=>null]))) ?>">Todos</a>
          <?php foreach ($estados as $estado=>$nombreEstado): ?><a class="<?= $filtroEstado===$estado?'selected':'' ?>" href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['estado'=>$estado]))) ?>"><?= e($nombreEstado) ?></a><?php endforeach; ?>
          <?php if ($puedeVerHistorial): ?><a href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['historial'=>1,'estado'=>null]))) ?>">Historial</a><?php endif; ?>
        <?php endif; ?>
      </nav>
    </div>
    <div class="inbox-conversation-list">
      <?php if (!$conversaciones): ?><p class="inbox-empty-list">No hay conversaciones con estos filtros.</p>
      <?php else: foreach ($conversaciones as $c):
        $nombreContacto=$c['wa_nombre']?:$c['wa_numero'];
        $departamentoContacto=$c['depto_nombre']?:'Sin departamento';
        if ($deptoVisibilidad>0 && (int)$c['departamento_id']!==$deptoVisibilidad) {
            $departamentoContacto=$nombreFiltroDepto.' · atención anterior';
        }
        $paramsContacto=array_merge($filtrosBase,['estado'=>$filtroEstado?:null,'id'=>(int)$c['id'],'cerrar_chat'=>null]);
      ?>
      <a class="inbox-conversation <?= (int)$c['id']===$idSeleccionado?'selected':'' ?>" href="index.php?<?= e(http_build_query($paramsContacto)) ?>">
        <span class="contact-avatar"><?= e(mb_strtoupper(mb_substr($nombreContacto,0,1,'UTF-8'),'UTF-8')) ?></span>
        <span class="conversation-copy"><span class="conversation-topline"><strong><?= e($nombreContacto) ?></strong><time><?= e(date('d/m H:i',strtotime($c['actualizado_en']))) ?></time></span><span class="conversation-department"><?= e($departamentoContacto) ?></span><span class="conversation-preview"><?= e(mb_strimwidth((string)($c['ultimo']??''),0,70,'...','UTF-8')) ?></span></span>
        <span class="conversation-state state-<?= e($c['estado']) ?>"><?= e($estados[$c['estado']]??'Menú') ?></span>
      </a>
      <?php endforeach; endif; ?>
    </div>
    <div class="inbox-list-footer">Mostrando <?= count($conversaciones) ?> conversaciones</div>
  </section>

  <section class="inbox-chat-panel" aria-label="Chat">
    <?php if ($seleccionada): $nombreContacto=$seleccionada['wa_nombre']?:$seleccionada['wa_numero']; ?>
    <header class="inbox-chat-header">
      <span class="contact-avatar large"><?= e(mb_strtoupper(mb_substr($nombreContacto,0,1,'UTF-8'),'UTF-8')) ?></span>
      <div class="chat-contact-title"><strong><?= e($nombreContacto) ?></strong><span><?= e($departamentoSeleccionado?:'Sin departamento') ?> · <?= e($seleccionada['wa_numero']) ?></span></div>
      <div class="chat-header-actions"><?= badge_estado($seleccionada['estado']) ?><a class="chat-exit-button" href="index.php?<?= e(http_build_query(array_merge($filtrosBase,['estado'=>$filtroEstado?:null,'cerrar_chat'=>1]))) ?>" title="Salir de esta conversación"><span aria-hidden="true">×</span> Cerrar chat</a></div>
    </header>
    <?php if ($flash): ?><div class="inbox-flash <?= e($flash[0]) ?>"><?= e($flash[1]) ?></div><?php endif; ?>
    <?php if ($vistaActividadAnterior): ?><div class="inbox-flash">Vista histórica de <?= e($nombreFiltroDepto) ?> · Solo se muestran los mensajes de esa atención.</div><?php endif; ?>
    <div class="inbox-message-list" id="chat-messages" data-last-id="<?= $ultimaId ?>" data-conversation-id="<?= $idSeleccionado ?>" data-session-start-id="<?= (int)($seleccionada['inicio_mensaje_id']??0) ?>" data-state="<?= e($seleccionada['estado']) ?>" data-historical-department="<?= $vistaActividadAnterior?'1':'0' ?>">
      <?php if (!$mensajes): ?><p class="inbox-chat-empty">Todavía no hay mensajes en esta conversación.</p><?php endif; ?>
      <?php foreach ($mensajes as $m): $dir=$m['direccion']==='in'?'in':'out'; ?>
      <div class="msg <?= $dir ?>" data-id="<?= (int)$m['id'] ?>"><div class="bubble">
        <?php if ($m['eliminado_todos_en']!==null): ?><div class="message-deleted-notice">Este mensaje se quitó del panel.</div><?php if ($m['wa_delete_status']==='fallido'): ?><div class="message-delete-status">La API oficial no permite borrarlo de WhatsApp.</div><?php endif; ?>
        <?php else: ?>
          <?php if (!empty($m['media_path'])): ?><a class="message-image-link" href="mensaje_media.php?id=<?= (int)$m['id'] ?>" target="_blank" rel="noopener"><img class="message-image" src="mensaje_media.php?id=<?= (int)$m['id'] ?>" alt="<?= e($m['media_name']?:'Imagen adjunta') ?>" loading="lazy"></a><?php endif; ?>
          <?php if ($m['cuerpo']!==''): ?><div class="message-caption"><?= nl2br(e($m['cuerpo'])) ?></div><?php endif; ?>
        <?php endif; ?>
        <div class="meta"><?php if ($dir==='out'): ?><?= e($m['agente']?:'Sistema') ?> · <span class="message-send-status" title="<?= e($m['wa_error']??'') ?>"><?= $m['estado']==='pendiente'?'En cola':($m['estado']==='fallido'?'Error de envío':'Enviado') ?></span> · <?php endif; ?><?= e(date('d/m/Y H:i',strtotime($m['creado_en']))) ?></div>
        <?php if ($puedeResponder && $m['eliminado_todos_en']===null): ?><form method="post" class="message-delete-form" onsubmit="return confirm('¿Quitar este mensaje del panel? La API oficial no borra mensajes ya enviados en WhatsApp.')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $idSeleccionado ?>"><input type="hidden" name="mensaje_id" value="<?= (int)$m['id'] ?>"><button type="submit" name="accion" value="eliminar_mensaje" class="message-delete-button">Quitar del panel</button></form><?php endif; ?>
      </div></div>
      <?php endforeach; ?>
    </div>
    <?php if ($vistaActividadAnterior): ?><div class="inbox-composer-closed">Vista histórica de solo lectura. Los mensajes de otros departamentos no se muestran aquí.</div>
    <?php elseif ($seleccionada['estado']==='menu'): ?><div class="inbox-composer-closed">El contacto aún no ha seleccionado un departamento. Puedes revisar sus mensajes aquí.</div>
    <?php elseif ($seleccionada['estado']!=='resuelto' && $puedeResponder): ?>
    <form method="post" enctype="multipart/form-data" class="inbox-composer">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $idSeleccionado ?>"><input type="hidden" name="nuevo_estado" value="resuelto"><input type="hidden" name="MAX_FILE_SIZE" value="10485760">
      <div class="composer-attachment-preview" id="composer-attachment-preview" hidden></div>
      <div class="composer-input-row">
        <label class="attachment-picker" title="Adjuntar imagen JPG, PNG o WebP (máximo 5 MB)" aria-label="Adjuntar imagen"><input type="file" name="imagen" accept="image/jpeg,image/png,image/webp" class="composer-file-input"><span aria-hidden="true">📎</span></label>
        <div class="emoji-picker-wrap"><button type="button" class="emoji-toggle" id="emoji-toggle" aria-label="Abrir emojis" aria-expanded="false" aria-controls="emoji-picker">😊</button><div class="emoji-picker" id="emoji-picker" role="group" aria-label="Selecciona un emoji" hidden><?php foreach (['😀','😃','😄','😁','😆','😅','😂','🙂','😉','😊','😍','🥰','😘','😎','🤔','😢','😭','😡','👍','👎','👏','🙏','💪','❤️','💕','🎉','🔥','✅','👋','📞','☺️'] as $emoji): ?><button type="button" class="emoji-option" data-emoji="<?= e($emoji) ?>" aria-label="Insertar <?= e($emoji) ?>"><?= e($emoji) ?></button><?php endforeach; ?></div></div>
        <textarea name="texto" id="reply-textarea" rows="1" placeholder="Escribe un mensaje..." aria-label="Escribe un mensaje"></textarea>
      </div>
      <div class="composer-footer"><span>Enter para enviar · Shift + Enter para nueva línea</span><div class="composer-actions"><?php if ($puedeCambiarEstado): ?><button type="submit" name="accion" value="estado" class="btn btn-close-chat" formnovalidate onclick="return confirm('¿Marcar esta conversación como resuelta?')">✓ Resolver conversación</button><?php endif; ?><button type="submit" name="accion" value="responder" class="btn btn-primary btn-send-message">Enviar <span aria-hidden="true">➤</span></button></div></div>
    </form>
    <?php elseif ($seleccionada['estado']==='resuelto' && $puedeResponder && $puedeCambiarEstado): ?>
    <form method="post" enctype="multipart/form-data" class="inbox-composer inbox-composer-reopen">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $idSeleccionado ?>"><input type="hidden" name="MAX_FILE_SIZE" value="10485760">
      <div class="composer-reopen-note">Chat cerrado · al enviar una respuesta, se reabrirá.</div><div class="composer-attachment-preview" id="composer-attachment-preview" hidden></div>
      <div class="composer-input-row"><label class="attachment-picker" title="Adjuntar imagen"><input type="file" name="imagen" accept="image/jpeg,image/png,image/webp" class="composer-file-input"><span aria-hidden="true">📎</span></label><div class="emoji-picker-wrap"><button type="button" class="emoji-toggle" id="emoji-toggle" aria-label="Abrir emojis" aria-expanded="false" aria-controls="emoji-picker">😊</button><div class="emoji-picker" id="emoji-picker" role="group" aria-label="Selecciona un emoji" hidden><?php foreach (['😀','😃','😄','😁','😆','😅','😂','🙂','😉','😊','😍','🥰','😘','😎','🤔','😢','😭','😡','👍','👎','👏','🙏','💪','❤️','💕','🎉','🔥','✅','👋','📞','☺️'] as $emoji): ?><button type="button" class="emoji-option" data-emoji="<?= e($emoji) ?>" aria-label="Insertar <?= e($emoji) ?>"><?= e($emoji) ?></button><?php endforeach; ?></div></div><textarea name="texto" id="reply-textarea" rows="1" placeholder="Escribe para reabrir esta conversación..." aria-label="Escribe un mensaje"></textarea></div>
      <div class="composer-footer"><span>Enter para enviar · Shift + Enter para nueva línea</span><div class="composer-actions"><button type="submit" name="accion" value="reabrir_responder" class="btn btn-primary btn-send-message">Reabrir y enviar <span aria-hidden="true">➤</span></button></div></div>
    </form>
    <?php elseif ($seleccionada['estado']==='resuelto'): ?><div class="inbox-composer-closed">Conversación resuelta. Para reabrirla necesitas permiso para cambiar su estado.</div>
    <?php else: ?><div class="inbox-composer-closed">No tienes permiso para responder en esta conversación.</div><?php endif; ?>
    <?php else: ?><div class="inbox-no-selection"><span>💬</span><strong>Selecciona una conversación</strong><p>Elige un contacto de la lista para ver sus mensajes.</p></div><?php endif; ?>
  </section>

  <aside class="inbox-details-panel" aria-label="Información del contacto">
    <?php if ($seleccionada): $nombreContacto=$seleccionada['wa_nombre']?:$seleccionada['wa_numero']; ?>
      <header class="details-header"><strong>Contacto</strong><span>Información del cliente</span></header>
      <div class="contact-profile"><span class="contact-avatar profile-avatar"><?= e(mb_strtoupper(mb_substr($nombreContacto,0,1,'UTF-8'),'UTF-8')) ?></span><h2><?= e($nombreContacto) ?></h2><span><?= e($seleccionada['wa_numero']) ?></span></div>
      <div class="details-section"><h3>Conversación</h3><dl><div><dt>Departamento</dt><dd><?= e($departamentoSeleccionado?:'Sin departamento') ?></dd></div><div><dt>Estado</dt><dd><?= badge_estado($seleccionada['estado']) ?></dd></div><div><dt>Agente asignado</dt><dd><?= e($seleccionada['agente_nombre']?:'Sin asignar') ?></dd></div><div><dt>Mensajes visibles</dt><dd><?= count($mensajes) ?></dd></div><div><dt>Creada</dt><dd><?= e(date('d/m/Y H:i',strtotime($seleccionada['creado_en']))) ?></dd></div></dl></div>
      <?php if ($calificaciones): ?><div class="details-section"><h3>Calificación de atención</h3><?php foreach ($calificaciones as $cal): ?><div class="conversation-rating" aria-label="<?= (int)$cal['estrellas'] ?> de 5 estrellas"><span class="rating-stars"><?= str_repeat('★',(int)$cal['estrellas']) ?><span class="rating-empty"><?= str_repeat('☆',5-(int)$cal['estrellas']) ?></span></span><time><?= e(date('d/m/Y H:i',strtotime($cal['creado_en']))) ?></time></div><?php endforeach; ?></div><?php endif; ?>
      <?php if ($seleccionada['estado']==='menu'): ?><div class="details-section"><h3>Estado de atención</h3><p>El contacto todavía no selecciona un departamento.</p></div><?php elseif ($vistaActividadAnterior): ?><div class="details-section"><h3>Estado de atención</h3><p>Esta atención histórica es de solo lectura.</p></div><?php elseif ($puedeCambiarEstado): ?><div class="details-section"><h3>Estado de atención</h3><form method="post" class="details-state-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= $idSeleccionado ?>"><input type="hidden" name="accion" value="estado"><select name="nuevo_estado" aria-label="Cambiar estado"><?php foreach ($estados as $clave=>$nombreEstado): ?><option value="<?= e($clave) ?>" <?= $seleccionada['estado']===$clave?'selected':'' ?>><?= e($nombreEstado) ?></option><?php endforeach; ?></select><button type="submit" class="btn btn-primary btn-sm">Guardar estado</button></form></div><?php endif; ?>
    <?php else: ?><div class="details-empty">La información del contacto aparecerá aquí.</div><?php endif; ?>
  </aside>
</div>
<script>
(function () {
  const list = document.querySelector('.inbox-conversation-list');
  let listRefreshing = false;
  async function refreshList() {
    if (!list || listRefreshing) return;
    listRefreshing = true;
    const scrollTop = list.scrollTop;
    try {
      const filters = new URLSearchParams(window.location.search);
      filters.delete('id');
      filters.delete('cerrar_chat');
      const response = await fetch('inbox_actualizaciones.php?' + filters.toString(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (response.redirected) { window.location.href = response.url; return; }
      if (!response.ok) throw new Error('No se pudo actualizar la bandeja.');
      const data = await response.json();
      const selectedId = Number(document.getElementById('chat-messages')?.dataset.conversationId || 0);
      const names = { nuevo: 'Nuevo', atencion: 'En atención', resuelto: 'Resuelto', menu: 'Menú' };
      const fragment = document.createDocumentFragment();
      if (!data.items.length) {
        const empty = document.createElement('p');
        empty.className = 'inbox-empty-list';
        empty.textContent = 'No hay conversaciones con estos filtros.';
        fragment.append(empty);
      } else {
        data.items.forEach(function (item) {
          const anchor = document.createElement('a');
          anchor.className = 'inbox-conversation' + (Number(item.id) === selectedId ? ' selected' : '');
          const query = new URLSearchParams(window.location.search);
          query.delete('cerrar_chat');
          query.set('id', String(item.id));
          anchor.href = 'index.php?' + query.toString();
          const avatar = document.createElement('span');
          avatar.className = 'contact-avatar';
          avatar.textContent = [...item.nombre][0] || '?';
          const copy = document.createElement('span');
          copy.className = 'conversation-copy';
          const top = document.createElement('span');
          top.className = 'conversation-topline';
          const name = document.createElement('strong');
          name.textContent = item.nombre;
          const time = document.createElement('time');
          time.textContent = item.actualizado;
          top.append(name, time);
          const department = document.createElement('span');
          department.className = 'conversation-department';
          department.textContent = item.departamento;
          const preview = document.createElement('span');
          preview.className = 'conversation-preview';
          preview.textContent = item.ultimo.length > 70 ? item.ultimo.slice(0, 67) + '...' : item.ultimo;
          copy.append(top, department, preview);
          const state = document.createElement('span');
          state.className = 'conversation-state state-' + item.estado;
          state.textContent = names[item.estado] || 'Menú';
          anchor.append(avatar, copy, state);
          fragment.append(anchor);
        });
      }
      list.replaceChildren(fragment);
      list.scrollTop = scrollTop;
      document.querySelectorAll('.inbox-total').forEach(function (count) { count.textContent = String(data.total); });
      const footer = document.querySelector('.inbox-list-footer');
      if (footer) footer.textContent = 'Mostrando ' + data.total + ' conversaciones';
    } catch (error) {
      console.error(error);
    } finally {
      listRefreshing = false;
    }
  }
  window.setInterval(refreshList, 5000);

  const composer=document.querySelector('.inbox-composer');
  if(composer){
    const textarea=document.getElementById('reply-textarea'),send=composer.querySelector('.btn-send-message');
    const file=composer.querySelector('.composer-file-input'),preview=document.getElementById('composer-attachment-preview');
    if(file&&preview){let url=null;file.addEventListener('change',function(){preview.replaceChildren();if(url)URL.revokeObjectURL(url);const item=file.files&&file.files[0];if(!item){preview.hidden=true;return;}url=URL.createObjectURL(item);const image=document.createElement('img');image.src=url;image.alt='Vista previa de la imagen';const name=document.createElement('span');name.textContent=item.name;const remove=document.createElement('button');remove.type='button';remove.className='attachment-remove';remove.textContent='Quitar';remove.addEventListener('click',function(){file.value='';preview.hidden=true;URL.revokeObjectURL(url);url=null;});preview.append(image,name,remove);preview.hidden=false;});}
    if(textarea&&send){textarea.addEventListener('keydown',function(event){if(event.key==='Enter'&&!event.shiftKey&&!event.isComposing){event.preventDefault();composer.requestSubmit(send);}});textarea.addEventListener('input',function(){textarea.style.height='auto';textarea.style.height=Math.min(textarea.scrollHeight,140)+'px';});}
    const emojiToggle=document.getElementById('emoji-toggle'),picker=document.getElementById('emoji-picker');
    if(emojiToggle&&picker&&textarea){emojiToggle.addEventListener('click',function(){const open=emojiToggle.getAttribute('aria-expanded')==='true';emojiToggle.setAttribute('aria-expanded',open?'false':'true');picker.hidden=open;});picker.addEventListener('click',function(event){const btn=event.target.closest('[data-emoji]');if(!btn)return;textarea.setRangeText(btn.dataset.emoji,textarea.selectionStart,textarea.selectionEnd,'end');textarea.focus();});document.addEventListener('click',function(event){if(!picker.hidden&&!picker.parentElement.contains(event.target)){picker.hidden=true;emojiToggle.setAttribute('aria-expanded','false');}});}
  }
  const chat=document.getElementById('chat-messages');if(!chat)return;
  let lastId=Number(chat.dataset.lastId||0);const conversationId=Number(chat.dataset.conversationId||0);const startId=Number(chat.dataset.sessionStartId||0);const currentState=chat.dataset.state;
  const scrollBottom=()=>{chat.scrollTop=chat.scrollHeight;};
  async function refreshMessages() {
    try {
      const url='conversacion.php?id='+conversationId+'&ajax=1&last_id='+lastId+'&start_id='+startId+'&state='+encodeURIComponent(currentState);
      const response=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}});
      if(response.redirected){window.location.href=response.url;return;}
      if(!response.ok)throw new Error('No se pudieron actualizar los mensajes.');
      const data=await response.json();
      if(data.reset){window.location.reload();return;}
      if(Array.isArray(data.deleted_messages)){
        data.deleted_messages.forEach(function(deleted){
          const msg=chat.querySelector('[data-id="'+Number(deleted.id)+'"]');
          if(!msg)return;
          const bubble=msg.querySelector('.bubble');
          if(!bubble.querySelector('.message-deleted-notice')){
            const meta=bubble.querySelector('.meta');
            bubble.replaceChildren();
            const notice=document.createElement('div');
            notice.className='message-deleted-notice';
            notice.textContent='Este mensaje se quitó del panel.';
            bubble.append(notice);
            if(meta)bubble.append(meta);
          }
          let deleteStatus=bubble.querySelector('.message-delete-status');
          if(deleted.wa_delete_status==='pendiente'||deleted.wa_delete_status==='fallido'){
            if(!deleteStatus){
              deleteStatus=document.createElement('div');
              deleteStatus.className='message-delete-status';
              bubble.insertBefore(deleteStatus,bubble.querySelector('.meta'));
            }
            deleteStatus.textContent='La API oficial no permite borrarlo de WhatsApp.';
          }else if(deleteStatus){deleteStatus.remove();}
        });
      }
      if(Array.isArray(data.message_statuses)){
        data.message_statuses.forEach(function(message){
          const status=chat.querySelector('[data-id="'+Number(message.id)+'"] .message-send-status');
          if(status){status.textContent=message.estado==='pendiente'?'En cola':(message.estado==='fallido'?'Error de envío':'Enviado');status.title=message.wa_error||'';}
        });
      }
      if(data.html){
        const estabaAlFinal=chat.scrollHeight-chat.scrollTop-chat.clientHeight<80;
        chat.querySelector('.inbox-chat-empty')?.remove();
        chat.insertAdjacentHTML('beforeend',data.html);
        lastId=Number(data.last_id||lastId);
        chat.dataset.lastId=String(lastId);
        if(estabaAlFinal)scrollBottom();
      }
    }catch(error){console.error(error);}
  }
  scrollBottom();if(chat.dataset.historicalDepartment!=='1')window.setInterval(refreshMessages,5000);
})();
</script>
<?php render_footer(); ?>
