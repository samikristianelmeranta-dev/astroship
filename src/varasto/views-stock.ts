// Näkymät: Saapuneet, Hävikki, Inventaario, Tapahtumat, Raportit, Asetukset
import {
  state, save, addMove, isRemote, balances, isAlcohol, newProduct, productById, productByName,
  replaceState, TYPE_LABEL, WASTE_REASONS, type MoveType, type Product,
} from "./db";
import { $, app, download, downloadCsv, esc, eur, fiDate, norm, num, parseNum, toast, today } from "./util";
import { catOptions, productDatalist } from "./views-products";

// ---------- Saapuneet / Hävikki ----------
export function viewEntry(root: HTMLElement, type: "osto" | "havikki") {
  const osto = type === "osto";
  const recent = state.movements
    .filter((m) => m.type === type)
    .sort((a, b) => b.ts - a.ts)
    .slice(0, 15);
  root.innerHTML = `${productDatalist()}
    <div class="card"><div class="form">
      <div class="row2">
        <label>Päivämäärä<input type="date" id="date" value="${today()}" max="${today()}"></label>
        ${
          osto
            ? `<label>Toimittaja / lähetteen numero<input id="note" placeholder="esim. Tukku, lähete 12345"></label>`
            : `<label>Syy<select id="note">${WASTE_REASONS.map((r) => `<option>${r}</option>`).join("")}</select></label>`
        }
      </div>
      <div id="rows"><div class="erow head"><span>Tuote</span><span>Määrä</span>${osto ? "<span>Ostohinta / yks. (alv 0 %)</span>" : ""}<span></span></div></div>
      <button type="button" class="btn" id="more">＋ Lisää rivejä</button>
      <div class="actions"><span class="grow"></span><button class="btn primary big" id="save">${osto ? "Kirjaa saapuneet varastoon" : "Kirjaa hävikki"}</button></div>
    </div></div>
    <div class="card"><h2>Viimeisimmät kirjaukset</h2>${
      recent.length
        ? `<table><thead><tr><th>Pvm</th><th>Tuote</th><th class="r">Määrä</th><th>${osto ? "Toimittaja" : "Syy"}</th></tr></thead><tbody>${recent
            .map((m) => {
              const p = productById(m.productId);
              return `<tr><td>${fiDate(m.date)}</td><td>${esc(p?.name ?? "?")}</td><td class="r">${num(Math.abs(m.qty))} ${esc(p?.unit ?? "")}</td><td>${esc(m.note)}</td></tr>`;
            })
            .join("")}</tbody></table>`
        : `<p class="muted">Ei kirjauksia.</p>`
    }</div>`;
  const rows = $(root, "#rows");
  const addRows = (n: number) => {
    for (let i = 0; i < n; i++) {
      const d = document.createElement("div");
      d.className = "erow";
      d.innerHTML = `<input class="en" list="dl-products" placeholder="Tuote…"><input class="eq" inputmode="decimal" placeholder="0">${osto ? `<input class="ec" inputmode="decimal" placeholder="ei muutosta">` : ""}<span class="eu muted"></span>`;
      rows.appendChild(d);
    }
  };
  addRows(5);
  $(root, "#more").addEventListener("click", () => addRows(5));
  rows.addEventListener("change", (e) => {
    const el = e.target as HTMLInputElement;
    if (!el.matches(".en")) return;
    const p = productByName(el.value);
    $(el.parentElement!, ".eu").textContent = p ? p.unit : el.value.trim() ? (osto ? "uusi tuote" : "ei löydy") : "";
    const ec = el.parentElement!.querySelector<HTMLInputElement>(".ec");
    if (ec) ec.placeholder = p ? String(p.cost).replace(".", ",") : "0,00";
  });
  $(root, "#save").addEventListener("click", async () => {
    const date = $<HTMLInputElement>(root, "#date").value || today();
    const note = $<HTMLInputElement>(root, "#note").value.trim();
    const items: { name: string; p?: Product; qty: number; cost: number | null }[] = [];
    for (const r of rows.querySelectorAll<HTMLElement>(".erow:not(.head)")) {
      const name = $<HTMLInputElement>(r, ".en").value.trim().replace(/\s+/g, " ");
      const qs = $<HTMLInputElement>(r, ".eq").value.trim();
      if (!name && !qs) continue;
      const qty = parseNum(qs);
      if (!name || qty === null || qty <= 0) return toast(`Tarkista rivi: "${name || "?"}" – määrän pitää olla suurempi kuin 0.`, "err");
      const cs = r.querySelector<HTMLInputElement>(".ec")?.value.trim();
      const cost = cs ? parseNum(cs) : null;
      if (cs && (cost === null || cost < 0)) return toast(`Tarkista ostohinta: "${name}".`, "err");
      items.push({ name, p: productByName(name), qty, cost });
    }
    if (!items.length) return toast("Täytä vähintään yksi rivi.", "err");
    const unknown = [...new Set(items.filter((i) => !i.p).map((i) => i.name))];
    if (unknown.length) {
      if (!osto) return toast(`Tuotetta ei löydy: ${unknown.join(", ")}`, "err");
      if (!confirm(`Näitä tuotteita ei ole vielä varastossa:\n\n${unknown.join("\n")}\n\nLuodaanko ne uusina tuotteina?`)) return;
    }
    for (const i of items) {
      const p = i.p ?? productByName(i.name) ?? newProduct({ name: i.name });
      p.active = true;
      if (osto && i.cost !== null) p.cost = i.cost;
      addMove({ date, type, productId: p.id, qty: osto ? i.qty : -i.qty, note });
    }
    await save("movements", "products");
    toast(`${items.length} riviä kirjattu.`);
    app.render();
  });
}

