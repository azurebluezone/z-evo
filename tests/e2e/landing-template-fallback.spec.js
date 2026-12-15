const { test, expect } = require('@playwright/test');

// Published landing pages used to point at template rows 1-6, which have no
// Blade view, so these URLs returned 404. They must now render the configured
// fallback design with exactly one working order form.
const PAGES = ['demo-default-offer', 'demo-second-offer'];

test.describe('Landing template fallback', () => {
    for (const slug of PAGES) {
        test(`${slug} renders the fallback design instead of a 404`, async ({ page }) => {
            const pageErrors = [];
            page.on('pageerror', (error) => pageErrors.push(error.message));

            const response = await page.goto(`/landing-pages/${slug}`, { waitUntil: 'domcontentloaded' });

            expect(response, 'navigation response').not.toBeNull();
            expect(response.status(), `HTTP status for ${slug}`).toBe(200);

            await expect(page.locator('body')).toHaveAttribute('data-landing-template', 't1');
            await expect(page.locator('#landing-order')).toBeVisible();
            await expect(page.locator('form.zlt-order-form')).toHaveCount(1);
            await expect(page.locator('link[rel="canonical"]')).toHaveCount(1);
            await expect(page.locator('form.zlt-order-form input[name="phone"]')).toHaveCount(1);

            expect(pageErrors, `uncaught page errors on ${slug}`).toEqual([]);
        });
    }
});
