(function () {
  const durationMs = 5000;
  const selectors = '.alert.ok, .inbox-flash.ok';

  function dismiss(message) {
    message.classList.add('is-dismissing');
    window.setTimeout(function () {
      message.remove();
    }, 350);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll(selectors).forEach(function (message) {
      message.setAttribute('role', 'status');
      message.setAttribute('aria-live', 'polite');
      window.setTimeout(function () {
        dismiss(message);
      }, durationMs);
    });
  });
})();
