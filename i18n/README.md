# Tłumaczenia strony JSJD (EN, DE, ES)

Słowniki tłumaczeń tekstów strony z polskiego na angielski, niemiecki i hiszpański
(języki z przełącznika flag w nagłówku).

| Plik | Zawartość |
|---|---|
| `en.json`, `de.json`, `es.json` | Słowniki: polski tekst → tłumaczenie. Klucz to dokładny tekst z wersji polskiej. |
| `patterns.json` | Reguły dla powtarzalnych tekstów (np. „Koncert JSJD 2019: płyta CD”, „sł. Autor”). |
| `ignore.json` | Teksty, które celowo zostają po polsku: teksty i tytuły pieśni, tytuły płyt, nazwiska, nazwy sponsorów, adresy, oraz wartości używane przez skrypty makiety. |
| `force.json` | Krótkie słowa ze skryptów, które wyglądają jak kod, a są tekstem (np. „produkty”). |
| `source.json` | Aktualna lista polskich tekstów i stron, na których występują (generowana). |
| `i18n_mockup.py` | Narzędzie: wyciąga teksty z makiety i buduje wersje językowe. |

## Jak to działa w makiecie

Wersje obce makiety (katalogi `en/`, `de/`, `es/` w Design canvas, osobne strony kanwy
„English (EN)”, „Deutsch (DE)”, „Español (ES)”) są generowane z polskich plansz.
Nagłówek ma prop `here` (nazwa bieżącej planszy) i stałą `LANG`, dzięki czemu flagi
prowadzą do tej samej podstrony w innym języku. Panel administracyjny (`Panel.dc.html`)
zostaje tylko po polsku.

## Aktualizacja po zmianach w makiecie

1. Pobierz aktualne pliki `project/*.dc.html` z makiety do katalogu, np. `project/`.
2. `python3 i18n/i18n_mockup.py extract project i18n` – dopisuje nowe teksty do słowników z wartością `null`.
3. `python3 i18n/i18n_mockup.py missing i18n` – pokazuje, czego brakuje; uzupełnij tłumaczenia
   (albo dopisz tekst do `ignore.json`, jeśli ma zostać po polsku).
4. `python3 i18n/i18n_mockup.py build project i18n` – tworzy `project/en`, `project/de`, `project/es`.
5. Opublikuj wygenerowane pliki w makiecie.

Zmiany treści wprowadza się zawsze w wersji polskiej. Ręczne poprawki w planszach EN/DE/ES
zostałyby nadpisane przy kolejnym budowaniu, więc poprawki tłumaczeń wpisuje się do słowników.

## Docelowa strona

Słowniki mają prosty format (tekst PL → tekst w danym języku), więc można je wczytać
w docelowej aplikacji (np. PHP) jako tłumaczenia stałych elementów interfejsu.
Treści edytowane w panelu (aktualności, wydarzenia, produkty) będą miały własne wersje
językowe w bazie danych.
