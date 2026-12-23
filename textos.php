<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials.php';

if (!puede_editar_textos()) {
    http_response_code(403);
    die('Acceso denegado: solo el administrador o soporte de IT puede editar los textos.');
}

$textosMenuAntiguos = [
    [
        'clave' => 'bot_bienvenida',
        'descripcion' => 'Bienvenida inicial del bot',
        'valor' => '🏫 ¡Hola! Bienvenido(a) al asistente de {nombreEscuela}.',
    ],
    [
        'clave' => 'bot_menu_pregunta',
        'descripcion' => 'Pregunta del menú principal',
        'valor' => '¿Con qué área deseas comunicarte? Responde con el *número*:',
    ],
    [
        'clave' => 'bot_menu_leyenda',
        'descripcion' => 'Texto de ayuda para volver al menú',
        'valor' => 'Escribe *menu* en cualquier momento para volver a ver estas opciones.',
    ],
];

$definiciones = [
    [
        'clave' => 'bot_menu_completo',
        'descripcion' => 'Menú completo que recibe la persona',
        'valor' => '',
    ],
    [
        'clave' => 'bot_confirmacion_departamento',
        'descripcion' => 'Confirmación al asignar el departamento',
        'valor' => "✅ Te comunicamos con *{departamento}* para ayudarte con *{opcion}*.\nEscribe aquí tu consulta y en breve un miembro del área te responderá. 🙌",
    ],
    [
        'clave' => 'bot_aviso_demora_agente',
        'descripcion' => 'Disculpa automática si el departamento tarda en responder',
        'valor' => 'Una disculpa por la demora. El equipo de {departamento} todavía no ha podido atenderte. Ya recibimos tu mensaje y te responderemos tan pronto como sea posible. Gracias por tu paciencia.',
    ],
    [
        'clave' => 'bot_cierre_calificacion',
        'descripcion' => 'Cierre de conversación y solicitud de calificación',
        'valor' => "Gracias por contactarnos. Tu conversación ha sido marcada como resuelta. Si necesitas algo más, puedes escribir nuevamente.\n\n¿Cómo calificarías la atención? Responde con un número del 1 al 5:\n1 ⭐\n2 ⭐⭐\n3 ⭐⭐⭐\n4 ⭐⭐⭐⭐\n5 ⭐⭐⭐⭐⭐",
    ],
    [
        'clave' => 'bot_calificacion_invalida',
        'descripcion' => 'Ayuda cuando la calificación no es válida',
        'valor' => 'Para calificar la atención, responde con un número del 1 al 5.',
    ],
    [
        'clave' => 'bot_calificacion_gracias',
        'descripcion' => 'Agradecimiento después de calificar',
        'valor' => '¡Gracias por tu calificación! Agradecemos mucho tu opinión. 💚',
    ],
];

function generar_clave_departamento($nombre) {
    $normalizado = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre);
    if ($normalizado === false) {
        $normalizado = $nombre;
    }
    $base = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $normalizado), '-'));
    $base = substr($base, 0, 50);
    if (strlen($base) < 2) {
        $base = 'depto';
    }

    $clave = $base;
    $sufijo = 2;
    $stmt = db()->prepare('SELECT 1 FROM departamentos WHERE clave=? LIMIT 1');
    do {
        $stmt->execute([$clave]);
        if (!$stmt->fetchColumn()) {
            return $clave;
        }
        $sufijoTexto = '-' . $sufijo++;
        $clave = substr($base, 0, 50 - strlen($sufijoTexto)) . $sufijoTexto;
    } while (true);
}

foreach ($textosMenuAntiguos as $def) {
    db()->prepare('INSERT IGNORE INTO textos_sistema (clave, descripcion, valor) VALUES (?, ?, ?)')
        ->execute([$def['clave'], $def['descripcion'], $def['valor']]);
}
$textosAntiguos = db()->query("SELECT clave,valor FROM textos_sistema WHERE clave IN ('bot_bienvenida','bot_menu_pregunta','bot_menu_leyenda')")
    ->fetchAll(PDO::FETCH_KEY_PAIR);
$menuCompletoPredeterminado = ($textosAntiguos['bot_bienvenida'] ?? $textosMenuAntiguos[0]['valor']) . "\n"
    . ($textosAntiguos['bot_menu_pregunta'] ?? $textosMenuAntiguos[1]['valor']) . "\n\n{departamentos}\n\n"
    . ($textosAntiguos['bot_menu_leyenda'] ?? $textosMenuAntiguos[2]['valor']);
