/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * The Meta pixel consent signal, loaded through the isolating loader with a fake window, document, signal
 * registry, consent reader and logger. Gated: the command it tells a pixel that is on the page at each call, that it
 * does nothing and adds nothing while there is none, and that the pixel's own snippet, run afterwards, still
 * installs itself and loads its library. Adapt: the queue function and the library's script exist before the
 * store's snippet runs, the queue holds the consent ahead of the snippet's `init`, and a pixel defined earlier is
 * left alone. Both: the settings it refuses.
 */
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    consentView,
    fixedReader,
    POLICY,
    recordingDocument,
    recordingLogger,
    recordingRegistry
} from './fakes/extension.mjs';
import { loadPart } from './load-part.mjs';

const SETTINGS = Object.freeze({ mode: 'gated', category: 'marketing' });
const LIBRARY = 'https://connect.facebook.net/en_US/fbevents.js';
const ADAPT = Object.freeze({ mode: 'adapt', category: 'marketing', library: LIBRARY });

/**
 * @typedef {object} SignallingOptions
 * @property {unknown} [settings] the part's slice; the shipped settings when not given
 * @property {Record<string, unknown>} [win] the page's window
 * @property {Record<string, unknown>} [doc] the page's document
 */

/**
 * Makes the part over fresh fakes
 *
 * @param {SignallingOptions} [options]
 */
function signalling(options = {}) {
    const logger = recordingLogger();
    const registry = recordingRegistry();
    const win = options.win ?? {};
    loadPart('signal-meta')({
        settings: 'settings' in options ? options.settings : SETTINGS,
        signals: registry,
        consent: fixedReader(consentView(['necessary', 'marketing'])),
        policy: POLICY,
        logger: logger,
        win: win,
        doc: options.doc ?? {}
    });

    return { logger: logger, registry: registry, win: win };
}

/**
 * The one signal the part registered
 *
 * @param {{registered: Signal[]}} registry
 * @returns {Signal}
 */
function only(registry) {
    assert.equal(registry.registered.length, 1);
    const signal = registry.registered[0];
    assert.ok(signal !== undefined);

    return signal;
}

/**
 * A pixel's function that records each call's arguments
 *
 * @returns {{calls: unknown[][], fbq: (...command: unknown[]) => void}}
 */
function recordingPixel() {
    /** @type {unknown[][]} */
    const calls = [];

    return {
        calls: calls,
        fbq: function () {
            calls.push(Array.from(arguments));
        }
    };
}

/**
 * The pixel's own snippet as the pixel's documentation prints it, with the script insertion handed to a callback:
 * it returns at once when `fbq` is there, otherwise it creates the queue function and inserts the library's script
 *
 * @param {Record<string, unknown>} f the page's window
 * @param {(source: string) => void} insert
 * @returns {boolean} whether it went on to create the queue and load the library
 */
function snippet(f, insert) {
    if (f['fbq']) {
        return false;
    }
    /** @type {((...command: unknown[]) => void) & {callMethod?: (...command: unknown[]) => void, queue?: unknown[]}} */
    const n = f['fbq'] = function () {
        if (n.callMethod) {
            n.callMethod.apply(n, Array.from(arguments));
        } else {
            n.queue?.push(arguments);
        }
    };
    if (!f['_fbq']) {
        f['_fbq'] = n;
    }
    n.queue = [];
    insert('https://connect.facebook.net/en_US/fbevents.js');

    return true;
}

describe('without a pixel on the page', function () {
    it('does nothing at the default or at an update, and adds nothing to the window', function () {
        const page = signalling({ win: { location: 'kept' } });
        const before = Object.getOwnPropertyNames(page.win);
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        signal.onUpdate(consentView(['necessary', 'marketing']));
        signal.onUpdate(consentView(['necessary']));

        assert.deepEqual(Object.getOwnPropertyNames(page.win), before);
        assert.deepEqual(page.win, { location: 'kept' });
        assert.deepEqual(page.logger.lines, []);
    });

    it('registers one signal, coded meta, and creates no global when the factory runs', function () {
        const page = signalling();

        assert.equal(only(page.registry).code, 'meta');
        assert.deepEqual(Object.getOwnPropertyNames(page.win), []);
    });

    it('creates no element and loads nothing in the document', function () {
        const document = recordingDocument();
        const page = signalling({ doc: document.doc });
        only(page.registry).onDefault(consentView(['necessary'], false));

        assert.deepEqual(document.created, []);
        assert.deepEqual(document.inserted, []);
    });
});

