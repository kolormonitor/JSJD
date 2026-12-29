<?php
// Opis działów panelu, które mają zwykłą listę i formularz edycji.
// Na tej podstawie panel sam buduje tabelę, formularz i zapis do bazy.
//
// Typy pól: text, textarea, richtext, image, number, money, date, datetime, select, bool, youtube, slug, email, url
// 'i18n' => true oznacza pole z wersjami PL/EN/DE/ES.

$STATUS = [['published', 'Opublikowane'], ['draft', 'Szkic']];

$PEOPLE_SECTIONS = [
  ['tworcy', 'Twórcy'], ['pomyslodawcy', 'Filary koncertu (pomysłodawcy i najważniejsi twórcy)'], ['muzycy', 'Muzycy i soliści'],
  ['orkiestra', 'Orkiestra'], ['kompozytorzy', 'Kompozytorzy'], ['chor', 'Chór'],
  ['duszpasterze', 'Duszpasterze'], ['organizatorzy', 'Organizatorzy'], ['bez-nich', 'Bez nich nie byłoby koncertu'], ['media', 'Media'], ['dawni', 'Dołożyli swoje serce (współtwórcy z poprzednich lat)'],
];

// Lata edycji koncertu do zaznaczenia przy osobie (od pierwszego koncertu w 2003 do przyszłego roku).
$PEOPLE_YEARS = array_map(fn ($y) => [(string) $y, (string) $y], range((int) date('Y') + 1, 2003));

$PRODUCT_CATEGORIES = [['muzyka', 'Muzyka'], ['film', 'Film'], ['budziaszek', 'Jan Budziaszek']];
$PRODUCT_FORMATS = [['cd', 'CD audio'], ['dvd', 'DVD wideo'], ['pendrive', 'Pendrive MP3 + wideo'], ['ksiazka', 'Książka'], ['inne', 'Inne']];
$VIDEO_KINDS = [['utwor', 'Utwór wideo (Muzyka)'], ['reportaz', 'Reportaż / film o koncercie'], ['transmisja', 'Transmisja']];
$POST_CATEGORIES = [['wydarzenia', 'Wydarzenia'], ['koncert', 'Koncert'], ['chor', 'Chór'], ['plyty', 'Płyty'], ['fundacja', 'Fundacja']];
$DONOR_STATUS = [['published', 'Widoczny'], ['hidden', 'Ukryty']];
$DONOR_KINDS = [['organizator', 'Organizator'], ['partner-strategiczny', 'Partner strategiczny'], ['wspolorganizator', 'Współorganizator'], ['patronat-honorowy', 'Patronat honorowy'], ['wspolpraca', 'Współpraca'], ['wsparcie', 'Wsparcie koncertu'], ['patron', 'Patronat medialny'], ['sponsor', 'Sponsor']];
$FORMS = [['chor', 'Chór'], ['orkiestra', 'Orkiestra'], ['wolontariusz', 'Wolontariusz'], ['akredytacja', 'Akredytacja prasowa']];

