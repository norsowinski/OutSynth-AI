async function hash(data) {
  const bytes = await crypto.subtle.digest("SHA-256", data);
  return Array.from(new Uint8Array(bytes), (n) =>
    n.toString(16).padStart(2, "0"),
  ).join("");
}
function stats(values) {
  let sum = 0,
    squares = 0;
  for (const n of values) {
    sum += n;
    squares += n * n;
  }
  const mean = sum / values.length;
  return {
    mean: Math.abs(mean),
    variance: Math.max(0, squares / values.length - mean * mean),
  };
}
async function canvas(nonce) {
  const render = (seed) => {
    const c = document.createElement("canvas");
    c.width = 280;
    c.height = 100;
    const ctx = c.getContext("2d", { willReadFrequently: true });
    const gradient = ctx.createLinearGradient(0, 0, 280, 100);
    gradient.addColorStop(0, "#2b73f5");
    gradient.addColorStop(1, "#ffb54d");
    ctx.fillStyle = gradient;
    ctx.fillRect(0, 0, 280, 100);
    ctx.shadowColor = "#252637";
    ctx.shadowBlur = 4;
    ctx.globalAlpha = 0.78;
    ctx.fillStyle = "#fff";
    ctx.font = "19px serif";
    ctx.fillText("OutSynth Ω 漢字", 7.4, 29.3);
    ctx.font = "16px monospace";
    ctx.fillText(seed, 10.6, 61.7);
    ctx.globalCompositeOperation = "multiply";
    ctx.fillStyle = "#00deaa";
    ctx.beginPath();
    ctx.arc(218.5, 50, 37.25, 0, Math.PI * 2);
    ctx.fill();
    return {
      pixels: ctx.getImageData(0, 0, 280, 100).data,
      metrics: ctx.measureText("OutSynth Ω").width,
    };
  };
  const start = performance.now(),
    a = render("v1"),
    b = render("v1"),
    ms = performance.now() - start;
  const identity = await hash(a.pixels);
  return {
    version: 1,
    hash: identity,
    consistent: identity === (await hash(b.pixels)),
    integrity: await hash(render(nonce.slice(0, 16)).pixels),
    metrics: a.metrics,
    ms,
    ...stats(a.pixels),
  };
}
async function gpu() {
  const c = document.createElement("canvas");
  c.width = c.height = 64;
  const gl = c.getContext("webgl2") || c.getContext("webgl");
  if (!gl) return;
  const shaders = [],
    program = gl.createProgram(),
    buffer = gl.createBuffer();
  try {
    for (const [kind, source] of [
      [
        gl.VERTEX_SHADER,
        "attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}",
      ],
      [
        gl.FRAGMENT_SHADER,
        "precision mediump float;void main(){vec2 uv=gl_FragCoord.xy/64.;gl_FragColor=vec4(uv,abs(sin(uv.x*uv.y*13.)),1.);}",
      ],
    ]) {
      const shader = gl.createShader(kind);
      shaders.push(shader);
      gl.shaderSource(shader, source);
      gl.compileShader(shader);
      gl.attachShader(program, shader);
    }
    gl.linkProgram(program);
    if (!gl.getProgramParameter(program, gl.LINK_STATUS)) return;
    gl.useProgram(program);
    gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
    gl.bufferData(
      gl.ARRAY_BUFFER,
      new Float32Array([-1, -1, 3, -1, -1, 3]),
      gl.STATIC_DRAW,
    );
    const loc = gl.getAttribLocation(program, "p");
    gl.enableVertexAttribArray(loc);
    gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
    const pixels = new Uint8Array(64 * 64 * 4),
      start = performance.now();
    for (let i = 0; i < 4; i++) gl.drawArrays(gl.TRIANGLES, 0, 3);
    gl.readPixels(0, 0, 64, 64, gl.RGBA, gl.UNSIGNED_BYTE, pixels);
    const ms = performance.now() - start;
    if (gl.isContextLost() || gl.getError() !== gl.NO_ERROR) return;
    const ext = gl.getExtension("WEBGL_debug_renderer_info");
    const info = {
      version: 1,
      api:
        typeof WebGL2RenderingContext !== "undefined" &&
        gl instanceof WebGL2RenderingContext
          ? "webgl2"
          : "webgl",
      ms,
      masked: gl.getParameter(gl.RENDERER),
      maskedVendor: gl.getParameter(gl.VENDOR),
      extensions: (gl.getSupportedExtensions() || []).sort().slice(0, 128),
      texture: gl.getParameter(gl.MAX_TEXTURE_SIZE),
      units: gl.getParameter(gl.MAX_TEXTURE_IMAGE_UNITS),
      precision: gl.getShaderPrecisionFormat(gl.FRAGMENT_SHADER, gl.HIGH_FLOAT)
        ?.precision,
      attributes: Object.entries(gl.getContextAttributes())
        .filter(([, v]) => v === true)
        .map(([k]) => k),
    };
    if (ext) {
      info.renderer = gl.getParameter(ext.UNMASKED_RENDERER_WEBGL);
      info.vendor = gl.getParameter(ext.UNMASKED_VENDOR_WEBGL);
    }
    return { ...info, hash: await hash(pixels) };
  } finally {
    gl.deleteBuffer(buffer);
    gl.deleteProgram(program);
    for (const s of shaders) gl.deleteShader(s);
    gl.getExtension("WEBGL_lose_context")?.loseContext();
  }
}
async function audio() {
  const context = new OfflineAudioContext(1, 4096, 44100);
  const oscillator = context.createOscillator(),
    filter = context.createBiquadFilter();
  oscillator.frequency.value = 997;
  filter.frequency.value = 1500;
  oscillator.connect(filter).connect(context.destination);
  oscillator.start();
  const data = (await context.startRendering()).getChannelData(0);
  return { version: 1, hash: await hash(data), ...stats(data) };
}

