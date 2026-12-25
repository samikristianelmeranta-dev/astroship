// Näkymät: Yleiskatsaus, Tuotteet, Kohdistukset
import {
  state, save, balances, isRemote, productById, productByName, newProduct, UNITS,
  type Product, type Link,
} from "./db";
import { $, app, esc, eur, fiDate, modal, norm, num, parseNum, toast, uid } from "./util";

export const catOptions = (sel = "") =>
  state.settings.categories
    .map((c) => `<option${c.name === sel ? " selected" : ""}>${esc(c.name)}</option>`)
    .join("");

export const productDatalist = () =>
  `<datalist id="dl-products">${state.products
    .filter((p) => p.active)
    .sort((a, b) => a.name.localeCompare(b.name, "fi"))
    .map((p) => `<option value="${esc(p.name)}">`)
    .join("")}</datalist>`;

// ---------- Yleiskatsaus ----------
export function viewDashboard(root: HTMLElement) {
  const bal = balances();
  const act = state.products.filter((p) => p.active);
  const value = act.reduce((s, p) => s + Math.max(0, bal.get(p.id) ?? 0) * p.cost, 0);
  const low = act
    .filter((p) => p.alert > 0 && (bal.get(p.id) ?? 0) <= p.alert)
    .sort((a, b) => a.name.localeCompare(b.name, "fi"));
  const neg = act.filter((p) => (bal.get(p.id) ?? 0) < -0.0005);
  const lastImp = [...state.imports].sort((a, b) => b.ts - a.ts)[0];
  const lb = state.settings.lastBackup;
  const backupOld = !isRemote() && state.movements.length > 0 && (!lb || Date.now() - lb > 7 * 864e5);

  let html = "";
  if (!state.products.length) {
    html += `<div class="card intro">
      <h2>Tervetuloa! Näin pääset alkuun</h2>
      <ol>
        <li><b>Lataa kassan myyntiraportti.</b> Ota Mandosta tuotekohtainen myyntiraportti Excel-tiedostona ja pudota se <a href="#tuonti">Myyntien tuonti</a> ‑sivulle. Kioskituotteet (juomat, makeiset ym.) voi luoda varastoon suoraan raportin riveistä, ja ruoka-annokset merkitään samalla pois varastoseurannasta.</li>
        <li><b>Tee alkuinventaario.</b> Laske hyllyt ja syötä määrät <a href="#inventaario">Inventaario</a>-sivulla – näin saldot lähtevät oikeista luvuista.</li>
        <li><b>Kirjaa saapuvat kuormat</b> <a href="#saapuneet">Saapuneet</a>-sivulla ja lataa myynnit esimerkiksi kerran päivässä tai viikossa.</li>
      </ol>
      <p class="muted">Voit myös lisätä tuotteita käsin <a href="#tuotteet">Tuotteet</a>-sivulla.</p>
    </div>`;
  }
  html += `<div class="stats">
    <div class="stat"><span>Varaston arvo (alv 0 %)</span><b>${eur(value)}</b></div>
    <div class="stat"><span>Tuotteita</span><b>${act.length}</b></div>
    <div class="stat ${low.length ? "warn" : ""}"><span>Tilattavaa</span><b>${low.length}</b></div>
    <div class="stat ${neg.length ? "bad" : ""}"><span>Saldo miinuksella</span><b>${neg.length}</b></div>
  </div>
  <div class="quick">
    <a class="btn primary big" href="#tuonti">⬆ Lataa kassan myynnit</a>
    <a class="btn big" href="#saapuneet">＋ Kirjaa saapunut tavara</a>
    <a class="btn big" href="#havikki">Kirjaa hävikki</a>
    <a class="btn big" href="#inventaario">Inventaario</a>
  </div>
  <p class="muted">Viimeisin myyntituonti: ${
    lastImp ? `${fiDate(lastImp.date)} (${esc(lastImp.fileName)})` : "ei vielä tuonteja"
  }</p>`;
  if (backupOld)
    html += `<div class="notice">Varmuuskopiota ei ole otettu ${lb ? "yli viikkoon" : "vielä kertaakaan"}. Tiedot ovat vain tämän selaimen muistissa – <a href="#asetukset">ota varmuuskopio</a>.</div>`;

  const list = (title: string, items: Product[], empty: string) =>
    `<div class="card"><h2>${title}</h2>${
      items.length
        ? `<table><thead><tr><th>Tuote</th><th class="r">Saldo</th><th class="r">Hälytysraja</th><th>Toimittaja</th></tr></thead><tbody>${items
            .map(
              (p) =>
                `<tr><td>${esc(p.name)}</td><td class="r">${num(bal.get(p.id) ?? 0)} ${esc(p.unit)}</td><td class="r">${num(p.alert)}</td><td>${esc(p.supplier)}</td></tr>`
            )
            .join("")}</tbody></table>`
        : `<p class="muted">${empty}</p>`
    }</div>`;
  html += list("Tilattavat tuotteet", low, "Ei tilattavaa. Aseta tuotteille hälytysraja, niin ne nousevat tähän saldon laskiessa.");
  if (neg.length)
    html += list(
      "Saldo miinuksella – tarkista",
      neg,
      ""
    ) + `<p class="muted">Miinussaldo tarkoittaa yleensä kirjaamatonta saapunutta tavaraa tai tekemätöntä inventaariota.</p>`;
  root.innerHTML = html;
}

