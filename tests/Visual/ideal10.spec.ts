import { expect, test } from "@playwright/test";
import { hosts } from "../../playwright.config";
import { ideal10Pages } from "./support/ideal10-pages";

for (const entry of ideal10Pages) {
    test.describe(`ideal10 ${entry.area}`, () => {
        test.use({
            storageState: entry.guest
                ? { cookies: [], origins: [] }
                : entry.temporaryPassword
                  ? "tests/Visual/.auth/ideal10-temporary.json"
                  : "tests/Visual/.auth/ideal10.json",
        });

        test(entry.name, async ({ page }) => {
            // External requests (web fonts, analytics) are not deterministic: render with the container's fonts.
            await page.route(
                /^https?:\/\/(?!localhost|visual\.localhost|ideal10\.localhost)/,
                (route) => route.abort(),
            );

            const response = await page.goto(`${hosts.ideal10}${entry.path}`, {
                waitUntil: "networkidle",
            });

            expect(response?.status(), `${entry.path} status`).toBe(
                entry.status ?? 200,
            );
            await page.evaluate(() => document.fonts.ready);
            await expect(page).toHaveScreenshot(
                `ideal10/${entry.area}/${entry.name}.png`,
                { fullPage: true },
            );
        });
    });
}