describe('with a pixel on the page', function () {
    it('revokes at the default when the mapped category is not allowed', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq } });
        only(page.registry).onDefault(consentView(['necessary'], false));

        assert.deepEqual(pixel.calls, [['consent', 'revoke']]);
    });

    it('grants at the default when the model\'s default allows the mapped category', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq } });
        only(page.registry).onDefault(consentView(['necessary', 'marketing'], false));

        assert.deepEqual(pixel.calls, [['consent', 'grant']]);
    });

    it('tells the same command again at each update, for the view it is handed', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq } });
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        signal.onUpdate(consentView(['necessary', 'marketing']));
        signal.onUpdate(consentView(['necessary']));

        assert.deepEqual(pixel.calls, [['consent', 'revoke'], ['consent', 'grant'], ['consent', 'revoke']]);
    });

    it('follows the category the store mapped, not a fixed one', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq }, settings: { mode: 'gated', category: 'statistics' } });
        const signal = only(page.registry);
        signal.onUpdate(consentView(['necessary', 'marketing']));
        signal.onUpdate(consentView(['necessary', 'statistics']));

        assert.deepEqual(pixel.calls, [['consent', 'revoke'], ['consent', 'grant']]);
    });

    it('revokes for a category the store does not have, at the default and at an update', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq }, settings: { mode: 'gated', category: 'removed' } });
        const signal = only(page.registry);
        const all = ['necessary', 'preferences', 'statistics', 'marketing'];
        signal.onDefault(consentView(all, false));
        signal.onUpdate(consentView(all));

        assert.deepEqual(pixel.calls, [['consent', 'revoke'], ['consent', 'revoke']]);
    });

    it('is called with the command only, and nothing is added to the window or logged', function () {
        const pixel = recordingPixel();
        const page = signalling({ win: { fbq: pixel.fbq } });
        only(page.registry).onUpdate(consentView(['necessary', 'marketing']));

        assert.deepEqual(Object.getOwnPropertyNames(page.win), ['fbq']);
        assert.equal(page.win['fbq'], pixel.fbq);
        assert.deepEqual(page.logger.lines, []);
    });

    it('is read at each call: a pixel that appears after the factory is told from then on', function () {
        const page = signalling();
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        const pixel = recordingPixel();
        page.win['fbq'] = pixel.fbq;
        signal.onUpdate(consentView(['necessary', 'marketing']));

        assert.deepEqual(pixel.calls, [['consent', 'grant']]);
    });

    it('is read at each call: a pixel the page replaced is the one told', function () {
        const first = recordingPixel();
        const page = signalling({ win: { fbq: first.fbq } });
        const signal = only(page.registry);
        signal.onUpdate(consentView(['necessary']));
        const second = recordingPixel();
        page.win['fbq'] = second.fbq;
        signal.onUpdate(consentView(['necessary', 'marketing']));

        assert.deepEqual(first.calls, [['consent', 'revoke']]);
        assert.deepEqual(second.calls, [['consent', 'grant']]);
    });
});

describe('the pixel\'s own snippet, run after the part', function () {
    it('still installs its own function and reaches its script insertion', function () {
        const page = signalling();
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        /** @type {string[]} */
        const inserted = [];

        assert.equal(snippet(page.win, function (source) {
            inserted.push(source);
        }), true);

        assert.equal(typeof page.win['fbq'], 'function');
        assert.equal(page.win['_fbq'], page.win['fbq']);
        assert.deepEqual(inserted, ['https://connect.facebook.net/en_US/fbevents.js']);
    });

    it('is then told by the part, through the function the snippet installed', function () {
        const page = signalling();
        const signal = only(page.registry);
        snippet(page.win, function () {});
        signal.onUpdate(consentView(['necessary', 'marketing']));
        const pixel = page.win['fbq'];
        assert.ok(typeof pixel === 'function');
        /** @type {unknown} */
        const queue = Reflect.get(pixel, 'queue');
        assert.ok(Array.isArray(queue));
        /** @type {ArrayLike<unknown>[]} */
        const calls = queue;

        assert.deepEqual(Array.from(calls, function (call) {
            return Array.from(call);
        }), [['consent', 'grant']]);
    });
});

/**
 * The page's pixel function, which a test calls the way the store's own scripts do
 *
 * @param {Record<string, unknown>} win
 * @returns {Function}
 */
