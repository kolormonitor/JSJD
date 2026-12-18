#!/usr/bin/env python3
"""Wyciąga polskie teksty z plików makiety (.dc.html) i buduje wersje EN/DE/ES.

  python3 i18n/i18n_mockup.py extract <katalog_project> <katalog_i18n>
      -> zapisuje i18n/source.json (lista tekstów z plikami) i dopisuje brakujące
         klucze do i18n/{en,de,es}.json z wartością null
  python3 i18n/i18n_mockup.py build <katalog_project> <katalog_i18n>
      -> tworzy <katalog_project>/{en,de,es}/*.dc.html
  python3 i18n/i18n_mockup.py missing <katalog_i18n>
      -> pokazuje teksty bez tłumaczenia
"""
import json, os, re, sys, html

LANGS = ['en', 'de', 'es']
SKIP_FILES = {'Panel.dc.html'}          # panel administracyjny zostaje po polsku
ATTRS = ['alt', 'aria-label', 'title', 'placeholder', 'aria-roledescription', 'content', 'value']
LETTER = re.compile(r'[A-Za-zÀ-žĄąĆćĘęŁłŃńÓóŚśŹźŻż]')
PL = re.compile(r'[ĄąĆćĘęŁłŃńÓóŚśŹźŻż]')
HOLE_ONLY = re.compile(r'^(\s*\{\{[^}]*\}\}\s*)+$')

def load_force(i18n_dir):
    p = os.path.join(i18n_dir, 'force.json')
    if os.path.exists(p):
        FORCE.update(json.load(open(p, encoding='utf-8')))

def load_ignore(i18n_dir):
    load_force(i18n_dir)
    p = os.path.join(i18n_dir, 'ignore.json')
    return set(json.load(open(p, encoding='utf-8'))) if os.path.exists(p) else set()

def is_text(s):
    s2 = re.sub(r'\{\{[^}]*\}\}', '', s)
    if not LETTER.search(s2):
        return False
    if re.fullmatch(r'[\s\d.,:;·•—–\-+/%()#&!?]*[A-Za-z]?[\s\d.,:;·•—–\-+/%()#&!?]*', s2):
        return False
    return True

FORCE = set()   # słowa z JS, które wyglądają jak kod, a są tekstem (i18n/force.json)

def js_candidate(s):
    """Czy literał z JS wygląda na tekst dla człowieka."""
    if s in FORCE:
        return True
    if not is_text(s):
        return False
    if re.search(r'(https?:|\.dc\.html|/_blob/|\.(jpg|png|webp|svg)\b|^#[0-9A-Fa-f]{3,8}$|rgba?\(|\bpx\b|^[a-z0-9_\-]+$|^[A-Za-z0-9_\-]{11}$|^PL[A-Za-z0-9_\-]{20,}$)', s):
        return bool(PL.search(s) and ' ' in s and 'http' not in s and '.dc.html' not in s)
    return True

def segments(src):
    """Zwraca listę (start, end, text, kind) — miejsc z tekstem do tłumaczenia."""
    out = []
    # <title>
    m = re.search(r'<title>(.*?)</title>', src, re.S)
    if m and is_text(m.group(1)):
        out.append((m.start(1), m.end(1), m.group(1), 'html'))
    xs = src.find('<x-dc>'); xe = src.find('</x-dc>')
    if xs >= 0 and xe > xs:
        body = src[xs:xe]
        # wytnij helmet, style, svg
        mask = [False] * len(body)
        for rx in [r'<helmet>.*?</helmet>', r'<style\b.*?</style>', r'<svg\b.*?</svg>']:
            for mm in re.finditer(rx, body, re.S):
                for i in range(mm.start(), mm.end()):
                    mask[i] = True
        # węzły tekstowe
        for mm in re.finditer(r'>([^<>]+)<', body):
            if mask[mm.start(1)]:
                continue
            raw = mm.group(1)
            core = raw.strip()
            if not core or HOLE_ONLY.match(core) or not is_text(html.unescape(core)):
                continue
            a = mm.start(1) + raw.index(core)
            out.append((xs + a, xs + a + len(core), core, 'html'))
        # atrybuty
        for tag in re.finditer(r'<[a-zA-Z][^<>]*>', body):
            if mask[tag.start()]:
                continue
            t = tag.group(0)
            for an in ATTRS:
                for am in re.finditer(r'\s' + an + r'="([^"]*)"', t):
                    v = am.group(1)
                    if an == 'value' and not re.match(r'<input[^>]*type="(submit|button)"', t):
                        continue
                    if v.strip() and not HOLE_ONLY.match(v) and is_text(html.unescape(v)):
                        s = xs + tag.start() + am.start(1)
                        out.append((s, s + len(v), v, 'attr'))
    # skrypt
    sm = re.search(r'<script type="text/x-dc" data-dc-script[^>]*>(.*?)</script>', src, re.S)
    if sm:
        code = sm.group(1); base = sm.start(1)
        i = 0
        while i < len(code):
            c = code[i]
            if c == '/' and code[i:i+2] == '//':
                j = code.find('\n', i); i = len(code) if j < 0 else j; continue
            if c == '/' and code[i:i+2] == '/*':
                j = code.find('*/', i); i = len(code) if j < 0 else j + 2; continue
            if c in '\'"`':
                j = i + 1
                while j < len(code) and code[j] != c:
                    j += 2 if code[j] == '\\' else 1
                lit = code[i+1:j]
                if c == '`' and '${' in lit:
                    pass
                else:
                    val = lit.replace("\\'", "'").replace('\\"', '"').replace('\\n', '\n')
                    if js_candidate(val):
                        out.append((base + i + 1, base + j, val, 'js' + c))
                i = j + 1; continue
            i += 1
    out.sort()
    return out