// ---------- Inventaario ----------
const counted = new Map<string, string>();
let icat = "";

export function viewCount(root: HTMLElement) {
  root.innerHTML = `<p class="lead">Laske hyllyt ja syötä todelliset määrät. Tyhjäksi jätettyjä rivejä ei muuteta. Tallennus korjaa saldot ja kirjaa erot inventaarioeroina.</p>
    <div class="toolbar no-print">
      <label>Päivämäärä <input type="date" id="date" value="${today()}" max="${today()}"></label>
      <select id="cat"><option value="">Kaikki kategoriat</option>${catOptions(icat)}</select>
      <span class="grow"></span>
      <button class="btn" id="print">🖨 Tulosta laskentalista</button>
    </div>
    <div id="tbl"></div>
    <div class="actions sticky no-print"><span class="grow"></span><span id="sum" class="muted"></span><button class="btn primary big" id="save">Tallenna inventaario</button></div>`;
  const tbl = $(root, "#tbl");
  const bal = balances();
  const sum = () => {
    const n = [...counted.values()].filter((v) => v.trim() !== "").length;
    $(root, "#sum").textContent = n ? `${n} tuotetta laskettu` : "";
  };
  const diffText = (p: Product, v: string) => {
    const c = parseNum(v);
    if (v.trim() === "") return "";
    if (c === null || c < 0) return `<span class="bad">virhe</span>`;
    const d = c - (bal.get(p.id) ?? 0);
    return Math.abs(d) < 0.0005 ? "±0" : `<span class="${d < 0 ? "bad" : "okc"}">${d > 0 ? "+" : ""}${num(d)}</span>`;
  };
  const draw = () => {
    const rows = state.products
      .filter((p) => p.active && (!icat || p.category === icat))
      .sort((a, b) => a.category.localeCompare(b.category, "fi") || a.name.localeCompare(b.name, "fi"));
    let last = "";
    tbl.innerHTML = rows.length
      ? `<table class="count"><thead><tr><th>Tuote</th><th class="r">Saldo nyt</th><th class="r">Laskettu</th><th class="r no-print">Ero</th></tr></thead><tbody>${rows
          .map((p) => {
            const g = p.category !== last ? `<tr class="group"><td colspan="4">${esc((last = p.category))}</td></tr>` : "";
            const v = counted.get(p.id) ?? "";
            return `${g}<tr data-id="${p.id}"><td>${esc(p.name)}</td><td class="r">${num(bal.get(p.id) ?? 0)} ${esc(p.unit)}</td><td class="r"><input class="cnt" inputmode="decimal" value="${esc(v)}"></td><td class="r no-print df">${diffText(p, v)}</td></tr>`;
          })
          .join("")}</tbody></table>`
      : `<p class="muted pad">Ei tuotteita.</p>`;
    sum();
  };
  draw();
  tbl.addEventListener("input", (e) => {
    const el = e.target as HTMLInputElement;
    if (!el.matches(".cnt")) return;
    const tr = el.closest<HTMLElement>("tr")!;
    const p = productById(tr.dataset.id!)!;
    counted.set(p.id, el.value);
    $(tr, ".df").innerHTML = diffText(p, el.value);
    sum();
  });
  // Enter siirtää seuraavaan kenttään
  tbl.addEventListener("keydown", (e) => {
    if ((e as KeyboardEvent).key !== "Enter") return;
    const all = [...tbl.querySelectorAll<HTMLInputElement>(".cnt")];
    all[all.indexOf(e.target as HTMLInputElement) + 1]?.focus();
  });
  $(root, "#cat").addEventListener("change", (e) => ((icat = (e.target as HTMLSelectElement).value), draw()));
  $(root, "#print").addEventListener("click", () => window.print());
  $(root, "#save").addEventListener("click", async () => {
    const date = $<HTMLInputElement>(root, "#date").value || today();
    const changes: { p: Product; d: number }[] = [];
    let n = 0;
    for (const [id, v] of counted) {
      if (v.trim() === "") continue;
      const p = productById(id);
      const c = parseNum(v);
      if (!p) continue;
      if (c === null || c < 0) return toast(`Tarkista laskettu määrä: ${p.name}`, "err");
      n++;
      const d = c - (bal.get(id) ?? 0);
      if (Math.abs(d) >= 0.0005) changes.push({ p, d });
    }
    if (!n) return toast("Syötä vähintään yksi laskettu määrä.", "err");
    if (!confirm(`Tallennetaanko inventaario? ${n} tuotetta laskettu, ${changes.length} saldoa muuttuu.`)) return;
    for (const { p, d } of changes)
      addMove({ date, type: "inventaario", productId: p.id, qty: d, note: "Inventaario" });
    await save("movements");
    counted.clear();
    toast(`Inventaario tallennettu, ${changes.length} saldoa korjattu.`);
    app.render();
  });
}

