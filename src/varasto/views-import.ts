// Näkymä: Myyntien tuonti kassan raportista
import {
  state, save, addMove, linkByKey, newProduct, productByName,
  type ImportRec,
} from "./db";
import { extract, fileHash, guess, readTable, type Guess, type SaleRow, type Table } from "./parse";
import { $, app, esc, fiDate, norm, num, parseNum, toast, today, uid } from "./util";
import { catOptions, linkText, productDatalist } from "./views-products";

type Decision =
  | { kind: "product"; productId: string; qty: number }
  | { kind: "new" }
  | { kind: "ignore" };

interface Session {
  step: 2 | 3;
  fileName: string;
  hash: string;
  table: Table;
  g: Guess;
  date: string;
  rows: SaleRow[];
  decisions: Map<string, Decision>;
  newCat: string;
}
let ses: Session | null = null;

const colLabel = (t: Table, g: Guess, c: number) => {
  const h = String(t[g.headerRow]?.[c] ?? "").trim();
  const letter = String.fromCharCode(65 + (c % 26));
  return h ? `${letter}: ${h}` : `Sarake ${letter}`;
};

export function viewImport(root: HTMLElement) {
  if (!ses) return stepFile(root);
  if (ses.step === 2) return stepMap(root, ses);
  return stepReview(root, ses);
}

// ----- Vaihe 1: tiedosto -----
function stepFile(root: HTMLElement) {
  const imps = [...state.imports].sort((a, b) => b.ts - a.ts);
  root.innerHTML = `<div class="steps"><b>1 Tiedosto</b><span>2 Sarakkeet</span><span>3 Tarkistus</span></div>
    <label class="drop" id="drop">
      <input type="file" id="file" accept=".xlsx,.csv,.txt,.xls,.htm,.html" hidden>
      <span class="drop-icon">⬆</span>
      <b>Pudota kassan myyntiraportti tähän</b>
      <span>tai napauta valitaksesi tiedoston (.xlsx tai .csv)</span>
    </label>
    <p class="muted">Ota Mandosta tuotekohtainen myyntiraportti halutulta ajalta (esim. eilinen päivä) ja vie se Exceliin. Raportissa pitää olla tuotteen nimi ja myyty kappalemäärä – muut sarakkeet eivät haittaa.</p>
    <div class="card"><h2>Aiemmat tuonnit</h2>${
      imps.length
        ? `<table><thead><tr><th>Myyntipäivä</th><th>Tiedosto</th><th class="r">Rivejä</th><th>Tuotu</th><th></th></tr></thead><tbody>${imps
            .map(
              (i) =>
                `<tr><td>${fiDate(i.date)}</td><td>${esc(i.fileName)}</td><td class="r">${i.rows}</td><td>${new Date(i.ts).toLocaleString("fi-FI", { dateStyle: "short", timeStyle: "short" })}</td><td class="r"><button class="btn small danger" data-undo="${i.id}">Peru tuonti</button></td></tr>`
            )
            .join("")}</tbody></table>`
        : `<p class="muted">Ei vielä tuonteja.</p>`
    }</div>`;
  const drop = $(root, "#drop");
  const handle = async (file?: File) => {
    if (!file) return;
    try {
      const buf = await file.arrayBuffer();
      const hash = await fileHash(buf);
      const dup = state.imports.find((i) => i.hash === hash);
      if (
        dup &&
        !confirm(
          `Täsmälleen sama tiedosto on jo tuotu (${fiDate(dup.date)}, ${dup.fileName}). Jos jatkat, myynnit vähennetään varastosta toiseen kertaan.\n\nJatketaanko silti?`
        )
      )
        return;
      const table = await readTable(file, buf);
      const g = guess(table, state.settings.mapName, state.settings.mapQty);
      ses = {
        step: 2, fileName: file.name, hash, table, g, date: today(),
        rows: [], decisions: new Map(), newCat: "Muut",
      };
      app.render();
    } catch (err) {
      console.error(err);
      toast((err as Error).message || "Tiedoston lukeminen epäonnistui.", "err");
    }
  };
  $<HTMLInputElement>(root, "#file").addEventListener("change", (e) =>
    handle((e.target as HTMLInputElement).files?.[0])
  );
  drop.addEventListener("dragover", (e) => (e.preventDefault(), drop.classList.add("over")));
  drop.addEventListener("dragleave", () => drop.classList.remove("over"));
  drop.addEventListener("drop", (e) => {
    e.preventDefault();
    drop.classList.remove("over");
    handle((e as DragEvent).dataTransfer?.files?.[0]);
  });
  root.addEventListener("click", async (e) => {
    const id = (e.target as HTMLElement).closest<HTMLElement>("[data-undo]")?.dataset.undo;
    if (!id) return;
    const imp = state.imports.find((i) => i.id === id)!;
    if (!confirm(`Perutaanko tuonti ${fiDate(imp.date)} (${imp.fileName})? Sen myynnit palautetaan varastosaldoihin.`)) return;
    state.movements = state.movements.filter((m) => m.importId !== id);
    state.imports = state.imports.filter((i) => i.id !== id);
    await save("movements", "imports");
    toast("Tuonti peruttu.");
    app.render();
  });
}

