window.initAdminGalleryPage = function () {
  var root = document.querySelector('.admin-gallery-layout');
  var deleteModal = document.getElementById('galleryDeleteModal');
  var deleteMessage = document.getElementById('galleryDeleteMessage');
  var pendingDeleteForm = null;
  var uploading = false;
  var galleryChanged = false;

  if (!root && !deleteModal) {
    return;
  }

  if (root && root.getAttribute('data-admin-gallery-ready') === 'true') {
    return;
  }

  if (root) {
    root.setAttribute('data-admin-gallery-ready', 'true');
  }

  var uploadForm = root && root.querySelector('[data-gallery-upload]');
  if (uploadForm) {
    uploadForm.addEventListener('submit', uploadImages);
  }

  document.querySelectorAll('[data-gallery-modal-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      openModal(button.getAttribute('data-gallery-modal-open'), button);
    });
  });

  document.querySelectorAll('[data-gallery-modal-close]').forEach(function (button) {
    button.addEventListener('click', closeModals);
  });

  document.querySelectorAll('[data-event-gallery-toggle]').forEach(function (button) {
    button.addEventListener('click', function () {
      toggleEventGallery(button);
    });
  });

  document.querySelectorAll('[data-gallery-delete-form]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      pendingDeleteForm = form;
      openDeleteModal(form);
    });
  });

  document.querySelectorAll('[data-gallery-delete-cancel]').forEach(function (button) {
    button.addEventListener('click', closeDeleteModal);
  });

  var confirmButton = document.querySelector('[data-gallery-delete-confirm]');

  if (confirmButton) {
    confirmButton.addEventListener('click', function () {
      if (pendingDeleteForm) {
        pendingDeleteForm.submit();
      }
    });
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
      closeDeleteModal();
      closeModals();
    }
  });

  async function uploadImages(event) {
    event.preventDefault();
    if (uploading) return;

    var fileInput = uploadForm.elements['image_files[]'];
    var gallerySelect = uploadForm.elements.gallery_event_id;
    var files = Array.from(fileInput.files);
    if (!files.length) return;

    var submit = uploadForm.querySelector('button[type="submit"]');
    var status = uploadForm.querySelector('[data-gallery-upload-status]');
    var errors = uploadForm.querySelector('[data-gallery-upload-errors]');
    var galleryId = gallerySelect.value;
    var maxBytes = Number(fileInput.dataset.galleryMaxBytes);
    var saved = 0, failed = 0, processed = 0;
    uploading = true;
    submit.disabled = fileInput.disabled = gallerySelect.disabled = true;
    errors.replaceChildren();
    errors.hidden = true;
    status.hidden = false;
    status.focus();

    try {
      for (var file of files) {
        if (!uploadForm.isConnected) return;
        status.textContent = 'Procesando imagen ' + (processed + 1) + ' de ' + files.length + '…';
        var failure = '';
        var sessionExpired = false;
        if (file.size > maxBytes) {
          failure = 'La imagen debe pesar como máximo 20 MB.';
        } else {
          var body = new FormData();
          body.set('action', 'add_image');
          body.set('csrf_token', uploadForm.elements.csrf_token.value);
          body.set('gallery_event_id', galleryId);
          body.set(fileInput.name, file);
          try {
            var response = await fetch(uploadForm.action, {
              method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: body
            });
            var result = (response.headers.get('Content-Type') || '').includes('application/json') ? await response.json() : {};
            if (response.ok && result.saved === 1) {
              saved++;
              galleryChanged = true;
            } else {
              sessionExpired = response.status === 401 || response.status === 403;
              failure = result.error || (response.status === 413
                ? 'El servidor rechazó esta imagen por tamaño (HTTP 413).'
                : 'No se pudo confirmar la subida (HTTP ' + response.status + ').');
            }
          } catch (error) {
            failure = 'Se perdió la respuesta. Comprueba en la galería si se guardó antes de volver a enviarla.';
          }
        }
        processed++;
        if (failure) {
          failed++;
          var item = document.createElement('li');
          item.textContent = file.name + ' · ' + failure;
          errors.append(item);
          errors.hidden = false;
        }
        if (sessionExpired) break;
      }
      var remaining = files.length - processed;
      status.textContent = 'Guardadas: ' + saved + ' de ' + files.length + '.'
        + (failed ? ' Con errores: ' + failed + '.' : '')
        + (remaining ? ' Sin enviar: ' + remaining + '.' : '');
    } finally {
      fileInput.value = '';
      submit.disabled = fileInput.disabled = gallerySelect.disabled = false;
      uploading = false;
    }
  }

  function openModal(modalId, opener) {
    var modal = document.getElementById(modalId);

    if (!modal) {
      return;
    }

    var eventId = opener.getAttribute('data-gallery-event-id');
    var eventSelect = modal.querySelector('#gallery_event_id');

    if (eventId && eventSelect) {
      eventSelect.value = eventId;
    }

    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('admin-gallery-modal-open');

    var firstInput = modal.querySelector('select, input:not([type="hidden"]), textarea, button');

    if (firstInput) {
      firstInput.focus();
    }
  }

  function toggleEventGallery(button) {
    var body = document.getElementById(button.getAttribute('aria-controls'));

    if (!body) {
      return;
    }

    var isExpanded = button.getAttribute('aria-expanded') === 'true';

    button.setAttribute('aria-expanded', isExpanded ? 'false' : 'true');
    body.hidden = isExpanded;
  }

  function closeModals() {
    if (!root || !root.isConnected || uploading) return;
    if (galleryChanged && uploadForm.closest('.is-open')) {
      window.location.reload();
      return;
    }
    document.querySelectorAll('.admin-gallery-modal.is-open').forEach(function (modal) {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
    });
    document.body.classList.remove('admin-gallery-modal-open');
  }

  function openDeleteModal(form) {
    var title = form.getAttribute('data-gallery-delete-title') || 'este elemento';
    var kind = form.getAttribute('data-gallery-delete-kind') || 'image';

    if (!deleteModal) {
      form.submit();
      return;
    }

    if (deleteMessage) {
      deleteMessage.textContent = kind === 'event'
        ? 'Eliminar "' + title + '" y todas sus imagenes?'
        : 'Eliminar "' + title + '" de la galeria?';
    }

    deleteModal.classList.add('is-open');
    deleteModal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('admin-gallery-modal-open');
  }

  function closeDeleteModal() {
    pendingDeleteForm = null;

    if (!deleteModal) {
      return;
    }

    deleteModal.classList.remove('is-open');
    deleteModal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('admin-gallery-modal-open');
  }
};

if (!window.__burnoutLoadingPageScript) {
  document.addEventListener('DOMContentLoaded', window.initAdminGalleryPage);
}
