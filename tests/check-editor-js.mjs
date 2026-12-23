import { readFileSync, readdirSync, existsSync } from "node:fs";
import { join } from "node:path";
import vm from "node:vm";

const files = [];
for (const dir of ["blocks", "inc"]) {
  for (const entry of readdirSync(dir, { recursive: true })) {
    if (entry.endsWith(".js")) files.push(join(dir, entry));
  }
}
let failed = 0;
for (const file of files) {
  try {
    new vm.Script(readFileSync(file, "utf8"), { filename: file });
  } catch (error) {
    failed++;
    console.error(error.stack.split("\n").slice(0, 6).join("\n"));
  }
}
console.log(`${files.length} scripts checked, ${failed} with syntax errors`);
process.exit(failed || files.length < 40 ? 1 : 0);
