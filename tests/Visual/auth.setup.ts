import { expect, test as setup } from "@playwright/test";
import { hosts } from "../../playwright.config";

setup("admin sign-in", async ({ page }) => {
    await page.goto(`${hosts.central}/admin/login`);
    await page.fill("#username", "admin");
    await page.fill("#password", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/admin.json" });
});

setup("admin sign-in with a temporary password", async ({ page }) => {
    await page.goto(`${hosts.central}/admin/login`);
    await page.fill("#username", "editora");
    await page.fill("#password", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/admin-temporary.json" });
});

setup("private sign-in", async ({ page }) => {
    await page.goto(`${hosts.tenant}/office/login`);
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

setup("ideal-10.com admin sign-in", async ({ page }) => {
    await page.goto(`${hosts.ideal10}/login`);
    await page.fill("#login", "admin");
    await page.fill("#password", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/ideal10.json" });
});

setup("ideal-10.com sign-in with a temporary password", async ({ page }) => {
    await page.goto(`${hosts.ideal10}/login`);
    await page.fill("#login", "editora");
    await page.fill("#password", "password");
    await page.click("button[type=submit]");
    await expect(page).not.toHaveURL(/\/login/);
    await page
        .context()
        .storageState({ path: "tests/Visual/.auth/ideal10-temporary.json" });
});
