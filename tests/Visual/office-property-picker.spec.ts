import { expect, test, type Page } from "@playwright/test";
import { hosts } from "../../playwright.config";

/**
 * PropertyPickerModal, opened from "Nuevo" on the property-less Treasury
 * listings: it must be wider than tall and fit 16:9 screens vertically, and
 * picking a property must open that property's create page.
 */
const listings = [
    { name: "invoices", path: "/office/treasury/invoices", target: /\/properties\/[^/]+\/invoices\/create$/ },
    { name: "account-statements", path: "/office/treasury/account_statements", target: /\/properties\/[^/]+\/account_statements\/create$/ },
];

const widescreens = [
    { width: 1366, height: 768 },
    { width: 1920, height: 1080 },
];

test.use({ storageState: "tests/Visual/.auth/private.json" });

test.beforeEach(async ({ page }, testInfo) => {
    test.skip(testInfo.project.name !== "desktop", "Sized for 16:9 desktop screens.");

    // External requests (web fonts, analytics) are not deterministic: render with the container's fonts.
    await page.route(/^https?:\/\/(?!localhost|visual\.localhost|ideal10\.localhost)/, (route) => route.abort());
});

async function openPicker(page: Page, path: string) {
    await page.goto(`${hosts.tenant}${path}`, { waitUntil: "networkidle" });
    await page.getByRole("button", { name: "Nuevo" }).click();

    const dialog = page.getByRole("dialog", { name: "Seleccionar predio" });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByRole("listitem").first()).toBeVisible();

    return dialog;
}

for (const listing of listings) {
    for (const viewport of widescreens) {
        test(`${listing.name} picker fits ${viewport.width}x${viewport.height}`, async ({ page }) => {
            await page.setViewportSize(viewport);
            const dialog = await openPicker(page, listing.path);

            const box = await dialog.boundingBox();
            expect(box).not.toBeNull();
            expect(box!.width).toBeGreaterThan(box!.height);
            expect(box!.y).toBeGreaterThanOrEqual(0);
            expect(box!.y + box!.height).toBeLessThanOrEqual(viewport.height);

            await page.evaluate(() => document.fonts.ready);
            await expect(dialog).toHaveScreenshot(`private/property-picker-${listing.name}-${viewport.width}x${viewport.height}.png`);
        });
    }

    test(`${listing.name} picker opens the create page of the picked property`, async ({ page }) => {
        await page.setViewportSize(widescreens[0]);
        const dialog = await openPicker(page, listing.path);

        await dialog.getByRole("listitem").first().getByRole("button").click();

        await expect(page).toHaveURL(listing.target);
        await expect(dialog).toBeHidden();
    });
}

test("picker searches and closes with Escape", async ({ page }) => {
    await page.setViewportSize(widescreens[0]);
    const dialog = await openPicker(page, listings[0].path);

    await dialog.getByLabel("Buscar predio").fill("zzz-sin-coincidencias");
    await expect(dialog.getByText("No hay predios para la búsqueda actual.")).toBeVisible();

    await page.keyboard.press("Escape");
    await expect(dialog).toBeHidden();
});
