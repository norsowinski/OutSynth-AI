import { defineConfig } from "@playwright/test";
import { randomBytes } from "node:crypto";

// The server and browser workers share a disposable account for this run.
process.env.OUTSYNTH_TEST_ADMIN_PASSWORD ??= randomBytes(24).toString("hex");

// Each engine needs its own database so logins do not share the per-IP limit.
const browsers = ["chromium", "firefox", "webkit"].map((browserName, index) => {
  const port = 8765 + index;
  return { browserName, port, baseURL: `http://127.0.0.1:${port}` };
});

export default defineConfig({
  testDir: "tests/Browser",
  workers: 1,
  timeout: 25000,
  projects: browsers.map(({ browserName, baseURL }) => ({
    name: browserName,
    use: { browserName, baseURL },
  })),
  webServer: browsers.map(({ port, baseURL }) => ({
    command: `node tests/Browser/server.js ${port}`,
    url: `${baseURL}/dashboard`,
    reuseExistingServer: false,
    timeout: 30000,
  })),
});
