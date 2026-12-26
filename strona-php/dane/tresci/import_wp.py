#!/usr/bin/env python3
"""Import treści ze starej strony jednegoserca.pl (eksporty WordPress WXR).

Użycie:
    pip install lxml markdownify wordfreq
    python3 tresci/import_wp.py --wpisy Wpisy.xml --wydarzenia Wydarzenia.xml \
        --darczyncy Darczyncy.xml --produkty Products.xml --out tresci

Co robi:
- bierze tylko prawdziwe wpisy (autor „panel”); spam kasynowy dodany na
  zhakowanej stronie w 2026 r. jest pomijany,
- naprawia polskie znaki, które w starszych wpisach baza zamieniła na „?”
  (np. „Najwy?szego” -> „Najwyższego”), wybierając najczęstsze słowo
  ze słownika częstości wordfreq; wątpliwe poprawki trafiają do
  poprawki-polskich-znakow.txt,
- zapisuje aktualności jako Markdown z nagłówkiem YAML, a wydarzenia,
  darczyńców i produkty jako JSON,
- nie zapisuje e-maili ani danych kont redaktorów.
"""
import argparse
import itertools
import math
import json
import re
from datetime import datetime
from pathlib import Path

from lxml import etree, html as lhtml
from markdownify import markdownify
from wordfreq import top_n_list, zipf_frequency

WP = '{http://wordpress.org/export/1.2/}'
CONTENT = '{http://purl.org/rss/1.0/modules/content/}'
EXCERPT = '{http://wordpress.org/export/1.2/excerpt/}'
DC = '{http://purl.org/dc/elements/1.1/}'

PRAWDZIWY_AUTOR = 'panel'
POLSKIE = 'ąćęłńśźż'
# rdzenie, które model zgaduje źle (sprawdzone ręcznie)
# po tych słowach zwykle stoi bezokolicznik („mógł odbyć się”, „będzie być”)
PRZED_BEZOKOLICZNIKIEM = {'mógł', 'mogła', 'mogło', 'mogli', 'może', 'mogą', 'będzie', 'będą', 'musi',
                          'musiał', 'musiała', 'musieli', 'miał', 'miała', 'miało', 'mieli', 'ma', 'mają',
                          'chce', 'chcemy', 'chcą', 'aby', 'żeby', 'by', 'można', 'trzeba', 'warto', 'zamierza'}
RECZNE = {'kol?d': 'kolęd', 'gra?yn': 'grażyn', 'przezwyci??': 'przezwycięż', 'po?niak': 'poźniak'}
SPACJA = re.compile(r'\s+')


# ---------------------------------------------------------------- polskie znaki