def norm(kind, s):
    return html.unescape(s) if kind in ('html', 'attr') else s

def encode(kind, s):
    if kind == 'html':
        return s.replace('&', '&amp;').replace('<', '&lt;').replace('>', '&gt;')
    if kind == 'attr':
        return s.replace('&', '&amp;').replace('"', '&quot;').replace('<', '&lt;')
    q = kind[2]
    return s.replace('\\', '\\\\').replace(q, '\\' + q).replace('\n', '\\n')

def files(pdir):
    return sorted(f for f in os.listdir(pdir) if f.endswith('.dc.html') and f not in SKIP_FILES and not f.startswith('Artboard-'))

def extract(pdir, idir):
    ign = load_ignore(idir)
    src = {}
    for f in files(pdir):
        s = open(os.path.join(pdir, f), encoding='utf-8').read()
        for a, b, t, k in segments(s):
            key = norm(k, t)
            if key in ign or any(rx.fullmatch(key) for rx, _ in load_patterns(idir, 'en')):
                continue
            src.setdefault(key, [])
            if f not in src[key]:
                src[key].append(f)
    json.dump(src, open(os.path.join(idir, 'source.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    for L in LANGS:
        p = os.path.join(idir, L + '.json')
        cat = json.load(open(p, encoding='utf-8')) if os.path.exists(p) else {}
        new = {k: cat.get(k) for k in src}
        # stare, już nieużywane wpisy zostają na końcu (mogą wrócić)
        for k, v in cat.items():
            if k not in new and v is not None:
                new[k] = v
        json.dump(new, open(p, 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
    print(len(src), 'tekstów')

LANG_HEADER = "const LANG = 'pl';"

def load_patterns(idir, L):
    p = os.path.join(idir, 'patterns.json')
    if not os.path.exists(p):
        return []
    return [(re.compile(r['pl']), r[L]) for r in json.load(open(p, encoding='utf-8'))]

def translate(key, cat, pats):
    v = cat.get(key)
    if v is not None:
        return v
    for rx, rep in pats:
        m = rx.fullmatch(key)
        if m:
            return m.expand(rep)
    return None

def build(pdir, idir):
    ign = load_ignore(idir)
    missing = 0
    for L in LANGS:
        cat = json.load(open(os.path.join(idir, L + '.json'), encoding='utf-8'))
        pats = load_patterns(idir, L)
        od = os.path.join(pdir, L); os.makedirs(od, exist_ok=True)
        for f in files(pdir):
            s = open(os.path.join(pdir, f), encoding='utf-8').read()
            parts = []; last = 0
            for a, b, t, k in segments(s):
                key = norm(k, t)
                tr = None if key in ign else translate(key, cat, pats)
                if tr is None:
                    if key not in ign:
                        missing += 1
                    continue
                parts.append(s[last:a]); parts.append(encode(k, tr)); last = b
            parts.append(s[last:])
            out = ''.join(parts)
            out = out.replace('<html lang="pl">', '<html lang="%s">' % L, 1)
            out = out.replace(LANG_HEADER, "const LANG = '%s';" % L)
            open(os.path.join(od, f), 'w', encoding='utf-8').write(out)
    print('gotowe; braków tłumaczeń (łącznie dla 3 języków):', missing)

def show_missing(idir):
    for L in LANGS:
        cat = json.load(open(os.path.join(idir, L + '.json'), encoding='utf-8'))
        m = [k for k, v in cat.items() if v is None]
        print(L, len(m))
        for k in m: print('  ', json.dumps(k, ensure_ascii=False))

if __name__ == '__main__':
    cmd = sys.argv[1]
    if cmd == 'extract': extract(sys.argv[2], sys.argv[3])
    elif cmd == 'build': build(sys.argv[2], sys.argv[3])
    elif cmd == 'missing': show_missing(sys.argv[2])