$definiciones[0]['valor'] = $menuCompletoPredeterminado;
foreach ($definiciones as $def) {
    db()->prepare('INSERT IGNORE INTO textos_sistema (clave, descripcion, valor) VALUES (?, ?, ?)')
        ->execute([$def['clave'], $def['descripcion'], $def['valor']]);
}

$aviso = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $accion = (string)($_POST['accion'] ?? 'guardar_texto');
        if ($accion === 'agregar_departamento') {
            if (!es_admin()) {
                http_response_code(403);
                throw new InvalidArgumentException('Solo el administrador puede agregar departamentos.');
            }
            $opcion = filter_var($_POST['opcion_menu'] ?? null, FILTER_VALIDATE_INT);
            $nombre = trim((string)($_POST['nombre_departamento'] ?? ''));
            $clave = strtolower(trim((string)($_POST['clave_departamento'] ?? '')));
            if ($opcion === false || $opcion < 1 || $opcion > 2147483647 || $nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
                throw new InvalidArgumentException('Ingresa un número de menú válido y un nombre de hasta 100 caracteres.');
            }
            if ($clave === '') {
                $clave = generar_clave_departamento($nombre);
            } elseif (!preg_match('/^[a-z0-9_-]{2,50}$/', $clave)) {
                throw new InvalidArgumentException('La clave debe tener de 2 a 50 caracteres: letras minúsculas, números, guion o guion bajo.');
            }
            $opcionExiste = db()->prepare('SELECT 1 FROM departamentos WHERE opcion_menu=? LIMIT 1');
            $opcionExiste->execute([$opcion]);
            if ($opcionExiste->fetchColumn()) {
                throw new InvalidArgumentException('Ese número ya está asignado a otro departamento.');
            }
            $claveExiste = db()->prepare('SELECT 1 FROM departamentos WHERE clave=? LIMIT 1');
            $claveExiste->execute([$clave]);
            if ($claveExiste->fetchColumn()) {
                throw new InvalidArgumentException('Esa clave interna ya existe. Usa otra o deja el campo vacío para generarla.');
            }
            db()->prepare('INSERT INTO departamentos (opcion_menu,nombre,clave,activo) VALUES (?,?,?,1)')
                ->execute([$opcion, $nombre, $clave]);
            $aviso = 'Departamento agregado al menú correctamente.';
        } elseif ($accion === 'eliminar_departamento') {
            if (!es_admin()) {
                http_response_code(403);
                throw new InvalidArgumentException('Solo el administrador puede eliminar departamentos.');
            }
            $id = filter_var($_POST['departamento_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id < 1) {
                throw new InvalidArgumentException('No se pudo identificar el departamento que deseas eliminar.');
            }
            db()->beginTransaction();
            try {
                $buscar = db()->prepare('SELECT nombre FROM departamentos WHERE id=? FOR UPDATE');
                $buscar->execute([$id]);
                $nombre = $buscar->fetchColumn();
                if ($nombre === false) {
                    throw new InvalidArgumentException('El departamento ya no existe. Recarga la página.');
                }
                $referencias = db()->prepare('SELECT
                    (SELECT COUNT(*) FROM usuarios WHERE departamento_id=?) +
                    (SELECT COUNT(*) FROM conversaciones WHERE departamento_id=?) +
                    (SELECT COUNT(*) FROM calificaciones WHERE departamento_id=?)');
                $referencias->execute([$id, $id, $id]);
                if ((int)$referencias->fetchColumn() > 0) {
                    throw new InvalidArgumentException('No se puede eliminar "' . $nombre . '" porque tiene usuarios, conversaciones o calificaciones relacionadas. Desactívalo para quitarlo del menú y conservar su historial.');
                }
                db()->prepare('DELETE FROM textos_sistema WHERE clave=?')->execute(['bot_departamento_opciones_' . (int)$id]);
                db()->prepare('DELETE FROM departamentos WHERE id=?')->execute([$id]);
                db()->commit();
                $aviso = 'Departamento eliminado correctamente.';
            } catch (Throwable $ex) {
                if (db()->inTransaction()) db()->rollBack();
                throw $ex;
            }
        } elseif ($accion === 'guardar_departamentos' && es_admin()) {
            $departamentos = $_POST['departamentos'] ?? [];
            if (!is_array($departamentos) || !$departamentos) {
                throw new InvalidArgumentException('No se recibieron departamentos para guardar.');
            }
            $idsRecibidos = array_map('intval',array_keys($departamentos));
            sort($idsRecibidos);
            $idsActuales = array_map('intval',db()->query('SELECT id FROM departamentos ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            if ($idsRecibidos !== $idsActuales) {
                throw new InvalidArgumentException('La lista de departamentos cambió. Recarga la página e intenta de nuevo.');
            }
            $opciones = [];
            $claves = [];
            foreach ($departamentos as $id => $depto) {
                if (!is_array($depto)) {
                    throw new InvalidArgumentException('Los datos de un departamento no tienen el formato esperado.');
                }
                $id = (int)$id;
                $opcion = (int)($depto['opcion_menu'] ?? 0);
                $nombre = trim((string)($depto['nombre'] ?? ''));
                $clave = trim((string)($depto['clave'] ?? ''));
                if ($id <= 0 || $opcion <= 0 || $nombre === '' || !preg_match('/^[a-z0-9_-]{2,50}$/', $clave)) {
                    throw new InvalidArgumentException('Cada departamento necesita un número, un nombre y una clave válida (letras minúsculas, números, guion o guion bajo).');
                }
                if (isset($opciones[$opcion]) || isset($claves[$clave])) {
                    throw new InvalidArgumentException('No se pueden repetir los números del menú ni las claves.');
                }
                $opciones[$opcion] = true;
                $claves[$clave] = true;
            }
            db()->beginTransaction();
            try {
                $temporal = db()->prepare('UPDATE departamentos SET opcion_menu=-id,clave=CONCAT(?,id)');
                $temporal->execute(['tmp_' . bin2hex(random_bytes(8)) . '_']);
                $guardar = db()->prepare('UPDATE departamentos SET opcion_menu=?,nombre=?,clave=?,activo=? WHERE id=?');
                foreach ($departamentos as $id => $depto) {
                    $guardar->execute([
                        (int)$depto['opcion_menu'],
                        trim((string)$depto['nombre']),
                        trim((string)$depto['clave']),
                        isset($depto['activo']) ? 1 : 0,
                        (int)$id,
                    ]);
                    if ($guardar->rowCount() === 0) {
                        $existe = db()->prepare('SELECT id FROM departamentos WHERE id=?');
                        $existe->execute([(int)$id]);
                        if (!$existe->fetchColumn()) {
                            throw new InvalidArgumentException('Uno de los departamentos ya no existe. Recarga la página e intenta de nuevo.');
                        }
                    }
                }
                db()->commit();
                $aviso = 'Departamentos actualizados correctamente.';
            } catch (Throwable $ex) {
                if (db()->inTransaction()) db()->rollBack();
                throw $ex;
            }
        } elseif ($accion === 'guardar_opciones_departamento') {
            $departamentoId = filter_var($_POST['departamento_id'] ?? null, FILTER_VALIDATE_INT);
            if ($departamentoId === false || $departamentoId < 1) {
                throw new InvalidArgumentException('No se pudo identificar el departamento.');
            }
            $buscarDepartamento = db()->prepare('SELECT nombre FROM departamentos WHERE id=?');
            $buscarDepartamento->execute([$departamentoId]);
            $nombreDepartamento = $buscarDepartamento->fetchColumn();
            if ($nombreDepartamento === false) {
                throw new InvalidArgumentException('El departamento ya no existe. Recarga la página.');
            }

            $opcionesRecibidas = $_POST['opciones'] ?? [];
            if (!is_array($opcionesRecibidas)) {
                throw new InvalidArgumentException('Las opciones del menú tienen un formato inválido.');
            }
            $opcionesGuardadas = [];
            foreach ($opcionesRecibidas as $opcion) {
                if (!is_array($opcion)) {
                    throw new InvalidArgumentException('Una de las opciones no tiene el formato esperado.');
                }
                $etiqueta = trim((string)($opcion['etiqueta'] ?? ''));
                $tipo = (string)($opcion['tipo'] ?? '');
                $respuesta = trim((string)($opcion['respuesta'] ?? ''));
                if ($etiqueta === '' && $tipo === '' && $respuesta === '') {
                    continue;
                }
                if ($etiqueta === '' || mb_strlen($etiqueta, 'UTF-8') > 120) {
                    throw new InvalidArgumentException('Cada opción necesita un nombre de hasta 120 caracteres.');
                }
                if (!in_array($tipo, ['agente', 'respuesta'], true)) {
                    throw new InvalidArgumentException('Selecciona si cada opción pasa con un agente o muestra una respuesta automática.');
                }
                if ($tipo === 'respuesta' && $respuesta === '') {
                    throw new InvalidArgumentException('Escribe la respuesta automática de la opción "' . $etiqueta . '".');
                }
                if (mb_strlen($respuesta, 'UTF-8') > 2000) {
                    throw new InvalidArgumentException('La respuesta de cada opción no puede superar 2000 caracteres.');
                }
                $opcionesGuardadas[] = [
                    'etiqueta' => $etiqueta,
                    'tipo' => $tipo,
                    'respuesta' => $tipo === 'respuesta' ? $respuesta : '',
                ];
                if (count($opcionesGuardadas) > 9) {
                    throw new InvalidArgumentException('Cada departamento puede tener hasta 9 opciones numeradas.');
                }
            }
            if (!$opcionesGuardadas) {
                throw new InvalidArgumentException('Agrega al menos una opción al menú del departamento.');
            }
            $claveOpciones = 'bot_departamento_opciones_' . (int)$departamentoId;
            db()->prepare('INSERT INTO textos_sistema (clave,descripcion,valor) VALUES (?,?,?) ON DUPLICATE KEY UPDATE descripcion=VALUES(descripcion),valor=VALUES(valor),actualizado_en=NOW()')
                ->execute([
                    $claveOpciones,
                    'Opciones del menú de ' . $nombreDepartamento,
                    json_encode($opcionesGuardadas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ]);
            $aviso = 'Opciones de ' . $nombreDepartamento . ' actualizadas correctamente.';
        } else {
            $clave = trim((string)($_POST['clave'] ?? ''));
            $valor = trim((string)($_POST['valor'] ?? ''));
            $permitidas = array_column($definiciones, 'clave');
            if ($clave === '' || !in_array($clave, $permitidas, true)) {
                throw new InvalidArgumentException('No se pudo identificar el texto a actualizar.');
            }
            db()->prepare('UPDATE textos_sistema SET valor = ?, actualizado_en = NOW() WHERE clave = ?')
                ->execute([$valor, $clave]);
            $aviso = 'Texto actualizado correctamente.';
        }
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('No se pudo guardar la configuración del bot: ' . $ex->getMessage());
        $error = 'No fue posible guardar los cambios. Revisa que los números del menú y las claves sean únicos.';
    }
}

$textos = db()->query('SELECT clave, descripcion, valor FROM textos_sistema ORDER BY clave')->fetchAll();
$mapa = [];
foreach ($textos as $row) {
    $mapa[$row['clave']] = $row;
}
$departamentos = db()->query('SELECT id,opcion_menu,nombre,clave,activo FROM departamentos ORDER BY opcion_menu')->fetchAll();
$deptosActivos = array_values(array_filter($departamentos, static function ($depto) {
    return (int)$depto['activo'] === 1;
}));
$opcionesPorDepartamento = [];
foreach ($departamentos as $depto) {
    $claveOpciones = 'bot_departamento_opciones_' . (int)$depto['id'];
    $valorOpciones = $mapa[$claveOpciones]['valor'] ?? '';
    try {
        $opciones = $valorOpciones !== '' ? json_decode($valorOpciones, true, 512, JSON_THROW_ON_ERROR) : [];
    } catch (JsonException $ex) {
        error_log('Configuración de opciones inválida para el departamento ' . (int)$depto['id'] . ': ' . $ex->getMessage());
        $error = 'La configuración de opciones de ' . $depto['nombre'] . ' no es válida. Revisa y guarda nuevamente sus opciones.';
        $opciones = [];
    }
    if (!is_array($opciones)) {
        throw new RuntimeException('La configuración de opciones para ' . $depto['nombre'] . ' no es válida.');
    }
    $opcionesPorDepartamento[(int)$depto['id']] = $opciones;
}
$menuPreview = str_replace(
    ['{nombreEscuela}', '{departamentos}'],
    ['nuestra Escuela', implode("\n", array_map(static function ($depto) {
        return $depto['opcion_menu'] . '. ' . $depto['nombre'];
    }, $deptosActivos))],
    $mapa['bot_menu_completo']['valor'] ?? $menuCompletoPredeterminado
);
$confirmacionPreview = str_replace(
    ['{departamento}', '{opcion}', '{nombreEscuela}'],
    [$deptosActivos[0]['nombre'] ?? 'Departamento', 'Hablar con un agente', 'nuestra Escuela'],
    $mapa['bot_confirmacion_departamento']['valor'] ?? ''
);

render_header('Textos del sistema');
?>
<h1>Textos del sistema</h1>
<?php if ($aviso): ?><div class="alert ok"><?= e($aviso) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<p class="muted">Edita aquí los mensajes completos que recibe la persona por WhatsApp. Las variables disponibles son <strong>{nombreEscuela}</strong>, <strong>{departamento}</strong> y <strong>{departamentos}</strong>.</p>

<?php if (es_admin()): ?>
<section class="card department-editor">
  <h2>Departamentos del menú de WhatsApp</h2>
  <p class="muted">Agrega nuevas áreas o edita el nombre, la opción del menú, la clave interna y la disponibilidad de las existentes.</p>
  <p class="muted">Solo se pueden eliminar departamentos sin usuarios, conversaciones ni calificaciones asociadas. Para conservar su historial, desactívalos.</p>
  <form method="post" class="department-create-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="accion" value="agregar_departamento">
    <label><span>Opción del menú</span><input type="number" name="opcion_menu" min="1" max="2147483647" value="<?= (int)db()->query('SELECT COALESCE(MAX(opcion_menu),0)+1 FROM departamentos')->fetchColumn() ?>" required></label>
    <label><span>Nombre del departamento</span><input type="text" name="nombre_departamento" maxlength="100" placeholder="Ej. Recursos Humanos" required></label>
    <label><span>Clave interna <small>(opcional, se genera automáticamente)</small></span><input type="text" name="clave_departamento" maxlength="50" pattern="[a-z0-9_\-]{2,50}" placeholder="recursos-humanos"></label>
    <button type="submit" class="btn btn-primary">Agregar departamento</button>
  </form>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="accion" value="guardar_departamentos">
    <div class="users-table-wrap"><table class="tabla metrics-table">
      <thead><tr><th>Opción</th><th>Nombre</th><th>Clave interna</th><th>Activo en el menú</th><th>Acción</th></tr></thead>
      <tbody><?php foreach ($departamentos as $depto): ?><tr>
        <td><input class="table-input small" type="number" min="1" name="departamentos[<?= (int)$depto['id'] ?>][opcion_menu]" value="<?= (int)$depto['opcion_menu'] ?>" required></td>
        <td><input class="table-input" type="text" name="departamentos[<?= (int)$depto['id'] ?>][nombre]" value="<?= e($depto['nombre']) ?>" maxlength="100" required></td>
        <td><input class="table-input" type="text" name="departamentos[<?= (int)$depto['id'] ?>][clave]" value="<?= e($depto['clave']) ?>" maxlength="50" pattern="[a-z0-9_\-]{2,50}" required></td>
        <td><label class="active-toggle"><input type="checkbox" name="departamentos[<?= (int)$depto['id'] ?>][activo]" value="1" <?= (int)$depto['activo']?'checked':'' ?>><span><?= (int)$depto['activo']?'Activo':'Inactivo' ?></span></label></td>
        <td><button type="submit" class="btn btn-sm btn-danger" form="eliminar-depto-<?= (int)$depto['id'] ?>">Eliminar</button></td>
      </tr><?php endforeach; ?></tbody>
    </table></div>
    <button type="submit" class="btn btn-primary">Guardar departamentos</button>
  </form>
  <?php foreach ($departamentos as $depto): ?>
    <form method="post" id="eliminar-depto-<?= (int)$depto['id'] ?>" onsubmit="return confirm('¿Eliminar el departamento <?= e($depto['nombre']) ?>? Si tiene historial relacionado, no se podrá eliminar.');">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="accion" value="eliminar_departamento">
      <input type="hidden" name="departamento_id" value="<?= (int)$depto['id'] ?>">
    </form>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="department-options-section" id="opciones-por-departamento">
  <div class="department-options-heading">
    <span class="department-options-icon" aria-hidden="true">☰</span>
    <div>
      <p class="section-eyebrow">PERSONALIZA LA EXPERIENCIA</p>
      <h2>Opciones por departamento</h2>
      <p class="muted">Diseña el menú que verá cada persona al elegir un área. Puedes ofrecer respuestas rápidas o conectarla con un agente.</p>
    </div>
  </div>
  <?php foreach ($departamentos as $depto): ?>
    <?php
      $opcionesDepartamento = $opcionesPorDepartamento[(int)$depto['id']] ?: [
          ['etiqueta' => 'Hablar con un agente', 'tipo' => 'agente', 'respuesta' => ''],
      ];
    ?>
    <article class="department-options-card">
      <header class="department-options-card-header">
        <div class="department-title-wrap">
          <span class="department-title-icon" aria-hidden="true">▦</span>
          <div>
            <h3><?= e($depto['nombre']) ?></h3>
            <p><?= !(int)$depto['activo'] ? 'Departamento inactivo' : 'Menú de atención' ?></p>
          </div>
        </div>
        <span class="options-count"><?= count($opcionesDepartamento) ?> <?= count($opcionesDepartamento) === 1 ? 'opción' : 'opciones' ?></span>
      </header>
      <form method="post" class="department-options-form">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="accion" value="guardar_opciones_departamento">
        <input type="hidden" name="departamento_id" value="<?= (int)$depto['id'] ?>">
        <div class="department-option-list" data-option-list="<?= (int)$depto['id'] ?>">
          <?php foreach ($opcionesDepartamento as $indice => $opcion): ?>
            <div class="department-option-row" data-option-row>
              <div class="department-option-row-header">
                <span class="option-index"><span data-option-number><?= str_pad((string)((int)$indice + 1), 2, '0', STR_PAD_LEFT) ?></span></span>
                <strong>Opción</strong>
                <button type="button" class="remove-option-btn" data-remove-option aria-label="Quitar opción <?= (int)$indice + 1 ?>" title="Quitar opción">×</button>
              </div>
              <div class="department-option-fields">
                <label class="department-option-label">Nombre de la opción
                <input type="text" name="opciones[<?= (int)$indice ?>][etiqueta]" value="<?= e($opcion['etiqueta'] ?? '') ?>" maxlength="120" placeholder="Ej. Consultar horarios" required>
                </label>
                <label class="department-option-label">Al elegir esta opción
                <select name="opciones[<?= (int)$indice ?>][tipo]" data-option-action>
                  <option value="agente" <?= ($opcion['tipo'] ?? 'agente') === 'agente' ? 'selected' : '' ?>>Pasar con un agente</option>
                  <option value="respuesta" <?= ($opcion['tipo'] ?? '') === 'respuesta' ? 'selected' : '' ?>>Mostrar respuesta automática</option>
                </select>
                </label>
                <label class="department-option-label department-option-response" data-option-response <?= ($opcion['tipo'] ?? 'agente') === 'respuesta' ? '' : 'hidden' ?>>Respuesta automática
                  <textarea name="opciones[<?= (int)$indice ?>][respuesta]" rows="3" maxlength="2000" placeholder="Escribe la respuesta que recibirá la persona."><?= e($opcion['respuesta'] ?? '') ?></textarea>
                </label>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="department-options-actions">
          <button type="button" class="add-option-btn" data-add-option="<?= (int)$depto['id'] ?>"><span aria-hidden="true">＋</span> Agregar opción</button>
          <button type="submit" class="btn btn-primary">Guardar cambios</button>
        </div>
      </form>
    </article>
  <?php endforeach; ?>
</section>

<?php foreach ($definiciones as $def): $texto = $mapa[$def['clave']] ?? $def; ?>
<div class="card">
  <h2><?= e($texto['descripcion']) ?></h2>
  <?php if ($def['clave'] === 'bot_menu_completo'): ?>
    <p class="muted">La lista de áreas y sus números se inserta automáticamente donde escribas <strong>{departamentos}</strong>.</p>
    <div class="message-preview"><strong>Así recibirá el menú:</strong><pre><?= e($menuPreview) ?></pre></div>
  <?php elseif ($def['clave'] === 'bot_confirmacion_departamento'): ?>
    <p class="muted">Puedes usar {departamento}, {opcion} y {nombreEscuela}; vista previa con un departamento activo.</p>
    <div class="message-preview"><strong>Vista previa:</strong><pre><?= e($confirmacionPreview) ?></pre></div>
  <?php else: ?>
    <div class="message-preview"><strong>Así recibirá el mensaje:</strong><pre><?= e($texto['valor']) ?></pre></div>
  <?php endif; ?>
  <form method="post" class="form-vertical">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="clave" value="<?= e($texto['clave']) ?>">
    <textarea name="valor" rows="5" placeholder="Escribe el texto..."><?= e($texto['valor']) ?></textarea>
    <button type="submit" class="btn btn-primary">Guardar texto</button>
  </form>
</div>
<?php endforeach; ?>

<template id="department-option-template">
  <div class="department-option-row" data-option-row>
    <div class="department-option-row-header">
      <span class="option-index"><span data-option-number></span></span>
      <strong>Opción</strong>
      <button type="button" class="remove-option-btn" data-remove-option aria-label="Quitar opción" title="Quitar opción">×</button>
    </div>
    <div class="department-option-fields">
      <label class="department-option-label">Nombre de la opción
        <input type="text" data-name="opciones[__INDEX__][etiqueta]" maxlength="120" placeholder="Ej. Consultar horarios" required>
      </label>
      <label class="department-option-label">Al elegir esta opción
        <select data-name="opciones[__INDEX__][tipo]" data-option-action>
          <option value="agente">Pasar con un agente</option>
          <option value="respuesta">Mostrar respuesta automática</option>
        </select>
      </label>
      <label class="department-option-label department-option-response" data-option-response hidden>Respuesta automática
        <textarea data-name="opciones[__INDEX__][respuesta]" rows="3" maxlength="2000" placeholder="Escribe la respuesta que recibirá la persona."></textarea>
      </label>
    </div>
  </div>
</template>
<script>
document.addEventListener('click', function (event) {
  const addButton = event.target.closest('[data-add-option]');
  if (addButton) {
    const list = document.querySelector('[data-option-list="' + addButton.dataset.addOption + '"]');
    const rows = list.querySelectorAll('[data-option-row]');
    if (rows.length >= 9) {
      window.alert('Cada departamento puede tener hasta 9 opciones.');
      return;
    }
    const template = document.getElementById('department-option-template');
    const row = template.content.firstElementChild.cloneNode(true);
    const index = Math.max(-1, ...Array.from(rows, item => Number(item.querySelector('[name^="opciones["]')?.name.match(/\[(\d+)\]/)?.[1] ?? -1))) + 1;
    row.querySelectorAll('[data-name]').forEach(field => {
      field.name = field.dataset.name.replace('__INDEX__', String(index));
      field.removeAttribute('data-name');
    });
    list.appendChild(row);
    renumberOptions(list);
    return;
  }
  const removeButton = event.target.closest('[data-remove-option]');
  if (removeButton) {
    const row = removeButton.closest('[data-option-row]');
    const list = row.closest('[data-option-list]');
    row.remove();
    renumberOptions(list);
  }
});

document.addEventListener('change', function (event) {
  if (event.target.matches('[data-option-action]')) {
    const response = event.target.closest('[data-option-row]').querySelector('[data-option-response]');
    response.hidden = event.target.value !== 'respuesta';
    response.querySelector('textarea').required = event.target.value === 'respuesta';
  }
});

document.querySelectorAll('[data-option-action]').forEach(action => {
  const response = action.closest('[data-option-row]').querySelector('[data-option-response]');
  response.querySelector('textarea').required = action.value === 'respuesta';
});

function renumberOptions(list) {
  list.querySelectorAll('[data-option-row]').forEach((row, index) => {
    const number = row.querySelector('[data-option-number]');
    number.textContent = String(index + 1).padStart(2, '0');
    row.querySelector('[data-remove-option]').setAttribute('aria-label', 'Quitar opción ' + (index + 1));
  });
  const count = list.closest('.department-options-card').querySelector('.options-count');
  count.textContent = list.children.length + (list.children.length === 1 ? ' opción' : ' opciones');
}
</script>

<?php render_footer(); ?>