class Naprawiacz:
    """Zamienia „?” wewnątrz słów na polskie litery."""

    TOKEN = re.compile(r"[^\W\d_]*\?[\w?]*", re.UNICODE)

    def __init__(self):
        self.cache = {}
        self.watpliwe = {}
        # model trigramów liter z polskiego słownika – do nazwisk i rzadkich słów
        self.tri, self.bi = {}, {}
        for w in top_n_list('pl', 200000):
            w = f'^^{w}$'
            for i in range(len(w) - 2):
                self.tri[w[i:i + 3]] = self.tri.get(w[i:i + 3], 0) + 1
                self.bi[w[i:i + 2]] = self.bi.get(w[i:i + 2], 0) + 1

    def _ngram(self, slowo):
        w = f'^^{slowo.lower()}$'
        return sum(math.log((self.tri.get(w[i:i + 3], 0) + 0.1) / (self.bi.get(w[i:i + 2], 0) + 4.0))
                   for i in range(len(w) - 2))

    @staticmethod
    def _f(slowo):
        return zipf_frequency(slowo.lower(), 'pl')

    def _najlepsze(self, rdzen):
        """rdzen: słowo z '?' (bez wielkości liter). Zwraca (słowo, częstość)."""
        n = rdzen.count('?')
        if n > 5:  # zbyt wiele kombinacji, zgadujemy po kolei
            wynik = rdzen
            while '?' in wynik:
                wynik = max((wynik.replace('?', c, 1) for c in POLSKIE), key=self._ngram)
            return wynik, self._f(wynik)
        kandydaci = []
        for combo in itertools.product(POLSKIE, repeat=n):
            it = iter(combo)
            kandydaci.append(''.join(next(it) if ch == '?' else ch for ch in rdzen))
        best = max(kandydaci, key=lambda k: (self._f(k), self._ngram(k)))
        if self._f(best) < 1.5:  # słowa brak w słowniku: decyduje model liter
            best = max(kandydaci, key=self._ngram)
        return best, self._f(best)

    def slowo(self, tok, duza, poprzednie='', koniec_zdania=False):
        """tok: token z '?'. duza: czy początkowy '?' ma być wielką literą.
        poprzednie: poprzednie słowo. koniec_zdania: po tokenie jest koniec
        tekstu albo wielka litera, więc końcowy '?' może być znakiem zapytania."""
        if not re.search(r'[^\W\d_]', tok):
            return tok  # sam znak zapytania
        bezok = poprzednie.lower() in PRZED_BEZOKOLICZNIKIEM
        klucz = (tok, duza, bezok, koniec_zdania)
        if klucz in self.cache:
            return self.cache[klucz]
        wersaliki = tok.replace('?', '').isupper() and len(tok.replace('?', '')) > 1
        rdzen = tok.lower()
        for zle, dobre in RECZNE.items():
            rdzen = rdzen.replace(zle, dobre)
        kand, f = self._najlepsze(rdzen) if '?' in rdzen else (rdzen, self._f(rdzen))
        if bezok and rdzen.endswith('?') and not kand.endswith('ć'):
            k2 = rdzen[:-1] + 'ć'
            if '?' in k2:
                k2, _ = self._najlepsze(k2)
            if self._f(k2) >= 1.5:
                kand, f = k2, self._f(k2)
        # „czy?” – może to być zwykły znak zapytania na końcu zdania
        if koniec_zdania and rdzen.endswith('?') and rdzen.count('?') == 1:
            bez = rdzen[:-1]
            if self._f(bez) >= 3.0 and self._f(bez) > f + 1.0:
                kand, f = bez + '?', self._f(bez)
        if wersaliki:
            wynik = kand.upper()
        else:
            wynik = ''.join(
                (k.upper() if (o.isupper() or (o == '?' and i == 0 and duza)) else k)
                for i, (o, k) in enumerate(zip(tok, kand)))
        if f < 2.0 and not wynik.endswith('?'):
            self.watpliwe[tok] = wynik
        self.cache[klucz] = wynik
        return wynik

    def tekst(self, s):
        if not s or '?' not in s:
            return s
        out, last = [], 0
        for m in self.TOKEN.finditer(s):
            tok = m.group(0)
            # adresy URL w treści (np. youtube.com/watch?v=...) zostawiamy
            l = max(s.rfind(' ', 0, m.start()), s.rfind('\n', 0, m.start())) + 1
            r = len(s) if s.find(' ', m.end()) < 0 else s.find(' ', m.end())
            if re.search(r'[/=]|www\.', s[l:r]):
                continue
            przed = (''.join(out) + s[last:m.start()]).rstrip()  # już poprawiony tekst
            poprzednie = re.findall(r'[^\W\d_]+', przed[-40:])
            duza = (not przed or przed[-1] in '.!?:"„(\n'
                    or bool(poprzednie and poprzednie[-1][0].isupper()))
            po = s[m.end():m.end() + 2]
            koniec = po.strip() == '' or (po[:1].isspace() and po[1:2].isupper())
            out.append(s[last:m.start()])
            out.append(self.slowo(tok, duza, poprzednie[-1] if poprzednie else '', koniec))
            last = m.end()
        out.append(s[last:])
        return ''.join(out)

    def html(self, s):
        """Naprawia tylko tekst, nie atrybuty (adresy URL mają prawdziwe '?')."""
        if not s or '?' not in s:
            return s
        frag = lhtml.fragment_fromstring(s, create_parent='div')
        for el in frag.iter():
            if isinstance(el.tag, str):
                el.text = self.tekst(el.text)
            el.tail = self.tekst(el.tail)
        inner = (frag.text or '') + ''.join(
            etree.tostring(c, encoding='unicode', method='html') for c in frag)
        return inner


# ---------------------------------------------------------------- pomocnicze

def wczytaj(sciezka):
    # recover=True: eksport wpisów zawiera znaki sterujące w spamie
    parser = etree.XMLParser(recover=True, huge_tree=True)
    return etree.parse(str(sciezka), parser).getroot()


def meta(el):
    return {m.findtext(WP + 'meta_key'): m.findtext(WP + 'meta_value')
            for m in el.findall(WP + 'postmeta')}


def zalaczniki(root):
    return {el.findtext(WP + 'post_id'): el.findtext(WP + 'attachment_url')
            for el in root.iter('item') if el.findtext(WP + 'post_type') == 'attachment'}


