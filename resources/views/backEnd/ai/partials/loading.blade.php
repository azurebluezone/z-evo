{{--
    backEnd/ai/partials/loading - one submit spinner for every AI admin form.

    The spinner class comes from the admin template (ui-spinners.html:
    spinner-border spinner-border-sm). The label is kept, the button is
    disabled so a double click cannot post twice, and a form whose handler
    already cancelled the submit is left alone.
--}}
<script>
(function () {
    if (window.aiSubmitSpinnerBound) {
        return;
    }

    window.aiSubmitSpinnerBound = true;

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!(form instanceof HTMLFormElement) || event.defaultPrevented || form.dataset.loading === '1') {
            return;
        }

        // AJAX forms own their waiting state (the provider Test button shows
        // the model answer instead of a spinner), so they opt out.
        if (form.dataset.spinner === 'off') {
            return;
        }

        var button = form.querySelector('button[type="submit"]');

        if (!button) {
            return;
        }

        var label = button.textContent.trim();
        form.dataset.loading = '1';
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' + label;
    });
})();
</script>
