#!/usr/bin/env python3
"""
Алатка за објавување на saymonsez.mk преку WordPress REST API.

Најавата (WordPress корисник + Application Password) ја додава мрежниот
прокси на околината — скриптата НЕ чува и НЕ бара лозинка.

Команди:
  whoami                         проверка на најавата и дозволите
  recent [--days N]              последни вести (наслов, датум, извор) — за дупликати
  dup URL [ТЕКСТ ...]            дали изворот/темата веќе е објавена (излез: DUP/NEW)
  media КЛУЧЕН_ЗБОР [...]        барај постоечки слики во библиотеката (по alt текст)
  upload ДАТОТЕКА --alt ТЕКСТ    качи слика; печати media ID
  photo URL --credit ИЗВОР --alt ТЕКСТ   фотографијата од изворот → медиуми (со „Фото: …“)
  publish ПОСТ.json [--draft]    објави вест (види PLAYBOOK.md за полињата)
  status ID                      статус на објавата и Facebook резултатот
  tags ID ТАГ [ТАГ ...]          додај тагови на вест (латиничната верзија се додава сама)
"""
import argparse
import json
import mimetypes
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

SITE = os.environ.get("SSZ_SITE", "https://saymonsez.mk")
API = SITE + "/wp-json"
UA = "SaymonSezNewsroom/1.0"


def call(method, path, data=None, raw=None, headers=None, params=None):
    url = API + path
    if params:
        url += ("&" if "?" in url else "?") + urllib.parse.urlencode(params)
    h = {"User-Agent": UA, "Accept": "application/json"}
    body = None
    if raw is not None:
        body = raw
    elif data is not None:
        body = json.dumps(data, ensure_ascii=False).encode("utf-8")
        h["Content-Type"] = "application/json; charset=utf-8"
    h.update(headers or {})
    req = urllib.request.Request(url, data=body, method=method, headers=h)
    for attempt in range(3):
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                txt = r.read().decode("utf-8")
                return json.loads(txt) if txt else {}
        except urllib.error.HTTPError as e:
            txt = e.read().decode("utf-8", "replace")
            if e.code >= 500 and attempt < 2:
                time.sleep(3 * (attempt + 1))
                continue
            try:
                j = json.loads(txt)
            except ValueError:
                j = {"message": txt[:300]}
            sys.exit(f"ГРЕШКА {e.code} {method} {path}: {j.get('code', '')} {j.get('message', '')}")
        except urllib.error.URLError as e:
            if attempt < 2:
                time.sleep(3 * (attempt + 1))
                continue
            sys.exit(f"ГРЕШКА мрежа {method} {path}: {e}")


def terms(tax):
    out = {}
    for t in call("GET", f"/wp/v2/{tax}", params={"per_page": 100, "_fields": "id,slug,name"}):
        out[t["slug"]] = t["id"]
    return out


_LAT = {"а": "a", "б": "b", "в": "v", "г": "g", "д": "d", "ѓ": "gj", "е": "e", "ж": "zh", "з": "z",
        "ѕ": "dz", "и": "i", "ј": "j", "к": "k", "л": "l", "љ": "lj", "м": "m", "н": "n", "њ": "nj",
        "о": "o", "п": "p", "р": "r", "с": "s", "т": "t", "ќ": "kj", "у": "u", "ф": "f", "х": "h",
        "ц": "c", "ч": "ch", "џ": "dzh", "ш": "sh", "ѐ": "e", "ѝ": "i"}


def latin(text):
    """Македонска кирилица → латиница (Тетово → Tetovo, МВР → MVR, Попова Шапка → Popova Shapka)."""
    def word(w):
        if len(w) > 1 and w.isupper():           # кратенки: МВР → MVR
            return "".join(_LAT.get(c.lower(), c) for c in w).upper()
        out = "".join(_LAT.get(c.lower(), c) if c.lower() in _LAT else c for c in w)
        return out[:1].upper() + out[1:] if w[:1].isupper() else out
    return re.sub(r"\w+", lambda m: word(m.group(0)), text)


