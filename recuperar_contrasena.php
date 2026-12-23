<?php
require_once __DIR__ . '/auth.php';

asegurar_esquema_usuarios();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Referrer-Policy: no-referrer');

$token = trim((string)($_POST['token'] ?? $_GET['token'] ?? ''));
$modoRestablecer = $token !== '';
$error = '';
$aviso = '';
$usuarioToken = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if ($modoRestablecer) {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            $consulta = db()->prepare('SELECT id FROM usuarios WHERE password_reset_token_hash=? AND password_reset_expires_at>=NOW() AND activo=1 LIMIT 1');
            $consulta->execute([hash('sha256', $token)]);
            $usuarioToken = $consulta->fetch() ?: null;
        }
        if (!$usuarioToken) {
            $error = 'El enlace no es válido, ya se utilizó o venció. Solicita otro para restablecer tu contraseña.';
        } else {
            $password = (string)($_POST['password'] ?? '');
            $confirmacion = (string)($_POST['password_confirm'] ?? '');
            if (strlen($password) < 8) {
                $error = 'La contraseña debe tener al menos 8 caracteres.';
            } elseif ($password !== $confirmacion) {
                $error = 'Las contraseñas no coinciden.';
            } else {
                $guardar = db()->prepare('UPDATE usuarios SET password_hash=?,invitation_token_hash=NULL,invitation_expires_at=NULL,password_reset_token_hash=NULL,password_reset_expires_at=NULL WHERE id=? AND password_reset_token_hash=? AND password_reset_expires_at>=NOW() AND activo=1');
                $guardar->execute([password_hash($password, PASSWORD_DEFAULT), (int)$usuarioToken['id'], hash('sha256', $token)]);
                if ($guardar->rowCount() !== 1) {
                    $error = 'El enlace no es válido, ya se utilizó o venció. Solicita otro para restablecer tu contraseña.';
                } else {
                    header('Location: login.php?restablecida=1');
                    exit;
                }
            }
        }
    } else {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $consulta = db()->prepare('SELECT id,nombre,email FROM usuarios WHERE email=? AND activo=1 LIMIT 1');
            $consulta->execute([$email]);
            $usuario = $consulta->fetch();
            if ($usuario) {
                try {
                    $token = bin2hex(random_bytes(32));
                    $guardarToken = db()->prepare('UPDATE usuarios SET password_reset_token_hash=?,password_reset_expires_at=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=? AND activo=1');
                    $guardarToken->execute([hash('sha256', $token), (int)$usuario['id']]);
                    $url = rtrim(APP_BASE_URL, '/') . '/recuperar_contrasena.php?token=' . rawurlencode($token);
                    enviar_correo_restaurar_contrasena($usuario['email'], preg_replace('/\s+/u', ' ', $usuario['nombre']), $url);
                } catch (Throwable $ex) {
                    error_log('No se pudo procesar el restablecimiento de contraseña: ' . $ex->getMessage());
                }
            }
        }
        $aviso = 'Si el correo está asociado a una cuenta activa, recibirás un enlace para restablecer la contraseña. Revisa también tu carpeta de correo no deseado.';
    }
} elseif ($modoRestablecer && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $consulta = db()->prepare('SELECT id FROM usuarios WHERE password_reset_token_hash=? AND password_reset_expires_at>=NOW() AND activo=1 LIMIT 1');
    $consulta->execute([hash('sha256', $token)]);
    $usuarioToken = $consulta->fetch() ?: null;
}

if ($modoRestablecer && !$usuarioToken && !$error) {
    $error = 'El enlace no es válido, ya se utilizó o venció. Solicita otro para restablecer tu contraseña.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0f8e8a">
<link rel="icon" href="img/new-logo-mayan.png" type="image/png">
<title><?= $modoRestablecer ? 'Restablecer contraseña' : 'Recuperar contraseña' ?> - Panel WhatsApp</title>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<link rel="stylesheet" href="assets/login.css?v=<?= filemtime(__DIR__ . '/assets/login.css') ?>">
</head>
<body class="login-body login-page recovery-page">
  <div class="login-tools">
    <select class="language-select" id="language-select" aria-label="Idioma">
      <option value="es">Español</option>
      <option value="en">English</option>
    </select>
  </div>
  <main class="login-layout recovery-layout">
    <section class="login-card recovery-card" aria-labelledby="recovery-title">
      <div class="login-card-brand">
        <img src="img/new-logo-mayan.png" alt="" class="login-brand-icon">
        <div class="login-card-brand-name"><span>THE MAYAN</span><strong>SCHOOL</strong></div>
      </div>
      <div class="recovery-heading">
        <span class="recovery-heading-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
        </span>
        <div>
          <p class="recovery-eyebrow">ACCESO A TU CUENTA</p>
          <h1 id="recovery-title"><?= $modoRestablecer ? 'Restablecer contraseña' : '¿Olvidaste tu contraseña?' ?></h1>
        </div>
      </div>
      <?php if ($modoRestablecer): ?>
        <?php if ($error): ?>
          <div class="alert" role="alert"><?= e($error) ?></div>
          <a class="btn btn-primary btn-block recovery-action" href="recuperar_contrasena.php">Solicitar otro enlace</a>
        <?php else: ?>
          <p class="muted recovery-description">Elige una contraseña nueva para volver a acceder a tu cuenta.</p>
          <form method="post" autocomplete="new-password">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <label for="password">Contraseña <span>(mínimo 8 caracteres)</span></label>
            <input id="password" type="password" name="password" minlength="8" required autocomplete="new-password">
            <label for="password-confirm">Confirmar contraseña</label>
            <input id="password-confirm" type="password" name="password_confirm" minlength="8" required autocomplete="new-password">
            <button type="submit" class="btn btn-primary btn-block">Guardar contraseña</button>
          </form>
        <?php endif; ?>
      <?php else: ?>
        <p class="muted recovery-description">Escribe el correo asociado a tu cuenta. Te enviaremos un enlace seguro para restablecerla.</p>
        <?php if ($aviso): ?><div class="alert ok" role="status"><?= e($aviso) ?></div><?php endif; ?>
        <form method="post" autocomplete="on">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
          <label for="email">Correo electrónico</label>
          <input id="email" type="email" name="email" required autocomplete="email" placeholder="nombre@ejemplo.com">
          <button type="submit" class="btn btn-primary btn-block">Enviar enlace</button>
        </form>
      <?php endif; ?>
      <p class="recovery-back"><a href="login.php"><span aria-hidden="true">←</span> Volver a iniciar sesión</a></p>
    </section>
  </main>
  <script src="assets/pwa.js?v=<?= filemtime(__DIR__ . '/assets/pwa.js') ?>"></script>
  <script src="assets/i18n.js?v=<?= filemtime(__DIR__ . '/assets/i18n.js') ?>"></script>
</body>
</html>
