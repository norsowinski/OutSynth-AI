import { spawn, execFileSync } from "node:child_process";
import { randomBytes } from "node:crypto";
import { mkdirSync } from "node:fs";
mkdirSync("storage", { recursive: true });
const env = {
  ...process.env,
  OUTSYNTH_DSN:
    "sqlite:storage/browser-" + randomBytes(8).toString("hex") + ".sqlite",
  OUTSYNTH_MODE: "monitor",
};
const cli = (args, input) =>
  execFileSync("php", ["bin/outsynth", ...args], {
    env,
    input,
    stdio: ["pipe", "pipe", "inherit"],
  });
cli(["install"]);
cli(["admin:create", "browser-admin"], env.OUTSYNTH_TEST_ADMIN_PASSWORD);
cli(["dataset:generate", "synthetic", "300", "42"]);
const id = cli(["model:train", "synthetic", '{"type":"logistic","epochs":25}'])
  .toString()
  .trim();
cli(["model:activate", id]);
const port = process.argv[2] ?? "8765";
const server = spawn(
  "php",
  ["-S", `127.0.0.1:${port}`, "-t", "public", "public/index.php"],
  { env, stdio: "inherit" },
);
server.on("exit", (code) => process.exit(code ?? 1));
process.on("SIGTERM", () => server.kill());
