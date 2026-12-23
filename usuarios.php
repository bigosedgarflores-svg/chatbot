<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/partials.php';
requerir_admin();
asegurar_esquema_usuarios();

$permisos_disponibles = [
    ['clave' => 'ver_conversaciones_propias', 'label' => 'Ver conversaciones asignadas a mí'],
    ['clave' => 'ver_todas_conversaciones_departamento', 'label' => 'Ver todas las conversaciones del departamento'],
    ['clave' => 'ver_historial_conversaciones', 'label' => 'Ver conversaciones resueltas y el historial de meses anteriores'],
    ['clave' => 'responder_conversaciones_propias', 'label' => 'Responder y eliminar mensajes de mis conversaciones asignadas'],
    ['clave' => 'responder_cualquier_conversacion', 'label' => 'Responder y eliminar mensajes de cualquier conversación visible'],
    ['clave' => 'cambiar_estado_conversaciones', 'label' => 'Cambiar estado y resolver conversaciones'],
    ['clave' => 'ver_metricas', 'label' => 'Ver métricas'],
    ['clave' => 'ver_calificaciones_mensuales', 'label' => 'Ver calificaciones mensuales y reportes'],
];

foreach ([
    'permisos' => 'ALTER TABLE usuarios ADD COLUMN permisos JSON NULL AFTER activo',
    'orden' => 'ALTER TABLE usuarios ADD COLUMN orden INT NULL AFTER activo',
] as $columna => $alter) {
    if (!db()->query("SHOW COLUMNS FROM usuarios LIKE " . db()->quote($columna))->fetch()) {
        db()->exec($alter);
    }
}
$maxOrden = (int)db()->query('SELECT COALESCE(MAX(orden),0) FROM usuarios')->fetchColumn();
$sinOrden = db()->query('SELECT id FROM usuarios WHERE orden IS NULL ORDER BY rol,nombre,id')->fetchAll(PDO::FETCH_COLUMN);
$guardarOrden = db()->prepare('UPDATE usuarios SET orden=? WHERE id=?');
foreach ($sinOrden as $idSinOrden) {
    $guardarOrden->execute([++$maxOrden, (int)$idSinOrden]);
}