async function benchmark(options, signal) {
  if (signal.aborted) return;
  if (options.workers && typeof Worker !== "undefined") {
    return new Promise((resolve) => {
      const worker = new Worker(import.meta.url, { type: "module" });
      const finish = (value) => {
        clearTimeout(timer);
        worker.terminate();
        signal.removeEventListener("abort", cancel);
        resolve(value);
      };
      const cancel = () => finish(undefined);
      const timer = setTimeout(cancel, options.budget);
      worker.onmessage = (e) => finish(e.data);
      worker.onerror = cancel;
      signal.addEventListener("abort", cancel, { once: true });
      worker.postMessage(options);
    });
  }
  const local = new AbortController();
  const cancel = () => local.abort();
  const timer = setTimeout(cancel, options.budget);
  signal.addEventListener("abort", cancel, { once: true });
  try {
    return await measure({ ...options, workers: false }, local.signal);
  } finally {
    clearTimeout(timer);
    signal.removeEventListener("abort", cancel);
  }
}
async function measure(options, signal) {
  const deadline = performance.now() + options.budget;
  let wasm;
  if (options.wasm && typeof WebAssembly !== "undefined") {
    try {
      const response = await fetch(
        new URL("./outsynth-benchmark.wasm", import.meta.url),
        { signal },
      );
      wasm = (await WebAssembly.instantiate(await response.arrayBuffer()))
        .instance.exports;
    } catch (error) {
      if (signal.aborted) return;
    }
  }
  const memory = new Uint32Array(65536);
  for (let i = 0; i < memory.length; i++) memory[i] = i;
  const n = 16384;
  const tasks = {
    integer: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x = (Math.imul(x, 1664525) + 1013904223) | 0;
      return x;
    },
    float: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x = x * 0.99 + 1;
      return x;
    },
    math: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x += Math.sqrt(i);
      return x;
    },
    sequential: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x += memory[i];
      return x;
    },
    random: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x += memory[(i * 7919) & 65535];
      return x;
    },
    cache: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x += memory[i & 255];
      return x;
    },
    branch: () => {
      let x = 0;
      for (let i = 0; i < n; i++) x += memory[i] & 4 ? 1 : -1;
      return x;
    },
  };
  if (wasm)
    for (const key of ["integer", "float", "simd"])
      tasks[key] = () => wasm[key](n);
  const samples = [],
    durations = {},
    median = (a) => a.slice().sort((x, y) => x - y)[Math.floor(a.length / 2)];
  let checksum = 0;
  for (let round = 0; round < 8; round++) {
    if (signal.aborted || performance.now() >= deadline) break;
    const start = performance.now();
    for (const [name, task] of Object.entries(tasks)) {
      if (signal.aborted || performance.now() >= deadline) return;
      // Batch short tasks so coarse browser clocks can resolve useful intervals.
      const t = performance.now();
      for (let repeat = 0; repeat < 8; repeat++) {
        if (performance.now() >= deadline) return;
        checksum += task();
      }
      const ms = performance.now() - t;
      if (!options.workers && ms > 4)
        await new Promise((resolve) => setTimeout(resolve, 0));
      if (round) (durations[name] ??= []).push(ms);
    }
    if (round) samples.push(performance.now() - start);
    if (!options.workers) await new Promise((r) => setTimeout(r, 0));
  }
  if (
    samples.length < 3 ||
    !Number.isFinite(checksum) ||
    signal.aborted ||
    performance.now() > deadline
  )
    return;
  const middle = median(samples);
  const summary = {
    version: 1,
    wasm: !!wasm,
    workers: options.workers ? 1 : 0,
    samples: samples.length,
    median: middle,
    min: Math.min(...samples),
    max: Math.max(...samples),
    p90: samples.sort((x, y) => x - y)[Math.ceil(samples.length * 0.9) - 1],
    mad: median(samples.map((x) => Math.abs(x - middle))),
  };
  for (const [key, a] of Object.entries(durations)) summary[key] = median(a);
  if (summary.sequential > 0)
    summary.bandwidth = (8 * n * 4) / summary.sequential / 1000;
  return summary;
}
if (typeof document === "undefined")
  self.onmessage = async (e) => {
    const controller = new AbortController();
    setTimeout(() => controller.abort(), e.data.budget);
    self.postMessage(await measure(e.data, controller.signal));
  };

