// WordPress-lisäosan käynnistys: asetukset tulevat PHP:ltä (wp_localize_script)
import { mount } from "./main";

declare global {
  interface Window {
    KipsaVarasto?: { restUrl: string; nonce: string; cssUrl: string };
  }
}

const start = () => {
  const host = document.getElementById("kipsa-varasto-app");
  const cfg = window.KipsaVarasto;
  if (!host || !cfg) return;
  mount(host, {
    cssUrl: cfg.cssUrl,
    embed: true,
    remote: { url: cfg.restUrl, nonce: cfg.nonce },
  });
};
if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start);
else start();
