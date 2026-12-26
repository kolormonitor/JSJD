# Strona JSJD: aplikacja z panelem

Prawdziwa strona Jednego Serca Jednego Ducha zbudowana według makiety z katalogu `makieta/`.
Node.js + MariaDB, cztery wersje językowe (PL, EN, DE, ES), panel do edycji treści i zdjęć,
formularze zgłoszeń z powiadomieniami e-mail i sklep z zamówieniami.

## Co jest w środku

| Część | Co robi |
|---|---|
| Strona | Strona główna (slider, odliczanie, aktualności, wydarzenia, płyty, YouTube, wsparcie), Aktualności, Wydarzenia (z archiwum), Ludzie koncertu, Filmy i Utwory wideo, Transmisja, Płyty, Galeria, Dołącz, Wesprzyj, Kontakt oraz dowolne strony dodane w panelu |
| Języki | Polski pod `/`, angielski pod `/en`, niemiecki pod `/de`, hiszpański pod `/es`. Każde pole treści ma w panelu zakładki PL / EN / DE / ES. Brak tłumaczenia = strona pokazuje wersję polską |
| Panel `/panel` | Logowanie (blokada po 5 błędnych próbach, reset hasła e-mailem), role: Administrator, Edytor, Koordynator zgłoszeń, Sklep |
| Strony | Edycja tytułu, zajawki, zdjęcia u góry, treści (edytor tekstu z obrazkami i filmami), SEO; na stronie głównej slider i teksty sekcji |
| Zdjęcia | Biblioteka: przeciągnij pliki, strona sama robi wersje 2400 / 1200 / 480 px (WebP) i zachowuje oryginał. „Podmień” zmienia zdjęcie wszędzie, gdzie jest użyte |
| Galerie | Albumy: wgrywanie wielu zdjęć naraz, zmiana kolejności przeciąganiem, powiększanie na stronie |
| Formularze | Chór, orkiestra, wolontariusz, akredytacja prasowa, kontakt. Nabory z terminem i limitem miejsc (po terminie formularz sam się zamyka), zgoda rodzica dla osób poniżej 18 lat, e-mail do koordynatora i potwierdzenie do zgłaszającego. W panelu: filtry, sortowanie, statusy, eksport do Excela i CSV, lista obecności do druku |
| Sklep | Produkty z cenami i stanem magazynowym, koszyk, zamówienie z wyborem dostawy, płatność przelewem tradycyjnym, e-maile do klienta i sklepu, statusy zamówień w panelu (anulowanie zwraca towar na stan) |
| Wsparcie | Numer konta, KRS do 1,5%, cel zbiórki i pasek postępu |

Płatności online (BLIK, karta) wymagają umowy Fundacji z operatorem (Przelewy24, PayU albo Tpay).
Po wyborze operatora dopiszemy go do sklepu i do strony Wesprzyj.

## Uruchomienie u siebie (do sprawdzenia przed wdrożeniem)

Wymaga Node.js 20 lub nowszego. Bez pliku `.env` aplikacja używa lokalnej bazy SQLite w `data/`.

```
cd strona
npm install
node scripts/admin.js twoj@email.pl "Imię Nazwisko"   # wypisze hasło
node scripts/import-tresci.js ../tresci                # treści ze starej strony (PR #6)
node scripts/zdjecia-startowe.js                       # zdjęcia z makiety do slidera
npm start                                              # http://localhost:3000
```

Testy: `npm test`.

## Wdrożenie na hostingu Nowy Internet (DirectAdmin)

Hosting ma Node.js w panelu DirectAdmin (CloudLinux, „Setup Node.js App”) i bazy MariaDB.
Dokładne nazwy pozycji w menu mogą się nieco różnić.

1. **Baza danych.** DirectAdmin → *MySQL Management* → *Create new Database*. Zapisz nazwę bazy, użytkownika i hasło.
2. **Skrzynka do wysyłki e-maili.** DirectAdmin → *E-mail Accounts*, np. `strona@jednegoserca.pl`. Serwer SMTP i port są w danych skrzynki.
3. **Pliki.** Wgraj katalog `strona/` (bez `node_modules/` i `data/`) np. do `~/jsjd-strona` przez SSH (`git clone`) albo FTP.
   Zdjęcia z panelu trafiają do `strona/uploads/`; ten katalog jest objęty kopiami zapasowymi hostingu.
4. **Plik `.env`.** Skopiuj `.env.example` do `.env` i uzupełnij: `SESSION_SECRET`, dane bazy (`DB_CLIENT=mysql2`) i SMTP.
5. **Aplikacja Node.js.** DirectAdmin → *Setup Node.js App* → *Create application*:
   - Node.js version: najnowsza dostępna 20 lub wyższa,
   - Application mode: Production,
   - Application root: `jsjd-strona` (katalog z punktu 3),
   - Application URL: domena strony,
   - Application startup file: `server.js`.
   Następnie *Run NPM Install*, a potem *Start / Restart*.
6. **Pierwsze konto i treści** (przez SSH, w katalogu aplikacji, po wejściu do środowiska Node, które podaje panel):
   ```
   node scripts/admin.js grzegorz@... "Grzegorz Juziak"
   node scripts/import-tresci.js ../tresci --pobierz-zdjecia
   node scripts/zdjecia-startowe.js
   ```
   Opcja `--pobierz-zdjecia` kopiuje zdjęcia wpisów i produktów ze starej strony do biblioteki, żeby nie zniknęły po jej wyłączeniu.
7. **SSL.** DirectAdmin → *SSL Certificates* → Let's Encrypt dla domeny.

### Wersja testowa przed startem

Tę samą instrukcję można najpierw wykonać na subdomenie, np. `test.jednegoserca.pl`
(DirectAdmin → *Subdomain Management*), z osobną bazą danych. W `.env` wersji testowej ustaw
`SITE_PASSWORD=...`: przeglądarka zapyta wtedy o hasło (login dowolny), a Google nie zindeksuje strony.
Po akceptacji drugą aplikację stawia się na głównej domenie z pustym `SITE_PASSWORD`.

Baza tworzy się sama przy pierwszym starcie (migracje w `migrations/`). Po aktualizacji kodu wystarczy *Run NPM Install* i *Restart*.

## Struktura

```
server.js            start aplikacji
src/app.js           konfiguracja (bezpieczeństwo, sesje, języki)
src/routes/          public.js (strona), shop.js (sklep), panel.js (panel)
src/resources.js     działy panelu z listą i formularzem (aktualności, wydarzenia, ludzie, filmy, galerie, produkty, nabory)
src/pages.js         strony edytowane w panelu i ich pola
src/forms.js         pola formularzy zgłoszeń w czterech językach
locales/*.json       teksty interfejsu w czterech językach
views/site, views/panel  szablony (Nunjucks)
public/              style i skrypty
migrations/          struktura bazy danych
scripts/             konto administratora, import treści, zdjęcia startowe
```
