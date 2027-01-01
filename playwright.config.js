import { defineConfig } from "@playwright/test";
import { randomBytes } from "node:crypto";

// The server and browser workers share a disposable account for this run.
process.env.OUTSYNTH_TEST_ADMIN_PASSWORD ??= randomBytes(24).toString("hex");

export default defineConfig({
  testDir: "tests/Browser",
  workers: 1,
  timeout: 25000,
  use: { baseURL: "http://127.0.0.1:8765" },
  projects: ["chromium", "firefox", "webkit"].map((browserName) => ({
    name: browserName,
    use: { browserName },
  })),
  webServer: {
    command: "node tests/Browser/server.js",
    url: "http://127.0.0.1:8765/dashboard",
    reuseExistingServer: false,
    timeout: 30000,
  },
});
