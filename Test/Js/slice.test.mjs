/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */
// @ts-check

/*
 * The slices the server prints, as the shared slice vectors pin them, handed to the real part in its isolating
 * loader: the part accepts every one — it registers its signal and logs nothing — and it tells a pixel on the page
 * `grant` while the consent allows the slice's category and `revoke` while it does not. A slice that loads the pixel
 * with the page makes the part, on a page without a pixel, request the library from the slice's address.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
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

const VECTORS = new URL('../_vectors/slice.json', import.meta.url);

/**
 * @typedef {object} SliceCase
 * @property {string} name
 * @property {Readonly<Record<string, unknown>>} slice
 */

/**
 * @param {unknown} value
 * @returns {value is Readonly<Record<string, unknown>>}
 */
function isRecord(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/**
 * The cases of the vector file, each with its name and its slice
 *
 * @returns {SliceCase[]}
 */
function sliceCases() {
    /** @type {unknown} */
    const vectors = JSON.parse(readFileSync(VECTORS, 'utf8'));
    assert.ok(isRecord(vectors), 'the slice vectors are an object');
    const cases = vectors['cases'];
    assert.ok(Array.isArray(cases) && cases.length > 0, 'the slice vectors hold cases');

    return cases.map(function (/** @type {unknown} */ entry) {
        assert.ok(isRecord(entry), 'a slice vector is an object');
        const name = entry['name'];
        const slice = entry['slice'];
        assert.ok(typeof name === 'string', 'a slice vector has a name');
        assert.ok(isRecord(slice), 'a slice vector has a slice');

        return { name: name, slice: slice };
    });
}

describe('the slices the server prints', function () {
    sliceCases().forEach(function (entry) {
        it('are accepted by the part: ' + entry.name, function () {
            const logger = recordingLogger();
            const registry = recordingRegistry();
            /** @type {unknown[][]} */
            const commands = [];
            /** @type {Record<string, unknown>} */
            const win = {
                fbq: function () {
                    commands.push(Array.from(arguments));
                }
            };

            loadPart('signal-meta')({
                settings: entry.slice,
                signals: registry,
                consent: fixedReader(consentView(['necessary'], false)),
                policy: POLICY,
                logger: logger,
                win: win,
                doc: {}
            });

            assert.equal(registry.registered.length, 1, 'the part registers its signal');
            assert.deepEqual(logger.lines, [], 'the part logs nothing');

            const signal = registry.registered[0];
            assert.ok(signal !== undefined);
            const category = entry.slice['category'];
            assert.ok(typeof category === 'string');

            signal.onDefault(consentView(['necessary'], false));
            signal.onUpdate(consentView(['necessary', category]));
            signal.onUpdate(consentView(['necessary']));

            assert.deepEqual(commands, [
                ['consent', 'revoke'],
                ['consent', 'grant'],
                ['consent', 'revoke']
            ]);
            assert.deepEqual(Object.keys(win), ['fbq'], 'nothing is added to the window');
            assert.deepEqual(logger.lines, [], 'telling the pixel logs nothing');
        });

        if (entry.slice['mode'] === 'adapt') {
            it('make the part request the library from their address: ' + entry.name, function () {
                const document = recordingDocument();
                /** @type {Record<string, unknown>} */
                const win = {};

                loadPart('signal-meta')({
                    settings: entry.slice,
                    signals: recordingRegistry(),
                    consent: fixedReader(consentView(['necessary'], false)),
                    policy: POLICY,
                    logger: recordingLogger(),
                    win: win,
                    doc: document.doc
                });

                assert.equal(typeof win['fbq'], 'function');
                assert.deepEqual(document.inserted.map(function (insertion) {
                    return insertion.script['src'];
                }), [entry.slice['library']]);
            });
        }
    });
});