function observe(signal) {
  const start = performance.now(),
    counts = {
      moves: 0,
      clicks: 0,
      scrolls: 0,
      keys: 0,
      touches: 0,
      visibility: 0,
    };
  let last,
    velocity = 0,
    speed = 0,
    squares = 0,
    acceleration = 0,
    interval = 0,
    intervalSquares = 0;
  const times = {},
    sums = {};
  const events = {
    pointermove: "moves",
    click: "clicks",
    scroll: "scrolls",
    keydown: "keys",
    touchstart: "touches",
    visibilitychange: "visibility",
  };
  for (const [type, key] of Object.entries(events))
    document.addEventListener(
      type,
      (event) => {
        const now = performance.now(),
          dt = now - (times[key] ?? now);
        if (counts[key] >= 512 || (key === "moves" && dt < 16 && last)) return;
        counts[key]++;
        times[key] = now;
        sums[key] = (sums[key] ?? 0) + dt;
        if (key === "moves") {
          if (last) {
            const v =
              Math.hypot(event.clientX - last.x, event.clientY - last.y) / dt;
            speed += v;
            squares += v * v;
            acceleration += Math.abs(v - velocity) / dt;
            velocity = v;
            interval += dt;
            intervalSquares += dt * dt;
          }
          last = { x: event.clientX, y: event.clientY };
        }
      },
      { passive: true, signal },
    );
  return () => {
    const n = Math.max(1, counts.moves - 1);
    return {
      ...counts,
      speed: speed / n,
      variance: Math.max(0, squares / n - (speed / n) ** 2),
      acceleration: acceleration / n,
      regularity: intervalSquares
        ? Math.min(1, interval / Math.sqrt(n * intervalSquares))
        : 0,
      scrollInterval: (sums.scrolls ?? 0) / Math.max(1, counts.scrolls - 1),
      keyInterval: (sums.keys ?? 0) / Math.max(1, counts.keys - 1),
      duration: performance.now() - start,
      navigation:
        performance.getEntriesByType("navigation")[0]?.domInteractive ?? 0,
      diversity: Object.values(counts).filter((v) => v > 0).length,
    };
  };
}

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
