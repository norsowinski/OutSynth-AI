import fs from "node:fs";
import wabt from "wabt";
import assert from "node:assert/strict";
const compiler = await wabt();
const source = "client/wasm/source/benchmark.wat";
const module = compiler.parseWat(source, fs.readFileSync(source, "utf8"), {
  simd: true,
});
module.validate();
const { buffer } = module.toBinary({
  write_debug_names: false,
  canonicalize_lebs: true,
});
const { instance } = await WebAssembly.instantiate(buffer);
assert.equal(instance.exports.integer(2), 1196435762);
assert.equal(instance.exports.float(2), 1.99);
assert.equal(instance.exports.simd(10), 40);
const js = ["render", "benchmark", "behavior", "collector"]
  .map((name) => fs.readFileSync("client/src/" + name + ".js", "utf8"))
  .join("\n");
for (const [file, data] of [
  ["outsynth.js", js],
  ["outsynth-benchmark.wasm", buffer],
]) {
  for (const path of [
    "public",
    file.endsWith("wasm") ? "client/wasm" : "client/dist",
  ]) {
    fs.mkdirSync(path, { recursive: true });
    fs.writeFileSync(path + "/" + file, data);
  }
}