def tag_ids(names):
    """За секој таг на кирилица додава и латинична верзија; ги креира ако ги нема. Враќа ID-ја."""
    want = []
    for n in names:
        n = re.sub(r"[„“”\"'«»]", "", n).strip()
        if not n:
            continue
        for v in (n, latin(n)):
            if v.lower() not in [w.lower() for w in want]:
                want.append(v)
    ids = []
    for name in want:
        found = [t for t in call("GET", "/wp/v2/tags", params={"search": name, "per_page": 100, "_fields": "id,name"})
                 if t["name"].lower() == name.lower()]
        if found:
            ids.append(found[0]["id"])
            continue
        body = {"name": name}
        if re.fullmatch(r"[A-Za-z0-9 .\-]+", name):
            body["slug"] = re.sub(r"[^a-z0-9]+", "-", name.lower()).strip("-")
        ids.append(call("POST", "/wp/v2/tags", data=body)["id"])
    return ids


def strip(html):
    return re.sub(r"\s+", " ", re.sub(r"<[^>]+>", " ", html or "")).strip()


def cmd_whoami(a):
    chk = call("GET", "/sszv/v1/auth-check")
    print(json.dumps(chk, ensure_ascii=False))
    if not chk.get("can_publish"):
        sys.exit("НЕМА ДОЗВОЛА ЗА ОБЈАВУВАЊЕ — види PLAYBOOK.md, дел „Ако најавата не работи“.")


def recent_posts(days):
    after = time.strftime("%Y-%m-%dT%H:%M:%S", time.gmtime(time.time() - days * 86400))
    return call("GET", "/wp/v2/posts", params={
        "per_page": 100, "after": after, "status": "publish,future,draft", "context": "edit",
        "_fields": "id,date,status,title,content,meta,link,categories",
    })


def sources_of(p):
    src = (p.get("meta") or {}).get("_sszv_source_url") or ""
    links = re.findall(r'href="([^"]+)"', (p.get("content") or {}).get("raw") or (p.get("content") or {}).get("rendered", ""))
    return [s for s in [src] + links if s]


def norm_url(u):
    u = urllib.parse.unquote(u.split("#")[0].split("?")[0]).lower().rstrip("/")
    return re.sub(r"^https?://(www\.)?", "", u)


def cmd_recent(a):
    for p in recent_posts(a.days):
        t = strip(p["title"].get("raw") or p["title"].get("rendered"))
        src = ", ".join(norm_url(s)[:90] for s in sources_of(p)[:2])
        fb = (p.get("meta") or {}).get("_sszv_fb_id")
        print(f'{p["date"][:16]} [{p["status"]}] #{p["id"]} {"📘" if fb else "  "} {t}  <- {src}')


def words(s):
    return {w for w in re.findall(r"\w{4,}", s.lower())}


def cmd_dup(a):
    want = norm_url(a.url)
    text = " ".join(a.text)
    best = (0.0, None)
    for p in recent_posts(4):
        if any(norm_url(s) == want for s in sources_of(p)):
            print(f"DUP (ист извор) #{p['id']} {strip(p['title'].get('raw') or p['title'].get('rendered'))}")
            return
        if text:
            t = strip(p["title"].get("raw") or p["title"].get("rendered"))
            w1, w2 = words(text), words(t)
            if w1 and w2:
                j = len(w1 & w2) / len(w1 | w2)
                if j > best[0]:
                    best = (j, f"#{p['id']} {t}")
    if best[0] >= 0.35:
        print(f"DUP? (слична тема {best[0]:.2f}) {best[1]}")
    else:
        print("NEW")


def cmd_media(a):
    seen = set()
    for q in a.query:
        for m in call("GET", "/wp/v2/media", params={"search": q, "per_page": 20, "media_type": "image",
                                                      "_fields": "id,alt_text,source_url"}):
            if m["id"] in seen:
                continue
            seen.add(m["id"])
            print(f'{m["id"]}  {m["alt_text"][:110]}  ({m["source_url"].rsplit("/", 1)[-1]})')


def cmd_upload(a):
    path = a.file
    name = os.path.basename(path)
    ctype = mimetypes.guess_type(name)[0] or "application/octet-stream"
    with open(path, "rb") as f:
        data = f.read()
    ascii_name = re.sub(r"[^A-Za-z0-9._-]", "-", name)
    m = call("POST", "/wp/v2/media", raw=data, headers={
        "Content-Type": ctype, "Content-Disposition": f'attachment; filename="{ascii_name}"'})
    call("POST", f"/wp/v2/media/{m['id']}", data={"alt_text": a.alt, "caption": a.caption or ""})
    print(m["id"])