// ---------- Tapahtumat ----------
const tf = { type: "", q: "", from: "", to: "" };
export function viewMoves(root: HTMLElement) {
  root.innerHTML = `<div class="toolbar">
      <input type="search" id="q" placeholder="Hae tuotetta…" value="${esc(tf.q)}">
      <select id="type"><option value="">Kaikki tyypit</option>${(Object.keys(TYPE_LABEL) as MoveType[])
        .map((t) => `<option value="${t}"${tf.type === t ? " selected" : ""}>${TYPE_LABEL[t]}</option>`)
        .join("")}</select>
      <label>Alkaen <input type="date" id="from" value="${tf.from}"></label>
      <label>Asti <input type="date" id="to" value="${tf.to}"></label>
      <span class="grow"></span>
      <button class="btn" id="csv">⬇ Excel (CSV)</button>
    </div><div id="tbl"></div>`;
  const tbl = $(root, "#tbl");
  const filtered = () =>
    state.movements
      .filter(
        (m) =>
          (!tf.type || m.type === tf.type) &&
          (!tf.from || m.date >= tf.from) &&
          (!tf.to || m.date <= tf.to) &&
          (!tf.q || norm(productById(m.productId)?.name).includes(norm(tf.q)))
      )
      .sort((a, b) => b.date.localeCompare(a.date) || b.ts - a.ts);
  const draw = () => {
    const all = filtered();
    const rows = all.slice(0, 300);
    tbl.innerHTML = rows.length
      ? `<table><thead><tr><th>Pvm</th><th>Tyyppi</th><th>Tuote</th><th class="r">Muutos</th><th>Lisätieto</th><th></th></tr></thead><tbody>${rows
          .map((m) => {
            const p = productById(m.productId);
            return `<tr><td>${fiDate(m.date)}</td><td><span class="badge t-${m.type}">${TYPE_LABEL[m.type]}</span></td><td>${esc(p?.name ?? "?")}</td><td class="r ${m.qty < 0 ? "bad" : "okc"}">${m.qty > 0 ? "+" : ""}${num(m.qty)} ${esc(p?.unit ?? "")}</td><td>${esc(m.note)}</td><td class="r">${m.importId ? "" : `<button class="btn small ghost" data-del="${m.id}" title="Poista kirjaus">✕</button>`}</td></tr>`;
          })
          .join("")}</tbody></table><p class="muted">${all.length > 300 ? `Näytetään 300 uusinta / ${all.length}. Rajaa hakua tai lataa Exceliin.` : `${all.length} tapahtumaa.`} Tuotuja myyntejä perutaan Myyntien tuonti ‑sivulta.</p>`
      : `<p class="muted pad">Ei tapahtumia.</p>`;
  };
  draw();
  const bind = (id: string, k: keyof typeof tf, ev = "change") =>
    $(root, id).addEventListener(ev, (e) => ((tf[k] = (e.target as HTMLInputElement).value), draw()));
  bind("#q", "q", "input");
  bind("#type", "type");
  bind("#from", "from");
  bind("#to", "to");
  tbl.addEventListener("click", async (e) => {
    const id = (e.target as HTMLElement).closest<HTMLElement>("[data-del]")?.dataset.del;
    if (!id || !confirm("Poistetaanko kirjaus? Saldo palautuu vastaavasti.")) return;
    state.movements = state.movements.filter((m) => m.id !== id);
    await save("movements");
    draw();
  });
  $(root, "#csv").addEventListener("click", () =>
    downloadCsv(`tapahtumat-${today()}.csv`, [
      ["Pvm", "Tyyppi", "Tuote", "Kategoria", "Muutos", "Yksikkö", "Lisätieto"],
      ...filtered().map((m) => {
        const p = productById(m.productId);
        return [fiDate(m.date), TYPE_LABEL[m.type], p?.name ?? "", p?.category ?? "", m.qty, p?.unit ?? "", m.note];
      }),
    ])
  );
}

