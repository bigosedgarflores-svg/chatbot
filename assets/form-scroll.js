(function () {
  const storageKey = 'chatboot-form-scroll';

  function selectorFor(element) {
    if (element.id) {
      return '#' + CSS.escape(element.id);
    }

    const parts = [];
    let current = element;
    while (current && current !== document.body) {
      let part = current.tagName.toLowerCase();
      if (current.parentElement) {
        const siblings = Array.from(current.parentElement.children)
          .filter(sibling => sibling.tagName === current.tagName);
        if (siblings.length > 1) {
          part += ':nth-of-type(' + (siblings.indexOf(current) + 1) + ')';
        }
      }
      parts.unshift(part);
      current = current.parentElement;
    }
    return 'body > ' + parts.join(' > ');
  }

  function restorePosition() {
    const serialized = sessionStorage.getItem(storageKey);
    if (!serialized) return;

    sessionStorage.removeItem(storageKey);
    let saved;
    try {
      saved = JSON.parse(serialized);
    } catch (error) {
      console.error('No se pudo restaurar la posición del formulario:', error);
      return;
    }
    if (saved.path !== window.location.pathname) return;

    if ('scrollRestoration' in history) {
      history.scrollRestoration = 'manual';
    }
    window.scrollTo(saved.x, saved.y);
    for (const item of saved.elements) {
      const element = document.querySelector(item.selector);
      if (element) element.scrollTop = item.scrollTop;
    }
  }

  document.addEventListener('submit', function (event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() !== 'post' || form.target) return;

    const elements = Array.from(document.querySelectorAll('body *')).filter(element => {
      const overflow = getComputedStyle(element).overflowY;
      return (overflow === 'auto' || overflow === 'scroll')
        && element.scrollHeight > element.clientHeight + 2;
    });

    try {
      sessionStorage.setItem(storageKey, JSON.stringify({
        path: window.location.pathname,
        x: window.scrollX,
        y: window.scrollY,
        elements: elements.map(element => ({
          selector: selectorFor(element),
          scrollTop: element.scrollTop
        }))
      }));
    } catch (error) {
      console.error('No se pudo guardar la posición del formulario:', error);
    }
  }, true);

  document.addEventListener('DOMContentLoaded', function () {
    requestAnimationFrame(function () {
      requestAnimationFrame(restorePosition);
    });
  });
})();