def fetch(url, accept="*/*", limit=15_000_000):
    # кирилица во патеката (telma.com.mk/вести/…) → %-кодирање
    url = urllib.parse.quote(url, safe=":/?#[]@!$&'()*+,;=%~")
    req = urllib.request.Request(url, headers={
        "User-Agent": "Mozilla/5.0 (compatible; SaymonSezNewsroom/1.0; +https://saymonsez.mk)",
        "Accept": accept, "Accept-Language": "mk,en;q=0.5"})
    with urllib.request.urlopen(req, timeout=45) as r:
        return r.read(limit), r.headers.get("Content-Type", ""), r.geturl()


def find_photo(page_url):
    """Главната фотографија на статијата: og:image → twitter:image → прва голема <img>."""
    html, _, final = fetch(page_url, "text/html")
    html = html.decode("utf-8", "replace")
    cands = []
    for pat in (r'<meta[^>]+(?:property|name)=["\']og:image(?::url)?["\'][^>]*content=["\']([^"\']+)',
                r'<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']og:image(?::url)?["\']',
                r'<meta[^>]+name=["\']twitter:image["\'][^>]*content=["\']([^"\']+)',
                r'<img[^>]+(?:data-src|src)=["\']([^"\']+\.(?:jpe?g|png|webp)[^"\']*)'):
        cands += re.findall(pat, html, re.I)
    seen, out = set(), []
    for c in cands:
        u = urllib.parse.urljoin(final, c.replace("&amp;", "&").strip())
        if u not in seen and not re.search(r"logo|favicon|icon|avatar|placeholder|default|build/assets|banner|-bg[-.]|facebook\.png|share\.png", u, re.I):
            seen.add(u)
            out.append(u)
    return out


def cmd_photo(a):
    """Преземи ја фотографијата од изворот и качи ја со наведен извор (Фото: …)."""
    from io import BytesIO
    try:
        from PIL import Image
    except ImportError:
        Image = None
    urls = [a.image] if a.image else find_photo(a.source)
    if not urls:
        sys.exit("НЕМА ФОТОГРАФИЈА во изворот — пробај друг извор или постоечка слика (wp.py media).")
    for u in urls[:6]:
        try:
            data, ctype, _ = fetch(u, "image/*")
        except Exception as e:  # noqa: BLE001 — пробај следна
            print(f"  прескокнато {u}: {e}", file=sys.stderr)
            continue
        if Image is not None:
            try:
                im = Image.open(BytesIO(data))
                im.load()
            except Exception:  # noqa: BLE001
                continue
            if im.width < a.min_width:
                print(f"  премала ({im.width}px) {u}", file=sys.stderr)
                continue
            if im.mode not in ("RGB", "L"):
                im = im.convert("RGB")
            if im.width > 1600:
                im = im.resize((1600, round(im.height * 1600 / im.width)))
            buf = BytesIO()
            im.save(buf, "JPEG", quality=85, optimize=True)  # без EXIF/метаподатоци
            data, ext = buf.getvalue(), "jpg"
        else:
            ext = (mimetypes.guess_extension(ctype.split(";")[0]) or ".jpg").lstrip(".")
        slug = re.sub(r"[^a-z0-9-]", "", (a.name or "foto").lower())[:60] or "foto"
        m = call("POST", "/wp/v2/media", raw=data, headers={
            "Content-Type": "image/jpeg" if ext == "jpg" else (ctype or "application/octet-stream"),
            "Content-Disposition": f'attachment; filename="{slug}.{ext}"'})
        caption = f'Фото: {a.credit}'  # без надворешен линк (правило на сопственикот)
        call("POST", f"/wp/v2/media/{m['id']}", data={"alt_text": a.alt, "caption": caption})
        print(json.dumps({"id": m["id"], "image": u, "credit": a.credit}, ensure_ascii=False))
        return
    sys.exit("НЕМА ПОГОДНА ФОТОГРАФИЈА (сите се недостапни или премали).")


