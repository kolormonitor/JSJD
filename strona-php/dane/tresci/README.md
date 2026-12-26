# Treści ze starej strony jednegoserca.pl

Dane wyciągnięte z eksportów WordPressa (grudzień 2026) dla nowej strony JSJD.
Surowe pliki XML nie są w repozytorium, bo zawierają dane kont redaktorów.

| Plik | Co zawiera |
|---|---|
| `aktualnosci/*.md` | 95 wpisów z lat 2017–2026, każdy w Markdownie z nagłówkiem (tytuł, data, stary adres, zdjęcia) |
| `aktualnosci.json` | Spis wpisów od najnowszego, z pierwszym zdjęciem |
| `wydarzenia.json` | 77 wydarzeń 2019–2026: daty i godziny, opis, odnośnik do wpisu (`wpis`) albo do starej strony (`link`) |
| `darczyncy.json` | 171 partnerów i sponsorów (firmy i instytucje): nazwa, logo, strona www, rok dodania |
| `produkty.json` | 72 produkty sklepu: kategorie, ceny, dostępność, opis, zdjęcia |
| `zdjecia-do-pobrania.txt` | 910 adresów zdjęć i logotypów ze starej strony |
| `poprawki-polskich-znakow.txt` | Słowa, w których polskie litery odtworzono automatycznie, ale słowa nie ma w słowniku |
| `import_wp.py` | Skrypt, który to wszystko generuje |

## Na co uważać

- **Spam.** Eksport wpisów zawiera około 4 576 wpisów reklamujących kasyna i bukmacherów,
  dodanych na zhakowanej stronie od marca do października 2026. Skrypt bierze tylko wpisy
  autora „panel”, więc spam nie trafia do danych.
- **Polskie znaki.** W 75 starszych wpisach baza zamieniła litery ą, ć, ę, ł, ń, ś, ź, ż na „?”.
  Skrypt odtwarza je ze słownika częstości słów i z kontekstu. Większość wychodzi dobrze,
  ale zdarzają się pomyłki w odmianie (np. „Agnieszką” zamiast „Agnieszkę”) i w nazwiskach,
  więc przed publikacją starsze wpisy trzeba przeczytać. Nazwy plików zdjęć z „?” zostały bez zmian.
- **Zdjęcia** wciąż wskazują na jednegoserca.pl. Przed wyłączeniem starej strony trzeba je pobrać,
  np. `wget -x -i tresci/zdjecia-do-pobrania.txt`.
- **Galerie** z wtyczek NextGEN i Gallery (5 wpisów) są oznaczone jako „galeria zdjęć na starej stronie”,
  bo eksport ich nie zawiera.
- **Ceny produktów** to ceny z bazy sklepu w chwili eksportu (np. starsze płyty po 15 zł).

## Ponowne uruchomienie

```
pip install lxml markdownify wordfreq
python3 tresci/import_wp.py --wpisy Wpisy.xml --wydarzenia Wydarzenia.xml \
    --darczyncy Darczyncy.xml --produkty Products.xml --out tresci
```
