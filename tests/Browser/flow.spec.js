import { test, expect } from "@playwright/test";
const submit = async (page) => {
  const reply = page.waitForResponse((r) => r.url().endsWith("/telemetry"));
  await page.getByText("Allow browser checks").click();
  const response = await reply;
  expect(response.status()).toBe(200);
  return response.request().postDataJSON();
};
const login = async (page) => {
  await page.goto("/dashboard");
  await page.getByLabel("Administrator").fill("browser-admin");
  await page.getByLabel("Password").fill(process.env.OUTSYNTH_TEST_ADMIN_PASSWORD);
  await page.getByText("Sign in").click();
  await expect(page.getByRole("heading", { name: "Overview" })).toBeVisible();
};
test("voluntary lab preview and exports stay local", async ({ page }) => {
  const posts = [];
  page.on("request", (request) => {
    if (request.method() !== "GET") posts.push(request.url());
  });
  await page.goto("/lab.html");
  await page.getByLabel("Known CPU model").fill("Test fixture CPU");
  await page.getByRole("button", { name: "Run benchmark" }).click();
  await expect(page.getByText("Export JSON")).toBeEnabled();
  const data = JSON.parse(await page.locator("#result").textContent());
  expect(data.manual.cpu).toBe("Test fixture CPU");
  expect(data.verified).toBe(false);
  expect(data.observed.browser.webdriver).toBe(true);
  expect(data.observed.browser.ua).toBeUndefined();
  expect(data.observed.behavior).toBeUndefined();
  expect(data.observed.canvas?.hash).toBeUndefined();
  for (const format of ["JSON", "CSV"]) {
    const download = page.waitForEvent("download");
    await page.getByText("Export " + format).click();
    expect((await download).suggestedFilename()).toBe(
      "outsynth-measurement-v1." + format.toLowerCase(),
    );
  }
  expect(posts).toEqual([]);
  test.info().annotations.push({
    type: "lab",
    description: JSON.stringify({ quality: data.quality, cpu: data.observed.cpu, gpu: data.observed.gpu?.api }),
  });
});
test("lab shares navigation, theme and authenticated sign out", async ({ page }) => {
  await page.goto("/lab.html");
  await expect(page.getByRole("link", { name: "Sign in" })).toBeVisible();
  await expect(page.getByRole("button", { name: "Sign out" })).toBeHidden();
  await login(page);
  await page.getByRole("link", { name: "Hardware lab", exact: true }).click();
  await page.getByText("Open the local measurement lab").click();
  await expect(page.getByRole("link", { name: "Session explorer" })).toBeVisible();
  await expect(page.getByRole("button", { name: "Sign out" })).toBeVisible();
  await page.getByRole("button", { name: "Theme" }).click();
  await expect(page.locator("html")).toHaveAttribute("data-theme", "dark");
  await page.getByRole("link", { name: "OutSynth ML" }).click();
  await expect(page.locator("html")).toHaveAttribute("data-theme", "dark");
  await page.getByRole("button", { name: "Theme" }).click();
  await expect(page.locator("html")).toHaveAttribute("data-theme", "light");
  await page.goto("/lab.html");
  await page.getByRole("button", { name: "Sign out" }).click();
  await expect(page.getByText("Sign in")).toBeVisible();
  await page.goto("/lab.html");
  await expect(page.getByRole("link", { name: "Sign in" })).toBeVisible();
});
test("consent, challenge, telemetry and withdrawal", async ({ page }) => {
  const requests = [];
  await page.addInitScript(() =>
    document.addEventListener("outsynth:complete", () => {
      document.documentElement.dataset.elapsed = String(performance.now());
    }),
  );
  page.on("request", (r) => requests.push(r.url()));
  await page.goto("/");
  expect(requests.some((r) => r.includes("outsynth.js"))).toBe(false);
  const payload = await submit(page);
  await expect(page.locator("html")).toHaveAttribute("data-elapsed", /.+/);
  const elapsed = Number(
    await page.locator("html").getAttribute("data-elapsed"),
  );
  expect(payload.data.browser.webdriver).toBe(true);
  expect(payload.data.canvas.hash).toMatch(/^[a-f0-9]{64}$/);
  expect(payload.data.behavior.duration).toBeGreaterThan(0);
  test.info().annotations.push({
    type: "collector",
    description: JSON.stringify({
      duration: payload.data.behavior.duration,
      navigationToCompletionMs: elapsed,
      cpu: payload.data.cpu,
      gpu: payload.data.gpu?.api,
    }),
  });
  await page.getByText("Withdraw consent").click();
  await expect(page.getByText("Allow browser checks")).toBeVisible();
});
test("restricted capabilities and JS fallback", async ({ page }) => {
  await page.addInitScript(() => {
    HTMLCanvasElement.prototype.getContext = () => null;
    window.WebAssembly = undefined;
    window.Worker = undefined;
  });
  await page.goto("/");
  const payload = await submit(page);
  expect(payload.data.canvas).toBeUndefined();
  expect(payload.data.gpu).toBeUndefined();
  expect(payload.data.cpu?.wasm).toBe(false);
});
test("worker timeout and WebGL unavailable", async ({ page }) => {
  await page.addInitScript(() => {
    const original = HTMLCanvasElement.prototype.getContext;
    HTMLCanvasElement.prototype.getContext = function (key, ...args) {
      return key === "2d" ? original.call(this, key, ...args) : null;
    };
    window.Worker = class {
      postMessage() {}
      terminate() {}
    };
  });
  await page.goto("/");
  const payload = await submit(page);
  expect(payload.data.canvas).toBeDefined();
  expect(payload.data.cpu).toBeUndefined();
  expect(payload.data.gpu).toBeUndefined();
});
test("JS disabled", async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await page.goto("/");
  await page.getByText("Allow browser checks").click();
  await expect(page.getByText("Withdraw consent")).toBeVisible();
  await context.close();
});
test("unauthorized exports and invalid CSRF are rejected", async ({ page }) => {
  const result = await page.request.get("/dashboard?export=sessions");
  expect(result.status()).toBe(403);
  const denied = await page.request.post("/dashboard", {
    form: { action: "cleanup", csrf: "invalid" },
  });
  expect(denied.status()).toBe(403);
});
test("private files and unsolicited consent requests are rejected", async ({
  page,
}) => {
  for (const path of [
    "/storage/outsynth.sqlite",
    "/config/outsynth.php",
    "/.env",
    "/vendor/autoload.php",
  ]) {
    expect((await page.request.get(path)).status()).toBe(404);
  }
  await page.goto("/");
  const consent = await page.request.post("/consent", {
    form: { consent: "yes", csrf: "invalid" },
  });
  expect(consent.status()).toBe(400);
  await page.reload();
  await expect(page.getByText("Allow browser checks")).toBeVisible();
});
test("login rotates the session and logout invalidates it", async ({
  page,
}) => {
  const loginPage = await page.goto("/dashboard");
  expect(await loginPage.headerValue("set-cookie")).toMatch(/SameSite=Strict/i);
  const getSession = async () =>
    (await page.context().cookies()).find((c) => c.name === "outsynth_admin");
  const original = await getSession();
  await login(page);
  const active = await getSession();
  expect(active.value).not.toBe(original.value);
  expect(active.httpOnly).toBe(true);
  await page.getByText("Sign out").click();
  await expect(page.getByText("Sign in")).toBeVisible();
  await page.context().addCookies([{ ...active, sameSite: "Strict" }]);
  expect((await page.request.get("/dashboard?export=sessions")).status()).toBe(
    403,
  );
});
test("client cancellation and remote destinations prevent collection", async ({
  page,
}) => {
  await page.goto("/");
  const result = await page.evaluate(async () => {
    const { collect } = await import("/outsynth.js");
    const controller = new AbortController();
    controller.abort();
    const options = {
      fields: ["browser"],
      endpoint: "/telemetry",
      browser: ["ua"],
    };
    const cancelled = await collect(options, controller.signal);
    try {
      await collect(
        { ...options, endpoint: "https://example.invalid" },
        new AbortController().signal,
      );
    } catch (error) {
      return cancelled === undefined && error.message === "Invalid endpoint";
    }
    return false;
  });
  expect(result).toBe(true);
});
test("replay and a changed session cookie are rejected", async ({ page }) => {
  await page.goto("/");
  const payload = await submit(page);
  expect(
    (await page.request.post("/telemetry", { data: payload })).status(),
  ).toBe(400);
  const cookies = await page.context().cookies();
  const session = cookies.find((c) => c.name === "outsynth");
  await page.context().addCookies([{ ...session, value: "f".repeat(64) }]);
  expect(
    (await page.request.post("/telemetry", { data: payload })).status(),
  ).toBe(400);
});
test("offline audio and WebAssembly run in a real browser", async ({
  page,
}) => {
  await page.goto("/");
  await page.route("**/capture", (route) =>
    route.fulfill({ json: route.request().postDataJSON().data }),
  );
  const data = await page.evaluate(async () => {
    const { collect } = await import("/outsynth.js");
    return collect(
      {
        fields: ["audio", "cpu"],
        challenge: { nonce: "test" },
        benchmark: { workers: true, wasm: true, budget: 1000 },
        endpoint: "/capture",
      },
      new AbortController().signal,
    );
  });
  if (await page.evaluate(() => typeof OfflineAudioContext === "function"))
    expect(data.audio.hash).toMatch(/^[a-f0-9]{64}$/);
  else expect(data.audio).toBeUndefined();
  expect(data.cpu.wasm).toBe(true);
  expect(data.cpu.samples).toBeGreaterThan(2);
  test.info().annotations.push({
    type: "benchmark",
    description: JSON.stringify(data.cpu),
  });
});
test("mobile emulation and submission failure", async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 720 });
  await page.route("**/telemetry", (r) => r.fulfill({ status: 429 }));
  await page.addInitScript(() =>
    document.addEventListener(
      "outsynth:error",
      () => (document.body.dataset.error = "yes"),
    ),
  );
  await page.goto("/");
  await page.getByText("Allow browser checks").click();
  await expect(page.locator("body")).toHaveAttribute("data-error", "yes");
});
test("authenticated dashboard, configuration, simulator and stored results", async ({
  page,
}) => {
  await page.goto("/");
  await submit(page);
  await login(page);
  await expect(page.getByText(/Active model/)).toBeVisible();
  await page.getByText("Session explorer").click();
  await page.locator("tbody a").first().click();
  await expect(page.getByText("Session timeline")).toBeVisible();
  await page.getByRole("link", { name: "Detectors", exact: true }).click();
  await page.getByLabel("gpu threshold").fill("2");
  await page.getByText("Save configuration").click();
  await expect(page.getByText("Changes saved.")).toBeVisible();
  await expect(page.getByLabel("gpu threshold")).toHaveValue("2");
  await page.getByLabel("gpu threshold").fill("1");
  await page.getByText("Save configuration").click();
  await expect(page.getByText("Changes saved.")).toBeVisible();
  await page.getByText("Risk simulator").click();
  await page.getByLabel("automation value").fill("1");
  await page.getByLabel("automation weight").fill("50");
  await page.getByLabel("Headless signature").check();
  await page.getByLabel("WebDriver observed").check();
  await page.getByLabel("gpu value").fill("1");
  await page.getByText("Calculate risk").click();
  await expect(page.getByRole("heading", { name: /Risk .*100/ })).toBeVisible();
  await expect(page.getByText(/Corroboration [1-9]/)).toBeVisible();
  for (const label of [
    "Hardware lab",
    "OutSynth ML",
    "Security policies",
    "Privacy & storage",
    "System",
  ]) {
    await page.getByRole("link", { name: label, exact: true }).click();
    await expect(
      page.getByRole("heading", { name: label, exact: true }),
    ).toBeVisible();
    if (label === "OutSynth ML") {
      await page.getByText("Run comparison").click();
      await expect(page.getByRole("columnheader", { name: "Conclusive recall" })).toBeVisible();
      await expect(page.getByText("hybrid_active", { exact: true })).toBeVisible();
      await page.getByText(/Validated · logistic/).click();
      const chart = page.getByRole("img", { name: /Loss by epoch/ });
      await expect(chart).toBeVisible();
      expect(
        await chart.evaluate((canvas) => {
          const pixels = canvas
            .getContext("2d")
            .getImageData(0, 0, canvas.width, canvas.height).data;
          return pixels.some(
            (channel, index) => index % 4 === 3 && channel > 0,
          );
        }),
      ).toBe(true);
      await page.getByText("Loss by epoch", { exact: true }).click();
      await expect(
        page.getByRole("columnheader", { name: "Validation loss" }),
      ).toBeVisible();
      await expect(page.locator("tbody tr").first()).toBeVisible();
    }
  }
  await page.getByText("Sign out").click();
  await expect(page.getByText("Sign in")).toBeVisible();
});
