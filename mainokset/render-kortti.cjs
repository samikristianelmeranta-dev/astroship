/**
 * Renderöi käyntikortin 85 x 55 mm: PDF leikkuuvaroilla, PDF tarkassa koossa ja PNG (300 dpi).
 * Käyttö: node mainokset/render-kortti.cjs <playwright-polku> <tulostuskansio>
 */
const path = require("path");
const fs = require("fs");
const { chromium } = require(process.argv[2] || "playwright");

const out = path.resolve(process.argv[3] || "downloads/mainokset/kayntikortti");
const page = "file://" + path.resolve(__dirname, "kortti.html");
const MM = 96 / 25.4; // CSS-pikseliä millimetrissä
const SAFE = 4; // turva-alue mm leikkuureunasta
const file = "kayntikortti-85x55mm";

(async () => {
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch();
  for (const [suffix, bleed] of [["", 3], ["-ilman-leikkuuvaroja", 0]]) {
    const wmm = 85 + 2 * bleed, hmm = 55 + 2 * bleed;
    const w = Math.round(wmm * MM), h = Math.round(hmm * MM);
    const p = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: 300 / 96 });
    await p.goto(`${page}?w=${w}&h=${h}&safe=${Math.round((SAFE + bleed) * MM)}`, { waitUntil: "networkidle" });
    await p.evaluate(() => document.fonts.ready);
    await p.pdf({ path: path.join(out, file + suffix + ".pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true, pageRanges: "1" });
    await p.screenshot({ path: path.join(out, file + suffix + ".png") });
    await p.close();
  }
  await browser.close();
  console.log(file);
})();
