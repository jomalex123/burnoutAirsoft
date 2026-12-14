window.initGalleryPage = function () {
  var root = document.getElementById('eventGalleryFeeds');

  if (!root || root.getAttribute('data-event-gallery-ready') === 'true') {
    return;
  }

  root.setAttribute('data-event-gallery-ready', 'true');

  var source = root.getAttribute('data-gallery-source') || 'gallery_items.php';
  var albumLinks = root.hasAttribute('data-gallery-album-links');
  var modal = $('#modal');
  var modalImg = $('#modal-img');
  var activeImages = [];
  var currentIndex = 0;

  root.innerHTML = '<div class="event-gallery-empty"><span>Cargando</span><h2>Preparando galerias</h2></div>';

  $.getJSON(source, function (data) {
    if (!root.isConnected) return;
    var events = Array.isArray(data) ? data : [];

    $(document).off('click.galleryModal');
    $(document).off('keydown.galleryModal');

    if (!events.length) {
      renderEmpty();
      return;
    }

    root.innerHTML = '';
    events.forEach(function (event) {
      root.appendChild(createEventCard(event));
    });

    if (!albumLinks) bindModalControls();
  }).fail(renderError);

  function createEventCard(event) {
    var article = document.createElement('article');
    var button = document.createElement(albumLinks ? 'a' : 'button');
    var image = document.createElement('img');
    var body = document.createElement('div');
    var meta = document.createElement('span');
    var title = document.createElement('h2');
    var count = document.createElement('strong');
    var images = Array.isArray(event.images) ? event.images : [];
    var eventMeta = [event.date, event.turn].filter(Boolean).join(' - ');

    article.className = 'event-gallery-card';
    button.className = 'event-gallery-card__media';
    if (albumLinks) {
      button.href = 'galeria.html?album=' + encodeURIComponent(event.slug);
      button.setAttribute('data-type', 'page-transition');
    } else {
      button.type = 'button';
      button.addEventListener('click', function () {
        openAlbum(images, 0);
      });
    }
    if (!albumLinks) button.setAttribute('aria-label', 'Abrir galería ' + (event.title || 'del evento'));

    image.src = event.cover || 'images/resources/maintenance.webp';
    image.alt = albumLinks ? '' : (images[0] && (images[0].alt || images[0].label) ? images[0].alt || images[0].label : event.title || 'Galería de evento');
    image.loading = 'lazy';
    image.onerror = function () {
      image.onerror = null;
      image.src = 'images/resources/maintenance.webp';
    };

    body.className = 'event-gallery-card__body';
    meta.className = 'event-gallery-card__meta';
    meta.textContent = eventMeta || 'Evento Burnout';
    title.textContent = event.title || 'Galeria de evento';
    var imageCount = event.imageCount || images.length;
    count.textContent = imageCount + (imageCount === 1 ? ' imagen' : ' imágenes');
    body.appendChild(title);
    body.appendChild(meta);
    body.appendChild(count);

    article.appendChild(button);
    if (albumLinks) {
      var cover = document.createElement('span');
      cover.className = 'albums-cover';
      cover.appendChild(image);
      button.appendChild(cover);
      button.appendChild(body);
    } else {
      button.appendChild(image);
      article.appendChild(body);
    }

    return article;
  }

  function bindModalControls() {
    $('.close').off('click.galleryModal').on('click.galleryModal', closeModal);

    $('.gallery-modal-prev').off('click.galleryModal').on('click.galleryModal', function (event) {
      event.stopPropagation();
      showPrevImage();
    });

    $('.gallery-modal-next').off('click.galleryModal').on('click.galleryModal', function (event) {
      event.stopPropagation();
      showNextImage();
    });

    $(document).on('click.galleryModal', function (event) {
      if ($(event.target).is('#modal')) {
        closeModal();
      }
    });

    $(document).on('keydown.galleryModal', function (event) {
      if (!modal.is(':visible')) {
        return;
      }

      if (event.key === 'Escape') {
        closeModal();
      } else if (event.key === 'ArrowLeft') {
        showPrevImage();
      } else if (event.key === 'ArrowRight') {
        showNextImage();
      }
    });
  }

  function openAlbum(images, index) {
    activeImages = Array.isArray(images) ? images : [];

    if (!activeImages.length) {
      return;
    }

    renderModalImage(index);
    modal.stop(true, true).css('display', 'flex').hide().fadeIn();
  }

  function closeModal() {
    modal.stop(true, true).fadeOut();
  }

  function showPrevImage() {
    renderModalImage(currentIndex - 1);
  }

  function showNextImage() {
    renderModalImage(currentIndex + 1);
  }

  function renderModalImage(index) {
    if (!activeImages.length) {
      return;
    }

    currentIndex = (index + activeImages.length) % activeImages.length;
    var imageData = activeImages[currentIndex];

    modalImg.attr({
      src: imageData.src || 'images/resources/maintenance.webp',
      alt: imageData.alt || imageData.label || ''
    });
  }

  function renderEmpty() {
    root.innerHTML = [
      '<div class="event-gallery-empty">',
      '<span>Galeria</span>',
      '<h2>Todavia no hay eventos publicados</h2>',
      '<p>Cuando subamos imagenes de una partida apareceran aqui.</p>',
      '</div>'
    ].join('');
  }

  function renderError() {
    root.innerHTML = [
      '<div class="event-gallery-empty event-gallery-empty--error">',
      '<span>Error</span>',
      '<h2>No se ha podido cargar la galeria</h2>',
      '<p>Vuelve a intentarlo. Si el problema persiste, contacte con un administrador.</p>',
      '</div>'
    ].join('');
  }
};

if (!window.__burnoutLoadingPageScript) {
  $(document).ready(window.initGalleryPage);
}
