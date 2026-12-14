(function () {
  'use strict';

  var activePage;

  window.destroyAlbumGalleryPage = function () {
    if (!activePage) return;
    activePage.controller.abort();
    if (activePage.viewer) activePage.viewer.destroy();
    activePage = null;
  };

  window.initAlbumGalleryPage = async function (pageUrl) {
    var root = document.querySelector('[data-album-gallery]');
    if (!root || root.dataset.albumGalleryReady) return;
    root.dataset.albumGalleryReady = 'true';

    var slug = new URL(pageUrl || window.location.href, window.location.href).searchParams.get('album');
    var title = root.querySelector('[data-album-title]');
    var meta = root.querySelector('[data-album-meta]');
    var status = root.querySelector('[data-album-status]');
    var gallery = root.querySelector('[data-album-photos]');
    var loadMore = root.querySelector('[data-album-load-more]');
    if (!slug) {
      status.textContent = 'Elige un álbum para ver sus fotos.';
      return;
    }

    var page = { controller: new AbortController(), viewer: null };
    activePage = page;
    status.textContent = 'Cargando fotos…';
    try {
      var response = await fetch('gallery_items.php?' + new URLSearchParams({ album: slug }), {
        signal: page.controller.signal
      });
      if (!response.ok) throw new Error('No se pudo cargar el álbum.');
      var albums = await response.json();
      if (page !== activePage || !root.isConnected) return;
      var album = albums[0];
      if (!album || !Array.isArray(album.images) || !album.images.length) {
        status.textContent = 'Este álbum ya no está disponible.';
        return;
      }

      title.textContent = album.title;
      meta.textContent = [album.date, album.turn].filter(Boolean).join(' · ');
      meta.hidden = !meta.textContent;

      var batchSize = 12;
      var displayed = Math.min(batchSize, album.images.length);
      gallery.append(...createPhotoNodes(album.images.slice(0, displayed), 0));
      page.viewer = $(gallery).unitegallery({
        gallery_theme: 'tiles',
        // Las columnas muestran cada foto al cargarla. Las filas justificadas esperan al álbum completo.
        tiles_type: 'columns',
        tiles_col_width: 290,
        tiles_space_between_cols: 12,
        tiles_space_between_cols_mobile: 8,
        tiles_min_columns: 1,
        tiles_include_padding: false,
        tile_overlay_opacity: 0.35,
        tile_enable_icons: false,
        lightbox_show_textpanel: false,
        lightbox_overlay_color: '#151515'
      });
      status.hidden = true;
      loadMore.hidden = displayed >= album.images.length;
      loadMore.addEventListener('click', function () {
        var next = Math.min(displayed + batchSize, album.images.length);
        var nodes = createPhotoNodes(album.images.slice(displayed, next), displayed);
        if (nodes.length) page.viewer.addItems(nodes);
        displayed = next;
        if (displayed >= album.images.length) {
          gallery.focus({ preventScroll: true });
          loadMore.hidden = true;
        }
      });
    } catch (error) {
      if (page === activePage && root.isConnected) {
        status.textContent = 'No se han podido cargar las fotos del álbum.';
      }
    }
  };

  function createPhotoNodes(photos, offset) {
    var nodes = [];
    photos.forEach(function (photo, index) {
      var url = new URL(photo.src, document.baseURI);
      if (url.protocol !== 'https:' && url.origin !== window.location.origin) return;
      // Unite Gallery reutiliza estos atributos al construir el marcado de las teselas.
      var safeUrl = url.href.replace(/["'<>]/g, function (character) {
        return '%' + character.charCodeAt(0).toString(16);
      });
      var image = document.createElement('img');
      image.alt = 'Foto ' + (offset + index + 1);
      image.setAttribute('data-thumb', safeUrl);
      image.setAttribute('data-image', safeUrl);
      nodes.push(image);
    });
    return nodes;
  }

  if (!window.__burnoutLoadingPageScript) {
    document.addEventListener('DOMContentLoaded', function () { window.initAlbumGalleryPage(); });
  }
})();
