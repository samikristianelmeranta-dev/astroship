"""Markdown-dokumentti luettavaksi sivuksi (Claude-artifact) samoilla brändiväreillä.

Käyttö: python3 tools/md_sivu.py <lähde.md> <tulos.html> "<sivun nimi>"
"""
import re
import sys

import markdown

src, out, title = sys.argv[1], sys.argv[2], sys.argv[3]
body = markdown.markdown(open(src, encoding="utf-8").read(), extensions=["sane_lists"])
# Videokohtaiset osiot omiksi korteikseen.
parts = re.split(r"(?=<h2>)", body)
html = parts[0] + "".join(f'<section class="card">{p}</section>' for p in parts[1:])
html = html.replace("<hr />", "")

page = f"""<title>{title}</title>
<meta name="claude:viewport-fit-sides" content="cover">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&family=Inter:wght@400;500;600;700&display=swap">
<style>
  /* Layout: yksi palsta, jokainen video omana korttinaan */
  :root {{
    --bg: #faf6f1; --surface: #ffffff; --fg: #1d1934; --muted: #6a6380; --line: #e8dfe6;
    --accent: #b3125d; --accent-soft: #fbe7f0; --note: #fff4e5; --note-fg: #7a4a00;
    --display: 'Bricolage Grotesque', 'Segoe UI', system-ui, sans-serif;
    --body: 'Inter', system-ui, -apple-system, sans-serif;
  }}
  @media (prefers-color-scheme: dark) {{ :root:not([data-theme="light"]) {{
    --bg: #15122a; --surface: #1d1934; --fg: #f3edf2; --muted: #a9a1bb; --line: #332d52;
    --accent: #f0589a; --accent-soft: #3a1830; --note: #2e2410; --note-fg: #f0c27a; color-scheme: dark }} }}
  :root[data-theme="dark"] {{
    --bg: #15122a; --surface: #1d1934; --fg: #f3edf2; --muted: #a9a1bb; --line: #332d52;
    --accent: #f0589a; --accent-soft: #3a1830; --note: #2e2410; --note-fg: #f0c27a; color-scheme: dark }}
  * {{ box-sizing: border-box; }}
  body {{ background: var(--bg); color: var(--fg); font: 16px/1.6 var(--body); }}
  main {{ max-width: 760px; margin: 0 auto; padding-block: 36px 72px;
    padding-left: max(16px, env(safe-area-inset-left, 0px)); padding-right: max(16px, env(safe-area-inset-right, 0px));
    display: flex; flex-direction: column; gap: 18px; }}
  h1 {{ font: 800 clamp(30px, 5vw, 44px)/1.08 var(--display); margin: 0; text-wrap: balance; }}
  h2 {{ font: 800 24px/1.2 var(--display); margin: 0 0 6px; text-wrap: balance; }}
  .card {{ background: var(--surface); border: 1px solid var(--line); border-radius: 18px; padding: 22px 24px; min-width: 0; }}
  .card > * + * {{ margin-top: 10px; }}
  p, ul, ol {{ margin: 0; }}
  ol, ul {{ padding-left: 1.3em; }}
  li + li {{ margin-top: 4px; }}
  li::marker {{ color: var(--accent); font-weight: 700; }}
  strong {{ font-weight: 700; }}
  em {{ font-style: normal; background: var(--accent-soft); padding: 0 .2em; border-radius: 4px; }}
  blockquote {{ margin: 12px 0 0; padding: 12px 16px; background: var(--note); color: var(--note-fg); border-radius: 12px; }}
  blockquote p {{ margin: 0; }}
  @media (max-width: 520px) {{ .card {{ padding: 18px; }} }}
</style>
<main>
{html}
</main>
"""
open(out, "w", encoding="utf-8").write(page)
print(out)
