<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials.php';
requerir_login();
if (!es_admin() && !tiene_permiso('ver_metricas')) {
    http_response_code(403);
    die('No tienes permiso para ver las métricas.');
}
asegurar_esquema_atencion();

$diasPermitidos = [30,90,365];
$dias = (int)($_GET['dias'] ?? 30);
if (!in_array($dias,$diasPermitidos,true)) $dias=30;
$departamentoId = (int)($_GET['departamento_id'] ?? 0);
$usuarioId = (int)($_GET['usuario_id'] ?? 0);
$desde = date('Y-m-d 00:00:00',strtotime('-'.($dias-1).' days'));
$deptos = db()->query('SELECT id,nombre FROM departamentos ORDER BY opcion_menu')->fetchAll();
if (!es_admin()) {
    $departamentoId=(int)(usuario_actual()['depto']??0);
    if ($departamentoId<=0) {
        http_response_code(403);
        die('Tu cuenta no tiene un departamento asignado para consultar métricas.');
    }
    $usuarioId=0;
}
$idsDeptos = array_map('intval',array_column($deptos,'id'));
if ($departamentoId && !in_array($departamentoId,$idsDeptos,true)) $departamentoId=0;

$usuariosSql='SELECT id,nombre,departamento_id FROM usuarios WHERE activo=1';
$usuariosParams=[];
if ($departamentoId>0) {
    $usuariosSql.=' AND departamento_id=?';
    $usuariosParams[]=$departamentoId;
}
$usuariosSql.=' ORDER BY nombre';
$usuariosStmt=db()->prepare($usuariosSql);
$usuariosStmt->execute($usuariosParams);
$usuarios=$usuariosStmt->fetchAll();
$idsUsuarios=array_map('intval',array_column($usuarios,'id'));
if ($usuarioId && !in_array($usuarioId,$idsUsuarios,true)) $usuarioId=0;

