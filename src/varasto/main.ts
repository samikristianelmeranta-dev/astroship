import { isRemote, load, refreshRemote, useRemote } from "./db";
import { app, toast, ui } from "./util";
import { viewDashboard, viewLinks, viewProducts } from "./views-products";
import { viewImport } from "./views-import";
import { viewCount, viewEntry, viewMoves, viewReport, viewSettings } from "./views-stock";

const VIEWS: Record<string, { title: string; render: (el: HTMLElement) => void }> = {
  yleiskatsaus: { title: "Yleiskatsaus", render: viewDashboard },
  tuonti: { title: "Myyntien tuonti", render: viewImport },
  saapuneet: { title: "Saapunut tavara", render: (el) => viewEntry(el, "osto") },
  havikki: { title: "Hävikki", render: (el) => viewEntry(el, "havikki") },
  inventaario: { title: "Inventaario", render: viewCount },
  tuotteet: { title: "Tuotteet", render: viewProducts },
  kohdistukset: { title: "Kohdistukset ja reseptit", render: viewLinks },
  tapahtumat: { title: "Tapahtumat", render: viewMoves },
  raportit: { title: "Raportit", render: viewReport },
  asetukset: { title: "Asetukset", render: viewSettings },
};

const NAV: [string, string][] = [
  ["yleiskatsaus", "Yleiskatsaus"],
  ["tuonti", "Myyntien tuonti"],
  ["saapuneet", "Saapuneet"],
  ["havikki", "Hävikki"],
  ["inventaario", "Inventaario"],
  ["tuotteet", "Tuotteet"],
  ["kohdistukset", "Kohdistukset"],
  ["tapahtumat", "Tapahtumat"],
  ["raportit", "Raportit"],
  ["asetukset", "Asetukset"],
];

const current = () => {
  const v = location.hash.slice(1);
  return v in VIEWS ? v : "yleiskatsaus";
};

export interface MountOptions {
  /** Tyylitiedoston osoite */
  cssUrl: string;
  /** Upotettu toisen sivun sisään (WordPress): navigaatio ylhäällä */
  embed?: boolean;
  /** WordPress-lisäosan REST-rajapinta; ilman tätä tiedot tallentuvat selaimeen */
  remote?: { url: string; nonce: string };
}

export function mount(host: HTMLElement, opts: MountOptions) {
  const root = host.shadowRoot ?? host.attachShadow({ mode: "open" });
  ui.root = root;
  ui.embed = !!opts.embed;
  if (opts.remote) useRemote(opts.remote);
  root.innerHTML = `<link rel="stylesheet" href="${opts.cssUrl}">
    <div class="kv${opts.embed ? " embed" : ""}">
      <aside class="side no-print">
        <div class="brand"><b>Piikkiön Kipsa</b><span>Varastokirjanpito · Since 1981</span></div>
        <nav id="nav">${NAV.map(([id, l]) => `<a href="#${id}">${l}</a>`).join("")}</nav>
      </aside>
      <main><h1 id="title" class="no-print">Varasto</h1><div id="view"><p class="muted">Ladataan…</p></div></main>
      <div id="toasts" aria-live="polite"></div>
    </div>`;
  if (opts.embed) {
    // tulostettaessa näytetään vain sovellus, ei ympäröivää sivua
    const st = document.createElement("style");
    st.textContent = `@media print{body *{visibility:hidden!important}#${host.id},#${host.id} *{visibility:visible!important}#${host.id}{position:absolute;left:0;top:0;width:100%}}`;
    document.head.appendChild(st);
  }

  app.render = () => {
    const v = current();
    // uusi juurielementti joka kerralla, jotta vanhat kuuntelijat poistuvat
    const el = document.createElement("div");
    el.className = "view view-" + v;
    root.querySelector("#title")!.textContent = VIEWS[v].title;
    for (const a of root.querySelectorAll<HTMLAnchorElement>("#nav a"))
      a.classList.toggle("active", a.hash === "#" + v);
    try {
      VIEWS[v].render(el);
    } catch (err) {
      console.error(err);
      el.innerHTML = `<p class="notice">Näkymän piirtäminen epäonnistui. Lataa sivu uudelleen.</p>`;
    }
    root.querySelector("#view")!.replaceChildren(el);
  };
  app.go = (v) => {
    if (current() === v) app.render();
    else location.hash = v;
  };
  // sovelluksen sisäiset #-linkit toimivat myös shadow DOMin sisältä
  root.addEventListener("click", (e) => {
    const a = (e.target as HTMLElement).closest?.("a[href^='#']") as HTMLAnchorElement | null;
    if (!a) return;
    e.preventDefault();
    app.go(a.getAttribute("href")!.slice(1));
  });
  window.addEventListener("hashchange", () => {
    app.render();
    if (opts.embed) host.scrollIntoView({ block: "start" });
    else window.scrollTo(0, 0);
  });
  document.addEventListener("visibilitychange", () => {
    if (!document.hidden) refreshRemote();
  });

  load()
    .catch((err) => {
      console.error(err);
      toast(
        isRemote()
          ? (err as Error).message || "Tietojen lataus palvelimelta epäonnistui."
          : "Tallennustilan avaaminen epäonnistui. Tiedot eivät tallennu (yksityinen selaus?).",
        "err"
      );
    })
    .finally(app.render);
}