function pixelOf(win) {
    const pixel = win['fbq'];
    assert.ok(typeof pixel === 'function', 'a function is under fbq');

    return pixel;
}

/**
 * The commands waiting in the queue of the page's pixel function, each as a list
 *
 * @param {Record<string, unknown>} win
 * @returns {unknown[][]}
 */
function queued(win) {
    /** @type {unknown} */
    const queue = Reflect.get(pixelOf(win), 'queue');
    assert.ok(Array.isArray(queue), 'the pixel function has a queue');
    /** @type {ArrayLike<unknown>[]} */
    const calls = queue;

    return Array.from(calls, function (call) {
        return Array.from(call);
    });
}

/**
 * The store's snippet with its own commands, as the pixel's documentation prints it: answers whether the snippet
 * went on to load the library itself
 *
 * @param {Record<string, unknown>} win
 * @param {string[]} inserted
 * @returns {boolean}
 */
function storeSnippet(win, inserted) {
    const loaded = snippet(win, function (source) {
        inserted.push(source);
    });
    Reflect.apply(pixelOf(win), undefined, ['init', '123456789']);
    Reflect.apply(pixelOf(win), undefined, ['track', 'PageView']);

    return loaded;
}

/**
 * The position of the first command of this name in a queue, and -1 when there is none
 *
 * @param {unknown[][]} commands
 * @param {string} name
 * @returns {number}
 */
function positionOf(commands, name) {
    return commands.findIndex(function (command) {
        return command[0] === name;
    });
}

/**
 * The value of the last `consent` command before a position
 *
 * @param {unknown[][]} commands
 * @param {number} before
 * @returns {unknown}
 */
function consentBefore(commands, before) {
    const told = commands.slice(0, before).filter(function (command) {
        return command[0] === 'consent';
    });

    return told.length === 0 ? undefined : told[told.length - 1]?.[1];
}

describe('adapt: the pixel loads at once and is told the consent', function () {
    it('defines the queue function and requests the library before the store\'s snippet runs', function () {
        const document = recordingDocument();
        const page = signalling({ settings: ADAPT, doc: document.doc });
        const pixel = pixelOf(page.win);

        assert.equal(page.win['_fbq'], pixel);
        assert.equal(Reflect.get(pixel, 'push'), pixel);
        assert.equal(Reflect.get(pixel, 'loaded'), true);
        assert.equal(Reflect.get(pixel, 'version'), '2.0');
        assert.deepEqual(document.created, ['script']);
        assert.equal(document.inserted.length, 1);
        assert.deepEqual(document.inserted[0]?.script, { async: true, src: LIBRARY });
        assert.equal(document.inserted[0]?.before, document.first);
        assert.deepEqual(Object.getOwnPropertyNames(page.win).sort(), ['_fbq', 'fbq']);
        assert.deepEqual(page.logger.lines, []);
    });

    it('loads the library from the address of the slice', function () {
        const document = recordingDocument();
        const address = 'https://cdn.shop.example/meta/fbevents.js?v=2';
        signalling({ settings: { mode: 'adapt', category: 'marketing', library: address }, doc: document.doc });

        assert.equal(document.inserted[0]?.script['src'], address);
    });

    it('makes the store\'s snippet return early, without a second library request', function () {
        const document = recordingDocument();
        const page = signalling({ settings: ADAPT, doc: document.doc });
        const pixel = pixelOf(page.win);
        /** @type {string[]} */
        const inserted = [];

        assert.equal(storeSnippet(page.win, inserted), false);
        assert.deepEqual(inserted, []);
        assert.equal(page.win['fbq'], pixel);
        assert.equal(document.inserted.length, 1);
    });

    it('queues consent revoke ahead of the store\'s init', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });
        only(page.registry).onDefault(consentView(['necessary'], false));
        storeSnippet(page.win, []);
        const commands = queued(page.win);
        const init = positionOf(commands, 'init');

        assert.ok(init > 0, 'the store\'s init is queued');
        assert.equal(positionOf(commands, 'consent'), 0, 'consent is the first command');
        assert.equal(consentBefore(commands, init), 'revoke');
        assert.deepEqual(commands.slice(init), [['init', '123456789'], ['track', 'PageView']]);
    });

    it('is revoked from the moment it is defined, before the runtime tells any consent', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });

        assert.deepEqual(queued(page.win), [['consent', 'revoke']]);
    });

    it('holds grant ahead of init when the stored consent already allows the mapped category', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        signal.onUpdate(consentView(['necessary', 'marketing']));
        storeSnippet(page.win, []);
        const commands = queued(page.win);

        assert.equal(consentBefore(commands, positionOf(commands, 'init')), 'grant');
    });

    it('holds grant ahead of init when the model\'s default already allows the mapped category', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });
        only(page.registry).onDefault(consentView(['necessary', 'marketing'], false));
        storeSnippet(page.win, []);
        const commands = queued(page.win);

        assert.equal(consentBefore(commands, positionOf(commands, 'init')), 'grant');
    });

    it('tells grant when the visitor allows the category later, and revoke when it is withdrawn', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        storeSnippet(page.win, []);
        signal.onUpdate(consentView(['necessary', 'marketing']));
        signal.onUpdate(consentView(['necessary']));

        assert.deepEqual(queued(page.win).slice(-2), [['consent', 'grant'], ['consent', 'revoke']]);
    });

    it('follows the category the store mapped', function () {
        const settings = { mode: 'adapt', category: 'statistics', library: LIBRARY };
        const page = signalling({ settings: settings, doc: recordingDocument().doc });
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary', 'marketing'], false));
        signal.onUpdate(consentView(['necessary', 'statistics']));

        assert.deepEqual(queued(page.win), [['consent', 'revoke'], ['consent', 'revoke'], ['consent', 'grant']]);
    });

    it('hands every call to the library once the library has taken the function over', function () {
        const page = signalling({ settings: ADAPT, doc: recordingDocument().doc });
        const library = recordingPixel();
        Reflect.set(pixelOf(page.win), 'callMethod', library.fbq);
        only(page.registry).onUpdate(consentView(['necessary', 'marketing']));
        Reflect.apply(pixelOf(page.win), undefined, ['track', 'Lead']);

        assert.deepEqual(library.calls, [['consent', 'grant'], ['track', 'Lead']]);
        assert.deepEqual(queued(page.win), [['consent', 'revoke']]);
    });

    it('keeps a value already under _fbq, as the pixel\'s base code does', function () {
        const earlier = { kept: true };
        const page = signalling({ settings: ADAPT, win: { _fbq: earlier }, doc: recordingDocument().doc });

        assert.equal(page.win['_fbq'], earlier);
        assert.equal(typeof page.win['fbq'], 'function');
    });
});

