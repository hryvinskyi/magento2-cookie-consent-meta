import { expect } from '@hryvinskyi/magento2-e2e';
import type { Admin, Locator } from '@hryvinskyi/magento2-e2e';

/**
 * The Meta pixel's settings in the consent's configuration section, at the default scope: the platform ids each
 * control `hryvinskyi_cookie_consent_meta_<field>`. The fields offer no "use system value", so a test puts back the
 * value it found.
 */
export class MetaSettings {
    private readonly admin: Admin;

    constructor(admin: Admin) {
        this.admin = admin;
    }

    /** Opens the consent's configuration section from the admin menu. */
    async open(): Promise<void> {
        await this.admin.openMenuItem('menu-hryvinskyi-cookieconsent-settings');
        await this.admin.settled();
    }

    /** The control of one of the pixel's fields, its group opened first when it is closed. */
    async field(field: string): Promise<Locator> {
        const page = this.admin.page;
        const control = page.locator(`#hryvinskyi_cookie_consent_meta_${field}`);

        const head = page.locator('#hryvinskyi_cookie_consent_meta-head');

        // The page draws a group open or closed as the admin last left it, and its script may still be setting that
        // up when the page has loaded; a closed group's heading is clicked until the field shows.
        await expect(async () => {
            if (!(await control.isVisible())) {
                await head.click();
            }
            await expect(control).toBeVisible({ timeout: 2_000 });
        }).toPass();

        return control;
    }

    /** The implementation the pixel was set to when the section was opened. */
    async mode(): Promise<string> {
        return (await this.field('mode')).inputValue();
    }

    /**
     * Saves the implementation and waits until the platform says it saved the configuration.
     *
     * The section's form posts every field it holds, so two tests saving it at once would put back each other's
     * values. This posts the one field alone, as the form names it, to the address the form posts to; the platform
     * leaves every field it is not sent as it is. The section has to be open, for its address and its form key.
     */
    async setMode(mode: string): Promise<void> {
        const page = this.admin.page;
        const address = await page.locator('#config-edit-form').getAttribute('action');

        if (address === null) {
            throw new Error('The configuration section is not open: its form names no address to post to.');
        }

        const answer = await page.request.post(address, {
            form: { form_key: await this.admin.formKey(), 'groups[meta][fields][mode][value]': mode },
            // Saving the configuration cleans caches, which takes a while on a busy copy.
            timeout: 90_000,
        });

        expect(answer.ok(), 'saving the implementation').toBe(true);
        expect(await answer.text(), 'saving the implementation').toContain('You saved the configuration.');
    }
}