$flashUsuarios = $_SESSION['usuarios_flash'] ?? [];
unset($_SESSION['usuarios_flash']);
$aviso = (string)($flashUsuarios['aviso'] ?? '');
$error = (string)($flashUsuarios['error'] ?? '');
$accionFlash = (string)($flashUsuarios['accion'] ?? '');
$datosFlash = is_array($flashUsuarios['datos'] ?? null) ? $flashUsuarios['datos'] : [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $accion = (string)($_POST['accion'] ?? '');
    try {
        if ($accion === 'crear') {
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $clave = (string)($_POST['clave'] ?? '');
            $metodoAcceso = (string)($_POST['metodo_acceso'] ?? 'password');
            $rol = (string)($_POST['rol'] ?? 'agente');
            $depto = (int)($_POST['departamento_id'] ?? 0) ?: null;
            if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Completa el nombre y un correo electrónico válido.');
            }
            if (!in_array($metodoAcceso, ['password', 'invitacion'], true)) {
                throw new InvalidArgumentException('El método de acceso no es válido.');
            }
            if ($metodoAcceso === 'password' && strlen($clave) < 8) {
                throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres.');
            }
            $emailExistente = db()->prepare('SELECT id FROM usuarios WHERE email=? OR (email IS NULL AND usuario=?) LIMIT 1');
            $emailExistente->execute([$email, $email]);
            if ($emailExistente->fetchColumn()) {
                throw new InvalidArgumentException('Ese correo ya está asociado a otra cuenta.');
            }
            if (!in_array($rol, ['admin', 'agente', 'soporte'], true)) {
                throw new InvalidArgumentException('El rol seleccionado no es válido.');
            }
            $permisosIniciales = [];
            foreach ($permisos_disponibles as $permiso) {
                if (!empty($_POST['perm_' . $permiso['clave']])) {
                    $permisosIniciales[$permiso['clave']] = true;
                }
            }
            if ($rol === 'admin') {
                $permisosIniciales = array_fill_keys(array_column($permisos_disponibles, 'clave'), true);
            }
            $activo = isset($_POST['cuenta_activa']) ? 1 : 0;
            $orden = (int)db()->query('SELECT COALESCE(MAX(orden),0)+1 FROM usuarios')->fetchColumn();
            if ($metodoAcceso === 'invitacion') {
                $token = bin2hex(random_bytes(32));
                $url = rtrim(APP_BASE_URL, '/') . '/establecer_contrasena.php?token=' . rawurlencode($token);
                $conexion = db();
                $conexion->beginTransaction();
                try {
                    $conexion->prepare('INSERT INTO usuarios (nombre,usuario,email,password_hash,rol,departamento_id,permisos,activo,orden,invitation_token_hash,invitation_expires_at) VALUES (?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL 48 HOUR))')
                        ->execute([$nombre, $email, $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $rol, $depto, json_encode($permisosIniciales), $activo, $orden, hash('sha256', $token)]);
                    enviar_invitacion_usuario($email, preg_replace('/\s+/u', ' ', $nombre), $url);
                    $conexion->commit();
                } catch (Throwable $ex) {
                    if ($conexion->inTransaction()) {
                        $conexion->rollBack();
                    }
                    throw $ex;
                }
                $aviso = 'Usuario creado; se envió la invitación por correo.';
            } else {
                db()->prepare('INSERT INTO usuarios (nombre,usuario,email,password_hash,rol,departamento_id,permisos,activo,orden) VALUES (?,?,?,?,?,?,?,?,?)')
                    ->execute([$nombre, $email, $email, password_hash($clave, PASSWORD_BCRYPT), $rol, $depto, json_encode($permisosIniciales), $activo, $orden]);
                $aviso = 'Usuario creado.';
            }
        } elseif ($accion === 'guardar_usuario') {
            $uid = (int)($_POST['id'] ?? 0);
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            $rol = (string)($_POST['rol'] ?? 'agente');
            $depto = (int)($_POST['departamento_id'] ?? 0) ?: null;
            if ($uid <= 0 || $nombre === '') {
                throw new InvalidArgumentException('El nombre es obligatorio.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('El correo electrónico no es válido.');
            }
            if (!in_array($rol, ['admin', 'agente', 'soporte'], true)) {
                throw new InvalidArgumentException('El rol seleccionado no es válido.');
            }
            if ($uid === (int)$_SESSION['uid'] && $rol !== 'admin') {
                throw new InvalidArgumentException('No puedes quitar tu propio permiso de administrador.');
            }
            $actual = db()->prepare('SELECT rol,usuario,email,invitation_token_hash,invitation_expires_at FROM usuarios WHERE id=?');
            $actual->execute([$uid]);
            $usuarioActual = $actual->fetch();
            if (!$usuarioActual) {
                throw new InvalidArgumentException('No se encontró el usuario.');
            }
            $emailNormalizado = $email === '' ? null : $email;
            if ($emailNormalizado !== null) {
                $emailExistente = db()->prepare('SELECT id FROM usuarios WHERE (email=? OR (email IS NULL AND usuario=?)) AND id<>? LIMIT 1');
                $emailExistente->execute([$emailNormalizado, $emailNormalizado, $uid]);
                if ($emailExistente->fetchColumn()) {
                    throw new InvalidArgumentException('Ese correo ya está asociado a otra cuenta.');
                }
            }
            $seleccionados = [];
            foreach ($permisos_disponibles as $permiso) {
                if (!empty($_POST['perm_' . $permiso['clave']])) {
                    $seleccionados[$permiso['clave']] = true;
                }
            }
            if ($rol === 'admin') {
                $seleccionados = array_fill_keys(array_column($permisos_disponibles, 'clave'), true);
            }
            $password = (string)($_POST['password_optional'] ?? '');
            if ($password !== '' && strlen($password) < 4) {
                throw new InvalidArgumentException('La contraseña debe tener al menos 4 caracteres.');
            }
            $emailCambio = strtolower((string)($usuarioActual['email'] ?? '')) !== (string)$emailNormalizado;
            if (!empty($usuarioActual['invitation_token_hash']) && $emailCambio && $password === '') {
                throw new InvalidArgumentException('Esta invitación está pendiente. Asigna una contraseña o crea una nueva cuenta con invitación para cambiar el correo.');
            }
            $activo = isset($_POST['cuenta_activa']) ? 1 : 0;
            if ($uid === (int)$_SESSION['uid'] && !$activo) {
                throw new InvalidArgumentException('No puedes desactivar tu propia cuenta.');
            }
            $hash = $password === '' ? null : password_hash($password, PASSWORD_BCRYPT);
            $tokenInvitacion = $password !== '' || $emailCambio ? null : $usuarioActual['invitation_token_hash'];
            $usuarioLogin = (string)$usuarioActual['usuario'];
            if ($emailCambio && strcasecmp($usuarioLogin, (string)($usuarioActual['email'] ?? '')) === 0) {
                $usuarioLogin = $emailNormalizado ?? $usuarioLogin;
            }
            db()->prepare('UPDATE usuarios SET nombre=?,usuario=?,email=?,rol=?,departamento_id=?,permisos=?,activo=?,password_hash=COALESCE(?,password_hash),invitation_token_hash=?,invitation_expires_at=?,password_reset_token_hash=NULL,password_reset_expires_at=NULL WHERE id=?')
                ->execute([$nombre, $usuarioLogin, $emailNormalizado, $rol, $depto, json_encode($seleccionados, JSON_UNESCAPED_UNICODE), $activo, $hash, $tokenInvitacion, $tokenInvitacion === null ? null : $usuarioActual['invitation_expires_at'], $uid]);
            $aviso = 'Cambios del usuario guardados.';
        } elseif ($accion === 'mover_orden') {
            $uid = (int)($_POST['id'] ?? 0);
            $direccion = (string)($_POST['direccion'] ?? '');
            if ($uid <= 0 || !in_array($direccion, ['arriba', 'abajo'], true)) {
                throw new InvalidArgumentException('No se pudo determinar el usuario o el movimiento.');
            }
            $conexion = db();
            $conexion->beginTransaction();
            try {
                $ids = array_map('intval', $conexion->query('SELECT id FROM usuarios ORDER BY orden,id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
                $posicion = array_search($uid, $ids, true);
                $destino = $posicion === false ? -1 : $posicion + ($direccion === 'arriba' ? -1 : 1);
                if ($posicion === false) {
                    throw new InvalidArgumentException('No se encontró el usuario.');
                }
                if ($destino >= 0 && $destino < count($ids)) {
                    [$ids[$posicion], $ids[$destino]] = [$ids[$destino], $ids[$posicion]];
                    foreach ($ids as $orden => $idOrdenado) {
                        $guardarOrden = $conexion->prepare('UPDATE usuarios SET orden=? WHERE id=?');
                        $guardarOrden->execute([$orden + 1, $idOrdenado]);
                    }
                }
                $conexion->commit();
                $aviso = 'Orden de usuarios actualizado.';
            } catch (Throwable $ex) {
                if ($conexion->inTransaction()) {
                    $conexion->rollBack();
                }
                throw $ex;
            }
        } elseif ($accion === 'toggle') {
            $uid = (int)($_POST['id'] ?? 0);
            if ($uid <= 0 || $uid === (int)$_SESSION['uid']) {
                throw new InvalidArgumentException('No puedes desactivar tu propia cuenta.');
            }
            db()->prepare('UPDATE usuarios SET activo=1-activo WHERE id=?')->execute([$uid]);
            $aviso = 'Estado del usuario actualizado.';
        } elseif ($accion === 'eliminar') {
            $uid = (int)($_POST['id'] ?? 0);
            if ($uid <= 0 || $uid === (int)$_SESSION['uid']) {
                throw new InvalidArgumentException('No puedes eliminar tu propia cuenta.');
            }
            db()->prepare('DELETE FROM usuarios WHERE id=?')->execute([$uid]);
            $aviso = 'Usuario eliminado.';
        }
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (PDOException $ex) {
        $error = $ex->getCode() === '23000' ? 'Ese correo ya está asociado a otra cuenta.' : 'No se pudo guardar el cambio.';
        if ($ex->getCode() !== '23000') {
            error_log('No se pudo actualizar usuarios: ' . $ex->getMessage());
        }
    } catch (RuntimeException $ex) {
        error_log('No se pudo completar la invitación de usuario: ' . $ex->getMessage());
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('No se pudo actualizar usuarios: ' . $ex->getMessage());
        $error = 'No se pudo guardar el cambio. Intenta de nuevo.';
    }

    $datosFormulario = [];
    if ($error !== '' && $accion === 'crear') {
        foreach (['nombre', 'email', 'rol', 'departamento_id', 'metodo_acceso', 'cuenta_activa'] as $campo) {
            if (isset($_POST[$campo])) {
                $datosFormulario[$campo] = trim((string)$_POST[$campo]);
            }
        }
        foreach ($permisos_disponibles as $permiso) {
            $campo = 'perm_' . $permiso['clave'];
            if (!empty($_POST[$campo])) {
                $datosFormulario[$campo] = '1';
            }
        }
    }

    $_SESSION['usuarios_flash'] = [
        'aviso' => $aviso,
        'error' => $error,
        'accion' => $accion,
        'id' => (int)($_POST['id'] ?? 0),
        'datos' => $datosFormulario,
    ];
    $destino = 'usuarios.php';
    if ($accion === 'guardar_usuario' && (int)($_POST['id'] ?? 0) > 0) {
        $destino .= '?usuario_editar=' . (int)$_POST['id'];
    }
    header('Location: ' . $destino, true, 303);
    exit;
}

$usuarios = db()->query('SELECT u.*,d.nombre AS depto_nombre FROM usuarios u LEFT JOIN departamentos d ON d.id=u.departamento_id ORDER BY u.orden,u.id')->fetchAll();
$totalUsuarios = count($usuarios);
$usuariosActivos = count(array_filter($usuarios, static fn($u) => (int)($u['activo'] ?? 0) === 1));
$usuariosBloqueados = count(array_filter($usuarios, static fn($u) => (int)($u['activo'] ?? 0) === 0));
$administradores = count(array_filter($usuarios, static fn($u) => ($u['rol'] ?? '') === 'admin'));
$deptos = db()->query('SELECT id,nombre FROM departamentos WHERE activo=1 ORDER BY opcion_menu')->fetchAll();
$usuarioEditarId = (int)($_GET['usuario_editar'] ?? 0);
$selectedUser = null;
if ($usuarioEditarId > 0) {
    foreach ($usuarios as $usuario) {
        if ((int)$usuario['id'] === $usuarioEditarId) {
            $selectedUser = $usuario;
            break;
        }
    }
}
$usuarioPermisos = $selectedUser ? permisos_usuario((int)$selectedUser['id']) : [];
if ($selectedUser && $selectedUser['rol'] === 'admin') {
    $usuarioPermisos = array_fill_keys(array_column($permisos_disponibles, 'clave'), true);
}
$mostrarFormularioCrear = $error !== '' && $accionFlash === 'crear';
$datosCrear = $mostrarFormularioCrear ? $datosFlash : [];

render_header('Usuarios');
?>
<div class="usuarios-page">
  <div class="usuarios-header">
    <div class="usuarios-heading-wrap">
      <div class="users-icon-badge">👥</div>
      <div>
        <h1 class="usuarios-title">Gestión de usuarios</h1>
        <p class="users-note">Administra los usuarios y sus permisos desde un solo lugar.</p>
      </div>
    </div>
    <button type="button" class="btn btn-primary users-new-btn" id="toggle-new-user-btn">＋ Nuevo usuario</button>
  </div>
  <?php if ($aviso): ?><div class="alert ok"><?= e($aviso) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

  <div class="user-summary-grid">
    <div class="summary-card summary-card-success">
      <div class="summary-card-top">
        <div class="summary-icon">👥</div>
      </div>
      <div class="summary-figure"><?= (int)$totalUsuarios ?></div>
      <div class="summary-label">Total de usuarios</div>
    </div>
    <div class="summary-card summary-card-primary">
      <div class="summary-card-top">
        <div class="summary-icon">👤</div>
      </div>
      <div class="summary-figure"><?= (int)$usuariosActivos ?></div>
      <div class="summary-label">Usuarios activos</div>
    </div>
    <div class="summary-card summary-card-warning">
      <div class="summary-card-top">
        <div class="summary-icon">⛔</div>
      </div>
      <div class="summary-figure"><?= (int)$usuariosBloqueados ?></div>
      <div class="summary-label">Usuarios bloqueados</div>
    </div>
    <div class="summary-card summary-card-purple">
      <div class="summary-card-top">
        <div class="summary-icon">🛡️</div>
      </div>
      <div class="summary-figure"><?= (int)$administradores ?></div>
      <div class="summary-label">Administradores</div>
    </div>
  </div>

  <section class="permissions-panel new-user-panel" id="new-user-panel" style="display:<?= $mostrarFormularioCrear?'block':'none' ?>">
    <div class="permissions-topbar">
      <div>
        <h2>Crear nuevo usuario</h2>
        <p>Configura sus datos de acceso y permisos de atención.</p>
      </div>
    </div>
    <form method="post" class="permissions-form users-create-form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="accion" value="crear">
      <div class="edit-fields-row">
        <label class="field-box"><span>Nombre completo</span><input type="text" name="nombre" value="<?= e($datosCrear['nombre'] ?? '') ?>" required autocomplete="name"></label>
        <label class="field-box"><span>Correo para iniciar sesión</span><input type="email" name="email" value="<?= e($datosCrear['email'] ?? '') ?>" maxlength="254" required autocomplete="email"></label>
        <label class="field-box"><span>Rol</span><select name="rol"><option value="agente" <?= ($datosCrear['rol'] ?? 'agente')==='agente'?'selected':'' ?>>Agente</option><option value="soporte" <?= ($datosCrear['rol'] ?? '')==='soporte'?'selected':'' ?>>Soporte</option><option value="admin" <?= ($datosCrear['rol'] ?? '')==='admin'?'selected':'' ?>>Administrador</option></select></label>
        <label class="field-box"><span>Departamento</span><select name="departamento_id"><option value="">Sin departamento</option><?php foreach ($deptos as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)($datosCrear['departamento_id'] ?? 0)===(int)$d['id']?'selected':'' ?>><?= e($d['nombre']) ?></option><?php endforeach; ?></select></label>
        <label class="field-box"><span>Método de acceso</span><select name="metodo_acceso" id="new-user-access"><option value="password" <?= ($datosCrear['metodo_acceso'] ?? 'password')==='password'?'selected':'' ?>>Asignar contraseña ahora</option><option value="invitacion" <?= ($datosCrear['metodo_acceso'] ?? '')==='invitacion'?'selected':'' ?>>Enviar invitación por correo</option></select></label>
        <label class="field-box new-password-field"><span>Contraseña (mínimo 8 caracteres)</span><span class="password-input-wrap"><input type="password" name="clave" id="new-user-password" minlength="8" <?= ($datosCrear['metodo_acceso'] ?? 'password')==='password'?'required':'' ?> autocomplete="new-password" data-password-toggle><button class="password-visibility-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false"><svg class="password-eye-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/><line class="eye-slash" x1="4" y1="4" x2="20" y2="20"/></svg></button></span></label>
      </div>
      <p class="permission-description">La invitación permite que el usuario defina su contraseña por correo. El envío requiere que el correo esté configurado en el servidor.</p>
      <div class="permissions-grid">
        <?php foreach ($permisos_disponibles as $permiso): ?>
        <?php $permisoCrearActivo = $mostrarFormularioCrear ? !empty($datosCrear['perm_'.$permiso['clave']]) : in_array($permiso['clave'], ['ver_todas_conversaciones_departamento','ver_historial_conversaciones','responder_cualquier_conversacion','cambiar_estado_conversaciones'], true); ?>
        <label class="permission-item"><input type="checkbox" name="perm_<?= e($permiso['clave']) ?>" value="1" <?= $permisoCrearActivo?'checked':'' ?>><span><?= e($permiso['label']) ?></span></label>
        <?php endforeach; ?>
      </div>
      <div class="permission-footer">
        <span class="password-box">La contraseña se guarda de forma segura.</span>
        <label class="active-toggle"><input type="checkbox" name="cuenta_activa" value="1" <?= !$mostrarFormularioCrear || isset($datosCrear['cuenta_activa'])?'checked':'' ?>><span>Cuenta activa</span></label>
      </div>
      <div class="permission-actions"><button class="btn btn-primary" id="new-user-submit" type="submit">Crear usuario</button></div>
    </form>
  </section>

  <?php if ($selectedUser): ?>
  <section class="permissions-panel">
    <div class="permissions-topbar">
      <div>
        <h2>Editar usuario: <?= e($selectedUser['nombre']) ?></h2>
        <p><?= e($selectedUser['rol'] === 'admin' ? 'Administrador' : ($selectedUser['rol'] === 'soporte' ? 'Soporte' : 'Agente')) ?> · <?= e($selectedUser['depto_nombre'] ?: 'Sin departamento') ?></p>
      </div>
      <div class="user-edit-actions">
        <select class="permission-user-select" aria-label="Seleccionar usuario" onchange="window.location='usuarios.php?usuario_editar='+this.value">
          <?php foreach ($usuarios as $usuario): ?><option value="<?= (int)$usuario['id'] ?>" <?= (int)$usuario['id'] === (int)$selectedUser['id'] ? 'selected' : '' ?>><?= e($usuario['nombre']) ?></option><?php endforeach; ?>
        </select>
        <a class="btn users-back-btn" href="usuarios.php">Volver a la lista</a>
      </div>
    </div>
    <form method="post" class="permissions-form">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="accion" value="guardar_usuario">
      <input type="hidden" name="id" value="<?= (int)$selectedUser['id'] ?>">
      <div class="edit-fields-row">
        <label class="field-box"><span>Nombre completo</span><input type="text" name="nombre" value="<?= e($selectedUser['nombre']) ?>" required></label>
        <label class="field-box"><span>Correo para iniciar sesión</span><input type="email" name="email" value="<?= e($selectedUser['email'] ?? '') ?>" maxlength="254" autocomplete="email" placeholder="Sin correo (cuenta anterior)"></label>
        <label class="field-box"><span>Rol</span><select name="rol" <?= (int)$selectedUser['id'] === (int)$_SESSION['uid'] ? 'disabled' : '' ?>>
          <option value="agente" <?= $selectedUser['rol']==='agente'?'selected':'' ?>>Agente</option><option value="soporte" <?= $selectedUser['rol']==='soporte'?'selected':'' ?>>Soporte</option><option value="admin" <?= $selectedUser['rol']==='admin'?'selected':'' ?>>Administrador</option>
        </select><?php if ((int)$selectedUser['id'] === (int)$_SESSION['uid']): ?><input type="hidden" name="rol" value="admin"><?php endif; ?></label>
        <label class="field-box"><span>Departamento</span><select name="departamento_id"><option value="">Sin departamento</option><?php foreach ($deptos as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$selectedUser['departamento_id']===(int)$d['id']?'selected':'' ?>><?= e($d['nombre']) ?></option><?php endforeach; ?></select></label>
      </div>
      <p class="permission-description">Si el correo está vacío, esta cuenta conserva su acceso anterior por nombre de usuario. Al agregar un correo, iniciará sesión con ese correo. Configura también sus permisos de atención.</p>
      <div class="permissions-grid">
        <?php foreach ($permisos_disponibles as $permiso): ?>
        <label class="permission-item"><input type="checkbox" name="perm_<?= e($permiso['clave']) ?>" value="1" <?= !empty($usuarioPermisos[$permiso['clave']])?'checked':'' ?> <?= $selectedUser['rol']==='admin'?'disabled':'' ?>><span><?= e($permiso['label']) ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php if ($selectedUser['rol']==='admin'): ?><p class="permission-description">Los administradores tienen acceso completo. Selecciona un agente o soporte para personalizar permisos.</p><?php endif; ?>
      <div class="permission-footer">
        <label class="password-box"><span>Nueva contraseña (opcional)</span><span class="password-input-wrap"><input type="password" name="password_optional" minlength="4" autocomplete="new-password" data-password-toggle><button class="password-visibility-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false"><svg class="password-eye-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/><line class="eye-slash" x1="4" y1="4" x2="20" y2="20"/></svg></button></span></label>
        <label class="active-toggle"><input type="checkbox" name="cuenta_activa" value="1" <?= !empty($selectedUser['activo'])?'checked':'' ?> <?= (int)$selectedUser['id']===(int)$_SESSION['uid']?'disabled':'' ?>><span>Cuenta activa</span></label>
        <?php if ((int)$selectedUser['id']===(int)$_SESSION['uid']): ?><input type="hidden" name="cuenta_activa" value="1"><?php endif; ?>
      </div>
      <div class="permission-actions"><button type="submit" class="btn btn-primary">Guardar cambios</button></div>
    </form>
  </section>
  <?php endif; ?>

  <div class="users-list-panel">
    <div class="user-list-head">
      <h2>Lista de usuarios</h2>
      <div class="users-toolbar">
        <label class="search-box" aria-label="Buscar usuarios">
          <span class="search-icon">⌕</span>
          <input type="search" placeholder="Buscar usuario..." value="">
        </label>
        <select class="toolbar-select" aria-label="Filtrar por rol">
          <option>Todos los roles</option>
          <option>Administrador</option>
          <option>Agente</option>
          <option>Soporte</option>
        </select>
        <button type="button" class="toolbar-refresh" aria-label="Recargar">↻</button>
      </div>
    </div>

    <div class="users-table-wrap">
      <table class="users-table"><thead><tr><th>#</th><th>Nombre</th><th>Correo / acceso</th><th>Rol</th><th>Estado</th><th>Departamento</th><th>Creado</th><th>Acciones</th></tr></thead><tbody>
        <?php foreach ($usuarios as $index => $us): ?>
        <?php $avatarColors = ['#1ea6a0','#78a9ff','#f4ae7a','#7d5ce6','#ff7f7f','#40c1ad']; $avatarColor = $avatarColors[$index % count($avatarColors)]; $nombrePartes = preg_split('/\s+/', trim((string)($us['nombre'] ?? ''))); $iniciales = ''; foreach (array_slice($nombrePartes, 0, 2) as $parte) { $iniciales .= strtoupper(substr($parte, 0, 1)); } ?>
        <tr>
          <td class="num-cell"><?= $index+1 ?></td>
          <td>
            <div class="user-main-cell">
              <span class="user-avatar" style="background: linear-gradient(135deg, <?= e($avatarColor) ?>, #d9f9f5); color: #0b3944;"><?= e($iniciales ?: 'U') ?></span>
              <div class="user-main-meta">
                <span class="user-name"><?= e($us['nombre']) ?></span>
              </div>
            </div>
          </td>
          <td class="user-email"><?= !empty($us['email']) ? e($us['email']) : 'Acceso anterior: ' . e($us['usuario']) ?></td>
          <td><span class="role-badge <?= $us['rol']==='admin'?'rol-admin':($us['rol']==='soporte'?'rol-support':'rol-user') ?>"><?= e($us['rol']==='admin'?'Administrador':($us['rol']==='soporte'?'Soporte':'Agente')) ?></span></td>
          <?php $hayInvitacion = !empty($us['invitation_token_hash']); $invitacionPendiente = $hayInvitacion && !empty($us['invitation_expires_at']) && strtotime($us['invitation_expires_at']) >= time(); $invitacionVencida = $hayInvitacion && !$invitacionPendiente; ?>
          <td><span class="status-badge <?= ($invitacionPendiente || $invitacionVencida)?'status-pending':($us['activo']?'status-active':'status-inactive') ?>"><?= $invitacionPendiente?(!empty($us['activo'])?'Invitación pendiente':'Invitación pendiente · inactiva'):($invitacionVencida?'Invitación vencida':($us['activo']?'Activo':'Inactivo')) ?></span></td>
          <td><?= e($us['depto_nombre'] ?: '-') ?></td>
          <td><?= e(date('d/m/Y',strtotime($us['creado_en']))) ?></td>
          <td class="table-actions"><a class="icon-btn edit" href="usuarios.php?usuario_editar=<?= (int)$us['id'] ?>" title="Editar usuario">✎</a>
            <?php if ((int)$us['id']!==(int)$_SESSION['uid']): ?>
            <form method="post" onsubmit="return confirm('¿Bloquear o desbloquear este usuario?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="accion" value="toggle"><input type="hidden" name="id" value="<?= (int)$us['id'] ?>"><button class="icon-btn <?= !empty($us['activo']) ? 'neutral' : 'success' ?>" type="submit" title="<?= !empty($us['activo']) ? 'Bloquear usuario' : 'Desbloquear usuario' ?>"><?= !empty($us['activo']) ? '🔒' : '🔓' ?></button></form>
            <form method="post" onsubmit="return confirm('¿Eliminar este usuario definitivamente?')"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= (int)$us['id'] ?>"><button class="icon-btn danger" type="submit" title="Eliminar usuario">🗑</button></form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody></table>
    </div>
  </div>
</div>
<script>
(function(){
  const button=document.getElementById('toggle-new-user-btn');
  const panel=document.getElementById('new-user-panel');
  const editPanel=document.querySelector('.permissions-panel:not(.new-user-panel)');
  if(button&&panel){
    const createOpen=panel.style.display!=='none';
    if(createOpen&&editPanel)editPanel.style.display='none';
    button.textContent=createOpen?'− Cerrar':'＋ Nuevo usuario';
    button.addEventListener('click',function(){
      const open=panel.style.display!=='none';
      panel.style.display=open?'none':'block';
      if(editPanel)editPanel.style.display=open?'':'none';
      button.textContent=open?'＋ Nuevo usuario':'− Cerrar';
    });
  }
  const method=document.getElementById('new-user-access');
  const password=document.getElementById('new-user-password');
  const passwordField=document.querySelector('.new-password-field');
  const submit=document.getElementById('new-user-submit');
  const role=panel?panel.querySelector('select[name="rol"]'):null;
  const permissionInputs=panel?panel.querySelectorAll('.permissions-grid input[type="checkbox"]'):[];
  function updateAccessFields(){
    if(!method||!password)return;
    const invitation=method.value==='invitacion';
    if(passwordField)passwordField.hidden=invitation;
    password.required=!invitation;
    password.value='';
    if(submit)submit.textContent=invitation?'Crear y enviar invitación':'Crear usuario';
  }
  function updateRolePermissions(){
    if(!role)return;
    const isAdmin=role.value==='admin';
    permissionInputs.forEach(function(input){
      input.disabled=isAdmin;
      if(isAdmin)input.checked=true;
    });
  }
  if(method)method.addEventListener('change',updateAccessFields);
  if(role)role.addEventListener('change',updateRolePermissions);
  updateAccessFields();
  updateRolePermissions();
})();
</script>
<?php render_footer(); ?>