// ---------- Raportit ----------
const rf = { from: today().slice(0, 8) + "01", to: today(), cat: "" };
export function viewReport(root: HTMLElement) {
  root.innerHTML = `<div class="toolbar no-print">
      <label>Alkaen <input type="date" id="from" value="${rf.from}"></label>
      <label>Asti <input type="date" id="to" value="${rf.to}"></label>
      <select id="cat"><option value="">Kaikki kategoriat</option><option value="*alk"${rf.cat === "*alk" ? " selected" : ""}>Vain alkoholi</option>${catOptions(rf.cat)}</select>
      <span class="grow"></span>
      <button class="btn" id="print">🖨 Tulosta</button>
      <button class="btn" id="csv">⬇ Excel (CSV)</button>
    </div><div id="tbl"></div>`;
  const tbl = $(root, "#tbl");
  const calc = () => {
    const acc = new Map<string, { start: number; osto: number; myynti: number; havikki: number; inventaario: number }>();
    const get = (id: string) => {
      let a = acc.get(id);
      if (!a) acc.set(id, (a = { start: 0, osto: 0, myynti: 0, havikki: 0, inventaario: 0 }));
      return a;
    };
    for (const m of state.movements) {
      if (m.date > rf.to) continue;
      if (m.date < rf.from) get(m.productId).start += m.qty;
      else get(m.productId)[m.type] += m.qty;
    }
    return state.products
      .filter((p) => acc.has(p.id) && (!rf.cat || (rf.cat === "*alk" ? isAlcohol(p.category) : p.category === rf.cat)))
      .sort((a, b) => a.category.localeCompare(b.category, "fi") || a.name.localeCompare(b.name, "fi"))
      .map((p) => {
        const a = acc.get(p.id)!;
        const end = a.start + a.osto + a.myynti + a.havikki + a.inventaario;
        return { p, ...a, end, value: Math.max(0, end) * p.cost };
      });
  };
  const draw = () => {
    const rows = calc();
    const tot = (f: (r: (typeof rows)[number]) => number) => rows.reduce((s, r) => s + f(r), 0);
    tbl.innerHTML = rows.length
      ? `<h2 class="print-only">Varastoraportti ${fiDate(rf.from)} – ${fiDate(rf.to)}</h2>
        <div class="stats">
          <div class="stat"><span>Varaston arvo ${fiDate(rf.to)}</span><b>${eur(tot((r) => r.value))}</b></div>
          <div class="stat"><span>Ostot jaksolla</span><b>${eur(tot((r) => r.osto * r.p.cost))}</b></div>
          <div class="stat"><span>Myydyn tavaran ostoarvo</span><b>${eur(tot((r) => -r.myynti * r.p.cost))}</b></div>
          <div class="stat"><span>Hävikki</span><b>${eur(tot((r) => -r.havikki * r.p.cost))}</b></div>
          <div class="stat"><span>Inventaarioero</span><b>${eur(tot((r) => r.inventaario * r.p.cost))}</b></div>
        </div>
        <div class="scroll"><table><thead><tr><th>Tuote</th><th>Kategoria</th><th class="r">Alkusaldo</th><th class="r">Saapunut</th><th class="r">Myyty</th><th class="r">Hävikki</th><th class="r">Inv.ero</th><th class="r">Loppusaldo</th><th class="r">Arvo</th></tr></thead><tbody>${rows
          .map(
            (r) =>
              `<tr><td>${esc(r.p.name)}</td><td>${esc(r.p.category)}</td><td class="r">${num(r.start)}</td><td class="r">${num(r.osto)}</td><td class="r">${num(-r.myynti)}</td><td class="r">${num(-r.havikki)}</td><td class="r">${r.inventaario > 0 ? "+" : ""}${num(r.inventaario)}</td><td class="r"><b>${num(r.end)}</b> ${esc(r.p.unit)}</td><td class="r">${eur(r.value)}</td></tr>`
          )
          .join("")}</tbody></table></div><p class="muted">Arvot on laskettu tuotteen nykyisellä ostohinnalla (alv 0 %).</p>`
      : `<p class="muted pad">Ei tapahtumia valitulla rajauksella.</p>`;
  };
  draw();
  const bind = (id: string, k: keyof typeof rf) =>
    $(root, id).addEventListener("change", (e) => ((rf[k] = (e.target as HTMLInputElement).value), draw()));
  bind("#from", "from");
  bind("#to", "to");
  bind("#cat", "cat");
  $(root, "#print").addEventListener("click", () => window.print());
  $(root, "#csv").addEventListener("click", () =>
    downloadCsv(`varastoraportti-${rf.from}-${rf.to}.csv`, [
      ["Tuote", "Kategoria", "Yksikkö", "Alkusaldo", "Saapunut", "Myyty", "Hävikki", "Inventaarioero", "Loppusaldo", "Ostohinta", "Arvo"],
      ...calc().map((r) => [r.p.name, r.p.category, r.p.unit, r.start, r.osto, -r.myynti, -r.havikki, r.inventaario, r.end, r.p.cost, Math.round(r.value * 100) / 100]),
    ])
  );
}

