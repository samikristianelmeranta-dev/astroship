// Yleiset apufunktiot

export const esc = (s: unknown): string =>
  String(s ?? "").replace(
    /[&<>"']/g,
    (c) =>
      ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[
        c
      ]!
  );

export const uid = (): string =>
  typeof crypto !== "undefined" && "randomUUID" in crypto
    ? crypto.randomUUID()
    : Date.now().toString(36) + Math.random().toString(36).slice(2, 10);

export const today = (): string => {
  const d = new Date();
  const p = (n: number) => String(n).padStart(2, "0");
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
};

export const fiDate = (iso: string): string => {
  const [y, m, d] = iso.split("-");
  return y && m && d ? `${Number(d)}.${Number(m)}.${y}` : iso;
};

const nf = new Intl.NumberFormat("fi-FI", { maximumFractionDigits: 3 });
const ef = new Intl.NumberFormat("fi-FI", {
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});
/** Määrä, enintään 3 desimaalia */
export const num = (n: number): string => nf.format(round(n) || 0);
/** Euromäärä */
export const eur = (n: number): string => ef.format(n || 0) + "\u00a0€";

export const round = (n: number): number => Math.round(n * 1000) / 1000;

/** Lukee suomalaisen tai kansainvälisen lukumuodon: "1 234,50", "1,234.50", "-3" */
export function parseNum(v: unknown): number | null {
  if (typeof v === "number") return Number.isFinite(v) ? v : null;
  if (v == null) return null;
  let s = String(v)
    .replace(/[\s\u00a0\u202f]/g, "")
    .replace(/[−–]/g, "-")
    .replace(/(€|kpl|pcs)$/i, "");
  if (!s) return null;
  if (s.includes(",") && s.includes(".")) {
    // viimeisenä oleva merkki on desimaalierotin
    if (s.lastIndexOf(",") > s.lastIndexOf(".")) s = s.replace(/\./g, "").replace(",", ".");
    else s = s.replace(/,/g, "");
  } else {
    s = s.replace(",", ".");
  }
  if (!/^-?\d*\.?\d+$|^-?\d+\.$/.test(s)) return null;
  const n = Number(s);
  return Number.isFinite(n) ? n : null;
}

/** Nimen normalisointi vertailua varten */
export const norm = (s: unknown): string =>
  String(s ?? "")
    .trim()
    .replace(/\s+/g, " ")
    .toLowerCase();

export function toast(msg: string, kind: "ok" | "err" = "ok") {
  const box = ui.root.querySelector("#toasts")!;
  const el = document.createElement("div");
  el.className = "toast " + kind;
  el.textContent = msg;
  box.appendChild(el);
  setTimeout(() => el.remove(), kind === "err" ? 6000 : 3500);
}

/** Avaa modaalin. Palauttaa dialog-elementin; sulje kutsumalla dlg.close(). */
export function modal(title: string, bodyHtml: string): HTMLDialogElement {
  const dlg = document.createElement("dialog");
  dlg.className = "modal";
  dlg.innerHTML = `<div class="modal-head"><h2>${esc(title)}</h2><button type="button" class="btn ghost" data-close aria-label="Sulje">✕</button></div><div class="modal-body">${bodyHtml}</div>`;
  (ui.root instanceof Document ? document.body : ui.root).appendChild(dlg);
  dlg.addEventListener("close", () => dlg.remove());
  dlg.addEventListener("click", (e) => {
    if ((e.target as HTMLElement).closest("[data-close]")) dlg.close();
  });
  dlg.showModal();
  return dlg;
}

/** Lataa CSV-tiedoston, joka aukeaa suoraan suomenkielisessä Excelissä */
export function downloadCsv(name: string, rows: (string | number)[][]) {
  const cell = (v: string | number) => {
    const s = typeof v === "number" ? String(round(v)).replace(".", ",") : v;
    return /[";\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
  };
  const text = "\ufeff" + rows.map((r) => r.map(cell).join(";")).join("\r\n");
  download(name, new Blob([text], { type: "text/csv;charset=utf-8" }));
}

export function download(name: string, blob: Blob) {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 2000);
}

export const $ = <T extends HTMLElement = HTMLElement>(
  root: ParentNode,
  sel: string
): T => root.querySelector(sel) as T;

/** Sovelluksen ohjaus: täytetään main.ts:ssä */
export const app = {
  render: () => {},
  go: (_view: string) => {},
};

/** Juuri, jonka sisään käyttöliittymä piirretään (shadow root) */
export const ui: { root: Document | ShadowRoot; embed: boolean } = {
  root: document,
  embed: false,
};
