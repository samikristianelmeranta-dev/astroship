/**
 * Renderöi kaksipuolisen A6-flyerin: yksi 2-sivuinen PDF (etu + taka, 3 mm leikkuuvarat)
 * ja esikatselukuvat molemmista puolista.
 * Käyttö: node mainokset/render-a6.cjs <playwright-polku> <tulostuskansio>
 */
const path = require("path");
const fs = require("fs");
const { chromium } = require(process.argv[2] || "playwright");

const out = path.resolve(process.argv[3] || "downloads/mainokset/flyerit");
const page = "file://" + path.resolve(__dirname, "a6.html");
const icons = JSON.parse(fs.readFileSync(path.join(__dirname, "assets/icons.json"), "utf8"));
const MM = 96 / 25.4; // CSS-pikseliä millimetrissä
const BLEED = 3; // leikkuuvara mm
const file = "flyer-A6-kaksipuolinen-105x148mm";

(async () => {
  fs.mkdirSync(out, { recursive: true });
  const wmm = 105 + 2 * BLEED, hmm = 148 + 2 * BLEED;
  const w = Math.round(wmm * MM), h = Math.round(hmm * MM);
  const browser = await chromium.launch();
  const p = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 1400 / h });
  await p.addInitScript((i) => { window.__icons = i; }, icons);
  await p.goto(`${page}?w=${w}&h=${h}`, { waitUntil: "networkidle" });
  await p.evaluate(() => document.fonts.ready);
  await p.pdf({ path: path.join(out, file + ".pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true });
  // Erilliset puolet painotaloille, jotka haluavat jokaisen puolen omana tiedostonaan.
  await p.pdf({ path: path.join(out, file + "-etupuoli.pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true, pageRanges: "1" });
  await p.pdf({ path: path.join(out, file + "-takapuoli.pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true, pageRanges: "2" });
  // Etupuoli tarkassa koossa 105 x 148 mm ilman leikkuuvaroja.
  const tw = Math.round(105 * MM), th = Math.round(148 * MM);
  const t = await browser.newPage({ viewport: { width: tw, height: th }, deviceScaleFactor: 1748 / tw });
  await t.addInitScript((i) => { window.__icons = i; }, icons);
  await t.goto(`${page}?w=${tw}&h=${th}&side=front`, { waitUntil: "networkidle" });
  await t.evaluate(() => document.fonts.ready);
  await t.pdf({ path: path.join(out, file + "-etupuoli-ilman-leikkuuvaroja.pdf"), width: "105mm", height: "148mm", printBackground: true, pageRanges: "1" });
  await t.screenshot({ path: path.join(out, file + "-etupuoli-ilman-leikkuuvaroja.png"), clip: { x: 0, y: 0, width: tw, height: th } });
  for (const side of ["etu", "taka"]) {
    await p.goto(`${page}?w=${w}&h=${h}&side=${side === "etu" ? "front" : "back"}`, { waitUntil: "networkidle" });
    await p.evaluate(() => document.fonts.ready);
    await p.screenshot({ path: path.join(out, `${file}-${side}puoli-esikatselu.png`), clip: { x: 0, y: 0, width: w, height: h } });
  }
  await browser.close();
  console.log(file);
})();
