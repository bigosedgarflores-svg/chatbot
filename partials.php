<?php
// Encabezado y navegacion compartidos
function render_header($titulo, $pageClass = '') {
    $u = usuario_actual();
    asegurar_esquema_foto_perfil();
    $consultaFotoPerfil = db()->prepare('SELECT foto_perfil FROM usuarios WHERE id=? LIMIT 1');
    $consultaFotoPerfil->execute([(int)$u['id']]);
    $fotoPerfil = (string)($consultaFotoPerfil->fetchColumn() ?: '');
    $paginaActual = basename($_SERVER['PHP_SELF'] ?? 'index.php');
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
<title><?= e($titulo) ?> - Panel WhatsApp</title>
<script>
  (function () {
    const saved = localStorage.getItem('theme');
    const preferred = saved || 'dark';
    document.documentElement.setAttribute('data-theme', preferred);
  })();
</script>
<link rel="stylesheet" href="assets/style.css?v=<?= filemtime(__DIR__ . '/assets/style.css') ?>">
</head>
<body class="<?= e($pageClass) ?>">
<header class="topbar">
  <div class="brand-wrap">
    <img src="img/new-logo-mayan.png" alt="Logo" class="brand-icon">
    <div class="brand"><?= $pageClass === 'inbox-page' ? 'MayanBot 🤖' : 'CHATBOOT MAYAN SCHOOL' ?></div>
  </div>
  <nav class="nav">
    <a href="index.php" class="nav-item <?= $paginaActual === 'index.php' ? 'active' : '' ?>" <?= $paginaActual === 'index.php' ? 'aria-current="page"' : '' ?>>Bandeja</a>
    <?php if (es_admin() || tiene_permiso('ver_metricas')): ?>
      <a href="metricas.php" class="nav-item <?= $paginaActual === 'metricas.php' ? 'active' : '' ?>" <?= $paginaActual === 'metricas.php' ? 'aria-current="page"' : '' ?>>M&eacute;tricas</a>
    <?php endif; ?>
    <?php if (es_admin() || tiene_permiso('ver_calificaciones_mensuales')): ?>
      <a href="calificaciones.php" class="nav-item <?= $paginaActual === 'calificaciones.php' ? 'active' : '' ?>" <?= $paginaActual === 'calificaciones.php' ? 'aria-current="page"' : '' ?>>Calificaciones</a>
    <?php endif; ?>
    <?php if (es_admin()): ?>
      <a href="usuarios.php" class="nav-item <?= $paginaActual === 'usuarios.php' ? 'active' : '' ?>" <?= $paginaActual === 'usuarios.php' ? 'aria-current="page"' : '' ?>>Usuarios</a>
    <?php endif; ?>
    <?php if (puede_editar_textos()): ?>
      <a href="textos.php" class="nav-item <?= $paginaActual === 'textos.php' ? 'active' : '' ?>" <?= $paginaActual === 'textos.php' ? 'aria-current="page"' : '' ?>>Textos</a>
    <?php endif; ?>
  </nav>
  <div class="user-box">
    <select class="language-select" id="language-select" aria-label="Idioma">
      <option value="es">Español</option>
      <option value="en">English</option>
    </select>
    <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Cambiar tema">🌙</button>
    <button type="button" class="user-name-badge profile-photo-trigger" id="profile-photo-trigger" title="Cambiar foto de perfil" aria-label="Cambiar foto de perfil">
      <span class="profile-photo-wrap">
        <?php if ($fotoPerfil !== ''): ?><img class="profile-photo" id="profile-photo" src="foto_perfil.php?v=<?= e($fotoPerfil) ?>" alt="Foto de perfil"><?php endif; ?>
        <span class="profile-photo-initial"><?= e(mb_strtoupper(mb_substr((string)$u['nombre'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
        <span class="profile-photo-camera" aria-hidden="true">📷</span>
      </span>
      <span><?= e($u['nombre']) ?></span>
    </button>
    <input type="file" id="profile-photo-input" accept="image/jpeg,image/png,image/webp" hidden>
    <input type="hidden" id="profile-photo-csrf" value="<?= e(csrf_token()) ?>">
    <button type="button" class="btn btn-sm" id="test-sound-btn">📢 Probar sonido</button>
    <a href="logout.php" class="btn btn-sm logout-btn">📤 Salir</a>
  </div>
</header>
<div class="app-shell">
  <aside class="sidebar">
    <nav class="sidebar-nav">
      <a class="sidebar-link <?= $paginaActual === 'index.php' ? 'active' : '' ?>" href="index.php" <?= $paginaActual === 'index.php' ? 'aria-current="page"' : '' ?>><span>💬</span> Bandeja de mensajes</a>
      <?php if (es_admin() || tiene_permiso('ver_metricas')): ?><a class="sidebar-link <?= $paginaActual === 'metricas.php' ? 'active' : '' ?>" href="metricas.php" <?= $paginaActual === 'metricas.php' ? 'aria-current="page"' : '' ?>><span>📊</span> M&eacute;tricas</a><?php endif; ?>
      <?php if (es_admin() || tiene_permiso('ver_calificaciones_mensuales')): ?><a class="sidebar-link <?= $paginaActual === 'calificaciones.php' ? 'active' : '' ?>" href="calificaciones.php" <?= $paginaActual === 'calificaciones.php' ? 'aria-current="page"' : '' ?>><span>⭐</span> Calificaciones</a><?php endif; ?>
      <?php if (es_admin()): ?><a class="sidebar-link <?= $paginaActual === 'usuarios.php' ? 'active' : '' ?>" href="usuarios.php" <?= $paginaActual === 'usuarios.php' ? 'aria-current="page"' : '' ?>><span>👥</span> Usuarios</a><?php endif; ?>
      <?php if (puede_editar_textos()): ?><a class="sidebar-link <?= $paginaActual === 'textos.php' ? 'active' : '' ?>" href="textos.php" <?= $paginaActual === 'textos.php' ? 'aria-current="page"' : '' ?>><span>📝</span> Textos</a><?php endif; ?>
    </nav>
    <div class="sidebar-footer">
      <div class="sidebar-mini-brand">
        <span>🏫</span>
        <div>
          <strong>THE MAYAN SCHOOL</strong>
          <small>- Escuela</small>
        </div>
      </div>
    </div>
  </aside>
  <main class="content-area container">
<?php
}

function render_footer() {
    ?>
  </main>
</div>
<footer class="foot">Panel de Atenci&oacute;n WhatsApp &mdash; Escuela</footer>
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

  function playSound() {
    try {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (!AudioCtx) return;
      const ctx = new AudioCtx();
      const notes = [740, 980, 1180];
      notes.forEach((frequency, index) => {
        const oscillator = ctx.createOscillator();
        const gain = ctx.createGain();
        oscillator.type = 'triangle';
        oscillator.frequency.value = frequency;
        gain.gain.value = 0.025;
        oscillator.connect(gain);
        gain.connect(ctx.destination);
        oscillator.start(ctx.currentTime + index * 0.08);
        oscillator.stop(ctx.currentTime + index * 0.08 + 0.12);
      });
    } catch (e) {}
  }

  const savedTheme = localStorage.getItem('theme');
  const initialTheme = savedTheme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
  applyTheme(initialTheme);

  const btn = document.getElementById('test-sound-btn');
  if (btn) {
    btn.addEventListener('click', playSound);
  }

  const themeToggle = document.getElementById('theme-toggle');
  if (themeToggle) {
    themeToggle.addEventListener('click', function () {
      const nextTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      applyTheme(nextTheme);
    });
  }
})();
</script>
<script src="assets/password-toggle.js?v=<?= filemtime(__DIR__ . '/assets/password-toggle.js') ?>"></script>
<script src="assets/pwa.js?v=<?= filemtime(__DIR__ . '/assets/pwa.js') ?>"></script>
<script src="assets/form-scroll.js?v=<?= filemtime(__DIR__ . '/assets/form-scroll.js') ?>"></script>
<script src="assets/flash-messages.js?v=<?= filemtime(__DIR__ . '/assets/flash-messages.js') ?>"></script>
<script src="assets/i18n.js?v=<?= filemtime(__DIR__ . '/assets/i18n.js') ?>"></script>
<script src="assets/profile-photo.js?v=<?= filemtime(__DIR__ . '/assets/profile-photo.js') ?>"></script>
</body>
</html>
<?php
}

// Etiqueta visual del estado de una conversacion
function badge_estado($estado) {
    $map = [
        'menu'     => ['En men&uacute;', 'badge-gray'],
        'nuevo'    => ['Nuevo', 'badge-red'],
        'atencion' => ['En atenci&oacute;n', 'badge-blue'],
        'resuelto' => ['Resuelto', 'badge-green'],
    ];
    $x = $map[$estado] ?? [$estado, 'badge-gray'];
    return '<span class="badge ' . $x[1] . '">' . $x[0] . '</span>';
}
