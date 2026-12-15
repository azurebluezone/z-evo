/**
 * Background removal upload.
 *
 * One form, one job: show the spinner while the browser uploads the image and
 * waits for the server. There is no client-side processing and no second
 * preview request; the result lands in the library and in the recent strip.
 */
(function () {
  'use strict';

  var page = document.getElementById('bgRemovePage');

  if (!page) {
    return;
  }

  var form = page.querySelector('[data-bgremove-upload-form]');

  if (!form) {
    return;
  }

  var loader = page.querySelector('[data-bgremove-loader]');
  var busyIcons = page.querySelectorAll('[data-bgremove-busy]');
  var submit = form.querySelector('button[type="submit"]');

  form.addEventListener('submit', function (event) {
    var input = form.querySelector('input[type="file"]');
    var media = form.querySelector('input[name="media_id"]');
    var hasFile = input && input.files.length > 0;
    var hasMedia = media && media.value.trim() !== '';

    if (!hasFile && !hasMedia) {
      return;
    }

    if (loader) {
      loader.classList.remove('d-none');
    }

    busyIcons.forEach(function (node) {
      node.classList.remove('d-none');
    });

    if (submit) {
      submit.disabled = true;
    }

    form.setAttribute('aria-busy', 'true');
  });
})();
