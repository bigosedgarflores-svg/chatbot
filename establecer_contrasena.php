<?php
require_once __DIR__ . '/auth.php';

asegurar_esquema_usuarios();
$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$invitacion = null;
$error = '';
$completado = false;

if (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $consulta = db()->prepare('SELECT id,nombre,email FROM usuarios WHERE invitation_token_hash=? AND invitation_expires_at>=NOW() LIMIT 1');
    $consulta->execute([hash('sha256', $token)]);
    $invitacion = $consulta->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$invitacion) {
        $error = 'La invitación no es válida, ya se utilizó o venció.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirmacion = (string)($_POST['password_confirm'] ?? '');
        if (strlen($password) < 8) {
            $error = 'La contraseña debe tener al menos 8 caracteres.';
        } elseif ($password !== $confirmacion) {
            $error = 'Las contraseñas no coinciden.';
        } else {
            try {
                $guardar = db()->prepare('UPDATE usuarios SET password_hash=?,invitation_token_hash=NULL,invitation_expires_at=NULL,password_reset_token_hash=NULL,password_reset_expires_at=NULL WHERE id=? AND invitation_token_hash=? AND invitation_expires_at>=NOW()');
                $guardar->execute([password_hash($password, PASSWORD_DEFAULT), (int)$invitacion['id'], hash('sha256', $token)]);
                if ($guardar->rowCount() !== 1) {
                    $invitacion = null;
                    $error = 'La invitación ya se utilizó o venció. Solicita otra al administrador.';
                } else {
                    $completado = true;
                }
            } catch (Throwable $ex) {
                error_log('No se pudo establecer la contraseña de invitación: ' . $ex->getMessage());
                $error = 'No se pudo guardar la contraseña. Intenta de nuevo.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0f8e8a">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="ChatBoot">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="img/new-logo-mayan.png" type="image/png">
<link rel="apple-touch-icon" href="img/new-logo-mayan.png">
<title>Configurar contraseña - Panel WhatsApp</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
</head>
<body class="login-body">
  <div class="login-tools">
    <select class="language-select" id="language-select" aria-label="Idioma">
      <option value="es">Español</option>
      <option value="en">English</option>
    </select>
  </div>
  <div class="login-card">
    <img src="img/new-logo-mayan.png" alt="Mayan School" class="login-brand-icon">
    <p class="login-eyebrow">MAYAN SCHOOL</p>
    <h1>Configura tu contraseña</h1>
    <?php if ($completado): ?>
      <p class="muted">Tu cuenta está lista. Ya puedes ingresar con <?= e($invitacion['email']) ?>.</p>
      <a class="btn btn-primary btn-block" href="login.php">Ir a iniciar sesión</a>
    <?php elseif (!$invitacion): ?>
      <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php else: ?><div class="alert">La invitación no es válida, ya se utilizó o venció. Solicita otra al administrador.</div><?php endif; ?>
      <a href="login.php">Volver al inicio de sesión</a>
    <?php else: ?>
      <p class="muted">Hola <?= e($invitacion['nombre']) ?>. Elige una contraseña para tu cuenta.</p>
      <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="new-password">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <label for="password">Contraseña (mínimo 8 caracteres)</label>
        <div class="password-input-wrap">
          <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password" data-password-toggle>
          <button class="password-visibility-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false">
            <svg class="password-eye-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/><line class="eye-slash" x1="4" y1="4" x2="20" y2="20"/></svg>
          </button>
        </div>
        <label for="password-confirm">Confirmar contraseña</label>
        <div class="password-input-wrap">
          <input id="password-confirm" type="password" name="password_confirm" minlength="8" required autocomplete="new-password" data-password-toggle>
          <button class="password-visibility-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false">
            <svg class="password-eye-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/><line class="eye-slash" x1="4" y1="4" x2="20" y2="20"/></svg>
          </button>
        </div>
        <button type="submit" class="btn btn-primary btn-block">Guardar contraseña</button>
      </form>
    <?php endif; ?>
  </div>
  <script src="assets/password-toggle.js?v=<?= filemtime(__DIR__ . '/assets/password-toggle.js') ?>"></script>
  <script src="assets/pwa.js?v=<?= filemtime(__DIR__ . '/assets/pwa.js') ?>"></script>
  <script src="assets/i18n.js?v=<?= filemtime(__DIR__ . '/assets/i18n.js') ?>"></script>
</body>
</html>
