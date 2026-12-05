/*
 * Watermark page: server-driven preview.
 *
 * The page has no preview button. Every three seconds the browser posts the
 * current form values to /admin/watermark/preview; the controller stores any
 * changed column and answers with the URL of the real GD render of those
 * columns. Polling only runs while the form actually holds data: text with a
 * non-empty value, or an image that is already stored.
 *
 * Text and image are mutually exclusive: the type buttons switch one panel
 * on and the other off, and selecting an image file uploads it (which makes
 * the stored type "image") before the next poll.
 */
(function () {
  'use strict';

  var form = document.getElementById('watermarkForm');

  if (!form) {
    return;
  }

  var POLL_MS = 3000;

  var typeInput = document.getElementById('wmType');
  var typeButtons = Array.prototype.slice.call(document.querySelectorAll('[data-wm-type-value]'));
  var textPanel = document.getElementById('wmTextPanel');
  var imagePanel = document.getElementById('wmImagePanel');
  var textInput = document.getElementById('watermarkText');
  var imageInput = document.getElementById('watermarkImage');
  var previewImage = document.getElementById('wmPreviewImage');
  var previewEmpty = document.getElementById('wmPreviewEmpty');
  var previewStatus = document.getElementById('wmPreviewStatus');
  var previewText = document.getElementById('wmPreviewText');
  var previewHint = document.getElementById('wmPreviewHint');
  var previewType = document.getElementById('wmPreviewType');
  var pageRoot = document.getElementById('watermarkPage');
  var saveButton = document.getElementById('wmSaveButton');
  var sampleSelect = document.getElementById('wmSampleSelect');
  var positionInput = document.getElementById('position');
  var sizeRange = document.getElementById('wmSizeRange');
  var sizeNumber = document.getElementById('sizePercent');
  var sizeValue = document.getElementById('wmSizeValue');
  var opacityRange = document.getElementById('wmOpacityRange');
  var opacityNumber = document.getElementById('opacity');
  var opacityValue = document.getElementById('wmOpacityValue');

  var timer = null;
  var inFlight = false;
  var uploading = false;

  function setStatus(message) {
    if (previewText) {
      previewText.textContent = message;
    } else if (previewStatus) {
      previewStatus.textContent = message;
    }
  }

  function setBusy(busy) {
    if (pageRoot) {
      pageRoot.querySelectorAll('[data-wm-busy]').forEach(function (node) {
        node.classList.toggle('d-none', !busy);
      });
    }
  }

  function currentType() {
    return typeInput && typeInput.value === 'image' ? 'image' : 'text';
  }

  function setType(type) {
    if (typeInput) {
      typeInput.value = type;
    }

    typeButtons.forEach(function (button) {
      button.classList.toggle('active', button.getAttribute('data-wm-type-value') === type);
    });

    if (textPanel) {
      textPanel.classList.toggle('d-none', type !== 'text');
    }

    if (imagePanel) {
      imagePanel.classList.toggle('d-none', type !== 'image');
    }

    if (previewType) {
      previewType.textContent = type;
    }

    hidePositionInput();
    schedule();
  }

  function hidePositionInput() {
    // The visible grid writes into a hidden field the poll posts.
    if (!positionInput) {
      positionInput = document.createElement('input');
      positionInput.type = 'hidden';
      positionInput.name = 'position';
      positionInput.id = 'position';
      positionInput.value = form.getAttribute('data-position') || 'bottom-right';
      form.appendChild(positionInput);
    }
  }

  function hasData() {
    if (currentType() === 'image') {
      return Boolean(imageInput && imageInput.files && imageInput.files.length) ||
        Boolean(document.getElementById('wmCurrentImage'));
    }

    return Boolean(textInput && textInput.value.trim() !== '');
  }

  function syncRanges() {
    if (sizeRange && sizeNumber) {
      sizeRange.value = sizeNumber.value;
    }

    if (sizeValue && sizeNumber) {
      sizeValue.textContent = sizeNumber.value;
    }

    if (opacityRange && opacityNumber) {
      opacityRange.value = opacityNumber.value;
    }

    if (opacityValue && opacityNumber) {
      opacityValue.textContent = opacityNumber.value;
    }
  }

  function applyPreview(payload) {
    if (!payload || !payload.url) {
      /*
       * Never leave the stage blank. When the server has no render yet (no
       * watermark data, or GD missing), keep the sample visible and dim it so
       * the operator sees what the area is for.
       */
      if (previewImage) {
        var fallback = previewImage.getAttribute('data-wm-sample-url');
        if (fallback) {
          previewImage.src = fallback;
        }
        previewImage.classList.remove('d-none');
        previewImage.classList.add('wm-preview-fallback');
      }

      if (previewEmpty) {
        previewEmpty.classList.remove('d-none');
      }

      if (previewHint) {
        previewHint.textContent = payload && payload.message
          ? payload.message
          : 'Showing the sample image. Add a watermark text or image to see the render.';
      }

      setStatus(payload && payload.message ? payload.message : 'Waiting for watermark data.');

      return;
    }

    if (previewImage) {
      previewImage.src = payload.url + (payload.url.indexOf('?') === -1 ? '?' : '&') + 't=' + Date.now();
      previewImage.classList.remove('d-none');
      previewImage.classList.remove('wm-preview-fallback');
    }

    if (previewEmpty) {
      previewEmpty.classList.add('d-none');
    }

    setStatus('Live preview updated ' + payload.time);

    if (previewType && payload.type) {
      previewType.textContent = payload.type;
    }
  }

  function poll() {
    if (inFlight || uploading || !hasData()) {
      return;
    }

    inFlight = true;

    var token = form.querySelector('input[name="_token"]');
    var body = new FormData(form);

    body.append('sample', sampleSelect ? sampleSelect.value : 'photo');

    fetch('/admin/watermark/preview', {
      method: 'POST',
      body: body,
      headers: {
        Accept: 'application/json',
        'X-CSRF-TOKEN': token ? token.value : ''
      },
      credentials: 'same-origin'
    })
      .then(function (response) {
        return response.json().then(function (payload) {
          if (!response.ok) {
            throw new Error((payload && payload.message) || 'Preview failed');
          }

          return payload;
        });
      })
      .then(applyPreview)
      .catch(function (error) {
        setStatus(error.message);
      })
      .then(function () {
        inFlight = false;
        if (!uploading) {
          setBusy(false);
        }
      });
  }

  function schedule() {
    if (timer !== null) {
      return;
    }

    timer = setInterval(poll, 3000);
    poll();
  }

  function uploadSelectedImage() {
    var file = imageInput && imageInput.files && imageInput.files[0];

    if (!file) {
      return;
    }

    uploading = true;
    setBusy(true);

    var token = form.querySelector('input[name="_token"]');
    var body = new FormData();
    body.append('watermark_image', file);
    body.append('_token', token ? token.value : '');

    fetch('/admin/watermark/image', {
      method: 'POST',
      body: body,
      headers: { Accept: 'application/json' },
      credentials: 'same-origin'
    })
      .then(function (response) {
        return response.json().then(function (payload) {
          if (!response.ok) {
            throw new Error((payload && payload.message) || 'Upload failed');
          }

          return payload;
        });
      })
      .then(function () {
        setType('image');
        setStatus('Image stored in the library; rendering preview...');
        uploading = false;
        poll();
      })
      .catch(function (error) {
        uploading = false;
        setBusy(false);
        setStatus(error.message);
      });
  }

  typeButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      setType(button.getAttribute('data-wm-type-value'));
    });
  });

  if (textInput) {
    textInput.addEventListener('input', function () {
      if (textInput.value.trim() !== '' && typeInput.value === 'image') {
        setType('text');
      }
    });
  }

  if (imageInput) {
    imageInput.addEventListener('change', function () {
      var file = imageInput.files && imageInput.files[0];

      if (!file) {
        return;
      }

      setType('image');
      uploadSelectedImage();
    });
  }

  [sizeRange, opacityRange].forEach(function (range, index) {
    var number = index === 0 ? sizeNumber : opacityNumber;

    if (!range || !number) {
      return;
    }

    range.addEventListener('input', function () {
      number.value = range.value;
      syncRanges();
    });
  });

  [sizeNumber, opacityNumber].forEach(function (number) {
    if (number) {
      number.addEventListener('input', syncRanges);
    }
  });

  document.querySelectorAll('.wm-position-btn').forEach(function (button) {
    var position = button.getAttribute('data-position');

    if (positionInput && positionInput.value === position) {
      button.classList.add('active');
    }

    button.addEventListener('click', function () {
      if (positionInput) {
        positionInput.value = position;
        form.setAttribute('data-position', position);
      }

      document.querySelectorAll('.wm-position-btn').forEach(function (node) {
        node.classList.toggle('active', node === button);
      });

      poll();
    });
  });

  if (sampleSelect) {
    sampleSelect.addEventListener('change', poll);
  }

  syncRanges();
  schedule();

  form.addEventListener('submit', function () {
    setStatus('Saving watermark settings...');
    setBusy(true);
    if (saveButton) {
      saveButton.disabled = true;
    }
  });
})();
