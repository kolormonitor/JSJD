# Makieta strony JSJD

Układ graficzny nowej strony Jednego Serca Jednego Ducha, przygotowany jako Design canvas w Claude.

**Podgląd na żywo:** https://claude.ai/artifact/EFAiwTf62cv6ZbQaLZHLiU

## Co tu jest

| Plik | Strona |
|---|---|
| `Main.dc.html` | Strona główna |
| `Aktualnosci.dc.html` | Aktualności |
| `Koncert.dc.html` | O koncercie |
| `Ludzie.dc.html` | Ludzie koncertu |
| `Plyty.dc.html` | Płyty muzyczne |
| `Sklep.dc.html` | Sklep |
| `Wydarzenia.dc.html` | Wydarzenia |
| `Transmisja.dc.html` | Transmisja na żywo |
| `Chor.dc.html` | Zgłoszenie do chóru |
| `Wesprzyj.dc.html` | Wesprzyj |
| `Kontakt.dc.html` | Kontakt |
| `Header.dc.html`, `Footer.dc.html` | Wspólny nagłówek i stopka |
| `canvas.json` | Układ plansz na kanwie (pozycje i rozmiary) |
| `img/` | Zdjęcia użyte w makiecie, zmniejszone do ok. 2400 px |

## Ważne

Pliki `.dc.html` to źródła makiety, a nie gotowa strona. Używają znaczników Design canvas
(`<dc-import>`, `<sc-if>`, `{{ ... }}`) i skryptu `support.js`, którego nie ma w repozytorium,
więc otwarte bezpośrednio w przeglądarce nie wyświetlą się poprawnie. Służą jako wzór:
kolory, fonty, układ sekcji, teksty i kolejność elementów. Wygląd najlepiej oglądać pod linkiem powyżej.

Paleta: biel, `#EEF6FB`, `#0050C8` (logo), `#45B8E2`, tekst `#0B1B3F`, stopka `#0A2A7A`.
Fonty: Big Shoulders Display 900 (nagłówki), Manrope (tekst), z Google Fonts.

Teksty są w dużej części streszczeniami ze starej strony i wymagają podmiany na oryginały.
Oryginalne zdjęcia i logo leżą w katalogu głównym repozytorium i nie zostały zmienione.
