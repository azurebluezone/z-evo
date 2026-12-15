(function () {
    "use strict";
    if (window.AiVisual) return;

    var state = { timer: null, uid: null, deadline: 0, preview: null };

    function panel() {
        return document.querySelector("[data-ai-root]");
    }

    function status(text) {
        var node = panel();
        var target = node && node.querySelector("[data-ai-status]");
        if (target) target.textContent = text;
        var visual = node && node.querySelector("[data-ai-visual-status]");
        if (visual) visual.textContent = text;
    }

    function setBusy(flag) {
        var node = panel();
        if (node) node.setAttribute("aria-busy", flag ? "true" : "false");
    }

    function openPanel() {
        var node = panel();
        if (!node) return;
        node.hidden = false;
        var close = node.querySelector("[data-ai-close]");
        if (close) close.focus({ preventScroll: true });
    }

    function visualConsent() {
        var box = document.querySelector("[data-ai-visual-consent]");
        return !!(box && box.checked);
    }

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : "";
    }

    function template() {
        var node = panel();
        return node && node.getAttribute("data-ai-template") === "fm" ? "fm" : "classic";
    }

    function stop() {
        window.clearTimeout(state.timer);
        state.timer = null;
        state.uid = null;
        state.deadline = 0;
    }

    function clearResult() {
        var node = panel();
        if (!node) return;
        var answer = node.querySelector("[data-ai-answer]");
        var chips = node.querySelector("[data-ai-chips]");
        var cards = node.querySelector("[data-ai-cards]");
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (answer) answer.textContent = "";
        if (chips) chips.textContent = "";
        if (cards) cards.innerHTML = "";
        if (retry) retry.hidden = true;
        if (cancel) cancel.hidden = false;
    }

    function paintChips(data) {
        var node = panel();
        var host = node && node.querySelector("[data-ai-chips]");
        if (!host) return;
        host.textContent = "";
        var warnings = data && Array.isArray(data.warnings) ? data.warnings : [];
        warnings.forEach(function (warning) {
            var chip = document.createElement("span");
            chip.className = "ai-reason-chip";
            chip.textContent = warning;
            host.appendChild(chip);
        });
    }

    function render(data) {
        stop();
        setBusy(false);
        var node = panel();
        if (!node) return;
        var answer = node.querySelector("[data-ai-answer]");
        var cards = node.querySelector("[data-ai-cards]");
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (answer) answer.textContent = data.answer || "";
        paintChips(data);
        if (cards) cards.innerHTML = data.cards_html || data.empty_html || "";
        var products = Array.isArray(data.products) ? data.products : [];
        status(products.length ? "Visual results ready." : "No close visual match found.");
        if (retry) retry.hidden = true;
        if (cancel) cancel.hidden = true;
    }

    function failure(data) {
        stop();
        setBusy(false);
        var node = panel();
        if (!node) return;
        var answer = node.querySelector("[data-ai-answer]");
        var cards = node.querySelector("[data-ai-cards]");
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (answer) answer.textContent = data && data.answer ? data.answer : "The photo could not be matched.";
        paintChips(data);
        if (cards) cards.innerHTML = data && data.empty_html ? data.empty_html : "";
        status("The visual search could not finish. Try again.");
        if (retry) retry.hidden = false;
        if (cancel) cancel.hidden = true;
    }

    function poll() {
        if (!state.uid) return;
        if (Date.now() > state.deadline) {
            stop();
            setBusy(false);
            status("The visual search timed out. Try again.");
            return;
        }
        var uid = state.uid;
        fetch("/ai/result/" + encodeURIComponent(uid) + "?template=" + template(), {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        }).then(function (response) {
            if (!response.ok) throw new Error("http_" + response.status);
            return response.json();
        }).then(function (data) {
            if (data.status === "done") {
                render(data);
                return;
            }
            if (data.status === "failed" || data.status === "cancelled") {
                failure(data);
                return;
            }
            state.timer = window.setTimeout(poll, 1500);
        }).catch(function () {
            if (state.uid) state.timer = window.setTimeout(poll, 1500);
        });
    }

    function upload(blob) {
        var node = panel();
        var endpoint = node && node.getAttribute("data-ai-visual-endpoint");
        if (!endpoint) {
            setBusy(false);
            status("Visual search is not available.");
            return;
        }
        var form = new FormData();
        form.append("image", blob, "photo.jpg");
        form.append("consent[visual]", "1");
        form.append("_token", csrf());
        status("Uploading the photo...");
        fetch(endpoint, {
            method: "POST",
            credentials: "same-origin",
            headers: { Accept: "application/json" },
            body: form
        }).then(function (response) {
            if (!response.ok) throw new Error("http_" + response.status);
            return response.json();
        }).then(function (data) {
            if (!data.request_uid) throw new Error("no_uid");
            state.uid = data.request_uid;
            state.deadline = Date.now() + 60000;
            status("Matching the photo against the catalogue...");
            poll();
        }).catch(function (error) {
            setBusy(false);
            status(error.message === "http_404" ? "Visual search is not available." : "The photo could not be uploaded. Try again.");
        });
    }

    function resize(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var image = new Image();
            image.onload = function () {
                var max = 1024;
                var width = image.naturalWidth;
                var height = image.naturalHeight;
                var scale = Math.min(1, max / Math.max(width, height));
                width = Math.max(1, Math.round(width * scale));
                height = Math.max(1, Math.round(height * scale));
                var canvas = document.createElement("canvas");
                canvas.width = width;
                canvas.height = height;
                canvas.getContext("2d").drawImage(image, 0, 0, width, height);
                URL.revokeObjectURL(url);
                var quality = 0.82;

                function attempt() {
                    canvas.toBlob(function (blob) {
                        if (!blob) {
                            reject(new Error("encode"));
                            return;
                        }
                        if (blob.size <= 200 * 1024 || quality <= 0.4) {
                            resolve(blob);
                            return;
                        }
                        quality -= 0.08;
                        attempt();
                    }, "image/jpeg", quality);
                }

                attempt();
            };
            image.onerror = function () {
                URL.revokeObjectURL(url);
                reject(new Error("decode"));
            };
            image.src = url;
        });
    }

    function handle(file) {
        if (file.type && !/^image\//.test(file.type)) {
            status("Choose an image file.");
            return;
        }
        openPanel();
        stop();
        clearResult();
        setBusy(true);
        status("Preparing the photo...");
        resize(file).then(function (blob) {
            if (blob.size > 200 * 1024) {
                setBusy(false);
                status("The photo is still too large. Try another one.");
                return;
            }
            var node = panel();
            var preview = node && node.querySelector("[data-ai-visual-preview]");
            if (preview) {
                if (state.preview) URL.revokeObjectURL(state.preview);
                state.preview = URL.createObjectURL(blob);
                preview.src = state.preview;
                preview.hidden = false;
            }
            upload(blob);
        }).catch(function () {
            setBusy(false);
            status("This image could not be read. Try another one.");
        });
    }

    function choose(camera) {
        if (!visualConsent()) {
            openPanel();
            status("Tick the photo consent box first.");
            var box = document.querySelector("[data-ai-visual-consent]");
            if (box) box.focus();
            return;
        }
        var input = document.createElement("input");
        input.type = "file";
        input.accept = "image/*";
        if (camera) input.setAttribute("capture", "environment");
        input.style.display = "none";
        input.addEventListener("change", function () {
            if (input.files && input.files[0]) handle(input.files[0]);
            input.remove();
        });
        document.body.appendChild(input);
        input.click();
    }

    function bind() {
        document.addEventListener("click", function (event) {
            var camera = event.target.closest("[data-ai-camera]");
            var gallery = event.target.closest("[data-ai-gallery]");
            if (camera) {
                event.preventDefault();
                choose(true);
                return;
            }
            if (gallery) {
                event.preventDefault();
                choose(false);
                return;
            }
            if (event.target.closest("[data-ai-cancel]") || event.target.closest("[data-ai-close]")) {
                stop();
            }
        });
    }

    window.AiVisual = { choose: choose, stop: stop };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bind);
    } else {
        bind();
    }
})();
