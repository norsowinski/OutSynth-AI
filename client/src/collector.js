async function browser(fields) {
  const values = {};
  const read = {
    ua: () => navigator.userAgent,
    platform: () => navigator.platform,
    language: () => navigator.language,
    languages: () => navigator.languages.slice(0, 32),
    timezone: () => Intl.DateTimeFormat().resolvedOptions().timeZone,
    width: () => screen.width,
    height: () => screen.height,
    availableWidth: () => screen.availWidth,
    availableHeight: () => screen.availHeight,
    ratio: () => devicePixelRatio,
    depth: () => screen.colorDepth,
    cores: () => navigator.hardwareConcurrency,
    memory: () => navigator.deviceMemory,
    touch: () => navigator.maxTouchPoints,
    pointer: () => (matchMedia("(pointer:coarse)").matches ? "coarse" : "fine"),
    features: () =>
      [
        "fetch",
        "WebAssembly",
        "Worker",
        "WebGL2RenderingContext",
        "OfflineAudioContext",
      ].filter((k) => k in window),
    plugins: () =>
      Array.from(navigator.plugins, (p) => p.name.slice(0, 64)).slice(0, 16),
    mime: () => Array.from(navigator.mimeTypes, (p) => p.type).slice(0, 32),
    webdriver: () => navigator.webdriver,
    hints: () =>
      navigator.userAgentData
        ? JSON.stringify(navigator.userAgentData.toJSON())
        : undefined,
    permissions: async () => [
      (await navigator.permissions.query({ name: "notifications" })).state,
    ],
  };
  for (const key of fields) {
    try {
      const value = await read[key]();
      if (value !== undefined) values[key] = value;
    } catch (error) {
      if (error.name === "AbortError") break;
    }
  }
  return values;
}
// A voluntary lab run uses the production workloads without a visitor session,
// interaction recording, challenge or telemetry submission.
export async function measureHardware(signal) {
  if (document.hidden || signal.aborted) return;
  const [environment, graphics, rendering, cpu] = await Promise.allSettled([
    browser(["platform", "cores", "memory", "touch", "features", "webdriver"]),
    gpu(),
    canvas("lab"),
    benchmark({ workers: true, wasm: true, budget: 300 }, signal),
  ]);
  if (document.hidden || signal.aborted) return;
  const observed = { browser: environment.value };
  if (graphics.value) {
    const { api, renderer, vendor, masked, version } = graphics.value;
    observed.gpu = { api, renderer, vendor, masked, version };
  }
  if (rendering.value) {
    const { consistent, version } = rendering.value;
    observed.canvas = { consistent, version };
  }
  if (cpu.value) observed.cpu = cpu.value;
  return observed;
}

export async function collect(options, signal) {
  if (signal.aborted) return;
  const endpoint = new URL(options.endpoint, location.href);
  if (endpoint.origin !== location.origin) throw new Error("Invalid endpoint");
  const data = {},
    enabled = options.fields;
  const summary = enabled.includes("behavior") ? observe(signal) : null;
  const tasks = {
    browser: () => browser(options.browser),
    canvas: () => canvas(options.challenge.nonce),
    gpu,
    audio,
    cpu: () =>
      document.hidden ? undefined : benchmark(options.benchmark, signal),
  };
  await Promise.all(
    Object.entries(tasks)
      .filter(([key]) => enabled.includes(key))
      .map(async ([key, run]) => {
        try {
          const value = await run();
          if (value && Object.keys(value).length) data[key] = value;
        } catch (error) {
          if (!signal.aborted)
            document.dispatchEvent(
              new CustomEvent("outsynth:unavailable", { detail: key }),
            );
        }
      }),
  );
  if (summary) {
    await new Promise((r) => setTimeout(r, 500));
    data.behavior = summary();
  }
  if (signal.aborted) return;
  const response = await fetch(endpoint, {
    method: "POST",
    redirect: "error",
    credentials: "same-origin",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ ...options.challenge, data }),
    signal,
  });
  if (!response.ok) throw new Error("Telemetry rejected");
  return response.json();
}
if (typeof document !== "undefined") {
  const script = document.querySelector(
    'script[data-options][src$="outsynth.js"]',
  );
  if (script) {
    const controller = new AbortController();
    const stop = () => controller.abort();
    window.addEventListener("pagehide", stop, { once: true });
    document.addEventListener("outsynth:withdraw", stop, { once: true });
    const timer = setTimeout(stop, 5000);
    collect(JSON.parse(script.dataset.options), controller.signal)
      .then((result) =>
        document.dispatchEvent(
          new CustomEvent("outsynth:complete", { detail: result }),
        ),
      )
      .catch(() => document.dispatchEvent(new Event("outsynth:error")))
      .finally(() => {
        clearTimeout(timer);
        stop();
      });
  }
}