// ---------- Tuotteet ----------
let pq = "";
let pcat = "";
let pInactive = false;

export function viewProducts(root: HTMLElement) {
  root.innerHTML = `<div class="toolbar">
      <input type="search" id="q" placeholder="Hae tuotetta…" value="${esc(pq)}">
      <select id="cat"><option value="">Kaikki kategoriat</option>${catOptions(pcat)}</select>
      <label class="chk"><input type="checkbox" id="inact"${pInactive ? " checked" : ""}> Näytä poistetut</label>
      <span class="grow"></span>
      <button class="btn primary" id="add">＋ Uusi tuote</button>
    </div><div id="tbl"></div>`;
  const tbl = $(root, "#tbl");
  const draw = () => {
    const bal = balances();
    const rows = state.products
      .filter(
        (p) =>
          (pInactive || p.active) &&
          (!pcat || p.category === pcat) &&
          (!pq || norm(p.name).includes(norm(pq)))
      )
      .sort((a, b) => a.name.localeCompare(b.name, "fi"));
    tbl.innerHTML = rows.length
      ? `<table class="click"><thead><tr><th>Tuote</th><th>Kategoria</th><th class="r">Saldo</th><th class="r">Ostohinta</th><th class="r">Arvo</th><th class="r">Hälytysraja</th></tr></thead><tbody>${rows
          .map((p) => {
            const b = bal.get(p.id) ?? 0;
            const cls = b < -0.0005 ? "bad" : p.alert > 0 && b <= p.alert ? "warn" : "";
            return `<tr data-id="${p.id}" class="${p.active ? "" : "inactive"}"><td>${esc(p.name)}</td><td>${esc(p.category)}</td><td class="r ${cls}"><b>${num(b)}</b> ${esc(p.unit)}</td><td class="r">${eur(p.cost)}</td><td class="r">${eur(Math.max(0, b) * p.cost)}</td><td class="r">${p.alert ? num(p.alert) : "–"}</td></tr>`;
          })
          .join("")}</tbody></table><p class="muted">${rows.length} tuotetta. Napauta riviä muokataksesi.</p>`
      : `<p class="muted pad">Ei tuotteita. Lisää tuote tai luo tuotteet suoraan kassan myyntiraportista <a href="#tuonti">Myyntien tuonti</a> ‑sivulla.</p>`;
  };
  draw();
  $(root, "#q").addEventListener("input", (e) => ((pq = (e.target as HTMLInputElement).value), draw()));
  $(root, "#cat").addEventListener("change", (e) => ((pcat = (e.target as HTMLSelectElement).value), draw()));
  $(root, "#inact").addEventListener("change", (e) => ((pInactive = (e.target as HTMLInputElement).checked), draw()));
  $(root, "#add").addEventListener("click", () => editProduct());
  tbl.addEventListener("click", (e) => {
    const tr = (e.target as HTMLElement).closest<HTMLElement>("tr[data-id]");
    if (tr) editProduct(productById(tr.dataset.id!));
  });
}