// ---------- Asetukset ----------
export function viewSettings(root: HTMLElement) {
  const lb = state.settings.lastBackup;
  root.innerHTML = `<div class="card"><h2>Varmuuskopio</h2>
      <p>${
        isRemote()
          ? "Tiedot tallentuvat verkkosivuston tietokantaan ja ovat käytössä kaikilla laitteilla. Varmuuskopio kannattaa silti ladata talteen säännöllisesti."
          : "Kaikki tiedot tallentuvat <b>vain tämän laitteen tähän selaimeen</b>. Ota varmuuskopio säännöllisesti ja säilytä se muualla (sähköposti, pilvi, muistitikku). Samalla tiedostolla tiedot voi siirtää toiselle laitteelle."
      }</p>
      <p class="muted">Viimeisin varmuuskopio: ${lb ? new Date(lb).toLocaleString("fi-FI") : "ei otettu"}</p>
      <div class="actions"><button class="btn primary" id="backup">⬇ Lataa varmuuskopio</button>
      <label class="btn">⬆ Palauta varmuuskopiosta<input type="file" id="restore" accept=".json" hidden></label></div>
    </div>
    <div class="card"><h2>Kategoriat</h2>
      <table><thead><tr><th>Kategoria</th><th>Alkoholi</th><th class="r">Tuotteita</th><th></th></tr></thead><tbody>${state.settings.categories
        .map((c, i) => {
          const n = state.products.filter((p) => p.category === c.name).length;
          return `<tr><td>${esc(c.name)}</td><td><input type="checkbox" data-alc="${i}"${c.alcohol ? " checked" : ""}></td><td class="r">${n}</td><td class="r">${n ? "" : `<button class="btn small ghost" data-rm="${i}">✕</button>`}</td></tr>`;
        })
        .join("")}</tbody></table>
      <form class="toolbar" id="addcat"><input name="name" placeholder="Uusi kategoria" required><button class="btn">Lisää</button></form>
    </div>
    <div class="card"><h2>Tyhjennä kaikki tiedot</h2>
      <p class="muted">Poistaa tuotteet, kohdistukset ja koko tapahtumahistorian pysyvästi. Ota ensin varmuuskopio.</p>
      <button class="btn danger" id="wipe">Tyhjennä…</button>
    </div>`;
  $(root, "#backup").addEventListener("click", async () => {
    state.settings.lastBackup = Date.now();
    await save("settings");
    download(
      `kipsa-varasto-${today()}.json`,
      new Blob([JSON.stringify({ app: "kipsa-varasto", version: 1, ...state })], { type: "application/json" })
    );
    app.render();
  });
  $(root, "#restore").addEventListener("change", async (e) => {
    const f = (e.target as HTMLInputElement).files?.[0];
    if (!f) return;
    try {
      const d = JSON.parse(await f.text());
      if (d.app !== "kipsa-varasto" || !Array.isArray(d.products) || !Array.isArray(d.movements))
        throw new Error("Tiedosto ei ole tämän ohjelman varmuuskopio.");
      if (!confirm(`Palautetaanko varmuuskopio (${d.products.length} tuotetta, ${d.movements.length} tapahtumaa)? Nykyiset tiedot korvataan.`)) return;
      await replaceState(d);
      toast("Varmuuskopio palautettu.");
      app.render();
    } catch (err) {
      toast((err as Error).message || "Palautus epäonnistui.", "err");
    }
  });
  root.addEventListener("change", async (e) => {
    const i = (e.target as HTMLElement).dataset?.alc;
    if (i === undefined) return;
    state.settings.categories[+i].alcohol = (e.target as HTMLInputElement).checked;
    await save("settings");
  });
  root.addEventListener("click", async (e) => {
    const i = (e.target as HTMLElement).closest<HTMLElement>("[data-rm]")?.dataset.rm;
    if (i === undefined) return;
    state.settings.categories.splice(+i, 1);
    await save("settings");
    app.render();
  });
  $(root, "#addcat").addEventListener("submit", async (e) => {
    e.preventDefault();
    const name = String(new FormData(e.target as HTMLFormElement).get("name")).trim();
    if (!name || state.settings.categories.some((c) => norm(c.name) === norm(name)))
      return toast("Kategoria on jo olemassa.", "err");
    state.settings.categories.push({ name, alcohol: false });
    await save("settings");
    app.render();
  });
  $(root, "#wipe").addEventListener("click", async () => {
    if (prompt('Kaikki tiedot poistetaan pysyvästi. Kirjoita POISTA vahvistaaksesi.') !== "POISTA") return;
    await replaceState({});
    toast("Tiedot tyhjennetty.");
    app.render();
  });
}
