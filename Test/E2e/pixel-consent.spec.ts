import { ADMIN_TAG, evidence, expect, test } from '@hryvinskyi/magento2-e2e';
import type { Page } from '@hryvinskyi/magento2-e2e';
import { ConsentVisitor } from './consent-visitor';
import { MetaSettings } from './meta-settings';

// A trace would keep the admin's session cookie; the admin switches the pixel's implementation and back.
test.use({ trace: 'off' });

/** The pixel's queued calls, each as the arguments it was called with. */
const pixelQueue = (page: Page): Promise<unknown[][]> =>
    page.evaluate(() => {
        const fbq: unknown = Reflect.get(window, 'fbq');
        const queue: unknown = typeof fbq === 'function' ? Reflect.get(fbq, 'queue') : null;

        return Array.isArray(queue)
            ? queue.map((call: unknown) => JSON.parse(JSON.stringify(Array.from(call as ArrayLike<unknown>))))
            : [];
    });

const consentCalls = async (page: Page): Promise<unknown[]> =>
    (await pixelQueue(page)).filter(call => call[0] === 'consent').map(call => call[1]);

test('the Meta pixel loads holding everything back, and is granted only by a decision that allows Marketing', {
    tag: ADMIN_TAG,
}, async ({ admin, storefront, page, freshGuest }) => {
    const settings = new MetaSettings(admin);
    await settings.open();
    const original = await settings.mode();

    try {
        await settings.setMode('adapt');
        const visitor = new ConsentVisitor(page);
        await visitor.decideOffTheRecord();
        // A fresh address, so the page is drawn with the implementation just saved and not taken from the page cache.
        await storefront.open(`?e2e-meta=${Date.now()}`);

        await expect(visitor.banner).toBeVisible();
        await expect.poll(() => page.evaluate(() => typeof Reflect.get(window, 'fbq'))).toBe('function');
        const before = await consentCalls(page);
        expect(before.length, 'the pixel is told the consent before a decision').toBeGreaterThan(0);
        expect(new Set(before), 'and it is told only to hold back').toEqual(new Set(['revoke']));

        await visitor.choose(['Statistics']);
        await expect
            .poll(() => consentCalls(page), { message: 'a choice without Marketing is told too' })
            .toHaveLength(before.length + 1);
        expect((await consentCalls(page)).at(-1), 'a choice without Marketing keeps it held back').toBe('revoke');

        await freshGuest();
        await visitor.decideOffTheRecord();
        await storefront.open(`?e2e-meta=${Date.now()}`);
        await visitor.decide('Accept all');
        await expect.poll(async () => (await consentCalls(page)).at(-1), { message: 'Accept all grants it' }).toBe('grant');
        expect((await consentCalls(page)).filter(call => call === 'grant'), 'granted once').toHaveLength(1);
        await evidence('The pixel is granted after Accept all', page);
    } finally {
        await settings.open();
        await settings.setMode(original);
    }
});
