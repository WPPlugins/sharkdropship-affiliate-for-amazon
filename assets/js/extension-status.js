/**
 * Sharkdropship for Amazon — live Chrome extension detection.
 *
 * The Sharkdropship Chrome extension (version 3.6.2 and later) stamps a
 * marker on the <html> element of this store's wp-admin pages:
 *
 *     <html data-sharkdropship-extension="3.6.2">
 *
 * This script reads that marker and updates the "Chrome extension"
 * status card at the top of the Sharkdropship dashboard:
 *
 *   - detected  : marker present, version >= minimum version
 *   - outdated  : marker present, version <  minimum version
 *   - missing   : no marker after a short tolerance window
 *
 * Defensive by design: it never throws, never blocks the page, and if
 * anything unexpected happens the card simply stays in its initial
 * "checking" state. No data is read from the page and nothing is sent
 * anywhere.
 *
 * @package Sharkdropship_Amazon_WooCommerce
 */
(function () {
    'use strict';

    var MARKER_ATTRIBUTE = 'data-sharkdropship-extension';
    var BLOCK_ID = 'sd-ext-status';

    var DEFAULTS = {
        minVersion: '3.6.2',
        pollInterval: 200,
        timeout: 3000,
        strings: {
            checking: 'Checking this browser for the Sharkdropship Chrome extension\u2026',
            detected: 'Extension detected \u2713 \u2014 Sharkdropship extension version %s is active in this browser.',
            outdated: 'Your extension is outdated \u2014 version %s detected. Please update to version %s or later so this plugin can work with it.',
            missing: 'Extension not detected in this browser. Install it, or update it if you already have it \u2014 detection requires version 3.6.2 or later.',
            install: 'Install the Chrome extension',
            update: 'Update the Chrome extension'
        }
    };

    /**
     * Compare two dotted version strings segment by segment, numerically.
     * Returns -1 when a < b, 0 when equal, 1 when a > b.
     */
    function compareVersions(a, b) {
        var pa = String(a).split('.');
        var pb = String(b).split('.');
        var len = Math.max(pa.length, pb.length);
        for (var i = 0; i < len; i++) {
            var na = parseInt(pa[i], 10);
            var nb = parseInt(pb[i], 10);
            if (isNaN(na)) { na = 0; }
            if (isNaN(nb)) { nb = 0; }
            if (na < nb) { return -1; }
            if (na > nb) { return 1; }
        }
        return 0;
    }

    function readMarker() {
        try {
            var value = document.documentElement.getAttribute(MARKER_ATTRIBUTE);
            if (value === null || value === undefined) {
                return null;
            }
            value = String(value).replace(/^\s+|\s+$/g, '');
            return value === '' ? null : value;
        } catch (e) {
            return null;
        }
    }

    function getConfig(block) {
        var config = {
            minVersion: DEFAULTS.minVersion,
            pollInterval: DEFAULTS.pollInterval,
            timeout: DEFAULTS.timeout,
            strings: {}
        };
        var key;
        for (key in DEFAULTS.strings) {
            if (Object.prototype.hasOwnProperty.call(DEFAULTS.strings, key)) {
                config.strings[key] = DEFAULTS.strings[key];
            }
        }

        // Values localised from PHP (wp_localize_script) win when present.
        try {
            var localized = window.sharamafExtStatus;
            if (localized) {
                if (localized.minVersion) { config.minVersion = String(localized.minVersion); }
                if (localized.pollInterval) { config.pollInterval = parseInt(localized.pollInterval, 10) || config.pollInterval; }
                if (localized.timeout) { config.timeout = parseInt(localized.timeout, 10) || config.timeout; }
                if (localized.strings) {
                    for (key in localized.strings) {
                        if (Object.prototype.hasOwnProperty.call(localized.strings, key)) {
                            config.strings[key] = String(localized.strings[key]);
                        }
                    }
                }
            }
        } catch (e) { /* keep defaults */ }

        // The block's data attribute is the fallback source for the version.
        if (block) {
            try {
                var attrVersion = block.getAttribute('data-min-version');
                if (attrVersion && !(window.sharamafExtStatus && window.sharamafExtStatus.minVersion)) {
                    config.minVersion = attrVersion;
                }
            } catch (e) { /* keep default */ }
        }

        return config;
    }

    function fill(template, values) {
        var output = String(template);
        for (var i = 0; i < values.length; i++) {
            output = output.replace('%s', values[i]);
        }
        return output;
    }

    function init() {
        var block = document.getElementById(BLOCK_ID);
        if (!block) {
            return;
        }

        var config = getConfig(block);
        var messageEl = block.querySelector('.sd-ext-status-message');
        var actionsEl = block.querySelector('.sd-ext-status-actions');
        var ctaEl = block.querySelector('.sd-ext-status-cta');
        if (!messageEl) {
            return;
        }

        var resolved = false;
        var observer = null;
        var timer = null;

        function cleanup() {
            if (observer) {
                try { observer.disconnect(); } catch (e) { /* ignore */ }
                observer = null;
            }
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function render(state, version) {
            block.setAttribute('data-state', state);
            if (state === 'detected') {
                messageEl.textContent = fill(config.strings.detected, [version]);
                if (actionsEl) { actionsEl.hidden = true; }
            } else if (state === 'outdated') {
                messageEl.textContent = fill(config.strings.outdated, [version, config.minVersion]);
                if (ctaEl) { ctaEl.textContent = config.strings.update; }
                if (actionsEl) { actionsEl.hidden = false; }
            } else if (state === 'missing') {
                messageEl.textContent = config.strings.missing;
                if (ctaEl) { ctaEl.textContent = config.strings.install; }
                if (actionsEl) { actionsEl.hidden = false; }
            }
        }

        function resolve() {
            if (resolved) {
                return true;
            }
            var version = readMarker();
            if (version === null) {
                return false;
            }
            resolved = true;
            cleanup();
            render(compareVersions(version, config.minVersion) >= 0 ? 'detected' : 'outdated', version);
            return true;
        }

        // The extension stamps the marker at document_start, so in the
        // normal case it is already here and this first read resolves.
        if (resolve()) {
            return;
        }

        // Tolerance window: watch for the attribute to appear, and poll
        // as a fallback, before concluding the extension is not there.
        try {
            if (typeof window.MutationObserver === 'function') {
                observer = new window.MutationObserver(function () {
                    resolve();
                });
                observer.observe(document.documentElement, {
                    attributes: true,
                    attributeFilter: [MARKER_ATTRIBUTE]
                });
            }
        } catch (e) {
            observer = null;
        }

        var started = Date.now();
        timer = window.setInterval(function () {
            if (resolve()) {
                return;
            }
            if (Date.now() - started >= config.timeout) {
                resolved = true;
                cleanup();
                render('missing', null);
            }
        }, config.pollInterval);
    }

    function start() {
        try {
            init();
        } catch (e) {
            // Detection is a convenience only: never break the dashboard.
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
