import { expect, test } from "@playwright/test";
import { hosts } from "../../playwright.config";
import { pages, resolvePath } from "./support/pages";

for (const entry of pages) {
    test.describe(entry.surface, () => {
        test.use({
            storageState: entry.guest
                ? { cookies: [], origins: [] }
                : `tests/Visual/.auth/${entry.surface}.json`,
        });

        test(entry.name, async ({ page }) => {
            // External requests (web fonts, analytics) are not deterministic: render with the container's fonts.
            await page.route(
                /^https?:\/\/(?!localhost|visual\.localhost|ideal10\.localhost)/,
                (route) => route.abort(),
            );

            const origin =
                entry.surface === "admin" ? hosts.central : hosts.tenant;
            const response = await page.goto(
                `${origin}${resolvePath(entry.path)}`,
                { waitUntil: "networkidle" },
            );

            expect(response?.status(), `${entry.path} must render`).toBe(200);
            await page.evaluate(() => document.fonts.ready);
            await expect(page).toHaveScreenshot(
                `${entry.surface}/${entry.name}.png`,
                { fullPage: true },
            );
        });
    });
}
