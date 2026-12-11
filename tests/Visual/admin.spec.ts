import { expect, test } from "@playwright/test";
import { hosts } from "../../playwright.config";
import { adminParityPages, amsOnlySectionsCss } from "./support/admin-pages";

/*
 * The Admin pages ported from ideal-10.com as AMS serves them, compared with
 * the ideal-10.com baselines (`ideal10/{auth,admin}/*`): the port must look
 * like the original. These tests skip themselves under --update-snapshots
 * (`just visual-update`), so AMS's rendering can never overwrite the
 * ideal-10.com targets. Sign-ins write audit rows: re-run `just
 * visual-prepare` before comparing the audit log.
 */
for (const entry of adminParityPages) {
    test.describe(`admin parity ${entry.area}`, () => {
        test.use({
            storageState: entry.guest
                ? { cookies: [], origins: [] }
                : entry.temporaryPassword
                  ? "tests/Visual/.auth/admin-temporary.json"
                  : "tests/Visual/.auth/admin.json",
        });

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

            expect(response?.status(), `${entry.path} status`).toBe(200);
            await page.addStyleTag({ content: amsOnlySectionsCss });
            await page.evaluate(() => document.fonts.ready);
            await expect(page).toHaveScreenshot(
                `ideal10/${entry.area}/${entry.name}.png`,
                { fullPage: true },
            );
        });
    });
}
