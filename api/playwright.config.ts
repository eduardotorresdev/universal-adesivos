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
    // Serial e sem retry: os specs compartilham o mesmo banco (admin, brindes, cupons) e um retry
    // só esconderia flakiness (issue #15).
    fullyParallel: false,
    forbidOnly: !!process.env.CI,
    retries: 0,
    workers: 1,
    reporter: [["list"], ["html", { open: "never" }]],
    use: {
        baseURL: `http://localhost:${PORT}`,
        trace: "retain-on-failure",
    },
    projects: [
        {
            name: "chromium",
            use: { ...devices["Desktop Chrome"] },
        },
    ],
});
