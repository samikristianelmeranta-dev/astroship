// Rakentaa WordPress-lisäosan tiedostot: wordpress/kipsa-varasto/assets/app.{js,css}
// ja paketin wordpress/kipsa-varasto.zip (jos zip-komento on käytettävissä).
import { build } from "esbuild";
import { copyFileSync, mkdirSync, rmSync } from "node:fs";
import { execFileSync } from "node:child_process";

const out = "wordpress/kipsa-varasto/assets";
mkdirSync(out, { recursive: true });
await build({
  entryPoints: ["src/varasto/wp-entry.ts"],
  bundle: true,
  format: "iife",
  minify: true,
  target: "es2020",
  outfile: `${out}/app.js`,
});
copyFileSync("src/varasto/varasto.css", `${out}/app.css`);
try {
  rmSync("wordpress/kipsa-varasto.zip", { force: true });
  execFileSync("zip", ["-qr", "kipsa-varasto.zip", "kipsa-varasto"], { cwd: "wordpress" });
  console.log("Valmis: wordpress/kipsa-varasto.zip");
} catch {
  console.log("Valmis: wordpress/kipsa-varasto/ (zip-komentoa ei löytynyt, pakkaa kansio käsin)");
}
