<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials.php';
requerir_login();
if (!es_admin() && !tiene_permiso('ver_calificaciones_mensuales')) {
    http_response_code(403);
    die('No tienes permiso para ver las calificaciones mensuales.');
}
asegurar_esquema_atencion();

$departamentoId = (int)($_GET['departamento_id'] ?? 0);
$usuarioId = (int)($_GET['usuario_id'] ?? 0);
$deptos = db()->query('SELECT id,nombre FROM departamentos ORDER BY opcion_menu,nombre')->fetchAll();
if (!es_admin()) {
    $departamentoId = (int)(usuario_actual()['depto'] ?? 0);
    if ($departamentoId <= 0) {
        http_response_code(403);
        die('Tu cuenta no tiene un departamento asignado para consultar calificaciones.');
    }
}
$idsDeptos = array_map('intval', array_column($deptos, 'id'));
if ($departamentoId > 0 && !in_array($departamentoId, $idsDeptos, true)) {
    $departamentoId = es_admin() ? 0 : (int)(usuario_actual()['depto'] ?? 0);
}

$usuariosSql = 'SELECT id,nombre FROM usuarios WHERE activo=1';
$usuariosParams = [];
if ($departamentoId > 0) {
    $usuariosSql .= ' AND departamento_id=?';
    $usuariosParams[] = $departamentoId;
}
$usuariosSql .= ' ORDER BY nombre';
$usuariosStmt = db()->prepare($usuariosSql);
$usuariosStmt->execute($usuariosParams);
$usuarios = $usuariosStmt->fetchAll();
$idsUsuarios = array_map('intval', array_column($usuarios, 'id'));
if ($usuarioId > 0 && !in_array($usuarioId, $idsUsuarios, true)) {
    $usuarioId = 0;
}

$mesesSql = 'SELECT DISTINCT DATE_FORMAT(creado_en, "%Y-%m") AS mes FROM calificaciones';
$mesesParams = [];
if ($departamentoId > 0) {
    $mesesSql .= ' WHERE departamento_id=?';
    $mesesParams[] = $departamentoId;
}
$mesesSql .= ' ORDER BY mes DESC';
$mesesStmt = db()->prepare($mesesSql);
$mesesStmt->execute($mesesParams);
$mesesDisponibles = array_column($mesesStmt->fetchAll(), 'mes');
$mesActual = date('Y-m');
if (!in_array($mesActual, $mesesDisponibles, true)) {
    array_unshift($mesesDisponibles, $mesActual);
}
$mes = (string)($_GET['mes'] ?? $mesActual);
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) || !in_array($mes, $mesesDisponibles, true)) {
    $mes = $mesActual;
}
$inicioMes = DateTimeImmutable::createFromFormat('!Y-m', $mes);
if (!$inicioMes || $inicioMes->format('Y-m') !== $mes) {
    $mes = $mesActual;
    $inicioMes = DateTimeImmutable::createFromFormat('!Y-m', $mes);
}
$desde = $inicioMes->format('Y-m-01 00:00:00');
$hasta = $inicioMes->modify('+1 month')->format('Y-m-01 00:00:00');
$nombresMeses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$etiquetaMes = ucfirst($nombresMeses[(int)$inicioMes->format('n') - 1]) . ' ' . $inicioMes->format('Y');