// ----- Vaihe 2: sarakkeet -----
function stepMap(root: HTMLElement, s: Session) {
  const { table: t, g } = s;
  const w = t[0].length;
  const { rows, skipped } = extract(t, g);
  const total = rows.reduce((a, r) => a + r.qty, 0);
  const cols = (sel: number) =>
    Array.from({ length: w }, (_, c) => `<option value="${c}"${c === sel ? " selected" : ""}>${esc(colLabel(t, g, c))}</option>`).join("");
  const hdrs = t
    .slice(0, 40)
    .map((r, i) => `<option value="${i}"${i === g.headerRow ? " selected" : ""}>Rivi ${i + 1}: ${esc(r.filter((c) => c != null).slice(0, 4).join(" | ").slice(0, 60))}</option>`)
    .join("");
  const prev = t.slice(g.headerRow, g.headerRow + 9);
  root.innerHTML = `<div class="steps"><span>1 Tiedosto</span><b>2 Sarakkeet</b><span>3 Tarkistus</span></div>
    <div class="card">
      <h2>${esc(s.fileName)}</h2>
      <div class="form">
        <div class="row3">
          <label>Otsikkorivi<select id="hr">${hdrs}</select></label>
          <label>Tuotteen nimi<select id="nc">${cols(g.nameCol)}</select></label>
          <label>Myyty määrä<select id="qc">${cols(g.qtyCol)}</select></label>
          <label>Tuoteryhmä (valinnainen)<select id="gc"><option value="-1">– ei käytössä –</option>${cols(g.groupCol)}</select></label>
        </div>
        <label style="max-width:16rem">Myyntipäivä (jakson viimeinen päivä)<input type="date" id="date" value="${s.date}" max="${today()}"></label>
      </div>
      <div class="scroll"><table class="preview"><tbody>${prev
        .map(
          (r, i) =>
            `<tr class="${i === 0 ? "hdr" : ""}">${r
              .map((c, ci) => `<td class="${ci === g.nameCol ? "sel-n" : ci === g.qtyCol ? "sel-q" : ""}">${esc(c ?? "")}</td>`)
              .join("")}</tr>`
        )
        .join("")}</tbody></table></div>
      <p class="${rows.length ? "" : "bad"}">Löytyi <b>${rows.length}</b> eri tuotetta, myyty yhteensä <b>${num(total)}</b> kpl.${skipped ? ` <span class="muted">(${skipped} väliotsikko-/summariviä ohitettu)</span>` : ""}</p>
      <div class="actions">
        <button class="btn" id="back">← Vaihda tiedosto</button><span class="grow"></span>
        <button class="btn primary" id="next"${rows.length ? "" : " disabled"}>Jatka →</button>
      </div>
    </div>`;
  const upd = (k: keyof Guess, id: string) =>
    $(root, id).addEventListener("change", (e) => {
      g[k] = Number((e.target as HTMLSelectElement).value);
      app.render();
    });
  upd("headerRow", "#hr");
  upd("nameCol", "#nc");
  upd("qtyCol", "#qc");
  upd("groupCol", "#gc");
  $(root, "#date").addEventListener("change", (e) => (s.date = (e.target as HTMLInputElement).value || today()));
  $(root, "#back").addEventListener("click", () => ((ses = null), app.render()));
  $(root, "#next").addEventListener("click", () => {
    if (g.nameCol === g.qtyCol) return toast("Nimi ja määrä eivät voi olla sama sarake.", "err");
    s.rows = rows.sort((a, b) => a.name.localeCompare(b.name, "fi"));
    s.decisions = new Map();
    for (const r of s.rows) {
      const key = norm(r.name);
      if (linkByKey(key)) continue;
      const p = productByName(r.name);
      if (p && p.active) s.decisions.set(key, { kind: "product", productId: p.id, qty: 1 });
    }
    s.step = 3;
    app.render();
  });
}

