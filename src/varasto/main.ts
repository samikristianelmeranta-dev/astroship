import { load } from "./db";
import { app, toast } from "./util";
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

const current = () => {
  const v = location.hash.slice(1);
  return v in VIEWS ? v : "yleiskatsaus";
};

app.render = () => {
  const v = current();
  const host = document.getElementById("view")!;
  // uusi juurielementti joka kerralla, jotta vanhat kuuntelijat poistuvat
  const el = document.createElement("div");
  el.className = "view view-" + v;
  document.getElementById("title")!.textContent = VIEWS[v].title;
  for (const a of document.querySelectorAll<HTMLAnchorElement>("#nav a"))
    a.classList.toggle("active", a.hash === "#" + v);
  try {
    VIEWS[v].render(el);
  } catch (err) {
    console.error(err);
    el.innerHTML = `<p class="notice">Näkymän piirtäminen epäonnistui. Lataa sivu uudelleen.</p>`;
  }
  host.replaceChildren(el);
};
app.go = (v) => {
  if (current() === v) app.render();
  else location.hash = v;
};

window.addEventListener("hashchange", () => {
  app.render();
  window.scrollTo(0, 0);
});

load()
  .catch((err) => {
    console.error(err);
    toast("Tallennustilan avaaminen epäonnistui. Tiedot eivät tallennu (yksityinen selaus?).", "err");
  })
  .finally(app.render);
