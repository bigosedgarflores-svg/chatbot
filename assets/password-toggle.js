document.addEventListener('click', function (event) {
  const button = event.target.closest('.password-visibility-toggle');
  if (!button) return;

  const input = button.closest('.password-input-wrap')?.querySelector('[data-password-toggle]');
  if (!input) return;

  const mostrar = input.type === 'password';
  input.type = mostrar ? 'text' : 'password';
  button.setAttribute('aria-label', (mostrar ? 'Ocultar' : 'Mostrar') + ' contraseña');
  button.setAttribute('aria-pressed', mostrar ? 'true' : 'false');
  button.classList.toggle('is-visible', mostrar);
});
