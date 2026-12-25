// Tietomalli ja tallennus selaimen IndexedDB-tietokantaan
import { norm, uid } from "./util";

export interface Product {
  id: string;
  name: string;
  category: string;
  unit: string;
  /** Ostohinta / yksikkö, alv 0 % */
  cost: number;
  /** Hälytysraja: saldo tämän alla -> tilattava */
  alert: number;
  supplier: string;
  active: boolean;
}

/** Kassan myyntiartikkelin kohdistus varastotuotteisiin (resepti) */
export interface Link {
  id: string;
  /** Normalisoitu kassan tuotenimi */
  key: string;
  name: string;
  /** true = ei varastoseurantaa (esim. pantti, palvelu) */
  ignore: boolean;
  components: { productId: string; qty: number }[];
}

export type MoveType = "osto" | "myynti" | "havikki" | "inventaario";
export const TYPE_LABEL: Record<MoveType, string> = {
  osto: "Saapunut",
  myynti: "Myynti",
  havikki: "Hävikki",
  inventaario: "Inventaario",
};

export interface Movement {
  id: string;
  date: string; // VVVV-KK-PP
  type: MoveType;
  productId: string;
  /** Etumerkillinen muutos saldoon */
  qty: number;
  note: string;
  importId?: string;
  ts: number;
}

export interface ImportRec {
  id: string;
  date: string;
  fileName: string;
  hash: string;
  ts: number;
  rows: number;
}

export interface Category {
  name: string;
  alcohol: boolean;
}

export interface Settings {
  categories: Category[];
  /** Viimeksi käytetyt sarakeotsikot myyntituonnissa */
  mapName?: string;
  mapQty?: string;
  lastBackup?: number;
}

export interface State {
  products: Product[];
  links: Link[];
  movements: Movement[];
  imports: ImportRec[];
  settings: Settings;
}

export const UNITS = ["kpl", "plo", "tlk", "l", "kg", "pkt", "ltk", "annos"];
export const WASTE_REASONS = [
  "Vanhentunut",
  "Rikkoutunut",
  "Valmistushävikki",
  "Oma käyttö / henkilökunta",
  "Tarjottu asiakkaalle",
  "Muu",
];

const defaults = (): State => ({
  products: [],
  links: [],
  movements: [],
  imports: [],
  settings: {
    categories: [
      { name: "Oluet", alcohol: true },
      { name: "Siiderit ja lonkerot", alcohol: true },
      { name: "Viinit", alcohol: true },
      { name: "Väkevät", alcohol: true },
      { name: "Alkoholittomat juomat", alcohol: false },
      { name: "Ruoka-aineet", alcohol: false },
      { name: "Makeiset ja naposteltavat", alcohol: false },
      { name: "Jäätelöt", alcohol: false },
      { name: "Muut", alcohol: false },
    ],
  },
});

export let state: State = defaults();

const KEYS = ["products", "links", "movements", "imports", "settings"] as const;
type Key = (typeof KEYS)[number];

let dbp: Promise<IDBDatabase> | null = null;
function open(): Promise<IDBDatabase> {
  return (dbp ??= new Promise((res, rej) => {
    const r = indexedDB.open("kipsa-varasto", 1);
    r.onupgradeneeded = () => r.result.createObjectStore("kv");
    r.onsuccess = () => res(r.result);
    r.onerror = () => rej(r.error);
  }));
}

export async function load() {
  const db = await open();
  const tx = db.transaction("kv");
  const st = tx.objectStore("kv");
  const d = defaults();
  await Promise.all(
    KEYS.map(
      (k) =>
        new Promise<void>((res, rej) => {
          const r = st.get(k);
          r.onsuccess = () => {
            if (r.result !== undefined) (d as any)[k] = r.result;
            res();
          };
          r.onerror = () => rej(r.error);
        })
    )
  );
  state = d;
  navigator.storage?.persist?.().catch(() => {});
}

/** Tallentaa annetut kokoelmat (oletuksena kaikki) */
export async function save(...keys: Key[]) {
  let db: IDBDatabase;
  try {
    db = await open();
  } catch {
    return; // tallennustila ei käytössä (esim. esikatselu): tiedot vain muistissa
  }
  const tx = db.transaction("kv", "readwrite");
  const st = tx.objectStore("kv");
  for (const k of keys.length ? keys : KEYS) st.put(state[k], k);
  return new Promise<void>((res, rej) => {
    tx.oncomplete = () => res();
    tx.onerror = () => rej(tx.error);
    tx.onabort = () => rej(tx.error);
  });
}

export function replaceState(s: Partial<State>) {
  const d = defaults();
  state = {
    products: s.products ?? d.products,
    links: s.links ?? d.links,
    movements: s.movements ?? d.movements,
    imports: s.imports ?? d.imports,
    settings: { ...d.settings, ...(s.settings ?? {}) },
  };
  return save();
}

// ---- Kyselyt ----

/** Saldot tuotteittain; upTo = viimeinen mukaan otettava päivä */
export function balances(upTo?: string): Map<string, number> {
  const m = new Map<string, number>();
  for (const mv of state.movements) {
    if (upTo && mv.date > upTo) continue;
    m.set(mv.productId, (m.get(mv.productId) ?? 0) + mv.qty);
  }
  return m;
}

export const productById = (id: string) =>
  state.products.find((p) => p.id === id);
export const productByName = (name: string) => {
  const n = norm(name);
  return n ? state.products.find((p) => norm(p.name) === n) : undefined;
};
export const linkByKey = (key: string) =>
  state.links.find((l) => l.key === key);
export const isAlcohol = (category: string) =>
  !!state.settings.categories.find((c) => c.name === category)?.alcohol;

export function newProduct(p: Partial<Product> & { name: string }): Product {
  const prod: Product = {
    id: uid(),
    category: "Muut",
    unit: "kpl",
    cost: 0,
    alert: 0,
    supplier: "",
    active: true,
    ...p,
    name: p.name.trim().replace(/\s+/g, " "),
  };
  state.products.push(prod);
  return prod;
}

export function addMove(
  m: Omit<Movement, "id" | "ts"> & { ts?: number }
): Movement {
  const mv: Movement = { id: uid(), ts: Date.now(), ...m };
  state.movements.push(mv);
  return mv;
}
