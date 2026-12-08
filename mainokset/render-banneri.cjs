/**
 * Renderöi kangasbannerin 305 x 180 cm ja automagneetin 600 x 250 mm:
 * PDF painoon (3 mm leikkuuvarat) + esikatselukuva.
 * Käyttö: node mainokset/render-banneri.cjs <playwright-polku> <tulostuskansio>
 */
const path = require("path");
const fs = require("fs");
const { chromium } = require(process.argv[2] || "playwright");

const out = path.resolve(process.argv[3] || "downloads/mainokset/banneri");
const page = "file://" + path.resolve(__dirname, "banneri.html");
const MM = 96 / 25.4; // CSS-pikseliä millimetrissä
const BLEED = 3; // leikkuuvara mm
const items = [
  { file: "kangasbanneri-305x180cm", w: 3050, h: 1800, dir: "banneri" },
  { file: "automagneetti-600x250mm", w: 600, h: 250, dir: "automagneetti", layout: "magneetti" },
];

(async () => {
  const browser = await chromium.launch();
  for (const { file, w: fw, h: fh, dir, layout } of items) {
  const outDir = path.join(out, "..", dir);
  fs.mkdirSync(outDir, { recursive: true });
  const q = layout ? "&layout=" + layout : "";
  const wmm = fw + 2 * BLEED, hmm = fh + 2 * BLEED;
  const w = Math.round(wmm * MM), h = Math.round(hmm * MM);
  const p = await browser.newPage({ viewport: { width: w, height: h } });
  await p.goto(`${page}?w=${w}&h=${h}${q}`, { waitUntil: "networkidle" });
  await p.evaluate(() => document.fonts.ready);
  await p.pdf({ path: path.join(outDir, file + ".pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true, pageRanges: "1" });
  // Esikatselu pienemmästä näkymästä: täysikokoinen ylittää selaimen kuvakaappausrajan.
  const pw = 2400, ph = Math.round(pw * hmm / wmm);
  const pv = await browser.newPage({ viewport: { width: pw, height: ph } });
  await pv.goto(`${page}?w=${pw}&h=${ph}${q}`, { waitUntil: "networkidle" });
  await pv.evaluate(() => document.fonts.ready);
  await pv.screenshot({ path: path.join(outDir, file + "-esikatselu.png") });
  console.log(file);
  }
  await browser.close();
})();