describe('adapt with a pixel function defined earlier in the head', function () {
    it('defines and loads nothing, and only tells the consent', function () {
        const pixel = recordingPixel();
        const document = recordingDocument();
        const page = signalling({ settings: ADAPT, win: { fbq: pixel.fbq }, doc: document.doc });
        const signal = only(page.registry);
        signal.onDefault(consentView(['necessary'], false));
        signal.onUpdate(consentView(['necessary', 'marketing']));

        assert.deepEqual(page.win, { fbq: pixel.fbq });
        assert.deepEqual(document.created, []);
        assert.deepEqual(document.inserted, []);
        assert.deepEqual(pixel.calls, [['consent', 'revoke'], ['consent', 'grant']]);
        assert.deepEqual(page.logger.lines, []);
    });

    it('leaves any other value under fbq alone too, and loads nothing', function () {
        const document = recordingDocument();
        const page = signalling({ settings: ADAPT, win: { fbq: { queue: [] } }, doc: document.doc });
        only(page.registry).onDefault(consentView(['necessary'], false));

        assert.deepEqual(page.win, { fbq: { queue: [] } });
        assert.deepEqual(document.created, []);
    });
});

describe('adapt in a document that cannot take the library\'s script', function () {
    /** @type {[string, Record<string, unknown>][]} */
    const DOCUMENTS = [
        ['no element factory', { getElementsByTagName: recordingDocument().doc['getElementsByTagName'] }],
        ['no script to insert before', { createElement: recordingDocument().doc['createElement'] }],
        ['an insertion that throws', {
            createElement: function () {
                return {};
            },
            getElementsByTagName: function () {
                return [{
                    parentNode: {
                        insertBefore: function () {
                            throw new Error('refused');
                        }
                    }
                }];
            }
        }]
    ];

    DOCUMENTS.forEach(function (entry) {
        it('keeps the queue function, so the pixel stays off, logs one line and still signals, for '
            + entry[0], function () {
            const page = signalling({ settings: ADAPT, doc: entry[1] });
            only(page.registry).onDefault(consentView(['necessary', 'marketing'], false));
            /** @type {string[]} */
            const inserted = [];

            assert.equal(storeSnippet(page.win, inserted), false, 'the store\'s snippet returns early');
            assert.deepEqual(inserted, []);
            assert.equal(page.logger.lines.length, 1);
            assert.equal(page.logger.lines[0]?.[0], 'warn');
            assert.deepEqual(queued(page.win).slice(0, 2), [['consent', 'revoke'], ['consent', 'grant']]);
        });
    });
});