// ----- Vaihe 3: tarkistus ja kirjaus -----
function stepReview(root: HTMLElement, s: Session) {
  const open = () => s.rows.filter((r) => !linkByKey(norm(r.name)) && !s.decisions.has(norm(r.name)));
  const badge = (key: string) => {
    const l = linkByKey(key);
    if (l) return l.ignore ? `<span class="badge">Ei seurantaa</span>` : `<span class="badge ok">Kohdistettu</span>`;
    const d = s.decisions.get(key);
    if (!d) return `<span class="badge bad">Valitse</span>`;
    if (d.kind === "new") return `<span class="badge new">Uusi tuote</span>`;
    if (d.kind === "ignore") return `<span class="badge">Ei seurantaa</span>`;
    return `<span class="badge ok">Kohdistettu</span>`;
  };
  const control = (r: SaleRow, key: string) => {
    const l = linkByKey(key);
    if (l) return `<span class="${l.ignore ? "muted" : ""}">${linkText(l)}</span>`;
    const d = s.decisions.get(key);
    const pname = d?.kind === "product" ? (state.products.find((p) => p.id === d.productId)?.name ?? "") : "";
    const q = d?.kind === "product" ? String(d.qty).replace(".", ",") : "1";
    const dis = d && d.kind !== "product";
    return `<div class="pick">
      <input class="pq" inputmode="decimal" value="${q}" title="Montako yksikköä varastosta vähenee yhtä myytyä kohti"${dis ? " disabled" : ""}>
      <span>×</span>
      <input class="pn" list="dl-products" placeholder="Valitse varastotuote…" value="${esc(pname)}"${dis ? " disabled" : ""}>
      <button class="btn small${d?.kind === "new" ? " on" : ""}" data-act="new">Uusi tuote</button>
      <button class="btn small${d?.kind === "ignore" ? " on" : ""}" data-act="ignore">Ei seurantaa</button>
    </div>`;
  };
  const n = open().length;
  const hasGroups = s.rows.some((r) => r.group);
  const gm = new Map<string, number>();
  for (const r of open()) gm.set(r.group, (gm.get(r.group) ?? 0) + 1);
  const groups = [...gm].sort((a, b) => a[0].localeCompare(b[0], "fi"));
  const nNew = [...s.decisions.values()].filter((d) => d.kind === "new").length;
  root.innerHTML = `<div class="steps"><span>1 Tiedosto</span><span>2 Sarakkeet</span><b>3 Tarkistus</b></div>
    ${productDatalist()}
    <p class="lead">Myynnit ${fiDate(s.date)} tiedostosta <b>${esc(s.fileName)}</b>. Uusille kassan tuotteille valitaan kerran, mitä varastosta vähennetään – jatkossa ne kohdistuvat automaattisesti.</p>
    ${
      n || (nNew && !hasGroups)
        ? `<div class="card bulk">
            ${n ? `<div class="bulk-row"><b>${n} tuotetta odottaa valintaa.</b> Valitse varastossa pidettävät kioskituotteet (juomat, makeiset ym.) ja merkitse ruoka-annokset ja muut pois seurannasta.</div>
            ${groups
              .map(
                ([g, c]) =>
                  `<div class="bulk-row" data-group="${esc(g)}"><span class="bulk-name">${g ? esc(g) : hasGroups ? "(ei ryhmää)" : "Kaikki puuttuvat"} <span class="muted">${c} kpl</span></span>
                  <button class="btn small" data-bulk="new">Varastotuotteiksi</button>
                  <button class="btn small" data-bulk="ignore">Ei seurantaa</button></div>`
              )
              .join("")}` : ""}
            ${hasGroups ? `<div class="bulk-row muted">Uudet varastotuotteet saavat kategoriakseen kassan tuoteryhmän.</div>` : `<label>Uusien tuotteiden kategoria <select id="newcat">${catOptions(s.newCat)}</select></label>`}
          </div>`
        : ""
    }
    <table class="review"><thead><tr><th>Kassan tuote</th>${hasGroups ? "<th>Ryhmä</th>" : ""}<th class="r">Myyty</th><th>Tila</th><th>Vähennetään varastosta (yhtä myytyä kohti)</th></tr></thead><tbody>${s.rows
      .map((r) => {
        const key = norm(r.name);
        return `<tr data-key="${esc(key)}"><td>${esc(r.name)}</td>${hasGroups ? `<td class="muted">${esc(r.group)}</td>` : ""}<td class="r"><b>${num(r.qty)}</b></td><td class="st">${badge(key)}</td><td>${control(r, key)}</td></tr>`;
      })
      .join("")}</tbody></table>
    <div class="actions sticky">
      <button class="btn" id="back">← Takaisin</button>
      <button class="btn" id="cancel">Keskeytä</button>
      <span class="grow"></span>
      <span id="sum" class="muted"></span>
      <button class="btn primary big" id="commit">Kirjaa myynnit varastoon</button>
    </div>`;
  const sum = () => {
    const o = open().length;
    $(root, "#sum").textContent = o ? `${o} tuotetta ilman valintaa` : "Kaikki rivit käsitelty";
    $<HTMLButtonElement>(root, "#commit").disabled = o > 0;
  };
  sum();

  const rowOf = (el: Element) => el.closest<HTMLElement>("tr[data-key]")!;
  const readPick = (tr: HTMLElement) => {
    const key = tr.dataset.key!;
    const p = productByName($<HTMLInputElement>(tr, ".pn").value);
    const q = parseNum($<HTMLInputElement>(tr, ".pq").value);
    if (p && q !== null && q > 0) s.decisions.set(key, { kind: "product", productId: p.id, qty: q });
    else s.decisions.delete(key);
    $(tr, ".st").innerHTML = badge(key);
    sum();
  };
  root.addEventListener("change", (e) => {
    const el = e.target as HTMLElement;
    if (el.matches(".pn,.pq")) readPick(rowOf(el));
    if (el.id === "newcat") s.newCat = (el as HTMLSelectElement).value;
  });
  root.addEventListener("input", (e) => {
    const el = e.target as HTMLElement;
    if (el.matches(".pn") && productByName((el as HTMLInputElement).value)) readPick(rowOf(el));
  });
  root.addEventListener("click", (e) => {
    const b = (e.target as HTMLElement).closest<HTMLElement>("[data-act]");
    if (!b) return;
    const key = rowOf(b).dataset.key!;
    const kind = b.dataset.act as "new" | "ignore";
    if (s.decisions.get(key)?.kind === kind) s.decisions.delete(key);
    else s.decisions.set(key, { kind });
    app.render();
  });
  root.addEventListener("click", (e) => {
    const b = (e.target as HTMLElement).closest<HTMLElement>("[data-bulk]");
    if (!b) return;
    const group = b.closest<HTMLElement>("[data-group]")!.dataset.group!;
    const kind = b.dataset.bulk as "new" | "ignore";
    for (const r of open()) if (r.group === group) s.decisions.set(norm(r.name), { kind });
    app.render();
  });
  $(root, "#back").addEventListener("click", () => ((s.step = 2), app.render()));
  $(root, "#cancel").addEventListener("click", () => {
    if (confirm("Keskeytetäänkö tuonti? Mitään ei kirjata.")) (ses = null), app.render();
  });
  $(root, "#commit").addEventListener("click", async () => {
    if (open().length) return;
    const imp: ImportRec = {
      id: uid(), date: s.date, fileName: s.fileName, hash: s.hash, ts: Date.now(), rows: s.rows.length,
    };
    let created = 0;
    let moved = 0;
    for (const r of s.rows) {
      const key = norm(r.name);
      let l = linkByKey(key);
      if (!l) {
        const d = s.decisions.get(key)!;
        l = { id: uid(), key, name: r.name, ignore: d.kind === "ignore", components: [] };
        if (d.kind === "product") l.components.push({ productId: d.productId, qty: d.qty });
        else if (d.kind === "new") {
          const ex = productByName(r.name);
          if (ex) ex.active = true;
          const category = r.group || s.newCat;
          if (!state.settings.categories.some((c) => norm(c.name) === norm(category)))
            state.settings.categories.push({ name: category, alcohol: false });
          const p = ex ?? newProduct({
            name: r.name,
            category: state.settings.categories.find((c) => norm(c.name) === norm(category))!.name,
          });
          if (!ex) created++;
          l.components.push({ productId: p.id, qty: 1 });
        }
        state.links.push(l);
      }
      if (l.ignore) continue;
      for (const c of l.components) {
        addMove({
          date: s.date, type: "myynti", productId: c.productId,
          qty: -r.qty * c.qty, note: r.name, importId: imp.id, ts: imp.ts,
        });
        moved++;
      }
    }
    state.imports.push(imp);
    state.settings.mapName = String(s.table[s.g.headerRow][s.g.nameCol] ?? "").trim() || undefined;
    state.settings.mapQty = String(s.table[s.g.headerRow][s.g.qtyCol] ?? "").trim() || undefined;
    await save();
    ses = null;
    toast(`Myynnit kirjattu: ${moved} varastotapahtumaa${created ? `, ${created} uutta tuotetta` : ""}.`);
    app.go("yleiskatsaus");
  });
}
