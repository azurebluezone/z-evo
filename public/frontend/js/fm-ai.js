(function () {
    "use strict";
    if (window.__FM_AI__) return;
    window.__FM_AI__ = true;

    function boot() {
        if (!window.AiSearch) return;
        window.FM_AI = window.AiSearch;
        document.addEventListener("click", function (event) {
            var trigger = event.target.closest('[data-fm-open="voice"]');
            if (!trigger) return;
            event.preventDefault();
            window.AiSearch.openVoice(trigger);
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", boot);
    } else {
        boot();
    }
})();
