<?php
require_once __DIR__ . '/auth.php';
requerir_login();
header('Content-Type: application/json; charset=utf-8');

try {
    $u=usuario_actual();
    $filtroDepto=(int)($_GET['depto']??0);
    $filtroEstado=(string)($_GET['estado']??'');
    $busqueda=trim((string)($_GET['q']??''));
    $vistaHistorial=($_GET['historial']??'')==='1';
    if ($vistaHistorial && !es_admin() && !tiene_permiso('ver_historial_conversaciones')) {
        http_response_code(403);
        echo json_encode(['error'=>'No tienes permiso para ver el historial.']);
        exit;
    }

    $where=es_admin()?['1=1']:['c.estado<>"menu"'];
    $params=[];
    if (!es_admin()) {
        $deptoVisibilidad=(int)($u['depto']??0);
        $where[]='(c.departamento_id=? OR EXISTS (
            SELECT 1 FROM calificaciones cal
            WHERE cal.conversacion_id=c.id AND cal.departamento_id=?
                AND (cal.usuario_id=? OR ?=1)
        ))';
        $params[]=$deptoVisibilidad;
        $params[]=$deptoVisibilidad;
        $params[]=(int)$u['id'];
        $params[]=tiene_permiso('ver_todas_conversaciones_departamento')?1:0;
        if (!tiene_permiso('ver_todas_conversaciones_departamento')) {
            if (tiene_permiso('ver_conversaciones_propias')) {
                $where[]='(c.agente_id IS NULL OR c.agente_id=? OR EXISTS (
                    SELECT 1 FROM calificaciones cal
                    WHERE cal.conversacion_id=c.id AND cal.departamento_id=?
                        AND cal.usuario_id=?
                ))';
                $params[]=(int)$u['id'];
                $params[]=$deptoVisibilidad;
                $params[]=(int)$u['id'];
            } else {
                $where[]='1=0';
            }
        }
    }
    if ($vistaHistorial) {
        $where[]='c.estado="resuelto" AND c.actualizado_en<?';
        $params[]=date('Y-m-01');
    } else {
        $where[]='(c.estado<>"resuelto" OR c.actualizado_en>=?)';
        $params[]=date('Y-m-01');
    }
    if (es_admin() && $filtroDepto>0) {
        $where[]='(c.departamento_id=? OR EXISTS (
            SELECT 1 FROM calificaciones cal
            WHERE cal.conversacion_id=c.id AND cal.departamento_id=?
        ))';
        $params[]=$filtroDepto;
        $params[]=$filtroDepto;
    }
    if (in_array($filtroEstado,['nuevo','atencion','resuelto'],true)) {
        $where[]='c.estado=?';
        $params[]=$filtroEstado;
    }
    if ($busqueda!=='') {
        $where[]='(c.wa_nombre LIKE ? OR c.wa_numero LIKE ?)';
        $params[]='%'.$busqueda.'%';
        $params[]='%'.$busqueda.'%';
    }
    $filtroSesion=es_admin()?'':' AND (c.inicio_mensaje_id IS NULL OR m.id>=c.inicio_mensaje_id)';
    $sql='SELECT c.id,c.wa_nombre,c.wa_numero,c.estado,c.departamento_id,c.actualizado_en,d.nombre AS depto_nombre,
        (SELECT CASE WHEN m.eliminado_todos_en IS NOT NULL THEN "Este mensaje se quitó del panel"
                     WHEN m.media_path IS NOT NULL AND m.cuerpo="" THEN "Imagen"
                     ELSE m.cuerpo END
         FROM mensajes m WHERE m.conversacion_id=c.id'.$filtroSesion.' ORDER BY m.id DESC LIMIT 1) AS ultimo
        FROM conversaciones c LEFT JOIN departamentos d ON d.id=c.departamento_id
        WHERE '.implode(' AND ',$where).' ORDER BY c.actualizado_en DESC LIMIT 200';
    $stmt=db()->prepare($sql);
    $stmt->execute($params);
    $conversaciones=$stmt->fetchAll();
    $calificacionesDepartamento=[];
    $nombreFiltroDepto='';
    $deptoVisibilidad=es_admin()?$filtroDepto:(int)($u['depto']??0);
    if ($deptoVisibilidad>0) {
        $stmtDepartamento=db()->prepare('SELECT nombre FROM departamentos WHERE id=? LIMIT 1');
        $stmtDepartamento->execute([$deptoVisibilidad]);
        $nombreFiltroDepto=(string)$stmtDepartamento->fetchColumn();
    }
    if ($deptoVisibilidad>0 && $conversaciones) {
        $idsConversaciones=array_map(static function($conversacion) {
            return (int)$conversacion['id'];
        },$conversaciones);
        $marcadores=implode(',',array_fill(0,count($idsConversaciones),'?'));
        $stmtCalificaciones=db()->prepare(
            'SELECT cal.conversacion_id,
                (SELECT cal2.estrellas FROM calificaciones cal2
                 WHERE cal2.conversacion_id=cal.conversacion_id AND cal2.departamento_id=cal.departamento_id
                 ORDER BY cal2.id DESC LIMIT 1) AS ultima
             FROM calificaciones cal
             WHERE cal.departamento_id=? AND cal.conversacion_id IN ('.$marcadores.')
             GROUP BY cal.conversacion_id,cal.departamento_id'
        );
        $stmtCalificaciones->execute(array_merge([$deptoVisibilidad],$idsConversaciones));
        foreach ($stmtCalificaciones->fetchAll() as $filaCalificacion) {
            $calificacionesDepartamento[(int)$filaCalificacion['conversacion_id']] = (int)$filaCalificacion['ultima'];
        }
    }
    $items=[];
    foreach ($conversaciones as $c) {
        $departamento=$c['depto_nombre']?:'Sin departamento';
        $ultimo=(string)($c['ultimo']??'');
        if ($deptoVisibilidad>0 && (int)$c['departamento_id']!==$deptoVisibilidad) {
            $departamento=$nombreFiltroDepto.' · atención anterior';
            if (isset($calificacionesDepartamento[(int)$c['id']])) {
                $ultimo='Atención histórica · última calificación '.$calificacionesDepartamento[(int)$c['id']].'/5';
            }
        }
        $items[]=[
            'id'=>(int)$c['id'],
            'nombre'=>$c['wa_nombre']?:$c['wa_numero'],
            'departamento'=>$departamento,
            'ultimo'=>$ultimo,
            'estado'=>$c['estado'],
            'actualizado'=>date('d/m H:i',strtotime($c['actualizado_en'])),
        ];
    }
    echo json_encode(['items'=>$items,'total'=>count($items)],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $ex) {
    error_log('No se pudo actualizar la lista de conversaciones: '.$ex->getMessage());
    http_response_code(500);
    echo json_encode(['error'=>'No se pudo actualizar la lista.']);
}
