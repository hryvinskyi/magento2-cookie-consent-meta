/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * Meta pixel consent: tells a pixel that is on the page the consent in force with its `consent` command, `grant`
 * when the consent allows the category the store mapped to the pixel and `revoke` when it does not; a category the
 * store does not have is never allowed, so it revokes. `window.fbq` is read at every call, and nothing is done
 * while it is not a function.
 *
 * The slice names one of two modes, each with exactly its own keys:
 * - `gated` (`mode`, `category`): blocking rules hold the pixel back until its category is allowed, so there is
 *   nothing to tell before it is there. The part creates no global: the pixel's own snippet returns at once when
 *   `window.fbq` exists, before it loads its library, so a function put there ahead of it would keep the pixel
 *   from ever loading.
 * - `adapt` (`mode`, `category`, `library`): the part does what the pixel's base code does, in the same order and
 *   ahead of the store's snippet. It defines the pixel's queue function under the pixel's own names, `fbq` and its
 *   alias `_fbq` (the library reports two different functions under them as a conflict), queues `consent revoke`
 *   at once, so that a runtime that stops before it tells the consent leaves the pixel holding everything, and
 *   inserts the library's script. The runtime then tells the default and the stored consent while it boots,
 *   before any later script of the head runs, so the queue holds the consent ahead of the `init` the store's
 *   snippet adds; the snippet finds the function and returns early, which is harmless now that the library is
 *   loading. When a value is already under `fbq` (another module's, or a hand-written snippet earlier in the head)
 *   the part defines and loads nothing, and only tells the consent.
 *
 * Settings that are not exactly one mode's keys register nothing and log one line. A document the library's script
 * cannot be inserted into logs one line and keeps the queue function: the store's snippet then returns early and
 * the pixel stays off, rather than running before it is told the consent.
 */
parts['signal-meta'] = function (deps) {
    'use strict';

    const win = deps.win;
    const doc = deps.doc;

    /** An absolute `https` address with nothing that could leave an attribute or a string */
    const ADDRESS = /^https:\/\/[^\s"'<>\\]+$/;

    /**
     * @typedef {'gated' | 'adapt'} MetaMode
     */

    /**
     * @param {unknown} value
     * @returns {value is object}
     */
    function isObject(value) {
        return (typeof value === 'object' || typeof value === 'function') && value !== null;
    }

    /**
     * Whether the slice has exactly these keys, in any order
     *
     * @param {object} slice
     * @param {readonly string[]} keys
     * @returns {boolean}
     */
    function hasExactly(slice, keys) {
        const own = Object.keys(slice);

        return own.length === keys.length && keys.every(function (key) {
            return own.indexOf(key) !== -1;
        });
    }

    /**
     * Inserts the library's script before the document's first script, as the pixel's base code does; false when
     * the document cannot do it
     *
     * @param {string} address
     * @returns {boolean}
     */
    function insertLibrary(address) {
        /** @type {unknown} */
        const create = Reflect.get(doc, 'createElement');
        /** @type {unknown} */
        const find = Reflect.get(doc, 'getElementsByTagName');
        if (typeof create !== 'function' || typeof find !== 'function') {
            return false;
        }
        /** @type {unknown} */
        const scripts = Reflect.apply(find, doc, ['script']);
        /** @type {unknown} */
        const first = isObject(scripts) ? Reflect.get(scripts, 0) : undefined;
        /** @type {unknown} */
        const parent = isObject(first) ? Reflect.get(first, 'parentNode') : undefined;
        /** @type {unknown} */
        const insert = isObject(parent) ? Reflect.get(parent, 'insertBefore') : undefined;
        if (typeof insert !== 'function') {
            return false;
        }
        /** @type {unknown} */
        const script = Reflect.apply(create, doc, ['script']);
        if (!isObject(script)) {
            return false;
        }
        Reflect.set(script, 'async', true);
        Reflect.set(script, 'src', address);
        Reflect.apply(insert, parent, [script, first]);

        return true;
    }

    /**
     * Defines the pixel's queue function as the base code does: calls wait in its `queue` until the library sets
     * `callMethod`, then go to it; the function starts revoked
     *
     * @returns {void}
     */
    function defineQueue() {
        /**
         * @param {...unknown} command
         * @returns {void}
         */
        const pixel = function (...command) {
            /** @type {unknown} */
            const method = Reflect.get(pixel, 'callMethod');
            if (typeof method === 'function') {
                Reflect.apply(method, pixel, command);

                return;
            }
            /** @type {unknown} */
            const queue = Reflect.get(pixel, 'queue');
            if (Array.isArray(queue)) {
                queue.push(command);
            }
        };
        Reflect.set(pixel, 'push', pixel);
        Reflect.set(pixel, 'loaded', true);
        Reflect.set(pixel, 'version', '2.0');
        Reflect.set(pixel, 'queue', []);
        Reflect.set(win, 'fbq', pixel);
        if (!Reflect.get(win, '_fbq')) {
            Reflect.set(win, '_fbq', pixel);
        }
        pixel('consent', 'revoke');
    }

    /**
     * Loads the pixel ahead of the store's snippet, unless something is under `fbq` already
     *
     * @param {string} address
     * @returns {void}
     */
    function adapt(address) {
        if (Reflect.get(win, 'fbq')) {
            return;
        }
        defineQueue();
        try {
            if (!insertLibrary(address)) {
                deps.logger.warn('The Meta pixel stays off: the document cannot insert its library\'s script');
            }
        } catch (error) {
            deps.logger.warn('The Meta pixel stays off: inserting its library\'s script failed', error);
        }
    }

    /**
     * For each mode, what its slice starts once it is exactly that mode's keys, or null when it is not
     *
     * @type {Readonly<Record<MetaMode, (slice: object) => (() => void) | null>>}
     */
    const MODES = Object.freeze({
        gated: function (slice) {
            return hasExactly(slice, ['mode', 'category']) ? function () {} : null;
        },
        adapt: function (slice) {
            /** @type {unknown} */
            const library = Reflect.get(slice, 'library');

            return hasExactly(slice, ['mode', 'category', 'library'])
                && typeof library === 'string' && ADDRESS.test(library)
                ? function () {
                    adapt(library);
                }
                : null;
        }
    });

    /**
     * @param {unknown} value
     * @returns {value is MetaMode}
     */
    function isMode(value) {
        return typeof value === 'string' && Object.prototype.hasOwnProperty.call(MODES, value);
    }

    /** @type {unknown} */
    const given = deps.settings;
    const slice = typeof given === 'object' && given !== null && !Array.isArray(given) ? given : null;
    /** @type {unknown} */
    const mode = slice === null ? undefined : Reflect.get(slice, 'mode');
    /** @type {unknown} */
    const category = slice === null ? undefined : Reflect.get(slice, 'category');
    const start = slice !== null && isMode(mode) ? MODES[mode](slice) : null;

    if (start === null || typeof category !== 'string' || category === '') {
        deps.logger.warn('Meta pixel consent is off: its settings are not {mode, category} with the mode\'s keys');

        return;
    }

    /**
     * @param {ConsentView} consent
     * @returns {void}
     */
    const tell = function (consent) {
        /** @type {unknown} */
        const pixel = Reflect.get(win, 'fbq');
        if (typeof pixel === 'function') {
            Reflect.apply(pixel, undefined, ['consent', consent.allowed.includes(category) ? 'grant' : 'revoke']);
        }
    };

    start();
    deps.signals.register({ code: 'meta', onDefault: tell, onUpdate: tell });
};
