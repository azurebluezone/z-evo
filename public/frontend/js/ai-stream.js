(function () {
    "use strict";
    if (window.AiSearch) return;

    var MODULE_TEXT = "M13_NL_PRODUCT_SEARCH";
    var MODULE_VOICE = "M14_VOICE_PRODUCT_SEARCH";
    var state = {
        es: null,
        last: null,
        startTimer: null,
        pollTimer: null,
        pollDeadline: 0,
        finished: false,
        cancelled: false,
        recognition: null,
        voiceInput: null
    };

    function panel() {
        return document.querySelector("[data-ai-root]");
    }

    function setStatus(text) {
        var node = panel();
        var target = node && node.querySelector("[data-ai-status]");
        if (target) target.textContent = text;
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

    function stopTimers() {
        window.clearTimeout(state.startTimer);
        window.clearTimeout(state.pollTimer);
        state.startTimer = null;
        state.pollTimer = null;
    }

    function closeStream() {
        if (state.es) {
            state.es.close();
            state.es = null;
        }
    }

    function resetStream() {
        closeStream();
        stopTimers();
        state.finished = false;
        state.cancelled = false;
        state.pollDeadline = 0;
    }

    function consent() {
        var box = document.querySelector("[data-ai-consent]");
        return { analytics: !!(box && box.checked), marketing: false };
    }

    function template() {
        var node = panel();
        return node && node.getAttribute("data-ai-template") === "fm" ? "fm" : "classic";
    }

    function resultUrl(data) {
        var base = data.result_url || "/ai/result/" + data.request_uid;
        return base + "?template=" + template();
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
        if (cancel) cancel.hidden = true;
    }

    function showError(message) {
        closeStream();
        stopTimers();
        setBusy(false);
        setStatus(message);
        var node = panel();
        if (!node) return;
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (retry) retry.hidden = false;
        if (cancel) cancel.hidden = true;
    }

    function render(data) {
        closeStream();
        stopTimers();
        state.finished = true;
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
        setStatus(products.length ? "Results ready." : "No exact match found.");
        if (retry) retry.hidden = true;
        if (cancel) cancel.hidden = true;
    }

    function failure(data) {
        closeStream();
        stopTimers();
        state.finished = true;
        setBusy(false);
        setStatus("The search could not finish. Try again.");
        var node = panel();
        if (!node) return;
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (retry) retry.hidden = false;
        if (cancel) cancel.hidden = true;
        if (data && data.error_code) paintChips(data);
    }

    function schedulePoll(url) {
        stopTimers();
        if (!state.pollDeadline) state.pollDeadline = Date.now() + 30000;
        if (Date.now() > state.pollDeadline) {
            showError("The response timed out. Try again.");
            return;
        }
        setStatus("Working through the catalogue...");
        state.pollTimer = window.setTimeout(function () {
            fetchResult(url);
        }, 1500);
    }

    function fetchResult(url) {
        fetch(url, {
            credentials: "same-origin",
            headers: { Accept: "application/json" }
        }).then(function (response) {
            if (!response.ok) throw new Error("http_" + response.status);
            return response.json();
        }).then(function (data) {
            if (state.cancelled) return;
            if (data.status === "done") return render(data);
            if (data.status === "failed" || data.status === "cancelled") return failure(data);
            schedulePoll(url);
        }).catch(function () {
            if (!state.cancelled) schedulePoll(url);
        });
    }

    function fallbackPoll(url) {
        closeStream();
        setStatus("Live stream unavailable. Checking the result...");
        fetchResult(url);
    }

    function connect(data) {
        resetStream();
        openPanel();
        clearResult();
        setBusy(true);
        var node = panel();
        if (node) {
            var cancel = node.querySelector("[data-ai-cancel]");
            if (cancel) cancel.hidden = false;
        }
        var url = resultUrl(data);
        state.pollDeadline = Date.now() + 30000;
        setStatus("Queued. Waiting for the assistant...");
        if (!window.EventSource) {
            fallbackPoll(url);
            return;
        }
        var source = new EventSource(data.stream_url);
        state.es = source;
        state.startTimer = window.setTimeout(function () {
            if (!state.finished && !state.cancelled) fallbackPoll(url);
        }, 15000);
        source.addEventListener("start", function () {
            window.clearTimeout(state.startTimer);
            setStatus("Searching the live catalogue...");
        });
        source.addEventListener("token", function () {
            setStatus("Reading the catalogue...");
        });
        source.addEventListener("done", function () {
            source.close();
            state.es = null;
            window.clearTimeout(state.startTimer);
            setStatus("Preparing product cards...");
            fetchResult(url);
        });
        source.onerror = function () {
            if (!state.finished && !state.cancelled) fallbackPoll(url);
        };
    }

    function send(url, body) {
        resetStream();
        openPanel();
        clearResult();
        setBusy(true);
        state.last = { url: url, body: body };
        var node = panel();
        if (node) {
            var cancel = node.querySelector("[data-ai-cancel]");
            if (cancel) cancel.hidden = false;
        }
        setStatus("Sending...");
        fetch(url, {
            method: "POST",
            credentials: "same-origin",
            headers: { "Content-Type": "application/json", Accept: "application/json" },
            body: JSON.stringify(body)
        }).then(function (response) {
            if (!response.ok) throw new Error("http_" + response.status);
            return response.json();
        }).then(function (data) {
            if (!state.cancelled) connect(data);
        }).catch(function (error) {
            if (state.cancelled) return;
            showError(error.message === "http_404" ? "AI search is not available." : "The request could not be sent. Try again.");
        });
    }

    function inputFor(trigger) {
        var form = trigger && trigger.closest("form");
        if (!form) return null;
        return form.querySelector('input[name="search"], input[name="q"], input[type="search"]');
    }

    function searchText(trigger) {
        var input = inputFor(trigger);
        if (!input) return;
        var value = (input.value || "").trim();
        if (!value) {
            openPanel();
            setStatus("Type what you need first.");
            input.focus();
            return;
        }
        send("/ai/text", { query: value, module: MODULE_TEXT, consent: consent() });
    }

    function openVoice(trigger) {
        var dialog = document.querySelector("[data-ai-voice-panel]");
        if (!dialog) return;
        state.voiceInput = inputFor(trigger);
        dialog.hidden = false;
        var transcript = dialog.querySelector("[data-ai-transcript]");
        var status = dialog.querySelector("[data-ai-voice-status]");
        var value = state.voiceInput ? state.voiceInput.value : "";
        if (transcript) transcript.value = value || "";
        if (status) status.textContent = "Press Start listening, speak, then edit the transcript.";
        if (transcript) window.setTimeout(function () { transcript.focus(); }, 50);
    }

    function closeVoice() {
        var dialog = document.querySelector("[data-ai-voice-panel]");
        if (dialog) dialog.hidden = true;
        if (state.recognition) {
            try { state.recognition.stop(); } catch (error) {}
            state.recognition = null;
        }
    }

    function startVoice() {
        var dialog = document.querySelector("[data-ai-voice-panel]");
        if (!dialog) return;
        var status = dialog.querySelector("[data-ai-voice-status]");
        var transcript = dialog.querySelector("[data-ai-transcript]");
        var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!Recognition) {
            if (status) status.textContent = "Voice is not available in this browser. Type the transcript instead.";
            if (transcript) transcript.focus();
            return;
        }
        if (state.recognition) {
            try { state.recognition.stop(); } catch (error) {}
            state.recognition = null;
        }
        var recognition = new Recognition();
        state.recognition = recognition;
        recognition.lang = document.documentElement.lang || "en-US";
        recognition.interimResults = true;
        recognition.continuous = false;
        if (status) status.textContent = "Listening...";
        recognition.onresult = function (event) {
            var text = "";
            for (var i = event.resultIndex; i < event.results.length; i++) {
                text += event.results[i][0].transcript;
            }
            if (transcript) transcript.value = text;
        };
        recognition.onerror = function () {
            if (status) status.textContent = "Could not hear that. Try again or type the transcript.";
        };
        recognition.onend = function () {
            if (status) status.textContent = "Transcript ready. Edit it, then press Search.";
            state.recognition = null;
        };
        try {
            recognition.start();
        } catch (error) {
            if (status) status.textContent = "Voice could not start. Type the transcript instead.";
        }
    }

    function submitVoice() {
        var dialog = document.querySelector("[data-ai-voice-panel]");
        if (!dialog) return;
        var transcript = dialog.querySelector("[data-ai-transcript]");
        var status = dialog.querySelector("[data-ai-voice-status]");
        var value = transcript && transcript.value ? transcript.value.trim() : "";
        if (!value) {
            if (status) status.textContent = "Say or type what you need first.";
            if (transcript) transcript.focus();
            return;
        }
        if (state.voiceInput) state.voiceInput.value = value;
        closeVoice();
        send("/ai/voice", { transcript: value, module: MODULE_VOICE, consent: consent() });
    }

    function cancelSearch() {
        state.cancelled = true;
        closeStream();
        stopTimers();
        setBusy(false);
        setStatus("Cancelled.");
        var node = panel();
        if (!node) return;
        var retry = node.querySelector("[data-ai-retry]");
        var cancel = node.querySelector("[data-ai-cancel]");
        if (retry) retry.hidden = false;
        if (cancel) cancel.hidden = true;
    }

    function retry() {
        if (!state.last) return;
        send(state.last.url, state.last.body);
    }

    function closePanel() {
        closeVoice();
        closeStream();
        stopTimers();
        var node = panel();
        if (node) node.hidden = true;
    }

    function bind() {
        var node = panel();
        if (!node) return;
        node.addEventListener("click", function (event) {
            if (event.target.closest("[data-ai-close]")) return closePanel();
            if (event.target.closest("[data-ai-cancel]")) return cancelSearch();
            if (event.target.closest("[data-ai-retry]")) return retry();
        });
        var dialog = document.querySelector("[data-ai-voice-panel]");
        if (dialog) {
            dialog.addEventListener("click", function (event) {
                if (event.target.closest("[data-ai-voice-start]")) return startVoice();
                if (event.target.closest("[data-ai-voice-submit]")) return submitVoice();
                if (event.target.closest("[data-ai-voice-close]")) return closeVoice();
            });
        }
        document.addEventListener("click", function (event) {
            var text = event.target.closest("[data-ai-text]");
            if (text) {
                event.preventDefault();
                return searchText(text);
            }
            var voice = event.target.closest("[data-ai-voice]");
            if (voice) {
                event.preventDefault();
                return openVoice(voice);
            }
        });
        document.addEventListener("keydown", function (event) {
            if (event.key !== "Escape") return;
            var voiceDialog = document.querySelector("[data-ai-voice-panel]");
            if (voiceDialog && !voiceDialog.hidden) {
                closeVoice();
                return;
            }
            if (node && !node.hidden) closePanel();
        });
    }

    window.AiSearch = { openVoice: openVoice, search: searchText, close: closePanel, state: function () { return state; } };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", bind);
    } else {
        bind();
    }
})();