def cmd_publish(a):
    with open(a.file, encoding="utf-8") as f:
        p = json.load(f)
    for k in ("title", "content", "excerpt", "categories", "source_url"):
        if not p.get(k):
            sys.exit(f"Недостасува поле „{k}“ во {a.file}")
    cats, places = terms("categories"), terms("ssz_place")
    bad = [c for c in p["categories"] if c not in cats] + [c for c in p.get("places", []) if c not in places]
    if bad:
        sys.exit(f"Непознати категории/места: {bad}. Категории: {sorted(cats)}; места: {sorted(places)}")
    body = {
        "title": p["title"],
        "content": p["content"],
        "excerpt": p["excerpt"],
        "status": "draft" if a.draft else p.get("status", "publish"),
        "categories": [cats[c] for c in p["categories"]],
        "ssz_place": [places[c] for c in p.get("places", [])],
        "meta": {"_sszv_source_url": p["source_url"], "_sszv_fb_mode": p.get("facebook", "")},
    }
    if p.get("slug"):
        body["slug"] = p["slug"]
    if p.get("featured_media"):
        body["featured_media"] = int(p["featured_media"])
    if p.get("date"):
        body["date"] = p["date"]
    if p.get("tags"):
        body["tags"] = tag_ids(p["tags"])
    r = call("POST", "/wp/v2/posts", data=body)
    print(json.dumps({"id": r["id"], "status": r["status"], "link": r["link"]}, ensure_ascii=False))


def cmd_tags(a):
    """Додај тагови (кирилица + латиница) на постоечка вест."""
    cur = call("GET", f"/wp/v2/posts/{a.id}", params={"_fields": "tags"}).get("tags", [])
    new = tag_ids(a.tags)
    r = call("POST", f"/wp/v2/posts/{a.id}", data={"tags": list(dict.fromkeys(cur + new))})
    names = [t["name"] for t in call("GET", "/wp/v2/tags", params={"include": ",".join(map(str, r["tags"])), "per_page": 100, "_fields": "name"})]
    print(json.dumps({"id": a.id, "tags": names}, ensure_ascii=False))


def cmd_status(a):
    p = call("GET", f"/wp/v2/posts/{a.id}", params={"context": "edit", "_fields": "id,status,link,title,meta"})
    m = p.get("meta") or {}
    print(json.dumps({"id": p["id"], "status": p["status"], "link": p["link"],
                      "facebook_id": m.get("_sszv_fb_id") or None, "facebook_error": m.get("_sszv_fb_error") or None,
                      "facebook_mode": m.get("_sszv_fb_mode") or "auto"}, ensure_ascii=False))


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sp = ap.add_subparsers(dest="cmd", required=True)
    sp.add_parser("whoami").set_defaults(fn=cmd_whoami)
    s = sp.add_parser("recent"); s.add_argument("--days", type=int, default=3); s.set_defaults(fn=cmd_recent)
    s = sp.add_parser("dup"); s.add_argument("url"); s.add_argument("text", nargs="*"); s.set_defaults(fn=cmd_dup)
    s = sp.add_parser("media"); s.add_argument("query", nargs="+"); s.set_defaults(fn=cmd_media)
    s = sp.add_parser("upload"); s.add_argument("file"); s.add_argument("--alt", required=True)
    s.add_argument("--caption", default=""); s.set_defaults(fn=cmd_upload)
    s = sp.add_parser("photo"); s.add_argument("source", help="URL на статијата-извор")
    s.add_argument("--credit", required=True, help="име на медиумот/институцијата, пр. МВР или Телма")
    s.add_argument("--alt", required=True); s.add_argument("--name", default="", help="латинично име на датотеката")
    s.add_argument("--image", default="", help="директен URL на фотографијата (ако автоматското не ја најде)")
    s.add_argument("--min-width", type=int, default=600); s.set_defaults(fn=cmd_photo)
    s = sp.add_parser("publish"); s.add_argument("file"); s.add_argument("--draft", action="store_true")
    s.set_defaults(fn=cmd_publish)
    s = sp.add_parser("status"); s.add_argument("id", type=int); s.set_defaults(fn=cmd_status)
    s = sp.add_parser("tags"); s.add_argument("id", type=int); s.add_argument("tags", nargs="+"); s.set_defaults(fn=cmd_tags)
    a = ap.parse_args()
    a.fn(a)


if __name__ == "__main__":
    main()
