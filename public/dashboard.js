const root = document.documentElement;
const saved = localStorage.getItem("theme");
if (saved) root.dataset.theme = saved;
document.querySelector("#theme")?.addEventListener("click", () => {
  const dark = root.dataset.theme
    ? root.dataset.theme === "dark"
    : matchMedia("(prefers-color-scheme: dark)").matches;
  root.dataset.theme = dark ? "light" : "dark";
  localStorage.setItem("theme", root.dataset.theme);
});
for (const input of document.querySelectorAll(
  "[data-weight],[data-enabled],[data-detector]",
)) {
  input.addEventListener("change", () => {
    const editor = input.form.elements.body;
    try {
      const config = JSON.parse(editor.value);
      if (input.dataset.detector)
        config.detection[input.dataset.detector][input.dataset.field] =
          input.valueAsNumber;
      else if (input.dataset.weight)
        config.detection[input.dataset.weight].weight = input.valueAsNumber;
      else config.detection[input.dataset.enabled].enabled = input.checked;
      editor.value = JSON.stringify(config, null, 2);
      editor.setCustomValidity("");
    } catch {
      editor.setCustomValidity("Correct the configuration JSON first.");
    }
  });
}
document
  .querySelector("textarea")
  ?.addEventListener("input", (event) => event.target.setCustomValidity(""));
for (const canvas of document.querySelectorAll("[data-loss]")) {
  const history = JSON.parse(canvas.dataset.loss);
  const ctx = canvas.getContext("2d");
  const styles = getComputedStyle(root);
  const max = Math.max(
    0.001,
    ...history.flatMap((row) => [row.train, row.validation]),
  );
  const width = canvas.width - 64;
  const height = canvas.height - 44;
  ctx.font = "12px system-ui";
  ctx.fillStyle = styles.getPropertyValue("--muted");
  ctx.strokeStyle = styles.getPropertyValue("--line");
  for (let tick = 0; tick <= 4; tick++) {
    const y = 12 + (height * tick) / 4;
    ctx.fillText((max * (1 - tick / 4)).toFixed(3), 0, y + 4);
    ctx.beginPath();
    ctx.moveTo(48, y);
    ctx.lineTo(48 + width, y);
    ctx.stroke();
  }
  ctx.fillText("Epoch 1", 48, canvas.height - 8);
  if (history.length > 1) {
    ctx.textAlign = "right";
    ctx.fillText("Epoch " + history.length, 48 + width, canvas.height - 8);
  }
  for (const [field, color] of [
    ["train", "--accent"],
    ["validation", "--validation"],
  ]) {
    ctx.strokeStyle = styles.getPropertyValue(color);
    ctx.lineWidth = 2;
    ctx.beginPath();
    history.forEach((row, i) => {
      const x = 48 + (i * width) / Math.max(1, history.length - 1);
      const y = 12 + height * (1 - row[field] / max);
      if (i === 0) ctx.moveTo(x, y);
      ctx.lineTo(x, y);
      if (history.length === 1) ctx.arc(x, y, 2, 0, 2 * Math.PI);
    });
    ctx.stroke();
  }
}
for (const canvas of document.querySelectorAll("[data-curve]")) {
  const ctx = canvas.getContext("2d");
  const points = JSON.parse(canvas.dataset.curve);
  ctx.strokeStyle = getComputedStyle(root).getPropertyValue("--accent");
  ctx.lineWidth = 2;
  ctx.beginPath();
  for (const [x, y, p] of points)
    ctx.lineTo(
      5 + 290 * (canvas.dataset.index === "0" ? x : y),
      175 - 170 * (canvas.dataset.index === "0" ? y : p),
    );
  ctx.stroke();
}
document.querySelectorAll("form").forEach((form) =>
  form.addEventListener("submit", (event) => {
    if (
      event.submitter?.value === "delete" &&
      !confirm("Delete this session and its related records?")
    )
      event.preventDefault();
    else form.setAttribute("aria-busy", "true");
  }),
);