describe('a value under fbq that is not a function', function () {
    [['a string', 'broken'], ['an object', { queue: [] }], ['a number', 3], ['null', null]].forEach(function (entry) {
        it('is left alone, silently, for ' + entry[0], function () {
            const page = signalling({ win: { fbq: entry[1] } });
            const signal = only(page.registry);

            assert.doesNotThrow(function () {
                signal.onDefault(consentView(['necessary'], false));
                signal.onUpdate(consentView(['necessary', 'marketing']));
            });
            assert.deepEqual(page.win, { fbq: entry[1] });
            assert.deepEqual(page.logger.lines, []);
        });
    });
});

describe('settings that are not exactly the slice the server prints', function () {
    /** @type {[string, unknown][]} */
    const MALFORMED = [
        ['no settings', undefined],
        ['null', null],
        ['a list', [SETTINGS]],
        ['a string', 'marketing'],
        ['an empty slice', {}],
        ['a field of another name', { categories: 'marketing' }],
        ['no mode', { category: 'marketing' }],
        ['a mode of another name', { category: 'marketing', mode: 'advanced' }],
        ['a mode that is not a string', { category: 'marketing', mode: 1 }],
        ['a mode inherited from the object prototype', { category: 'marketing', mode: 'toString' }],
        ['gated with an extra field', { mode: 'gated', category: 'marketing', library: LIBRARY }],
        ['adapt without its library', { mode: 'adapt', category: 'marketing' }],
        ['adapt with an extra field', { mode: 'adapt', category: 'marketing', library: LIBRARY, id: '1' }],
        ['adapt with an address that is not https', { mode: 'adapt', category: 'marketing', library: 'http://x.example/a.js' }],
        ['adapt with a relative address', { mode: 'adapt', category: 'marketing', library: '/fbevents.js' }],
        ['adapt with a quote in the address', { mode: 'adapt', category: 'marketing', library: LIBRARY + '"' }],
        ['adapt with a space in the address', { mode: 'adapt', category: 'marketing', library: LIBRARY + ' x' }],
        ['adapt with an address that is not a string', { mode: 'adapt', category: 'marketing', library: 1 }],
        ['adapt without a category', { mode: 'adapt', library: LIBRARY, categories: 'marketing' }],
        ['an empty category code', { mode: 'gated', category: '' }],
        ['a category that is not a string', { mode: 'gated', category: 4 }],
        ['a category that is a list', { mode: 'gated', category: ['marketing'] }],
        ['a category that is null', { mode: 'gated', category: null }],
        ['an empty category code under adapt', { mode: 'adapt', category: '', library: LIBRARY }]
    ];

    MALFORMED.forEach(function (entry) {
        it('registers nothing, logs one line and leaves the page alone for ' + entry[0], function () {
            const pixel = recordingPixel();
            const document = recordingDocument();
            const page = signalling({ settings: entry[1], win: { fbq: pixel.fbq }, doc: document.doc });
            const empty = signalling({ settings: entry[1], doc: document.doc });

            assert.equal(page.registry.registered.length, 0);
            assert.deepEqual(page.win, { fbq: pixel.fbq });
            assert.deepEqual(pixel.calls, []);
            assert.deepEqual(empty.win, {});
            assert.deepEqual(document.created, []);
            assert.equal(page.logger.lines.length, 1);
            assert.equal(page.logger.lines[0]?.[0], 'warn');
        });
    });

    it('accepts any non-empty category code, as the store spells it', function () {
        ['marketing', 'my-category', 'x'].forEach(function (code) {
            const gated = signalling({ settings: { mode: 'gated', category: code } });
            const adapted = signalling({ settings: { mode: 'adapt', category: code, library: LIBRARY } });

            assert.equal(gated.registry.registered.length, 1, code);
            assert.equal(adapted.registry.registered.length, 1, code);
        });
    });

    it('accepts the keys in any order', function () {
        const page = signalling({ settings: { library: LIBRARY, category: 'marketing', mode: 'adapt' } });

        assert.equal(page.registry.registered.length, 1);
    });
});