export function editProduct(p?: Product) {
  const used =
    !!p &&
    (state.movements.some((m) => m.productId === p.id) ||
      state.links.some((l) => l.components.some((c) => c.productId === p.id)));
  const units = [...new Set([...UNITS, p?.unit ?? "kpl"])];
  const dlg = modal(
    p ? "Muokkaa tuotetta" : "Uusi tuote",
    `<form class="form">
      <label>Nimi<input name="name" required value="${esc(p?.name ?? "")}"></label>
      <div class="row2">
        <label>Kategoria<select name="category">${catOptions(p?.category ?? "Muut")}</select></label>
        <label>Yksikkö<select name="unit">${units.map((u) => `<option${u === (p?.unit ?? "kpl") ? " selected" : ""}>${u}</option>`).join("")}</select></label>
      </div>
      <div class="row2">
        <label>Ostohinta / yksikkö (alv 0 %)<input name="cost" inputmode="decimal" value="${p ? String(p.cost).replace(".", ",") : ""}" placeholder="0,00"></label>
        <label>Hälytysraja<input name="alert" inputmode="decimal" value="${p?.alert ? String(p.alert).replace(".", ",") : ""}" placeholder="esim. 12"></label>
      </div>
      <label>Toimittaja<input name="supplier" value="${esc(p?.supplier ?? "")}"></label>
      ${p && !p.active ? `<p class="notice">Tuote on poistettu käytöstä. Tallennus palauttaa sen käyttöön.</p>` : ""}
      <div class="actions">
        ${p ? `<button type="button" class="btn danger" id="del">${used ? "Poista käytöstä" : "Poista"}</button>` : ""}
        <span class="grow"></span>
        <button type="button" class="btn" data-close>Peruuta</button>
        <button class="btn primary">Tallenna</button>
      </div>
    </form>`
  );
  const form = $<HTMLFormElement>(dlg, "form");
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(form);
    const name = String(f.get("name")).trim().replace(/\s+/g, " ");
    const dup = productByName(name);
    if (dup && dup.id !== p?.id) return toast("Samanniminen tuote on jo olemassa.", "err");
    const cost = parseNum(f.get("cost") || "0");
    const alert = parseNum(f.get("alert") || "0");
    if (cost === null || cost < 0 || alert === null || alert < 0)
      return toast("Tarkista ostohinta ja hälytysraja.", "err");
    const data = {
      name,
      category: String(f.get("category")),
      unit: String(f.get("unit")),
      cost,
      alert,
      supplier: String(f.get("supplier")).trim(),
      active: true,
    };
    if (p) Object.assign(p, data);
    else newProduct(data);
    await save("products");
    dlg.close();
    toast("Tuote tallennettu.");
    app.render();
  });
  dlg.querySelector("#del")?.addEventListener("click", async () => {
    if (!p) return;
    if (used) {
      if (!confirm(`Poistetaanko "${p.name}" käytöstä? Historia säilyy raporteissa.`)) return;
      p.active = false;
    } else {
      if (!confirm(`Poistetaanko "${p.name}" kokonaan?`)) return;
      state.products = state.products.filter((x) => x !== p);
    }
    await save("products");
    dlg.close();
    app.render();
  });
}

// ---------- Kohdistukset (kassan tuote -> varastotuotteet) ----------
export const linkText = (l: Link) =>
  l.ignore
    ? "Ei varastoseurantaa"
    : l.components
        .map((c) => {
          const p = productById(c.productId);
          return `${num(c.qty)} ${esc(p?.unit ?? "")} ${esc(p?.name ?? "(poistettu tuote)")}`;
        })
        .join(" + ") || "–";

let lq = "";
export function viewLinks(root: HTMLElement) {
  root.innerHTML = `<p class="lead">Kohdistus kertoo, mitä varastosta vähenee, kun kassassa myydään tuote. Yleensä se on 1 : 1. Määrää voi muuttaa (esim. kassan ”6-pack” vähentää 6 tölkkiä tai hanatuote 0,5 l tynnyristä). Ruoka-annokset ja muut tuotteet, joita ei pidetä varastossa, merkitään ”Ei varastoseurantaa” – ne ohitetaan myyntien tuonnissa automaattisesti.</p>
    <div class="toolbar">
      <input type="search" id="q" placeholder="Hae kassan tuotetta…" value="${esc(lq)}">
      <span class="grow"></span>
      <button class="btn primary" id="add">＋ Uusi kohdistus</button>
    </div><div id="tbl"></div>`;
  const tbl = $(root, "#tbl");
  const draw = () => {
    const rows = state.links
      .filter((l) => !lq || l.key.includes(norm(lq)))
      .sort((a, b) => a.name.localeCompare(b.name, "fi"));
    tbl.innerHTML = rows.length
      ? `<table class="click"><thead><tr><th>Kassan tuote</th><th>Vähentää varastosta (yhtä myytyä kohti)</th></tr></thead><tbody>${rows
          .map(
            (l) =>
              `<tr data-id="${l.id}"><td>${esc(l.name)}</td><td class="${l.ignore ? "muted" : ""}">${linkText(l)}</td></tr>`
          )
          .join("")}</tbody></table>`
      : `<p class="muted pad">Ei kohdistuksia. Ne syntyvät, kun tuot ensimmäisen myyntiraportin.</p>`;
  };
  draw();
  $(root, "#q").addEventListener("input", (e) => ((lq = (e.target as HTMLInputElement).value), draw()));
  $(root, "#add").addEventListener("click", () => editLink());
  tbl.addEventListener("click", (e) => {
    const tr = (e.target as HTMLElement).closest<HTMLElement>("tr[data-id]");
    if (tr) editLink(state.links.find((l) => l.id === tr.dataset.id));
  });
}

