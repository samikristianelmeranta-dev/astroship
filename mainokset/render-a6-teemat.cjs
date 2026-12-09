/**
 * Renderöi A6-flyerin (teemat laatikoissa): PDF leikkuuvaroilla, PDF tarkassa koossa ja PNG.
 * Käyttö: node mainokset/render-a6-teemat.cjs <playwright-polku> <tulostuskansio>
 */
const path = require("path");
const fs = require("fs");
const { chromium } = require(process.argv[2] || "playwright");

const out = path.resolve(process.argv[3] || "downloads/mainokset/flyerit");
const page = "file://" + path.resolve(__dirname, "a6-teemat.html");
const icons = JSON.parse(fs.readFileSync(path.join(__dirname, "assets/icons.json"), "utf8"));
const MM = 96 / 25.4; // CSS-pikseliä millimetrissä
const BLEED = 3; // leikkuuvara mm
const file = "flyer-A6-teemat-105x148mm";

(async () => {
  fs.mkdirSync(out, { recursive: true });
  const browser = await chromium.launch();
  for (const [suffix, bleed] of [["", BLEED], ["-ilman-leikkuuvaroja", 0]]) {
    const wmm = 105 + 2 * bleed, hmm = 148 + 2 * bleed;
    const w = Math.round(wmm * MM), h = Math.round(hmm * MM);
    const p = await browser.newPage({ viewport: { width: w, height: h }, deviceScaleFactor: (wmm / 25.4 * 300) / w });
    await p.addInitScript((i) => { window.__icons = i; }, icons);
    await p.goto(`${page}?w=${w}&h=${h}`, { waitUntil: "networkidle" });
    await p.evaluate(() => document.fonts.ready);
    await p.pdf({ path: path.join(out, file + suffix + ".pdf"), width: wmm + "mm", height: hmm + "mm", printBackground: true, pageRanges: "1" });
    await p.screenshot({ path: path.join(out, file + suffix + ".png") });
    await p.close();
  }
  await browser.close();
  console.log(file);
})();
