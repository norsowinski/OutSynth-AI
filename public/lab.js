import { measureHardware } from "./outsynth.js";

const byId = (id) => document.getElementById(id);

async function loadMenu() {
  const response = await fetch("/dashboard?view=lab-menu", {
    credentials: "same-origin",
    redirect: "error",
    cache: "no-store",
  });
  if (response.status !== 200) return;
  const { navigation, csrf } = await response.json();
  const links = Object.entries(navigation).map(([view, title]) => {
    const link = document.createElement("a");
    link.href = "/dashboard?view=" + encodeURIComponent(view);
    link.textContent = title;
    if (view === "hardware") link.setAttribute("aria-current", "location");
    return link;
  });
  byId("lab-menu").replaceChildren(...links);
  const logout = byId("lab-logout");
  logout.elements.csrf.value = csrf;
  logout.hidden = false;
  byId("lab-sign-in").hidden = true;
}

loadMenu().catch(() => {});

let record;
let controller;
const cancel = () => controller?.abort();
window.addEventListener("pagehide", cancel);
document.addEventListener("visibilitychange", () => {
  if (document.hidden) cancel();
});
byId("stop").onclick = cancel;
byId("run").onclick = async () => {
  record = null;
  byId("result").textContent = "";
  byId("run").disabled = true;
  byId("stop").disabled = false;
  byId("json").disabled = byId("csv").disabled = true;
  byId("status").textContent = "Measuring in this tab…";
  controller = new AbortController();
  const timer = setTimeout(cancel, 2000);
  try {
    const observed = await measureHardware(controller.signal);
    if (!observed) throw new Error("Interrupted");
    const manual = {
      cpu: byId("cpu").value.trim(),
      gpu: byId("gpu").value.trim(),
      environment: byId("environment").value,
    };
    const cpu = observed.cpu;
    const quality = !cpu || cpu.median <= 0 ? "insufficient" : cpu.mad / cpu.median > 0.25 ? "variable" : "usable";
    record = {
      version: 1, source: "voluntary-lab", id: crypto.randomUUID(),
      verified: false, manual, observed, quality,
    };
    byId("result").textContent = JSON.stringify(record, null, 2);
    byId("status").textContent = cpu
      ? `${cpu.samples} timed rounds. Median ${cpu.median.toFixed(3)} ms, median absolute deviation ${cpu.mad.toFixed(3)} ms. Quality: ${quality}.`
      : "CPU measurement unavailable within the budget. The remaining observations are available.";
    byId("json").disabled = byId("csv").disabled = false;
  } catch {
    byId("status").textContent = "Measurement interrupted or unavailable.";
  } finally {
    clearTimeout(timer);
    controller = null;
    byId("run").disabled = false;
    byId("stop").disabled = true;
  }
};

for (const format of ["json", "csv"]) {
  byId(format).onclick = () => {
    if (!record) return;
    const json = JSON.stringify(record);
    const contents = format === "json" ? json : 'version,measurement_json\r\n1,"' + json.replaceAll('"', '""') + '"\r\n';
    const link = document.createElement("a");
    link.download = "outsynth-measurement-v1." + format;
    link.href = URL.createObjectURL(new Blob([contents], { type: format === "json" ? "application/json" : "text/csv" }));
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  };
}
