(function () {
  const INSTALL_BUTTON_ID = 'pwa-install-btn';
  let deferredPrompt = null;

  function ensureInstallButton() {
    let button = document.getElementById(INSTALL_BUTTON_ID);
    if (button) {
      return button;
    }

    button = document.createElement('button');
    button.id = INSTALL_BUTTON_ID;
    button.type = 'button';
    button.className = 'pwa-install-btn hidden';
    button.textContent = 'Instalar app';
    document.body.appendChild(button);
    return button;
  }

  function showInstallButton() {
    const button = ensureInstallButton();
    button.classList.remove('hidden');
  }

  function hideInstallButton() {
    const button = document.getElementById(INSTALL_BUTTON_ID);
    if (button) {
      button.classList.add('hidden');
    }
  }

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register('sw.js').catch(function () {
        // Silencioso: la app sigue funcionando aunque no se registre el Service Worker.
      });
    });
  }

  window.addEventListener('beforeinstallprompt', function (event) {
    event.preventDefault();
    deferredPrompt = event;
    showInstallButton();
  });

  document.addEventListener('click', function (event) {
    const button = event.target.closest('#' + INSTALL_BUTTON_ID);
    if (!button) {
      return;
    }

    if (deferredPrompt) {
      deferredPrompt.prompt();
      deferredPrompt.userChoice.finally(function () {
        deferredPrompt = null;
        hideInstallButton();
      });
      return;
    }

    if (window.confirm('Tu navegador ya puede abrir esta app como web. En Chrome/Edge puedes instalarla desde el menú del navegador.')) {
      window.focus();
    }
  });

  if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone) {
    hideInstallButton();
  }
})();
