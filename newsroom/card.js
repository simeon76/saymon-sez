#!/usr/bin/env node
/*
 * Оригинална насловна слика за вест (1200×675 PNG) — без туѓи фотографии.
 *   node newsroom/card.js --title "Наслов" --kind hronika --place "Тетово" --out /tmp/x.png
 * kind: vesti | hronika | sport | kultura | ekonomija | komunalno | zdravje | obrazovanie | politika | zanimlivosti
 */
const { chromium } = require('playwright');

const args = Object.fromEntries(process.argv.slice(2).reduce((acc, v, i, a) => {
  if (v.startsWith('--')) acc.push([v.slice(2), a[i + 1]]);
  return acc;
}, []));
const title = args.title || 'Saymon Sez';
const kind = args.kind || 'vesti';
const place = args.place || '';
const out = args.out || 'card.png';

// Бои и иконa (inline SVG) по тема.
const THEMES = {
  vesti:        ['#1e1e2f', '#3a2148', 'НАЈНОВО', '<path d="M8 10h36v30H8z M14 17h24 M14 24h24 M14 31h16" />'],
  hronika:      ['#13213a', '#3b1020', 'ХРОНИКА', '<path d="M26 6l16 6v12c0 10-7 17-16 20C17 41 10 34 10 24V12z M26 18v10 M26 33v1" />'],
  sport:        ['#0d2a1f', '#13462f', 'СПОРТ', '<circle cx="26" cy="26" r="18"/><path d="M26 14l9 7-3 11H20l-3-11z" />'],
  kultura:      ['#2b1638', '#5a1f4a', 'КУЛТУРА', '<path d="M12 10h28v12c0 9-6 15-14 15S12 31 12 22z M19 20h2 M31 20h2 M20 28c4 3 8 3 12 0" />'],
  ekonomija:    ['#13283a', '#1e4a52', 'ЕКОНОМИЈА', '<path d="M8 40h36 M12 34l9-10 7 6 12-14 M34 16h6v6" />'],
  komunalno:    ['#14302a', '#24423a', 'КОМУНАЛНО', '<path d="M14 16h24l-2 26H16z M10 16h32 M21 10h10v6 M22 23v13 M30 23v13" />'],
  zdravje:      ['#123040', '#1d4f5e', 'ЗДРАВЈЕ', '<path d="M20 8h12v12h12v12H32v12H20V32H8V20h12z" />'],
  obrazovanie:  ['#1d2440', '#33306a', 'ОБРАЗОВАНИЕ', '<path d="M4 20l22-10 22 10-22 10z M12 24v10c8 6 20 6 28 0V24" />'],
  politika:     ['#1c1f2e', '#3a2d1f', 'ПОЛИТИКА', '<path d="M8 42h36 M10 20h32 M26 8l18 10H8z M14 22v16 M22 22v16 M30 22v16 M38 22v16" />'],
  zanimlivosti: ['#2a1d10', '#4f3414', 'ЗАНИМЛИВОСТИ', '<path d="M26 6l6 13 14 2-10 10 3 14-13-7-13 7 3-14L6 21l14-2z" />'],
};
const [c1, c2, label, icon] = THEMES[kind] || THEMES.vesti;

const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const size = title.length > 90 ? 50 : title.length > 60 ? 58 : 66;

const html = `<!doctype html><html><head><meta charset="utf-8"><style>
*{margin:0;box-sizing:border-box}
body{width:1200px;height:675px;font-family:"Inter","Noto Sans","DejaVu Sans",system-ui,sans-serif;color:#fff;
 background:radial-gradient(circle at 85% 20%,${c2} 0,transparent 55%),linear-gradient(135deg,${c1},${c2});overflow:hidden;position:relative}
.grid{position:absolute;inset:0;background-image:linear-gradient(#ffffff0d 1px,transparent 1px),linear-gradient(90deg,#ffffff0d 1px,transparent 1px);background-size:60px 60px}
.icon{position:absolute;right:-40px;bottom:-60px;width:520px;height:520px;opacity:.13}
.icon svg{width:100%;height:100%;fill:none;stroke:#fff;stroke-width:2.2;stroke-linecap:round;stroke-linejoin:round}
.wrap{position:absolute;inset:64px 72px;display:flex;flex-direction:column}
.top{display:flex;gap:14px;align-items:center}
.tag{background:#ff4352;padding:9px 18px;border-radius:6px;font-weight:800;font-size:22px;letter-spacing:2px}
.place{font-size:24px;font-weight:700;opacity:.9;letter-spacing:1px}
h1{margin-top:auto;font-size:${size}px;line-height:1.12;font-weight:800;max-width:980px;text-shadow:0 2px 20px #0006}
.foot{margin-top:34px;display:flex;align-items:center;gap:14px;font-size:24px;opacity:.85}
.dot{width:14px;height:14px;border-radius:50%;background:#ff4352}
</style></head><body><div class="grid"></div>
<div class="icon"><svg viewBox="0 0 52 52">${icon}</svg></div>
<div class="wrap"><div class="top"><span class="tag">${esc(label)}</span>${place ? `<span class="place">📍 ${esc(place.toUpperCase())}</span>` : ''}</div>
<h1>${esc(title)}</h1><div class="foot"><span class="dot"></span><b>Saymon Sez</b> · saymonsez.mk</div></div></body></html>`;

(async () => {
  const b = await chromium.launch();
  const p = await b.newPage({ viewport: { width: 1200, height: 675 } });
  await p.setContent(html);
  await p.screenshot({ path: out });
  await b.close();
  console.log(out);
})();
