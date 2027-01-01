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
