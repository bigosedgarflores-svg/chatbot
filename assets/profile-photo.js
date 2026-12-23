(function () {
  const trigger = document.getElementById('profile-photo-trigger');
  const input = document.getElementById('profile-photo-input');
  const csrf = document.getElementById('profile-photo-csrf');
  if (!trigger || !input || !csrf) return;

  trigger.addEventListener('click', function () {
    input.click();
  });

  input.addEventListener('change', async function () {
    const photo = input.files && input.files[0];
    if (!photo) return;

    const data = new FormData();
    data.append('csrf', csrf.value);
    data.append('foto', photo);

    try {
      const response = await fetch('perfil.php', { method: 'POST', body: data });
      let result;
      try {
        result = await response.json();
      } catch {
        throw new Error('No se pudo actualizar la foto. Intenta de nuevo.');
      }
      if (!response.ok) throw new Error(result.error || 'No se pudo actualizar la foto. Intenta de nuevo.');

      let image = document.getElementById('profile-photo');
      if (!image) {
        image = document.createElement('img');
        image.id = 'profile-photo';
        image.className = 'profile-photo';
        image.alt = 'Foto de perfil';
        trigger.querySelector('.profile-photo-wrap').insertBefore(image, trigger.querySelector('.profile-photo-initial'));
      }
      image.addEventListener('load', function () {
        trigger.querySelector('.profile-photo-initial').hidden = true;
      }, { once: true });
      image.addEventListener('error', function () {
        image.hidden = true;
        trigger.querySelector('.profile-photo-initial').hidden = false;
        window.alert('No se pudo mostrar la foto guardada. Recarga la página e intenta de nuevo.');
      }, { once: true });
      image.hidden = false;
      image.src = result.url;
      if (image.complete) {
        if (image.naturalWidth > 0) {
          trigger.querySelector('.profile-photo-initial').hidden = true;
        } else {
          image.hidden = true;
        }
      }
    } catch (error) {
      window.alert(error instanceof Error ? error.message : 'No se pudo actualizar la foto. Intenta de nuevo.');
    } finally {
      input.value = '';
    }
  });

  const image = document.getElementById('profile-photo');
  if (image) {
    image.addEventListener('load', function () {
      trigger.querySelector('.profile-photo-initial').hidden = true;
    }, { once: true });
    image.addEventListener('error', function () {
      image.hidden = true;
      trigger.querySelector('.profile-photo-initial').hidden = false;
    }, { once: true });
  }
})();