def oczysc_html(s):
    s = re.sub(r'<!--.*?-->', '', s or '', flags=re.S)
    s = re.sub(r'\[ngg [^\]]*\]', '\n\n*(galeria zdjęć na starej stronie)*\n\n', s)
    s = re.sub(r'\[print_gllr [^\]]*\]', '\n\n*(galeria zdjęć na starej stronie)*\n\n', s)
    s = re.sub(r'\[/?vc_[^\]]*\]', '', s)
    s = s.replace('\xa0', ' ').replace('&nbsp;', ' ')
    # stary edytor: puste linie zamiast <p>
    if '<p' not in s:
        s = ''.join(f'<p>{p.strip()}</p>' for p in re.split(r'\n\s*\n', s) if p.strip())
        s = s.replace('\n', '<br>')
    return s


def na_markdown(s):
    md = markdownify(s, heading_style='ATX', bullets='-')
    md = re.sub(r'[ \t]+\n', '\n', md)
    md = re.sub(r'\n{3,}', '\n\n', md)
    return md.strip() + '\n'


def obrazy(s):
    adresy = re.findall(r'(?:src|href)="(https?://[^"]+?\.(?:jpe?g|png|gif|webp))"', s or '', re.I)
    # bez miniatur WordPressa (-300x200.jpg), jeśli jest oryginał
    wynik = []
    for a in adresy:
        a = re.sub(r'-\d+x\d+(\.\w+)$', r'\1', a)
        if a not in wynik:
            wynik.append(a)
    return wynik


def yaml_str(v):
    return json.dumps(v, ensure_ascii=False)


# ---------------------------------------------------------------- sekcje

