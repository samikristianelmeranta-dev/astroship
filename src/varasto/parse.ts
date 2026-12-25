// Kassajärjestelmän raporttitiedoston lukeminen taulukoksi.
// Tuetut muodot: .xlsx, .csv/.txt (; , tai sarkain), sekä HTML-taulukko .xls-päätteellä.
import { parseNum } from "./util";

export type Cell = string | number | null;
export type Table = Cell[][];

export async function fileHash(buf: ArrayBuffer): Promise<string> {
  const h = await crypto.subtle.digest("SHA-256", buf);
  return [...new Uint8Array(h)].map((b) => b.toString(16).padStart(2, "0")).join("");
}

export async function readTable(file: File, buf: ArrayBuffer): Promise<Table> {
  const b = new Uint8Array(buf.slice(0, 8));
  const isZip = b[0] === 0x50 && b[1] === 0x4b;
  const isOle = b[0] === 0xd0 && b[1] === 0xcf && b[2] === 0x11 && b[3] === 0xe0;
  if (isOle)
    throw new Error(
      "Tiedosto on vanhaa Excel-muotoa (.xls). Avaa se Excelissä ja tallenna muodossa .xlsx tai .csv, tai valitse kassan raportista vientimuodoksi xlsx/csv."
    );
  let table: Table;
  if (isZip) {
    const { readSheet } = await import("read-excel-file/browser");
    const rows = (await readSheet(file)) as unknown[][];
    table = rows.map((r) =>
      r.map((c) =>
        c == null
          ? null
          : typeof c === "number"
            ? c
            : c instanceof Date
              ? c.toISOString().slice(0, 10)
              : String(c)
      )
    );
  } else {
    const text = decode(buf);
    table = /^\s*(<|<!doctype)/i.test(text.slice(0, 200)) && /<table/i.test(text)
      ? parseHtml(text)
      : parseCsv(text);
  }
  // pudota täysin tyhjät rivit ja tasaa leveys
  table = table.filter((r) => r.some((c) => c !== null && String(c).trim() !== ""));
  const w = Math.max(0, ...table.map((r) => r.length));
  if (!table.length || w < 2)
    throw new Error("Tiedostosta ei löytynyt taulukkoa, jossa olisi vähintään kaksi saraketta.");
  return table.map((r) => [...r, ...Array(w - r.length).fill(null)]);
}

function decode(buf: ArrayBuffer): string {
  const u = new Uint8Array(buf);
  if (u[0] === 0xff && u[1] === 0xfe) return new TextDecoder("utf-16le").decode(buf);
  if (u[0] === 0xfe && u[1] === 0xff) return new TextDecoder("utf-16be").decode(buf);
  try {
    return new TextDecoder("utf-8", { fatal: true }).decode(buf);
  } catch {
    return new TextDecoder("windows-1252").decode(buf);
  }
}

function parseHtml(text: string): Table {
  const doc = new DOMParser().parseFromString(text, "text/html");
  let best: Table = [];
  for (const t of doc.querySelectorAll("table")) {
    const rows: Table = [...t.querySelectorAll("tr")].map((tr) =>
      [...tr.querySelectorAll("th,td")].map((td) => td.textContent?.trim() || null)
    );
    if (rows.length > best.length) best = rows;
  }
  return best;
}

export function parseCsv(text: string): Table {
  text = text.replace(/^\ufeff/, "");
  const head = text.split(/\r?\n/).slice(0, 15).join("\n");
  const count = (ch: string) => head.split(ch).length - 1;
  const delim = [";", "\t", ","].sort((a, b) => count(b) - count(a))[0];
  const rows: Table = [];
  let row: Cell[] = [];
  let cur = "";
  let q = false;
  const pushCell = () => {
    row.push(cur.trim() === "" ? null : cur.trim());
    cur = "";
  };
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (q) {
      if (c === '"') {
        if (text[i + 1] === '"') (cur += '"'), i++;
        else q = false;
      } else cur += c;
    } else if (c === '"' && cur.trim() === "") q = true;
    else if (c === delim) pushCell();
    else if (c === "\n" || c === "\r") {
      if (c === "\r" && text[i + 1] === "\n") i++;
      pushCell();
      rows.push(row);
      row = [];
    } else cur += c;
  }
  if (cur !== "" || row.length) pushCell(), rows.push(row);
  return rows;
}

