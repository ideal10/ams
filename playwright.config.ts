import { defineConfig } from "@playwright/test";

/**
 * Visual-regression suite. The app is served separately (`just visual-serve`,
 * APP_ENV=visual, deterministic data from `just visual-prepare`); screenshots
 * are taken inside the pinned Playwright container so fonts and rendering are
 * identical locally and in CI.
 */
const port = process.env.VISUAL_PORT ?? "8123";
const ideal10Port = process.env.IDEAL10_PORT ?? "8124";

/*
 * The app builds absolute URLs from its domains without a port, so the browser
 * reaches the visual server (host:8123) through a resolver rule and every page
 * keeps a plain `http://localhost` / `http://visual.localhost` origin.
 */
export const hosts = {
    central: "http://localhost",
    tenant: "http://visual.localhost",
    // Scratch checkout of ideal-10.com (tests/Visual/ideal10), the target the ported Site and Admin must match.
    ideal10: "http://ideal10.localhost",
};

const viewports = {
    desktop: { width: 1440, height: 900 },
    tablet: { width: 768, height: 1024 },
    mobile: { width: 390, height: 844 },
};

export default defineConfig({
    testDir: "./tests/Visual",
    outputDir: "./tests/Visual/.results",
    snapshotPathTemplate: "{testDir}/__screenshots__/{arg}-{projectName}{ext}",
    fullyParallel: true,
    workers: process.env.CI ? 2 : 4,
    retries: 0,
    reporter: [
        ["list"],
        ["html", { outputFolder: "tests/Visual/.report", open: "never" }],
    ],
    expect: {
        toHaveScreenshot: {
            maxDiffPixelRatio: 0.001,
            animations: "disabled",
            caret: "hide",
        },
    },
    use: {
        locale: "es-CO",
        timezoneId: "America/Bogota",
        colorScheme: "light",
        reducedMotion: "reduce",
        serviceWorkers: "block",
        launchOptions: {
            args: [
                `--host-resolver-rules=MAP localhost 127.0.0.1:${port}, MAP visual.localhost 127.0.0.1:${port}, MAP ideal10.localhost 127.0.0.1:${ideal10Port}`,
            ],
        },
    },
    projects: [
        { name: "setup", testMatch: /auth\.setup\.ts/ },
        ...Object.entries(viewports).map(([name, viewport]) => ({
            name,
            use: { viewport },
            dependencies: ["setup"],
            testIgnore: /auth\.setup\.ts/,
        })),
    ],
});