def aktualnosci(root, out, fix):
    katalog = out / 'aktualnosci'
    katalog.mkdir(parents=True, exist_ok=True)
    spis, pominiete = [], 0
    for el in root.iter('item'):
        if el.findtext(WP + 'post_type') != 'post':
            continue
        if el.findtext(DC + 'creator') != PRAWDZIWY_AUTOR or el.findtext(WP + 'status') != 'publish':
            pominiete += 1
            continue
        tytul = fix.tekst(SPACJA.sub(' ', el.findtext('title') or '').strip())
        data = (el.findtext(WP + 'post_date') or '')[:10]
        slug = el.findtext(WP + 'post_name')
        tresc_html = fix.html(oczysc_html(el.findtext(CONTENT + 'encoded')))
        zdj = obrazy(tresc_html)
        plik = f'{data}-{slug}.md'
        naglowek = [
            '---',
            f'tytul: {yaml_str(tytul)}',
            f'data: {data}',
            f'stary_adres: {el.findtext("link")}',
        ]
        if zdj:
            naglowek.append('zdjecia:')
            naglowek += [f'  - {z}' for z in zdj]
        naglowek.append('---\n')
        tresc = na_markdown(tresc_html) if tresc_html.strip() else '*(wpis bez treści na starej stronie)*\n'
        (katalog / plik).write_text('\n'.join(naglowek) + f'\n# {tytul}\n\n' + tresc, encoding='utf-8')
        spis.append({'tytul': tytul, 'data': data, 'plik': f'aktualnosci/{plik}',
                     'stary_adres': el.findtext('link'), 'zdjecie': zdj[0] if zdj else None})
    spis.sort(key=lambda x: x['data'], reverse=True)
    (out / 'aktualnosci.json').write_text(json.dumps(spis, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    return spis, pominiete


def wydarzenia(root, out, fix, spis_wpisow):
    po_adresie = {w['stary_adres'].rstrip('/'): w['plik'] for w in spis_wpisow}
    po_slugu = {w['stary_adres'].rstrip('/').rsplit('/', 1)[-1]: w['plik'] for w in spis_wpisow}
    zal = zalaczniki(root)
    lista = []
    for el in root.iter('item'):
        if el.findtext(WP + 'post_type') != 'wydarzenia' or el.findtext(WP + 'status') != 'publish':
            continue
        m = meta(el)

        def kiedy(d, h, mi):
            if not m.get(d):
                return None
            dt = datetime.strptime(m[d], '%d-%m-%Y').date().isoformat()
            if m.get(h):
                dt += f'T{int(m[h]):02d}:{int(m.get(mi) or 0):02d}'
            return dt

        przekierowanie = m.get('_pprredirect_url') if m.get('_pprredirect_active') == '1' else None
        wpis = None
        if przekierowanie:
            p = przekierowanie.rstrip('/')
            wpis = po_adresie.get(p) or po_slugu.get(p.rsplit('/', 1)[-1])
        tresc_html = fix.html(oczysc_html(el.findtext(CONTENT + 'encoded')))
        lista.append({
            'tytul': fix.tekst(SPACJA.sub(' ', el.findtext('title') or '').strip()),
            'od': kiedy('var_eventdate_dmy', 'var_eventdate_hour', 'var_eventdate_minute'),
            'do': kiedy('var_eventdate_dmy_to', 'var_eventdate_hour_to', 'var_eventdate_minute_to'),
            'opis': na_markdown(tresc_html).strip() if tresc_html.strip() else None,
            'zdjecie': zal.get(m.get('_thumbnail_id')),
            'wpis': wpis,
            'link': None if wpis else przekierowanie,
            'stary_adres': el.findtext('link'),
        })
    lista.sort(key=lambda x: x['od'] or '', reverse=True)
    (out / 'wydarzenia.json').write_text(json.dumps(lista, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    return lista


def darczyncy(root, out, fix):
    zal = zalaczniki(root)
    lista = []
    for el in root.iter('item'):
        if el.findtext(WP + 'post_type') != 'darczyncy' or el.findtext(WP + 'status') != 'publish':
            continue
        m = meta(el)
        www = (m.get('darczyncy') or m.get('url') or '').strip() or None
        if www and not www.startswith('http'):
            www = 'https://' + www
        lista.append({
            'nazwa': fix.tekst(SPACJA.sub(' ', el.findtext('title') or '').strip()),
            'logo': zal.get(m.get('_thumbnail_id')),
            'www': www,
            'od': (el.findtext(WP + 'post_date') or '')[:4],
        })
    (out / 'darczyncy.json').write_text(json.dumps(lista, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    return lista


def produkty(root, out, fix):
    zal = zalaczniki(root)
    lista = []
    for el in root.iter('item'):
        if el.findtext(WP + 'post_type') != 'product' or el.findtext(WP + 'status') != 'publish':
            continue
        m = meta(el)
        kat = [c.text for c in el.findall('category') if c.get('domain') == 'product_cat']
        tagi = [c.text for c in el.findall('category') if c.get('domain') == 'product_tag']
        galeria = [zal.get(i) for i in (m.get('_product_image_gallery') or '').split(',') if zal.get(i)]
        opis_html = fix.html(oczysc_html(el.findtext(CONTENT + 'encoded')))
        lista.append({
            'nazwa': fix.tekst(SPACJA.sub(' ', el.findtext('title') or '').strip()),
            'kategorie': kat,
            'tagi': tagi,
            'cena': m.get('_price'),
            'cena_regularna': m.get('_regular_price'),
            'dostepny': m.get('_stock_status') == 'instock',
            'opis': na_markdown(opis_html).strip() if opis_html.strip() else None,
            'zdjecie': zal.get(m.get('_thumbnail_id')),
            'galeria': galeria,
            'stary_adres': el.findtext('link'),
        })
    (out / 'produkty.json').write_text(json.dumps(lista, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
    return lista


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--wpisy', required=True)
    ap.add_argument('--wydarzenia', required=True)
    ap.add_argument('--darczyncy', required=True)
    ap.add_argument('--produkty', required=True)
    ap.add_argument('--out', default='tresci')
    a = ap.parse_args()
    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)
    fix = Naprawiacz()

    wp, pom = aktualnosci(wczytaj(a.wpisy), out, fix)
    wyd = wydarzenia(wczytaj(a.wydarzenia), out, fix, wp)
    dar = darczyncy(wczytaj(a.darczyncy), out, fix)
    prod = produkty(wczytaj(a.produkty), out, fix)

    # lista wszystkich zdjęć do pobrania ze starej strony
    zdj = []
    for f in sorted((out / 'aktualnosci').glob('*.md')):
        zdj += re.findall(r'^  - (https?://\S+)$', f.read_text(encoding='utf-8'), re.M)
    zdj += [x['zdjecie'] for x in wyd if x['zdjecie']]
    zdj += [x['logo'] for x in dar if x['logo']]
    for p in prod:
        zdj += [p['zdjecie']] if p['zdjecie'] else []
        zdj += p['galeria']
    zdj = list(dict.fromkeys(zdj))
    (out / 'zdjecia-do-pobrania.txt').write_text('\n'.join(zdj) + '\n', encoding='utf-8')

    (out / 'poprawki-polskich-znakow.txt').write_text(
        '# Słowa z „?” poprawione automatycznie, ale rzadkie w słowniku – warto przejrzeć\n'
        + ''.join(f'{k}\t->\t{v}\n' for k, v in sorted(fix.watpliwe.items())), encoding='utf-8')

    print(f'aktualności: {len(wp)} (pominięty spam: {pom})')
    print(f'wydarzenia: {len(wyd)}, darczyńcy: {len(dar)}, produkty: {len(prod)}')
    print(f'zdjęcia do pobrania: {len(zdj)}, wątpliwe poprawki znaków: {len(fix.watpliwe)}')


if __name__ == '__main__':
    main()
