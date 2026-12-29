# Strona JSJD (PHP + MariaDB)

Strona Jednego Serca Jednego Ducha z panelem `/panel`, formularzami zgłoszeń i sklepem.
Działa na zwykłym hostingu z PHP (np. Nowy Internet / DirectAdmin), bez Node.js i bez SSH.

- **PHP 8.1 lub nowszy** (na koncie z ocalony.pl jest 8.4) z rozszerzeniami: `pdo_mysql`, `gd` z WebP (albo `imagick`), `mbstring`, `curl`, `fileinfo`. Opcjonalnie `intl` (sortowanie nazwisk na liście obecności).
- **MariaDB / MySQL**.
- Biblioteki (Twig, PHPMailer, Parsedown, SimpleXLSXGen) są już w katalogu `vendor/`, więc nie trzeba Composera.

## Co jest w środku

- **Strona publiczna**: strona główna (slider losujący kolejność zdjęć, odliczanie do koncertu), aktualności, wydarzenia, ludzie koncertu, utwory wideo i reportaże, transmisja, płyty, galerie, wesprzyj, kontakt i zwykłe strony z panelu. Wersje językowe PL (bez przedrostka), EN `/en`, DE `/de`, ES `/es`.
- **Formularze**: chór, orkiestra, wolontariusz, akredytacja prasowa, kontakt i zapis na wiadomości. Nabory z terminem i limitem miejsc, zgoda rodzica dla osób poniżej 18 lat, pułapka na boty, powiadomienia e-mail.
- **Sklep**: koszyk, zamówienie z płatnością przelewem, stany magazynowe, e-maile do klienta i sklepu.
- **Panel** (`/panel`): role Administrator, Edytor, Koordynator zgłoszeń, Sklep. Edycja stron (wszystkie teksty sekcji strony głównej, w 4 językach), aktualności, wydarzeń, ludzi, filmów, galerii, biblioteka zdjęć (wgrywanie, podmiana wszędzie, opis), zgłoszenia (filtry, statusy, eksport Excel/CSV, lista obecności do druku), zamówienia, wysyłka, wsparcie, ustawienia, użytkownicy, treści startowe.

## Wgranie na hosting (DirectAdmin, domena ocalony.pl)

1. **Pliki.** W Menedżerze plików DirectAdmin wejdź do `domains/ocalony.pl/`. Usuń domyślny `public_html/index.html`. Wgraj archiwum `jsjd-strona-php.zip` i rozpakuj je w `domains/ocalony.pl/`. Powstaną katalogi `src`, `views`, `vendor`… obok `public_html`, a do `public_html` trafią `index.php`, `.htaccess` i `static/`.
2. **Ustawienia.** W `domains/ocalony.pl/` skopiuj `.env.example` jako `.env` i uzupełnij hasło do bazy (`DB_PASSWORD`), `SITE_PASSWORD` (hasło wersji testowej) i dane poczty. Plik `.env` leży poza `public_html`, więc nie da się go otworzyć z przeglądarki.
3. **PHP.** W DirectAdmin (Wybór wersji PHP) zostaw PHP 8.4. Plik `public_html/.user.ini` podnosi limity wgrywania zdjęć do 64 MB.
4. **SSL.** Włącz certyfikat Let's Encrypt dla ocalony.pl (DirectAdmin → Certyfikaty SSL).
5. **Start.** Otwórz https://ocalony.pl. Strona sama założy tabele w bazie. Wpisz hasło wersji testowej, potem wejdź na https://ocalony.pl/panel: przy pierwszym wejściu panel poprosi o założenie konta administratora.
6. **Treści.** W panelu: Administracja → **Treści startowe**. Jednym kliknięciem wczytasz aktualności, wydarzenia i produkty ze starej strony oraz zdjęcia z makiety (slider strony głównej).

Aktualizacja: wgraj nowe pliki tak samo (bez `.env` i bez `public_html/uploads`). Nowe migracje bazy wykonają się same przy pierwszym wejściu.

Gdy strona ma być publiczna: usuń `SITE_PASSWORD` z `.env`.

### Gdy coś nie działa

- Błędy zapisują się w `storage/logs/php-errors.log`.
- „Wystąpił błąd” zaraz po wgraniu: zwykle złe dane bazy w `.env`.
- Zdjęcia się nie wgrywają: sprawdź, czy PHP ma GD z WebP (DirectAdmin → rozszerzenia PHP) i czy katalogi `public_html/uploads` i `storage` mają prawo zapisu.

## Praca lokalna i testy

```bash
cp .env.example .env   # ustaw APP_ENV=development, dane lokalnej bazy, MAIL_TRANSPORT=log
php -S 127.0.0.1:8099 -t public_html public_html/index.php
php bin/admin.php ty@example.com "Imię Nazwisko"   # konto administratora z konsoli
php bin/import.php tresci                          # treści startowe z konsoli (lub: zdjecia, zdjecia-wpisow)
TEST_DB_NAME=jsjd_test php tests/run.php           # testy (osobna, pusta baza)
```

## Budowa

- `public_html/index.php` przyjmuje każde żądanie i przekazuje je do `src/App.php`.
- `src/Controllers/` — strona publiczna, sklep, panel. `views/` — szablony Twig. `locales/` — teksty interfejsu w 4 językach.
- `config/` — formularze, działy panelu, szablony stron i domyślne ustawienia. Np. nowe pole w formularzu chóru dodaje się w `config/forms.php`.
- `migrations/` — struktura bazy (pliki SQL wykonywane po kolei, raz).
- Pola tłumaczone trzymają w bazie JSON `{"pl": "...", "en": "...", ...}`; brakujący język pokazuje wersję polską.
- Zdjęcia: na stronę cztery rozmiary WebP (4K: do 3840 × 2160, oraz 2400/1200/480 px, zawsze bez kadrowania) w `public_html/uploads/media/<katalog>`; oryginałów nie zachowujemy (stare z `storage/originals` usuwa przycisk w Treści startowe).
- Sesje i limity prób są w bazie, więc nie zależą od ustawień serwera.
- `dane/` — treści startowe (eksport starej strony) i zdjęcia z makiety.