return [
    'lists' => ['STATUS' => $STATUS, 'PEOPLE_SECTIONS' => $PEOPLE_SECTIONS, 'PRODUCT_CATEGORIES' => $PRODUCT_CATEGORIES, 'PRODUCT_FORMATS' => $PRODUCT_FORMATS, 'VIDEO_KINDS' => $VIDEO_KINDS, 'POST_CATEGORIES' => $POST_CATEGORIES, 'FORMS' => $FORMS, 'DONOR_KINDS' => $DONOR_KINDS],
    'resources' => [
  'posts' => [
    'table' => 'posts', 'title' => 'Aktualności', 'single' => 'wpis', 'roles' => ['admin', 'editor'],
    'desc' => 'Wpisy z kategorią, zdjęciem głównym i datą publikacji.',
    'order' => [['published_at', 'desc'], ['id', 'desc']],
    'search' => ['title', 'slug'],
    'filters' => [['name' => 'category', 'label' => 'Kategoria', 'options' => $POST_CATEGORIES], ['name' => 'status', 'label' => 'Status', 'options' => $STATUS]],
    'list' => [['title', 'Tytuł'], ['category', 'Kategoria'], ['status', 'Status'], ['published_at', 'Data']],
    'fields' => [
      ['name' => 'title', 'label' => 'Tytuł', 'type' => 'text', 'i18n' => true, 'required' => true],
      ['name' => 'slug', 'label' => 'Adres (np. wieczor-koled-2026)', 'type' => 'slug', 'from' => 'title'],
      ['name' => 'lead', 'label' => 'Zajawka', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'body', 'label' => 'Treść', 'type' => 'richtext', 'i18n' => true],
      ['name' => 'media_id', 'label' => 'Zdjęcie główne', 'type' => 'image'],
      ['name' => 'thumb_id', 'label' => 'Miniatura pionowa (opcjonalnie)', 'type' => 'image', 'hint' => 'Kafelek w Aktualnościach i na stronie głównej. Gdy zdjęcie lub plakat źle wygląda po przycięciu, wgraj tu osobny obrazek.'],
      ['name' => 'tile', 'label' => 'Na kafelku pokazuj', 'type' => 'select', 'default' => 'thumb', 'options' => [['thumb', 'Miniaturę (bez miniatury: przycięte zdjęcie)'], ['poster', 'Całe zdjęcie lub plakat, bez przycinania']]],
      ['name' => 'link', 'label' => 'Kieruj do (np. strona wydarzenia: /wydarzenia/…). Puste = zwykły wpis', 'type' => 'url'],
      ['name' => 'category', 'label' => 'Kategoria', 'type' => 'select', 'options' => $POST_CATEGORIES],
      ['name' => 'published_at', 'label' => 'Data publikacji', 'type' => 'datetime'],
      ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $STATUS],
    ],
 ],
  'events' => [
    'table' => 'events', 'title' => 'Wydarzenia', 'single' => 'wydarzenie', 'roles' => ['admin', 'editor'],
    'desc' => 'Kalendarz „Śpiewamy cały rok”: data, miejsce, bilety lub wstęp wolny.',
    'order' => [['starts_at', 'desc']],
    'search' => ['title', 'place', 'city'],
    'list' => [['title', 'Wydarzenie'], ['starts_at', 'Data'], ['city', 'Miejsce'], ['admission', 'Wstęp']],
    'fields' => [
      ['name' => 'title', 'label' => 'Nazwa', 'type' => 'text', 'i18n' => true, 'required' => true],
      ['name' => 'starts_at', 'label' => 'Początek', 'type' => 'datetime', 'required' => true],
      ['name' => 'time2', 'label' => 'Godzina drugiego koncertu tego samego dnia (opcjonalnie, np. 18:30)', 'type' => 'text', 'hint' => 'Wpisz, gdy wydarzenie jest dwa razy jednego dnia (jak Wieczór Kolęd o 15:00 i 18:30). Puste = jedna godzina z pola „Początek”.'],
      ['name' => 'place', 'label' => 'Miejsce (np. Park Sybiraków)', 'type' => 'text'],
      ['name' => 'city', 'label' => 'Miejscowość', 'type' => 'text'],
      ['name' => 'admission', 'label' => 'Wstęp', 'type' => 'select', 'options' => [['free', 'Wstęp wolny'], ['tickets', 'Bilety'], ['invite', 'Zaproszenia'], ['registration', 'Wymagana rejestracja']]],
      ['name' => 'link', 'label' => 'Link (bilety, rejestracja, wpis)', 'type' => 'url'],
      ['name' => 'tickets', 'label' => 'Bilety', 'type' => 'textarea', 'hint' => 'Każdy rodzaj biletu w osobnej linii: godzina | rodzaj | cena | pula, np. „15:00 | Bilet zwykły | 69,99 | 250”. Puste = wydarzenie bez biletów.'],
      ['name' => 'registration', 'label' => 'Zapisy i rezerwacja biletów przez tę stronę (uczestnik wybiera godzinę)', 'type' => 'bool'],
      ['name' => 'reg_limit', 'label' => 'Limit miejsc na każdą godzinę (bez biletów)', 'type' => 'number', 'hint' => 'Puste = bez limitu. Inny limit dla jednej godziny wpisz w polu „Godziny”. Przy biletach liczy się pula każdego biletu.'],
      ['name' => 'reg_max', 'label' => 'Najwięcej osób lub biletów w jednym zgłoszeniu', 'type' => 'number', 'hint' => 'Puste = 5 osób.'],
      ['name' => 'description', 'label' => 'Opis', 'type' => 'richtext', 'i18n' => true],
      ['name' => 'media_id', 'label' => 'Zdjęcie lub plakat', 'type' => 'image'],
      ['name' => 'thumb_id', 'label' => 'Miniatura pionowa (opcjonalnie)', 'type' => 'image', 'hint' => 'Kafelek w Aktualnościach. Gdy plakat źle wygląda po przycięciu, wgraj tu osobny obrazek.'],
      ['name' => 'tile', 'label' => 'Na kafelku pokazuj', 'type' => 'select', 'default' => 'thumb', 'options' => [['thumb', 'Miniaturę (bez miniatury: przycięty plakat)'], ['poster', 'Cały plakat, bez przycinania']]],
      ['name' => 'image_url', 'label' => 'Plakat z linku (gdy nie ma zdjęcia z biblioteki)', 'type' => 'url'],
      ['name' => 'featured', 'label' => 'Wyróżnij na stronie głównej', 'type' => 'bool'],
      ['name' => 'in_news', 'label' => 'Pokaż w Aktualnościach (kafelek z tytułem, opisem i plakatem prowadzi na stronę wydarzenia)', 'type' => 'bool', 'default' => true],
      ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $STATUS],
    ],
 ],
  'people' => [
    'table' => 'people', 'title' => 'Ludzie koncertu', 'single' => 'osobę', 'roles' => ['admin', 'editor'],
    'desc' => 'Osoby i grupy z portretem, funkcją, biogramem i przypisaniem do sekcji.',
    'order' => [['section', 'asc'], ['sort', 'asc'], ['name', 'asc']],
    'search' => ['name'],
    'filters' => [['name' => 'section', 'label' => 'Sekcja', 'options' => $PEOPLE_SECTIONS, 'multi' => true]],
    'list' => [['name', 'Osoba'], ['section', 'Sekcja'], ['role', 'Funkcja'], ['years', 'Lata']],
    'fields' => [
      ['name' => 'name', 'label' => 'Imię i nazwisko lub nazwa grupy', 'type' => 'text', 'required' => true],
      ['name' => 'section', 'label' => 'Sekcje na stronie (można zaznaczyć kilka)', 'type' => 'checks', 'options' => $PEOPLE_SECTIONS, 'hint' => 'Osoba pokaże się tylko w zaznaczonych sekcjach strony Ludzie koncertu.'],
      ['name' => 'role', 'label' => 'Funkcja', 'type' => 'text', 'i18n' => true],
      ['name' => 'bio', 'label' => 'Biogram', 'type' => 'richtext', 'i18n' => true],
      ['name' => 'media_id', 'label' => 'Portret', 'type' => 'image'],
      ['name' => 'photo_pos', 'label' => 'Kadr portretu w poziomie', 'type' => 'focus', 'for' => 'media_id', 'ratio' => '4 / 5', 'hint' => 'Przesuń suwak albo przeciągnij zdjęcie w podglądzie, żeby postać była na środku karty. Dotyczy tylko tej osoby; kadr zdjęcia w sliderze się nie zmienia.'],
      ['name' => 'years', 'label' => 'Lata udziału w koncercie', 'type' => 'checks', 'options' => $PEOPLE_YEARS, 'all' => true, 'compact' => true, 'hint' => 'Zaznacz edycje, w których osoba występowała. Na stronie pokażą się w skrócie (np. 2003–2010, 2026), a soliści z ostatniego koncertu i grający od początku będą na początku listy.'],
      ['name' => 'creators', 'label' => 'Wielkie nazwiska w „Twórcach” (niebieski pas na górze strony Ludzie)', 'type' => 'select', 'options' => [['', 'Automatycznie'], ['zawsze', 'Zawsze pokazuj'], ['nigdy', 'Nie pokazuj']], 'default' => '', 'hint' => 'Automatycznie: 8 osób z największą liczbą lat udziału i zaznaczonych sekcji. „Zawsze pokazuj” stawia osobę na początku.'],
      ['name' => 'editions', 'label' => 'Edycje – opis słowny (opcjonalnie, np. „od 2003”)', 'type' => 'text'],
      ['name' => 'sort', 'label' => 'Kolejność', 'type' => 'number'],
      ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $STATUS],
    ],
 ],
  'donors' => [
    'table' => 'donors', 'title' => 'Darczyńcy', 'single' => 'darczyńcę', 'roles' => ['admin', 'editor'],
    'desc' => 'Logotypy darczyńców i partnerów. Na stronie głównej przewijają się w losowej kolejności; po najechaniu widać nazwę i opis, a logo z linkiem prowadzi do strony darczyńcy.',
    'order' => [['sort', 'asc'], ['name', 'asc']],
    'search' => ['name'],
    'filters' => [['name' => 'kind', 'label' => 'Rodzaj', 'options' => [...$DONOR_KINDS, ['-', 'Nieprzypisani']]], ['name' => 'status', 'label' => 'Widoczność', 'options' => $DONOR_STATUS]],
    'bulk' => ['field' => 'kind', 'label' => 'Ustaw rodzaj zaznaczonym', 'options' => $DONOR_KINDS, 'hide' => true],
    'list' => [['name', 'Nazwa'], ['kind', 'Rodzaj'], ['status', 'Widoczność'], ['link', 'Strona'], ['since', 'Od']],
    'fields' => [
      ['name' => 'name', 'label' => 'Nazwa', 'type' => 'text', 'required' => true],
      ['name' => 'kind', 'label' => 'Rodzaj', 'type' => 'select', 'options' => [['', 'Nieprzypisany'], ...$DONOR_KINDS]],
      ['name' => 'media_id', 'label' => 'Logo (miniatura)', 'type' => 'image'],
      ['name' => 'logo_url', 'label' => 'Logo z adresu (gdy nie wgrano pliku)', 'type' => 'url', 'hint' => 'Wypełnione przy imporcie ze starej strony. Przycisk „Przenieś kolejne 25” w Treściach startowych pobierze je do biblioteki.'],
      ['name' => 'description', 'label' => 'Opis (widoczny po najechaniu na logo)', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'link', 'label' => 'Link do strony darczyńcy', 'type' => 'url'],
      ['name' => 'since', 'label' => 'Wspiera od (rok)', 'type' => 'text'],
      ['name' => 'sort', 'label' => 'Kolejność (na liście Wesprzyj)', 'type' => 'number'],
      ['name' => 'status', 'label' => 'Widoczność na stronie', 'type' => 'select', 'options' => $DONOR_STATUS, 'hint' => 'Ukryty znika ze strony głównej i z Wesprzyj (np. gdy w tym roku nie wspiera), ale zostaje w panelu z logo i danymi.'],
    ],
  ],
  'videos' => [
    'table' => 'videos', 'title' => 'Filmy', 'single' => 'film', 'roles' => ['admin', 'editor'],
    'desc' => 'Utwory wideo (Muzyka) i filmy o koncercie. Wystarczy wkleić link z YouTube, miniatura pobierze się sama.',
    'order' => [['year', 'desc'], ['sort', 'asc']],
    'search' => ['title'],
    'filters' => [['name' => 'kind', 'label' => 'Rodzaj', 'options' => $VIDEO_KINDS]],
    'list' => [['title', 'Tytuł'], ['kind', 'Rodzaj'], ['year', 'Rok'], ['youtube_id', 'YouTube']],
    'fields' => [
      ['name' => 'title', 'label' => 'Tytuł', 'type' => 'text', 'i18n' => true, 'required' => true],
      ['name' => 'youtube_id', 'label' => 'Link lub numer filmu z YouTube', 'type' => 'youtube', 'required' => true],
      ['name' => 'kind', 'label' => 'Rodzaj', 'type' => 'select', 'options' => $VIDEO_KINDS],
      ['name' => 'year', 'label' => 'Rok', 'type' => 'number'],
      ['name' => 'sort', 'label' => 'Kolejność', 'type' => 'number'],
      ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $STATUS],
    ],
 ],
  'galleries' => [
    'table' => 'galleries', 'title' => 'Galerie zdjęć', 'single' => 'galerię', 'roles' => ['admin', 'editor'],
    'desc' => 'Albumy zdjęć. Po zapisaniu galerii przeciągnij do niej zdjęcia, strona sama je zmniejszy.',
    'order' => [['year', 'desc'], ['id', 'desc']],
    'search' => ['title'],
    'list' => [['title', 'Galeria'], ['year', 'Rok'], ['author', 'Autor'], ['status', 'Status']],
    'fields' => [
      ['name' => 'title', 'label' => 'Nazwa', 'type' => 'text', 'i18n' => true, 'required' => true],
      ['name' => 'slug', 'label' => 'Adres', 'type' => 'slug', 'from' => 'title'],
      ['name' => 'description', 'label' => 'Opis', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'author', 'label' => 'Autor zdjęć', 'type' => 'text'],
      ['name' => 'year', 'label' => 'Rok', 'type' => 'number'],
      ['name' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $STATUS],
    ],
    'gallery' => true,
 ],
  'products' => [
    'table' => 'products', 'title' => 'Produkty', 'single' => 'produkt', 'roles' => ['admin', 'shop'], 'group' => 'sklep',
    'desc' => 'Produkty sklepu: cena, stan magazynowy, zdjęcie i opis.',
    'order' => [['sort', 'asc'], ['year', 'desc'], ['id', 'desc']],
    'search' => ['name', 'slug'],
    'filters' => [['name' => 'category', 'label' => 'Kategoria', 'options' => $PRODUCT_CATEGORIES], ['name' => 'format', 'label' => 'Wersja', 'options' => $PRODUCT_FORMATS]],
    'list' => [['name', 'Produkt'], ['category', 'Kategoria'], ['price', 'Cena'], ['stock', 'Stan'], ['active', 'W sprzedaży']],
    'fields' => [
      ['name' => 'name', 'label' => 'Nazwa', 'type' => 'text', 'i18n' => true, 'required' => true],
      ['name' => 'slug', 'label' => 'Adres', 'type' => 'slug', 'from' => 'name'],
      ['name' => 'category', 'label' => 'Kategoria', 'type' => 'select', 'options' => $PRODUCT_CATEGORIES],
      ['name' => 'format', 'label' => 'Wersja', 'type' => 'select', 'options' => $PRODUCT_FORMATS],
      ['name' => 'year', 'label' => 'Rok edycji', 'type' => 'number'],
      ['name' => 'price', 'label' => 'Cena (zł)', 'type' => 'money', 'required' => true],
      ['name' => 'stock', 'label' => 'Stan magazynowy (puste = bez limitu)', 'type' => 'number'],
      ['name' => 'media_id', 'label' => 'Zdjęcie', 'type' => 'image'],
      ['name' => 'description', 'label' => 'Opis', 'type' => 'richtext', 'i18n' => true],
      ['name' => 'active', 'label' => 'W sprzedaży', 'type' => 'bool'],
      ['name' => 'sort', 'label' => 'Kolejność', 'type' => 'number'],
    ],
 ],
  'recruitments' => [
    'table' => 'recruitments', 'title' => 'Nabory', 'single' => 'nabór', 'roles' => ['admin', 'forms'], 'group' => 'zgloszenia',
    'desc' => 'Po terminie formularz sam przestaje przyjmować zgłoszenia. Nabór można też zamknąć wcześniej.',
    'order' => [['until', 'desc']],
    'search' => ['name'],
    'list' => [['name', 'Nabór'], ['form', 'Formularz'], ['until', 'Zapisy do'], ['open', 'Otwarty']],
    'fields' => [
      ['name' => 'name', 'label' => 'Nazwa (np. Koncert Boże Ciało 2027)', 'type' => 'text', 'required' => true],
      ['name' => 'form', 'label' => 'Formularz', 'type' => 'select', 'options' => $FORMS, 'required' => true],
      ['name' => 'until', 'label' => 'Zapisy do (włącznie)', 'type' => 'date'],
      ['name' => 'open', 'label' => 'Nabór otwarty', 'type' => 'bool'],
      ['name' => 'limit', 'label' => 'Limit miejsc (puste = bez limitu)', 'type' => 'number'],
      ['name' => 'notify_email', 'label' => 'Powiadomienia e-mail do', 'type' => 'email'],
    ],
 ],
],
];