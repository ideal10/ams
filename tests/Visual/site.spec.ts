import { expect, test } from "@playwright/test";
import { hosts } from "../../playwright.config";
import { ideal10Pages } from "./support/ideal10-pages";

/*
 * The Site as AMS serves it (central host, data from VisualSiteSeeder),
 * compared with the ideal-10.com baselines (`ideal10/site/*`): the port must
 * look exactly like the original. These tests skip themselves under
 * --update-snapshots (`just visual-update`), so AMS's rendering can never
 * overwrite the ideal-10.com baselines.
 */
for (const entry of ideal10Pages.filter((page) => page.area === "site")) {
    test.describe("site", () => {
        test.use({ storageState: { cookies: [], origins: [] } });

        test(entry.name, async ({ page }, testInfo) => {
            test.skip(
                ["all", "changed"].includes(testInfo.config.updateSnapshots),
                "Compared with the ideal-10.com baselines, which AMS must never overwrite.",
            );

            // External requests (web fonts, analytics) are not deterministic: render with the container's fonts.
            await page.route(
                /^https?:\/\/(?!localhost|visual\.localhost|ideal10\.localhost)/,
                (route) => route.abort(),
            );

            const response = await page.goto(`${hosts.central}${entry.path}`, {
                waitUntil: "networkidle",
            });

            expect(response?.status(), `${entry.path} status`).toBe(
                entry.status ?? 200,
            );
            await page.evaluate(() => document.fonts.ready);
            await expect(page).toHaveScreenshot(
                `ideal10/site/${entry.name}.png`,
                { fullPage: true },
            );
        });
    });
}