export function editLink(l?: Link) {
  const dlg = modal(
    l ? "Muokkaa kohdistusta" : "Uusi kohdistus",
    `<form class="form">${productDatalist()}
      <label>Kassan tuotenimi (täsmälleen kuten raportissa)<input name="name" required value="${esc(l?.name ?? "")}"${l ? " readonly" : ""}></label>
      <label class="chk"><input type="checkbox" name="ignore"${l?.ignore ? " checked" : ""}> Ei varastoseurantaa (esim. ruoka-annokset, pantti)</label>
      <div id="comps"><div class="comp-head"><span>Varastotuote</span><span>Määrä / myyty kpl</span><span></span></div></div>
      <button type="button" class="btn" id="addc">＋ Lisää rivi</button>
      <div class="actions">
        ${l ? `<button type="button" class="btn danger" id="del">Poista</button>` : ""}
        <span class="grow"></span>
        <button type="button" class="btn" data-close>Peruuta</button>
        <button class="btn primary">Tallenna</button>
      </div>
    </form>`
  );
  const comps = $(dlg, "#comps");
  const addRow = (name = "", qty = 1) => {
    const d = document.createElement("div");
    d.className = "comp";
    d.innerHTML = `<input list="dl-products" class="cn" placeholder="Valitse tuote…" value="${esc(name)}"><input class="cq" inputmode="decimal" value="${String(qty).replace(".", ",")}"><button type="button" class="btn ghost" aria-label="Poista rivi">✕</button>`;
    d.querySelector("button")!.addEventListener("click", () => d.remove());
    comps.appendChild(d);
  };
  if (l?.components.length)
    for (const c of l.components) addRow(productById(c.productId)?.name ?? "", c.qty);
  else addRow();
  $(dlg, "#addc").addEventListener("click", () => addRow());
  const form = $<HTMLFormElement>(dlg, "form");
  form.addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(form);
    const name = String(f.get("name")).trim().replace(/\s+/g, " ");
    const key = norm(name);
    const ignore = f.get("ignore") === "on";
    if (!l && state.links.some((x) => x.key === key))
      return toast("Tälle kassan tuotteelle on jo kohdistus.", "err");
    const components: Link["components"] = [];
    if (!ignore)
      for (const row of comps.querySelectorAll(".comp")) {
        const n = $<HTMLInputElement>(row, ".cn").value.trim();
        if (!n) continue;
        const p = productByName(n);
        const q = parseNum($<HTMLInputElement>(row, ".cq").value);
        if (!p) return toast(`Varastotuotetta "${n}" ei löydy.`, "err");
        if (q === null || q <= 0) return toast(`Tarkista määrä tuotteelle "${n}".`, "err");
        components.push({ productId: p.id, qty: q });
      }
    if (!ignore && !components.length)
      return toast("Lisää vähintään yksi varastotuote tai valitse ”Ei varastoseurantaa”.", "err");
    if (l) Object.assign(l, { ignore, components });
    else state.links.push({ id: uid(), key, name, ignore, components });
    await save("links");
    dlg.close();
    toast("Kohdistus tallennettu. Se vaikuttaa tästä eteenpäin tuotaviin myynteihin.");
    app.render();
  });
  dlg.querySelector("#del")?.addEventListener("click", async () => {
    if (!l || !confirm(`Poistetaanko kohdistus "${l.name}"?`)) return;
    state.links = state.links.filter((x) => x !== l);
    await save("links");
    dlg.close();
    app.render();
  });
}
