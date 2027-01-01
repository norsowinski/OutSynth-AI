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