$condiciones = ['cal.creado_en>=?', 'cal.creado_en<?'];
$parametros = [$desde, $hasta];
if ($departamentoId > 0) {
    $condiciones[] = 'cal.departamento_id=?';
    $parametros[] = $departamentoId;
}
if ($usuarioId > 0) {
    $condiciones[] = 'cal.usuario_id=?';
    $parametros[] = $usuarioId;
}
$where = implode(' AND ', $condiciones);
$resumenStmt = db()->prepare('SELECT COUNT(*) AS total,COALESCE(AVG(cal.estrellas),0) AS promedio,
    SUM(cal.estrellas=5) AS cinco,SUM(cal.estrellas=4) AS cuatro,
    SUM(cal.estrellas=3) AS tres,SUM(cal.estrellas=2) AS dos,SUM(cal.estrellas=1) AS uno
    FROM calificaciones cal WHERE ' . $where);
$resumenStmt->execute($parametros);
$resumen = $resumenStmt->fetch();
$total = (int)$resumen['total'];
$satisfechos = (int)$resumen['cinco'] + (int)$resumen['cuatro'];
$porcentajeSatisfechos = $total > 0 ? (int)round($satisfechos * 100 / $total) : 0;

$detalleStmt = db()->prepare('SELECT cal.creado_en,cal.estrellas,cal.conversacion_id,
    d.nombre AS departamento,u.nombre AS agente
    FROM calificaciones cal
    LEFT JOIN departamentos d ON d.id=cal.departamento_id
    LEFT JOIN usuarios u ON u.id=cal.usuario_id
    WHERE ' . $where . '
    ORDER BY cal.creado_en DESC,cal.id DESC');
$detalleStmt->execute($parametros);
$calificaciones = $detalleStmt->fetchAll();

render_header('Calificaciones mensuales', 'ratings-page');
?>
<div class="ratings-dashboard">
  <header class="ratings-heading">
    <div>
      <h1>Calificaciones mensuales</h1>
      <p class="dashboard-subtitle">Consulta el resultado de cada mes. El historial se conserva y puedes volver a descargarlo cuando quieras.</p>
    </div>
    <div class="ratings-actions">
      <button type="button" class="metrics-export-button export-csv" id="export-ratings">Exportar Excel</button>
      <button type="button" class="metrics-export-button export-pdf" onclick="window.print()">Generar PDF</button>
    </div>
  </header>

  <form method="get" class="ratings-filters">
    <label for="rating-month">Mes</label>
    <select id="rating-month" name="mes">
      <?php foreach ($mesesDisponibles as $mesDisponible): ?>
        <?php $fechaMes = DateTimeImmutable::createFromFormat('!Y-m', $mesDisponible); ?>
        <?php if ($fechaMes): ?><option value="<?= e($mesDisponible) ?>" <?= $mes === $mesDisponible ? 'selected' : '' ?>><?= e(ucfirst($nombresMeses[(int)$fechaMes->format('n') - 1]) . ' ' . $fechaMes->format('Y')) ?></option><?php endif; ?>
      <?php endforeach; ?>
    </select>
    <?php if (es_admin()): ?>
      <label for="rating-department">Departamento</label>
      <select id="rating-department" name="departamento_id">
        <option value="0">Todos los departamentos</option>
        <?php foreach ($deptos as $depto): ?><option value="<?= (int)$depto['id'] ?>" <?= $departamentoId === (int)$depto['id'] ? 'selected' : '' ?>><?= e($depto['nombre']) ?></option><?php endforeach; ?>
      </select>
    <?php else: ?>
      <input type="hidden" name="departamento_id" value="<?= $departamentoId ?>">
    <?php endif; ?>
    <label for="rating-agent">Agente</label>
    <select id="rating-agent" name="usuario_id">
      <option value="0">Todos los agentes</option>
      <?php foreach ($usuarios as $usuario): ?><option value="<?= (int)$usuario['id'] ?>" <?= $usuarioId === (int)$usuario['id'] ? 'selected' : '' ?>><?= e($usuario['nombre']) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="metrics-filter-submit">Filtrar</button>
  </form>

  <section class="ratings-summary" aria-label="Resumen de <?= e($etiquetaMes) ?>">
    <article><span>Mes consultado</span><strong><?= e($etiquetaMes) ?></strong></article>
    <article><span>Total de calificaciones</span><strong><?= number_format($total) ?></strong></article>
    <article><span>Promedio</span><strong><?= $total ? number_format((float)$resumen['promedio'], 2) . ' / 5' : '—' ?></strong></article>
    <article><span>4 y 5 estrellas</span><strong><?= $total ? $porcentajeSatisfechos . '%' : '—' ?></strong></article>
  </section>

  <section class="ratings-panel">
    <h2>Detalle de calificaciones — <?= e($etiquetaMes) ?></h2>
    <div class="ratings-table-wrap">
      <table class="ratings-report">
        <thead><tr><th>Fecha</th><th>Calificación</th><th>Agente</th><th>Departamento</th><th>Conversación</th></tr></thead>
        <tbody>
          <?php foreach ($calificaciones as $calificacion): ?>
            <tr>
              <td><?= e(date('d/m/Y H:i', strtotime($calificacion['creado_en']))) ?></td>
              <td><?= (int)$calificacion['estrellas'] ?> / 5</td>
              <td><?= e($calificacion['agente'] ?: 'Sin agente') ?></td>
              <td><?= e($calificacion['departamento'] ?: 'Sin departamento') ?></td>
              <td><?= (int)$calificacion['conversacion_id'] ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$calificaciones): ?><tr><td colspan="5">No hay calificaciones para este mes y estos filtros.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<script>
(function () {
  const form = document.querySelector('.ratings-filters');
  if (form) form.querySelectorAll('select').forEach(function (select) {
    select.addEventListener('change', function () { form.requestSubmit(); });
  });
  const exportButton = document.getElementById('export-ratings');
  if (exportButton) exportButton.addEventListener('click', function () {
    const rows = [
      ['Reporte mensual de calificaciones', '<?= e($etiquetaMes) ?>'],
      ['Total de calificaciones', '<?= $total ?>'],
      ['Promedio', '<?= number_format((float)$resumen['promedio'], 2) ?>'],
      ['Porcentaje de 4 y 5 estrellas', '<?= $porcentajeSatisfechos ?>%'],
      [],
      ...Array.from(document.querySelectorAll('.ratings-report tr')).map(function (row) {
        return Array.from(row.querySelectorAll('th,td')).map(function (cell) {
          return cell.textContent.trim().replace(/\s+/g, ' ');
        });
      })
    ];
    const csv = '\uFEFF' + rows.map(function (row) {
      return row.map(function (cell) { return '"' + String(cell).replace(/"/g, '""') + '"'; }).join(';');
    }).join('\r\n');
    const link = document.createElement('a');
    const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
    link.href = url;
    link.download = 'calificaciones-<?= e($mes) ?>.csv';
    link.click();
    window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
  });
})();
</script>
<?php render_footer(); ?>