$condiciones=['cal.creado_en>=?'];
$params=[$desde];
if ($departamentoId>0) {$condiciones[]='cal.departamento_id=?';$params[]=$departamentoId;}
if ($usuarioId>0) {$condiciones[]='cal.usuario_id=?';$params[]=$usuarioId;}
$where=implode(' AND ',$condiciones);
$resumen=db()->prepare('SELECT COUNT(*) AS total,COALESCE(AVG(cal.estrellas),0) AS promedio,
    SUM(cal.estrellas=5) AS cinco,SUM(cal.estrellas=4) AS cuatro,
    SUM(cal.estrellas=3) AS tres,SUM(cal.estrellas=2) AS dos,SUM(cal.estrellas=1) AS uno
    FROM calificaciones cal WHERE '.$where);
$resumen->execute($params);
$resumen=$resumen->fetch();
$totalCalificaciones=(int)$resumen['total'];

$filtroConv=['c.creado_en>=?','c.estado<>"menu"'];
$paramsConv=[$desde];
if ($departamentoId>0) {$filtroConv[]='c.departamento_id=?';$paramsConv[]=$departamentoId;}
if ($usuarioId>0) {$filtroConv[]='c.agente_id=?';$paramsConv[]=$usuarioId;}
$totalesStmt=db()->prepare('SELECT COUNT(*) AS total,
    SUM(c.estado="nuevo") AS nuevos,SUM(c.estado="atencion") AS atencion,
    SUM(c.estado="resuelto") AS resueltos
    FROM conversaciones c WHERE '.implode(' AND ',$filtroConv));
$totalesStmt->execute($paramsConv);
$totales=$totalesStmt->fetch();
$tasa=(int)$totales['total']>0?round((int)$totales['resueltos']*100/(int)$totales['total']):0;

$totalMensajes=db()->prepare('SELECT COUNT(*) FROM mensajes m INNER JOIN conversaciones c ON c.id=m.conversacion_id
    WHERE m.creado_en>=? AND c.estado<>"menu"'.($departamentoId>0?' AND c.departamento_id=?':'').($usuarioId>0?' AND c.agente_id=?':''));
$totalMensajes->execute(array_merge([$desde],$departamentoId>0?[$departamentoId]:[], $usuarioId>0?[$usuarioId]:[]));
$cantidadMensajes=(int)$totalMensajes->fetchColumn();

$actividadDesde=date('Y-m-d 00:00:00',strtotime('-6 days'));
$actividadHasta=date('Y-m-d 23:59:59');
$filtroActividad='';
$parametrosActividad=[];
if ($departamentoId>0) {$filtroActividad.=' AND c.departamento_id=?';$parametrosActividad[]=$departamentoId;}
if ($usuarioId>0) {$filtroActividad.=' AND c.agente_id=?';$parametrosActividad[]=$usuarioId;}
$actividadQuery=db()->prepare('SELECT actividad.dia,SUM(actividad.recibidas) AS recibidas,SUM(actividad.resueltas) AS resueltas
    FROM (
        SELECT DATE(c.creado_en) AS dia,COUNT(*) AS recibidas,0 AS resueltas
        FROM conversaciones c WHERE c.estado<>"menu" AND c.creado_en BETWEEN ? AND ?'.$filtroActividad.' GROUP BY DATE(c.creado_en)
        UNION ALL
        SELECT DATE(c.actualizado_en) AS dia,0 AS recibidas,COUNT(*) AS resueltas
        FROM conversaciones c WHERE c.estado="resuelto" AND c.actualizado_en BETWEEN ? AND ?'.$filtroActividad.' GROUP BY DATE(c.actualizado_en)
    ) actividad GROUP BY actividad.dia');
$actividadQuery->execute(array_merge([$actividadDesde,$actividadHasta],$parametrosActividad,[$actividadDesde,$actividadHasta],$parametrosActividad));
$actividadPorDia=[];
foreach ($actividadQuery->fetchAll() as $filaActividad) {
    $actividadPorDia[$filaActividad['dia']]=['recibidas'=>(int)$filaActividad['recibidas'],'resueltas'=>(int)$filaActividad['resueltas']];
}
$diasActividad=[];
$nombresDias=['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'];
for ($i=0;$i<7;$i++) {
    $fecha=date('Y-m-d',strtotime($actividadDesde.' +'.$i.' days'));
    $diasActividad[]=[
        'fecha'=>$fecha,
        'etiqueta'=>$nombresDias[(int)date('w',strtotime($fecha))],
        'recibidas'=>$actividadPorDia[$fecha]['recibidas']??0,
        'resueltas'=>$actividadPorDia[$fecha]['resueltas']??0,
    ];
}
$maxActividad=max(4,(int)(ceil(max(1,...array_merge(array_column($diasActividad,'recibidas'),array_column($diasActividad,'resueltas')))/4)*4));
$chartLeft=48;$chartRight=576;$chartTop=18;$chartBottom=135;
$chartX=[];$puntosRecibidas=[];$puntosResueltas=[];
foreach ($diasActividad as $indice=>$diaActividad) {
    $x=$chartLeft+($chartRight-$chartLeft)*$indice/6;
    $chartX[]=$x;
    $puntosRecibidas[]=$x.','.($chartBottom-($diaActividad['recibidas']/$maxActividad)*($chartBottom-$chartTop));
    $puntosResueltas[]=$x.','.($chartBottom-($diaActividad['resueltas']/$maxActividad)*($chartBottom-$chartTop));
}
$chartRows='';
for ($division=0;$division<=4;$division++) {
    $valor=(int)round($maxActividad*(4-$division)/4);
    $y=$chartTop+($chartBottom-$chartTop)*$division/4;
    $chartRows.='<line x1="'.$chartLeft.'" y1="'.$y.'" x2="'.$chartRight.'" y2="'.$y.'" class="activity-grid"/><text x="'.($chartLeft-9).'" y="'.($y+3).'" text-anchor="end" class="activity-axis-label">'.$valor.'</text>';
}
$chartLabels='';
foreach ($diasActividad as $indice=>$diaActividad) {
    $chartLabels.='<text x="'.$chartX[$indice].'" y="158" text-anchor="middle" class="activity-day-label">'.e($diaActividad['etiqueta']).'</text>';
}
$chartSvg='<svg class="activity-chart" viewBox="0 0 600 175" role="img" aria-labelledby="activity-chart-title activity-chart-description"><title id="activity-chart-title">Actividad de conversaciones de los últimos 7 días</title><desc id="activity-chart-description">Comparación diaria de conversaciones recibidas y conversaciones resueltas.</desc>'.$chartRows.
    '<polyline points="'.implode(' ',$puntosRecibidas).'" class="activity-line received-line"/><polyline points="'.implode(' ',$puntosResueltas).'" class="activity-line resolved-line"/>';
foreach ($diasActividad as $indice=>$diaActividad) {
    $yRecibidas=$chartBottom-($diaActividad['recibidas']/$maxActividad)*($chartBottom-$chartTop);
    $yResueltas=$chartBottom-($diaActividad['resueltas']/$maxActividad)*($chartBottom-$chartTop);
    $chartSvg.='<circle cx="'.$chartX[$indice].'" cy="'.$yRecibidas.'" r="3.5" class="activity-point received-point"><title>'.e($diaActividad['etiqueta']).': '.$diaActividad['recibidas'].' recibidas</title></circle>'.
        '<circle cx="'.$chartX[$indice].'" cy="'.$yResueltas.'" r="3.5" class="activity-point resolved-point"><title>'.e($diaActividad['etiqueta']).': '.$diaActividad['resueltas'].' resueltas</title></circle>';
}
$chartSvg.=$chartLabels.'</svg>';

$distribucionEstrellas=[
    ['valor'=>5,'etiqueta'=>'5 estrellas','color'=>'#10b981','cantidad'=>(int)$resumen['cinco']],
    ['valor'=>4,'etiqueta'=>'4 estrellas','color'=>'#3b82f6','cantidad'=>(int)$resumen['cuatro']],
    ['valor'=>3,'etiqueta'=>'3 estrellas','color'=>'#f59e0b','cantidad'=>(int)$resumen['tres']],
    ['valor'=>2,'etiqueta'=>'2 estrellas','color'=>'#94a3b8','cantidad'=>(int)$resumen['dos']],
    ['valor'=>1,'etiqueta'=>'1 estrella','color'=>'#ef4444','cantidad'=>(int)$resumen['uno']],
];
$partesDonut=[];$porcentajeAcumulado=0;$ultimaEstrellaConDatos=-1;
foreach ($distribucionEstrellas as $indiceEstrella=>$estrella) {
    if ($estrella['cantidad']>0) $ultimaEstrellaConDatos=$indiceEstrella;
}
foreach ($distribucionEstrellas as $indiceEstrella=>&$estrella) {
    $estrella['porcentaje']=$totalCalificaciones?(int)round($estrella['cantidad']*100/$totalCalificaciones):0;
    if ($totalCalificaciones>0 && $estrella['cantidad']>0) {
        $inicio=$porcentajeAcumulado;
        $porcentajeAcumulado+=$estrella['cantidad']*100/$totalCalificaciones;
        $fin=$indiceEstrella===$ultimaEstrellaConDatos?100:$porcentajeAcumulado;
        $partesDonut[]=$estrella['color'].' '.$inicio.'% '.$fin.'%';
    }
}
unset($estrella);
$fondoDonut=$totalCalificaciones?'conic-gradient('.implode(',',$partesDonut).')':'#e8ebf1';
$satisfaccion=(int)$totalCalificaciones?round(((int)$resumen['cinco']+(int)$resumen['cuatro'])*100/$totalCalificaciones):0;

$filtroDepartamentoConversaciones=$departamentoId>0?' AND c.departamento_id=?':'';
$filtroUsuarioConversaciones=$usuarioId>0?' AND c.agente_id=?':'';
$filtroUsuarioCalificaciones=$usuarioId>0?' AND cal.usuario_id=?':'';
$filtroDepartamentoLista=$departamentoId>0?' AND d.id=?':'';
$sqlPorDepartamento='SELECT d.id,d.nombre,COUNT(c.id) AS conversaciones,
    COALESCE(SUM(c.estado="resuelto"),0) AS resueltas,
    (SELECT COUNT(*) FROM calificaciones cal WHERE cal.departamento_id=d.id AND cal.creado_en>=?'.$filtroUsuarioCalificaciones.') AS calificaciones,
    (SELECT COALESCE(AVG(cal.estrellas),0) FROM calificaciones cal WHERE cal.departamento_id=d.id AND cal.creado_en>=?'.$filtroUsuarioCalificaciones.') AS promedio,
    AVG(CASE WHEN c.departamento_id=d.id THEN (SELECT TIMESTAMPDIFF(SECOND,entrada.primera_entrada,MIN(m2.creado_en))
        FROM mensajes m2
        WHERE m2.conversacion_id=c.id AND m2.direccion="out" AND m2.creado_en>=entrada.primera_entrada) END) AS segundos_primera_respuesta
    FROM departamentos d
    LEFT JOIN conversaciones c ON
        (c.departamento_id=d.id OR EXISTS (
            SELECT 1 FROM calificaciones calDept
            WHERE calDept.conversacion_id=c.id AND calDept.departamento_id=d.id AND calDept.creado_en>=?'.($usuarioId>0?' AND calDept.usuario_id=?':'').'
        ))
        AND c.estado<>"menu" AND c.creado_en>=?'.$filtroUsuarioConversaciones.'
    LEFT JOIN (SELECT conversacion_id,MIN(creado_en) AS primera_entrada FROM mensajes WHERE direccion="in" GROUP BY conversacion_id) entrada
        ON entrada.conversacion_id=c.id
    WHERE d.activo=1'.$filtroDepartamentoLista.' GROUP BY d.id,d.nombre ORDER BY conversaciones DESC,d.opcion_menu';
$deptoParams=[$desde];
if ($usuarioId>0) $deptoParams[]=$usuarioId;
$deptoParams[]=$desde;
if ($usuarioId>0) $deptoParams[]=$usuarioId;
$deptoParams[]=$desde;
if ($usuarioId>0) $deptoParams[]=$usuarioId;
$deptoParams[]=$desde;
if ($usuarioId>0) $deptoParams[]=$usuarioId;
if ($departamentoId>0) $deptoParams[]=$departamentoId;
$porDeptoQuery=db()->prepare($sqlPorDepartamento);
$porDeptoQuery->execute($deptoParams);
$porDepto=$porDeptoQuery->fetchAll();

$filtroAgenteDepartamento=$departamentoId>0?' AND u.departamento_id=?':'';
$filtroAgenteSeleccionado=$usuarioId>0?' AND u.id=?':'';
$sqlAgentes='SELECT u.id,u.nombre,d.nombre AS departamento,
    (SELECT COUNT(*) FROM conversaciones c WHERE c.agente_id=u.id AND c.estado="resuelto" AND c.creado_en>=?'.($departamentoId>0?' AND c.departamento_id=?':'').') AS resueltas,
    (SELECT COUNT(*) FROM calificaciones cal WHERE cal.usuario_id=u.id AND cal.creado_en>=?'.($departamentoId>0?' AND cal.departamento_id=?':'').') AS calificaciones,
    (SELECT COALESCE(AVG(cal.estrellas),0) FROM calificaciones cal WHERE cal.usuario_id=u.id AND cal.creado_en>=?'.($departamentoId>0?' AND cal.departamento_id=?':'').') AS promedio
    FROM usuarios u LEFT JOIN departamentos d ON d.id=u.departamento_id
    WHERE u.activo=1'.$filtroAgenteDepartamento.$filtroAgenteSeleccionado.'
    ORDER BY resueltas DESC,calificaciones DESC,promedio DESC,u.nombre LIMIT 5';
$agenteParams=[$desde];
if ($departamentoId>0) $agenteParams[]=$departamentoId;
$agenteParams[]=$desde;
if ($departamentoId>0) $agenteParams[]=$departamentoId;
$agenteParams[]=$desde;
if ($departamentoId>0) $agenteParams[]=$departamentoId;
if ($departamentoId>0) $agenteParams[]=$departamentoId;
if ($usuarioId>0) $agenteParams[]=$usuarioId;
$agentesQuery=db()->prepare($sqlAgentes);
$agentesQuery->execute($agenteParams);
$agentes=array_values(array_filter($agentesQuery->fetchAll(),static function($agente){
    return (int)$agente['resueltas']>0 || (int)$agente['calificaciones']>0;
}));
$maxResueltasAgente=max(1,(int)($agentes[0]['resueltas']??0));
$sqlTiempoPrimeraRespuesta='SELECT AVG(respuesta.respuesta_segundos) FROM (
    SELECT (SELECT TIMESTAMPDIFF(SECOND,entrada.primera_entrada,MIN(m2.creado_en))
        FROM mensajes m2 WHERE m2.conversacion_id=c.id AND m2.direccion="out" AND m2.creado_en>=entrada.primera_entrada) AS respuesta_segundos
    FROM conversaciones c
    INNER JOIN (SELECT conversacion_id,MIN(creado_en) AS primera_entrada FROM mensajes WHERE direccion="in" GROUP BY conversacion_id) entrada
        ON entrada.conversacion_id=c.id
    WHERE c.estado<>"menu" AND c.creado_en>=?'.$filtroDepartamentoConversaciones.$filtroUsuarioConversaciones.'
) respuesta WHERE respuesta.respuesta_segundos IS NOT NULL';
$tiempoParams=[$desde];
if ($departamentoId>0) $tiempoParams[]=$departamentoId;
if ($usuarioId>0) $tiempoParams[]=$usuarioId;
$tiempoQuery=db()->prepare($sqlTiempoPrimeraRespuesta);
$tiempoQuery->execute($tiempoParams);
$segundosPrimeraRespuesta=$tiempoQuery->fetchColumn();

render_header('Métricas','metrics-page');
?>
<div class="metrics-dashboard">
  <div class="metrics-main">
    <header class="metrics-title-row">
      <div class="dashboard-header"><h1><span class="metrics-title-icon" aria-hidden="true">▥</span>Métricas de atención</h1><p class="dashboard-subtitle">Conversaciones y calificaciones por período, departamento y agente.</p></div>
      <div class="metrics-header-actions">
        <form method="get" class="metrics-filters">
          <label class="sr-only" for="metric-period">Período</label>
          <select id="metric-period" name="dias" aria-label="Período"><?php foreach ([30=>'Últimos 30 días',90=>'Últimos 90 días',365=>'Últimos 12 meses'] as $cantidad=>$etiqueta): ?><option value="<?= $cantidad ?>" <?= $dias===$cantidad?'selected':'' ?>><?= e($etiqueta) ?></option><?php endforeach; ?></select>
          <?php if (es_admin()): ?><label class="sr-only" for="metric-department">Departamento</label><select id="metric-department" name="departamento_id" aria-label="Departamento"><option value="0">Todos los departamentos</option><?php foreach ($deptos as $depto): ?><option value="<?= (int)$depto['id'] ?>" <?= $departamentoId===(int)$depto['id']?'selected':'' ?>><?= e($depto['nombre']) ?></option><?php endforeach; ?></select><?php endif; ?>
          <label class="sr-only" for="metric-agent">Agente</label><select id="metric-agent" name="usuario_id" aria-label="Agente"><option value="0">Todos los agentes</option><?php foreach ($usuarios as $usuario): ?><option value="<?= (int)$usuario['id'] ?>" <?= $usuarioId===(int)$usuario['id']?'selected':'' ?>><?= e($usuario['nombre']) ?></option><?php endforeach; ?></select>
          <button type="submit" class="metrics-filter-submit">Filtrar</button>
        </form>
        <button type="button" class="metrics-export-button export-csv" id="export-metrics"><span aria-hidden="true">▦</span> Exportar Excel</button>
        <button type="button" class="metrics-export-button export-pdf" onclick="window.print()"><span aria-hidden="true">▣</span> Generar PDF</button>
      </div>
    </header>

    <section class="metrics-kpis" aria-label="Resumen del período">
      <article class="metric-kpi kpi-teal"><span class="metric-kpi-icon" aria-hidden="true">●</span><div><strong><?= number_format((int)$totales['total']) ?></strong><b>Conversaciones</b><small>Total del período</small></div></article>
      <article class="metric-kpi kpi-blue"><span class="metric-kpi-icon" aria-hidden="true">◷</span><div><strong><?= number_format((int)$totales['nuevos']) ?></strong><b>Nuevas</b><small>Conversaciones nuevas</small></div></article>
      <article class="metric-kpi kpi-green"><span class="metric-kpi-icon" aria-hidden="true">◉</span><div><strong><?= number_format((int)$totales['atencion']) ?></strong><b>En atención</b><small>Solicitudes en proceso</small></div></article>
      <article class="metric-kpi kpi-emerald"><span class="metric-kpi-icon" aria-hidden="true">✓</span><div><strong><?= number_format((int)$totales['resueltos']) ?></strong><b>Resueltas</b><small>Atendidas correctamente</small></div></article>
      <article class="metric-kpi kpi-orange"><span class="metric-kpi-icon" aria-hidden="true">★</span><div><strong><?= $totalCalificaciones?number_format((float)$resumen['promedio'],1).'/5':'—' ?></strong><b>Satisfacción</b><small><?= number_format($totalCalificaciones) ?> calificaciones</small></div></article>
    </section>

    <div class="metrics-visual-grid">
      <section class="metrics-panel activity-panel" data-activity="<?= e(json_encode($diasActividad,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE)) ?>">
        <header class="metrics-panel-heading"><h2><span aria-hidden="true">⌁</span> Actividad de conversaciones</h2><span class="panel-period">Últimos 7 días</span></header>
        <div class="chart-legend"><span><i class="legend-dot received-dot"></i>Recibidas</span><span><i class="legend-dot resolved-dot"></i>Resueltas</span></div>
        <?= $chartSvg ?>
      </section>
      <section class="metrics-panel satisfaction-panel">
        <header class="metrics-panel-heading"><h2><span aria-hidden="true">★</span> Satisfacción de los usuarios</h2></header>
        <div class="satisfaction-content">
          <div class="satisfaction-score"><strong><?= $totalCalificaciones?number_format((float)$resumen['promedio'],1):'—' ?><small><?= $totalCalificaciones?'/5':'' ?></small></strong><span>Calificación promedio</span><div class="large-stars" aria-label="<?= (int)round((float)$resumen['promedio']) ?> de 5 estrellas"><?= str_repeat('★',(int)round((float)$resumen['promedio'])) ?><span><?= str_repeat('☆',5-(int)round((float)$resumen['promedio'])) ?></span></div></div>
          <div class="satisfaction-donut" role="img" aria-label="<?= $satisfaccion ?> por ciento de calificaciones satisfechas (4 o 5 estrellas)" style="--donut-background:<?= e($fondoDonut) ?>"><div><strong><?= $totalCalificaciones?$satisfaccion.'%':'—' ?></strong><span>Satisfechos</span></div></div>
          <ul class="rating-legend"><?php foreach ($distribucionEstrellas as $estrella): ?><li><i style="--legend-color:<?= e($estrella['color']) ?>"></i><span><?= e($estrella['etiqueta']) ?></span><strong><?= $estrella['porcentaje'] ?>%</strong></li><?php endforeach; ?></ul>
        </div>
      </section>
    </div>

    <div class="metrics-lower-grid">
      <section class="metrics-panel department-panel">
        <header class="metrics-panel-heading"><h2><span aria-hidden="true">▦</span> Rendimiento por departamento</h2></header>
        <div class="metrics-table-wrap"><table class="metrics-data-table export-table"><thead><tr><th>Departamento</th><th>Conversaciones</th><th>Resueltas</th><th>Primera respuesta</th><th>Calificaciones</th><th>Promedio</th><th>Cumplimiento</th></tr></thead><tbody>
          <?php foreach ($porDepto as $d): $cantidad=(int)$d['conversaciones'];$resueltas=(int)$d['resueltas'];$cumplimiento=$cantidad?(int)round($resueltas*100/$cantidad):0; ?>
          <tr><td><?= e($d['nombre']) ?></td><td><?= number_format($cantidad) ?></td><td><?= number_format($resueltas) ?></td><td><?= $d['segundos_primera_respuesta']!==null?number_format((float)$d['segundos_primera_respuesta']/60,1).' min':'—' ?></td><td><?= number_format((int)$d['calificaciones']) ?></td><td><?= (int)$d['calificaciones']?number_format((float)$d['promedio'],1).'/5':'—' ?></td><td><span class="completion-pill"><?= $cumplimiento ?>%</span></td></tr>
          <?php endforeach; ?>
          <?php if (!$porDepto): ?><tr><td colspan="7">No hay departamentos para mostrar.</td></tr><?php endif; ?>
        </tbody></table></div>
      </section>
      <section class="metrics-panel agents-panel">
        <header class="metrics-panel-heading"><h2><span aria-hidden="true">🏆</span> Ranking de agentes</h2></header>
        <?php if (!$agentes): ?><p class="metrics-empty">Todavía no hay actividad de agentes en este período.</p><?php else: ?>
        <ol class="agent-ranking"><?php foreach ($agentes as $posicion=>$agente): $resueltasAgente=(int)$agente['resueltas'];$avance=(int)round($resueltasAgente*100/$maxResueltasAgente); ?>
          <li><span class="agent-avatar"><?= e(mb_strtoupper(mb_substr($agente['nombre'],0,1,'UTF-8'),'UTF-8')) ?></span><div class="agent-info"><strong><?= e($agente['nombre']) ?></strong><small><?= e($agente['departamento']?:'Sin departamento') ?> · <?= (int)$agente['calificaciones']?number_format((float)$agente['promedio'],1).'★ ('.(int)$agente['calificaciones'].')':'Sin calificaciones' ?></small></div><div class="agent-progress"><span style="width:<?= $avance ?>%"></span></div><strong class="agent-score"><?= number_format($resueltasAgente) ?></strong><?php if ($posicion<3): ?><span class="agent-medal"><?= ['🥇','🥈','🥉'][$posicion] ?></span><?php endif; ?>
          <span class="sr-only"><?= (int)$agente['calificaciones'] ?> calificaciones, promedio <?= number_format((float)$agente['promedio'],1) ?> de 5</span></li>
        <?php endforeach; ?></ol><?php endif; ?>
      </section>
      <aside class="metrics-side-stats" aria-label="Otros indicadores">
        <article class="side-stat"><span class="side-stat-icon teal">◷</span><div><small>Primera respuesta</small><strong><?= $segundosPrimeraRespuesta!==null?number_format((float)$segundosPrimeraRespuesta/60,1).' min':'—' ?></strong><span>Promedio del período</span></div></article>
        <article class="side-stat"><span class="side-stat-icon blue">▤</span><div><small>Mensajes del período</small><strong><?= number_format($cantidadMensajes) ?></strong><span>Entrantes y salientes</span></div></article>
        <article class="side-stat"><span class="side-stat-icon orange">✓</span><div><small>Tasa de resolución</small><strong><?= $tasa ?>%</strong><span><?= number_format((int)$totales['resueltos']) ?> de <?= number_format((int)$totales['total']) ?> conversaciones</span></div></article>
      </aside>
    </div>
  </div>
</div>
<script>
(function () {
  const form = document.querySelector('.metrics-filters');
  if (form) form.querySelectorAll('select').forEach(function (select) {
    select.addEventListener('change', function () { form.requestSubmit(); });
  });
  const exportButton = document.getElementById('export-metrics');
  if (exportButton) exportButton.addEventListener('click', function () {
    const rows = [];
    document.querySelectorAll('.metric-kpi').forEach(function (card) {
      rows.push([card.querySelector('b')?.textContent.trim() || '', card.querySelector('strong')?.textContent.trim() || '']);
    });
    const activityPanel = document.querySelector('.activity-panel');
    if (activityPanel) {
      rows.push([]);
      rows.push(['Actividad de conversaciones - últimos 7 días']);
      rows.push(['Fecha','Recibidas','Resueltas']);
      JSON.parse(activityPanel.dataset.activity).forEach(function (day) {
        rows.push([day.fecha,day.recibidas,day.resueltas]);
      });
    }
    const ratingLegend = document.querySelector('.rating-legend');
    if (ratingLegend) {
      rows.push([]);
      rows.push(['Satisfacción por estrellas']);
      rows.push(['Calificación','Porcentaje']);
      ratingLegend.querySelectorAll('li').forEach(function (item) {
        rows.push(Array.from(item.querySelectorAll('span,strong')).map(function (cell) { return cell.textContent.trim(); }));
      });
    }
    rows.push([]);
    rows.push(['Ranking de agentes']);
    rows.push(['Agente','Departamento y calificaciones','Conversaciones resueltas']);
    const agentItems = document.querySelectorAll('.agent-ranking li');
    if (agentItems.length) {
      agentItems.forEach(function (item) {
        rows.push([
          item.querySelector('.agent-info strong')?.textContent.trim() || '',
          item.querySelector('.agent-info small')?.textContent.trim() || '',
          item.querySelector('.agent-score')?.textContent.trim() || ''
        ]);
      });
    } else {
      rows.push(['Sin actividad en el período','','']);
    }
    document.querySelectorAll('.export-table').forEach(function (table) {
      rows.push([]);
      rows.push([table.querySelector('caption')?.textContent.trim() || table.closest('.metrics-panel')?.querySelector('h2')?.textContent.trim() || 'Reporte']);
      table.querySelectorAll('tr').forEach(function (tr) {
        rows.push(Array.from(tr.querySelectorAll('th,td')).map(function (cell) { return cell.textContent.trim().replace(/\s+/g,' '); }));
      });
    });
    const csv = '\uFEFF' + rows.map(function (row) {
      return row.map(function (cell) { return '"' + String(cell).replace(/"/g,'""') + '"'; }).join(';');
    }).join('\r\n');
    const link = document.createElement('a');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    link.href = url;
    link.download = 'metricas-atencion-<?= date('Y-m-d') ?>.csv';
    link.click();
    window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  });
})();
</script>
<?php render_footer(); ?>
