<?php
require_once __DIR__ . '/auth.php';
if (!empty($_SESSION['uid'])) { header('Location: index.php'); exit; }
$scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/login.php'));
$assetBase = $scriptDirectory === '/' || $scriptDirectory === '.'
    ? ''
    : rtrim($scriptDirectory, '/');

asegurar_esquema_usuarios();
$error = '';
$aviso = !empty($_GET['activada'])
    ? 'Tu contraseña quedó configurada. Ya puedes iniciar sesión con tu correo.'
    : (!empty($_GET['restablecida']) ? 'Tu contraseña se restableció. Ya puedes iniciar sesión.' : '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $usuario = trim($_POST['usuario'] ?? '');
    $clave   = $_POST['clave'] ?? '';
    $usuarioNormalizado = mb_strtolower($usuario, 'UTF-8');
    $st = db()->prepare('SELECT u.*, d.nombre AS depto_nombre
                         FROM usuarios u LEFT JOIN departamentos d ON d.id=u.departamento_id
                         WHERE (LOWER(u.email)=? OR (u.email IS NULL AND LOWER(u.usuario)=?)) AND u.activo=1 LIMIT 1');
    $st->execute([$usuarioNormalizado, $usuarioNormalizado]);
    $u = $st->fetch();
    if ($u && password_verify($clave, $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid']    = $u['id'];
        $_SESSION['nombre'] = $u['nombre'];
        $_SESSION['rol']    = $u['rol'];
        $_SESSION['depto']  = $u['departamento_id'];
        $_SESSION['depto_nombre'] = $u['depto_nombre'];
        header('Location: index.php');
        exit;
    }
    $error = 'Usuario o contrasena incorrectos.';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#5b21b6">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="ChatBoot">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="img/new-logo-mayan.png" type="image/png">
<link rel="apple-touch-icon" href="img/new-logo-mayan.png">
<title>Panel WhatsApp Escuela - Ingreso</title>
<script>
  (function () {
    const saved = localStorage.getItem('theme');
    const preferred = saved || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    document.documentElement.setAttribute('data-theme', preferred);
  })();
</script>
<link rel="stylesheet" href="<?= e($assetBase) ?>/assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
<link rel="stylesheet" href="<?= e($assetBase) ?>/assets/login.css?v=<?= filemtime(__DIR__ . '/assets/login.css') ?>">
</head>
<body>
<div class="login-body login-page">
  <div class="login-tools">
    <select class="language-select" id="language-select" aria-label="Idioma">
      <option value="es">Español</option>
      <option value="en">English</option>
    </select>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Cambiar tema">🌙</button>
  </div>
  <main class="login-layout">
    <section class="login-welcome" aria-label="Bienvenida">
      <div class="login-school-scene" aria-hidden="true">
        <div class="login-school-building">
          <span class="login-school-sign">THE MAYAN SCHOOL</span>
          <div class="login-school-windows"><i></i><i></i><i></i><i></i></div>
          <span class="login-school-column login-school-column-one"></span>
          <span class="login-school-column login-school-column-two"></span>
          <span class="login-school-column login-school-column-three"></span>
        </div>
        <span class="login-school-ground"></span>
      </div>
      <div class="login-robot" aria-hidden="true">
        <svg viewBox="0 0 420 440" role="presentation">
          <defs>
            <linearGradient id="robot-shell" x1="0" x2="1" y1="0" y2="1">
              <stop offset="0" stop-color="#fff"/>
              <stop offset="1" stop-color="#dcd8ff"/>
            </linearGradient>
            <linearGradient id="robot-ear" x1="0" x2="1" y1="0" y2="1">
              <stop offset="0" stop-color="#a840f1"/>
              <stop offset="1" stop-color="#601bb7"/>
            </linearGradient>
            <linearGradient id="robot-visor" x1="0" x2="0" y1="0" y2="1">
              <stop offset="0" stop-color="#080c3c"/>
              <stop offset="1" stop-color="#121950"/>
            </linearGradient>
            <filter id="robot-shadow" x="-25%" y="-25%" width="150%" height="160%">
              <feGaussianBlur in="SourceAlpha" stdDeviation="7"/>
              <feOffset dy="7"/>
              <feComponentTransfer><feFuncA type="linear" slope=".15"/></feComponentTransfer>
              <feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge>
            </filter>
          </defs>
          <ellipse cx="211" cy="414" rx="119" ry="15" fill="#6246b1" opacity=".17"/>
          <g filter="url(#robot-shadow)">
            <path d="M151 273c-19 8-34 23-43 45l-27 56c-7 15 1 31 17 34l19 3 39-66m110-72c20 7 35 21 47 41l29 49c8 14 2 31-12 37l-17 8-53-59" fill="url(#robot-shell)" stroke="#c7c1ed" stroke-width="5" stroke-linejoin="round"/>
            <path d="M113 367c-9-6-19-4-26 4l-10 12c-8 10-2 25 11 28l20 5 21-22z" fill="url(#robot-ear)" stroke="#53209d" stroke-width="4" stroke-linejoin="round"/>
            <path d="M328 306c-8-12-5-25 6-34l17-14c11-9 27-2 28 12l1 14 9-11c5-6 14-2 14 5v15l7-7c6-6 15 0 12 8l-9 23c-5 14-17 23-31 23l-20-1z" fill="url(#robot-ear)" stroke="#53209d" stroke-width="4" stroke-linejoin="round"/>
            <path d="M173 267h75c27 0 49 19 55 46l21 91c5 20-10 39-31 39H127c-21 0-36-19-31-39l22-91c6-27 28-46 55-46z" fill="url(#robot-shell)" stroke="#c7c1ed" stroke-width="5"/>
            <path d="M143 354c-2 15 9 27 25 27h84c16 0 27-12 25-27l-4-26c-2-14-14-24-28-24h-70c-14 0-26 10-28 24z" fill="#fff" opacity=".92"/>
            <path d="M193 328h34m-29-7h24l4 7h-32zm2 7v24l12-9 12 9v-24" fill="none" stroke="#a41420" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
            <text x="210" y="376" fill="#211849" font-family="Arial,sans-serif" font-size="15" font-weight="700" text-anchor="middle">Chatbot</text>
            <path d="M141 419c29 12 111 12 141 0" fill="none" stroke="#17143e" stroke-width="13" stroke-linecap="round"/>
            <path d="M112 160c0-66 43-105 98-105s98 39 98 105v53c0 52-36 86-84 86h-28c-48 0-84-34-84-86z" fill="url(#robot-shell)" stroke="#c7c1ed" stroke-width="5"/>
            <path d="M95 158c0-80 46-123 115-123s115 43 115 123" fill="none" stroke="#17143e" stroke-width="15" stroke-linecap="round"/>
            <path d="M100 150c-20 3-31 17-31 40v28c0 20 9 34 27 39m228-107c20 3 31 17 31 40v28c0 20-9 34-27 39" fill="none" stroke="#7960c5" stroke-width="7" stroke-linecap="round"/>
            <rect x="61" y="151" width="48" height="91" rx="23" fill="url(#robot-ear)"/>
            <rect x="311" y="151" width="48" height="91" rx="23" fill="url(#robot-ear)"/>
            <rect x="68" y="165" width="9" height="60" rx="4.5" fill="#ca89ff" opacity=".72"/>
            <rect x="318" y="165" width="9" height="60" rx="4.5" fill="#ca89ff" opacity=".72"/>
            <rect x="101" y="116" width="218" height="137" rx="58" fill="url(#robot-visor)" stroke="#17143e" stroke-width="5"/>
            <path d="M139 180c7-21 28-21 35 0m69 0c7-21 28-21 35 0" fill="none" stroke="#73e8ff" stroke-width="10" stroke-linecap="round"/>
            <path d="M176 211c19 24 49 24 68 0" fill="none" stroke="#73e8ff" stroke-width="9" stroke-linecap="round"/>
            <path d="M106 224c4 23 25 39 57 39h35" fill="none" stroke="#17143e" stroke-width="11" stroke-linecap="round"/>
            <rect x="195" y="254" width="31" height="18" rx="9" fill="#17143e"/>
            <circle cx="210" cy="288" r="7" fill="#7629d6"/>
          </g>
        </svg>
      </div>
      <div class="login-welcome-copy">
        <h2>¡Hola! 👋<span>Bienvenido(a) al asistente virtual de <strong>The Mayan School.</strong></span></h2>
      </div>
    </section>

    <section class="login-card" aria-labelledby="login-title">
      <div class="login-card-brand">
        <img src="img/new-logo-mayan.png" alt="Mayan School" class="login-brand-icon">
        <div class="login-card-brand-name"><span>THE MAYAN</span><strong>SCHOOL</strong></div>
      </div>
      <div class="login-heading">
        <span class="login-heading-icon" aria-hidden="true">
          <svg viewBox="0 0 32 32"><path d="M16 3a12 12 0 0 0-10 18.6L5 28l6.6-2A12 12 0 1 0 16 3Z"/><circle cx="12" cy="15" r="1.5"/><circle cx="20" cy="15" r="1.5"/><path d="M12 20c2.4 2.2 5.6 2.2 8 0"/></svg>
        </span>
        <div>
          <h1 id="login-title">Panel de atención</h1>
          <p class="muted">Centro de conversaciones WhatsApp</p>
        </div>
      </div>
      <?php if ($aviso): ?><div class="alert ok"><?= e($aviso) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label for="login-usuario">Correo electrónico o usuario</label>
        <div class="login-field-wrap">
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg>
          <input id="login-usuario" type="text" name="usuario" placeholder="Ingresa tu correo o usuario" required autofocus autocomplete="username">
        </div>
        <label for="login-clave">Contrase&ntilde;a</label>
        <div class="password-input-wrap">
          <svg class="login-field-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path d="M12 14v3"/></svg>
          <input id="login-clave" type="password" name="clave" placeholder="Ingresa tu contraseña" required autocomplete="current-password" data-password-toggle>
          <button class="password-visibility-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false">
            <svg class="password-eye-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.4-6 9.5-6 9.5 6 9.5 6-3.4 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="3"/><line class="eye-slash" x1="4" y1="4" x2="20" y2="20"/></svg>
          </button>
        </div>
        <button type="submit" class="btn btn-primary btn-block">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3h5a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-5"/><path d="M10 17l5-5-5-5m5 5H3"/></svg>
          Ingresar
        </button>
      </form>
      <p class="login-forgot"><a href="recuperar_contrasena.php">¿Olvidaste tu contraseña?</a></p>
    </section>
  </main>
<script>
(function () {
  function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    localStorage.setItem('theme', theme);
    const toggle = document.getElementById('theme-toggle');
    if (toggle) {
      toggle.textContent = theme === 'dark' ? '☀️' : '🌙';
      toggle.setAttribute('aria-label', document.documentElement.lang === 'en'
        ? (theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode')
        : (theme === 'dark' ? 'Activar modo claro' : 'Activar modo oscuro'));
    }
  }

  const initialTheme = localStorage.getItem('theme') || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  applyTheme(initialTheme);

  const toggle = document.getElementById('theme-toggle');
  if (toggle) {
    toggle.addEventListener('click', function () {
      const nextTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(nextTheme);
    });
  }
})();
</script>
<script src="assets/password-toggle.js?v=<?= filemtime(__DIR__ . '/assets/password-toggle.js') ?>"></script>
<script src="assets/pwa.js?v=<?= filemtime(__DIR__ . '/assets/pwa.js') ?>"></script>
<script src="assets/i18n.js?v=<?= filemtime(__DIR__ . '/assets/i18n.js') ?>"></script>
</div>
</body>
</html>
