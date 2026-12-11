import { defineConfig, devices } from "@playwright/test";
import fs from "fs";
import path from "path";

/**
 * O stack de dev roda em porta aleatória por worktree (api/.env, ver
 * api/docker-compose.yml). Lemos APP_PORT de lá em vez de fixar uma porta.
 */
function resolveAppPort(): string {
    const envPath = path.resolve(__dirname, ".env");
    const fallback = "8081";

    if (!fs.existsSync(envPath)) return fallback;

    const match = fs.readFileSync(envPath, "utf-8").match(/^APP_PORT=(\d+)/m);
    return match ? match[1] : fallback;
}

const PORT = process.env.APP_PORT || resolveAppPort();

export default defineConfig({
    testDir: "./e2e",
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 2 : 0,
    workers: process.env.CI ? 1 : undefined,
    reporter: "html",
    use: {
        baseURL: `http://localhost:${PORT}`,
        trace: "on-first-retry",
    },
    projects: [
        {
            name: "chromium",
            use: { ...devices["Desktop Chrome"] },
        },
    ],
});
