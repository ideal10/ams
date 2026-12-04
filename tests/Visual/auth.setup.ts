import { expect, test as setup } from "@playwright/test";
import { hosts } from "../../playwright.config";

setup("admin sign-in", async ({ page }) => {
    await page.goto(`${hosts.central}/admin/login`);
    await page.fill("#inputUsername", "admin");
    await page.fill("#inputPassword", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/admin.json" });
});

setup("private sign-in", async ({ page }) => {
    await page.goto(`${hosts.tenant}/private/login`);
    await page.fill("#inputUsername", "prueba");
    await page.fill("#inputPassword", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/private.json" });
});

setup("public sign-in", async ({ page }) => {
    await page.goto(`${hosts.tenant}/login`);
    await page.fill("#inputEmail", "contribuyente@ams.com");
    await page.fill("#inputPassword", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/public.json" });
});