const NAME_RE = /tuote|nimi|nimike|artikkeli|product|item|name|kuvaus/i;
const NOT_NAME_RE = /nro|numero|n:o|koodi|ryhmä|ryhma|ean|plu|\bid\b|hinta|alv|€|eur|summa|myynti|kate/i;
const QTY_RE = /kpl|määrä|maara|lkm|kappale|qty|quantity|count|myyty/i;

export interface Guess {
  headerRow: number;
  nameCol: number;
  qtyCol: number;
  /** Tuoteryhmäsarake, -1 = ei käytössä */
  groupCol: number;
}

const GROUP_RE = /ryhmä|ryhma|kategoria|osasto|group|category/i;

/** Arvaa otsikkorivin sekä tuotenimi-, määrä- ja tuoteryhmäsarakkeen */
export function guess(t: Table, prefName?: string, prefQty?: string): Guess {
  const g = guessBase(t, prefName, prefQty);
  const groupCol = t[g.headerRow].findIndex(
    (c, i) => i !== g.nameCol && i !== g.qtyCol && typeof c === "string" && GROUP_RE.test(c)
  );
  return { ...g, groupCol };
}

/** Arvaa otsikkorivin sekä tuotenimi- ja määräsarakkeen */
function guessBase(t: Table, prefName?: string, prefQty?: string): Omit<Guess, "groupCol"> {
  const limit = Math.min(t.length, 40);
  // 1) aiemmin tallennetut sarakeotsikot
  if (prefName && prefQty)
    for (let r = 0; r < limit; r++) {
      const cells = t[r].map((c) => String(c ?? "").trim());
      const n = cells.indexOf(prefName);
      const q = cells.indexOf(prefQty);
      if (n >= 0 && q >= 0 && n !== q) return { headerRow: r, nameCol: n, qtyCol: q };
    }
  // 2) otsikkosanojen perusteella
  for (let r = 0; r < limit; r++) {
    const cells = t[r].map((c) => (typeof c === "string" ? c : ""));
    const q = cells.findIndex((c) => QTY_RE.test(c));
    const cand = cells
      .map((c, i) => i)
      .filter((i) => i !== q && NAME_RE.test(cells[i]) && !QTY_RE.test(cells[i]));
    // "Tuote" ennen sarakkeita "Tuotenro" / "Tuoteryhmä"
    const n = cand.find((i) => !NOT_NAME_RE.test(cells[i])) ?? cand[0] ?? -1;
    if (n >= 0 && q >= 0) return { headerRow: r, nameCol: n, qtyCol: q };
  }
  // 3) sisällön perusteella: tekstisarake + ensimmäinen lukusarake
  const w = t[0].length;
  const stats = Array.from({ length: w }, (_, c) => {
    let text = 0;
    let nums = 0;
    for (const row of t) {
      const v = row[c];
      if (v == null) continue;
      if (parseNum(v) !== null) nums++;
      else text++;
    }
    return { text, nums };
  });
  const nameCol = stats.reduce((b, s, i) => (s.text > stats[b].text ? i : b), 0);
  let qtyCol = stats.findIndex((s, i) => i !== nameCol && s.nums > t.length / 2);
  if (qtyCol < 0) qtyCol = nameCol === 0 ? 1 : 0;
  const headerRow = Math.max(
    0,
    t.findIndex((row) => row[nameCol] != null && parseNum(row[qtyCol]) !== null) - 1
  );
  return { headerRow, nameCol, qtyCol };
}

const TOTAL_RE = /^(yhteensä|summa|total|kaikki yhteensä|yht\.?)(?!\p{L})/iu;

export interface SaleRow {
  name: string;
  qty: number;
  group: string;
}

/** Poimii myyntirivit ja yhdistää samannimiset. Palauttaa myös ohitettujen rivien määrän. */
export function extract(t: Table, g: Guess): { rows: SaleRow[]; skipped: number } {
  const map = new Map<string, SaleRow>();
  let skipped = 0;
  for (let r = g.headerRow + 1; r < t.length; r++) {
    const name = String(t[r][g.nameCol] ?? "").trim().replace(/\s+/g, " ");
    const qty = parseNum(t[r][g.qtyCol]);
    if (!name || qty === null || TOTAL_RE.test(name)) {
      skipped++;
      continue;
    }
    if (qty === 0) continue;
    const k = name.toLowerCase();
    const e = map.get(k);
    if (e) e.qty += qty;
    else
      map.set(k, {
        name,
        qty,
        group: g.groupCol >= 0 ? String(t[r][g.groupCol] ?? "").trim().replace(/\s+/g, " ") : "",
      });
  }
  return { rows: [...map.values()], skipped };
}
