<?php
// Strony edytowane w panelu (dział „Strony”).
// Każda strona ma wspólne pola (tytuł, zajawka, zdjęcie u góry, treść, SEO),
// a niektóre szablony mają pola dodatkowe, np. strona główna ma slider i teksty sekcji.

$COMMON = [
  ['name' => 'lead', 'label' => 'Zajawka pod tytułem', 'type' => 'textarea', 'i18n' => true],
  ['name' => 'hero', 'label' => 'Zdjęcie u góry strony', 'type' => 'image'],
  ['name' => 'body', 'label' => 'Treść', 'type' => 'richtext', 'i18n' => true],
];

$TEMPLATES = [
  'home' => [
    'label' => 'Strona główna',
    'fields' => [
      ['group' => 'Slider na górze'],
      ['name' => 'slider', 'label' => 'Zdjęcia slidera (kolejność losowana przy każdym otwarciu strony)', 'type' => 'images', 'hint' => 'Wgrywaj zdjęcia tutaj: poziome zapiszą się w pełnej szerokości 3840 px. Zdjęcie oznaczone „małe” ma mniej niż 2400 px szerokości i na dużym ekranie może być nieostre.'],
      ['name' => 'marquee', 'label' => 'Pasek przewijany (hasła oddzielone średnikiem)', 'type' => 'text', 'i18n' => true],
      ['group' => 'Sekcje (puste pole = tekst domyślny)'],
      ['name' => 'news_label', 'label' => 'Aktualności: podpis sekcji', 'type' => 'text', 'i18n' => true],
      ['name' => 'events_title', 'label' => 'Wydarzenia: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'live_title', 'label' => 'Transmisja: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'live_text', 'label' => 'Transmisja: tekst', 'type' => 'text', 'i18n' => true],
      ['name' => 'live_image', 'label' => 'Transmisja: zdjęcie w tle', 'type' => 'image'],
      ['name' => 'albums_title', 'label' => 'Płyty: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'listen_title', 'label' => 'Posłuchaj: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'listen_text', 'label' => 'Posłuchaj: tekst', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'join_title', 'label' => 'Dołącz: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'join_text', 'label' => 'Dołącz: tekst', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'join_image', 'label' => 'Dołącz: zdjęcie kafelka „Śpiewaj w chórze”', 'type' => 'image'],
      ['name' => 'tile1_image', 'label' => 'Dołącz: zdjęcie kafelka „Transmisja”', 'type' => 'image'],
      ['name' => 'tile3_image', 'label' => 'Dołącz: zdjęcie kafelka „Płyty i sklep”', 'type' => 'image'],
      ['name' => 'tile4_image', 'label' => 'Dołącz: zdjęcie kafelka „Wesprzyj”', 'type' => 'image'],
      ['name' => 'support_title', 'label' => 'Wesprzyj: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'support_text', 'label' => 'Wesprzyj: tekst', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'newsletter_title', 'label' => 'Zapisy na wiadomości: nagłówek', 'type' => 'text', 'i18n' => true],
      ['name' => 'partners_logos', 'label' => 'Patroni i sponsorzy: logotypy (bez logotypów pokazujemy nazwy z działu Wsparcie)', 'type' => 'images'],
    ],
    'common' => false,
 ],
  'content' => ['label' => 'Zwykła strona', 'fields' => []],
  'listing' => ['label' => 'Strona z listą (aktualności, wydarzenia, sklep…)', 'fields' => []],
  'join' => [
    'label' => 'Dołącz',
    'fields' => [
      ['name' => 'choir_text', 'label' => 'Kafelek Chór: opis', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'choir_image', 'label' => 'Kafelek Chór: zdjęcie', 'type' => 'image'],
      ['name' => 'orchestra_text', 'label' => 'Kafelek Orkiestra: opis', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'orchestra_image', 'label' => 'Kafelek Orkiestra: zdjęcie', 'type' => 'image'],
      ['name' => 'volunteer_text', 'label' => 'Kafelek Wolontariusz: opis', 'type' => 'textarea', 'i18n' => true],
      ['name' => 'volunteer_image', 'label' => 'Kafelek Wolontariusz: zdjęcie', 'type' => 'image'],
    ],
 ],
  'live' => [
    'label' => 'Transmisja',
    'fields' => [['name' => 'archive', 'label' => 'Archiwum: tekst nad listą transmisji', 'type' => 'textarea', 'i18n' => true]],
 ],
];

// Strony, które istnieją zawsze (mają stały adres i własny układ). Pozostałe można dodawać i usuwać.
$SYSTEM_PAGES = [
  ['slug' => 'home', 'template' => 'home', 'title' => 'Strona główna'],
  ['slug' => 'aktualnosci', 'template' => 'listing', 'title' => 'Aktualności'],
  ['slug' => 'wydarzenia', 'template' => 'listing', 'title' => 'Wydarzenia'],
  ['slug' => 'koncert', 'template' => 'content', 'title' => 'Historia koncertu'],
  ['slug' => 'ludzie', 'template' => 'listing', 'title' => 'Ludzie koncertu'],
  ['slug' => 'reportaze', 'template' => 'listing', 'title' => 'Filmy o koncercie'],
  ['slug' => 'dolacz', 'template' => 'join', 'title' => 'Dołącz do rodziny JSJD'],
  ['slug' => 'wesprzyj', 'template' => 'content', 'title' => 'Wesprzyj koncert'],
  ['slug' => 'darczyncy', 'template' => 'content', 'title' => 'Darczyńcy'],
  ['slug' => 'transmisja', 'template' => 'live', 'title' => 'Transmisja na żywo'],
  ['slug' => 'plyty', 'template' => 'listing', 'title' => 'Płyty muzyczne'],
  ['slug' => 'teksty', 'template' => 'content', 'title' => 'Teksty pieśni'],
  ['slug' => 'nuty', 'template' => 'content', 'title' => 'Nuty'],
  ['slug' => 'utwory', 'template' => 'listing', 'title' => 'Utwory wideo'],
  ['slug' => 'galeria', 'template' => 'listing', 'title' => 'Galeria'],
  ['slug' => 'sklep', 'template' => 'listing', 'title' => 'Sklep'],
  ['slug' => 'kontakt', 'template' => 'content', 'title' => 'Kontakt'],
  ['slug' => 'polityka-prywatnosci', 'template' => 'content', 'title' => 'Polityka prywatności'],
  ['slug' => 'regulamin-sklepu', 'template' => 'content', 'title' => 'Regulamin sklepu'],
];

// Dodatkowe pola dla stron z własnym układem z makiety (views/site/pages/*.twig i inne).
$SLUG_FIELDS = [
  'wesprzyj' => [
    ['name' => 'amount_image', 'label' => 'Zdjęcie nad „Wybierz kwotę”', 'type' => 'image'],
  ],
  'ludzie' => [
    ['group' => 'Orkiestra i chór (kadr w pionie: przycisk „Kadr” przy zdjęciu)'],
    ['name' => 'orch_image', 'label' => 'Orkiestra: duże zdjęcie z napisem „Orkiestra”', 'type' => 'image', 'crop' => true],
    ['name' => 'orch_photos', 'label' => 'Orkiestra: 4 zdjęcia w rzędzie (pionowe kadry 4:5)', 'type' => 'images'],
    ['name' => 'choir_image', 'label' => 'Chór: duże zdjęcie z napisem „Chór”', 'type' => 'image', 'crop' => true],
    ['name' => 'choir_photos', 'label' => 'Chór: 4 zdjęcia w rzędzie (pionowe kadry 4:5)', 'type' => 'images'],
    ['name' => 'orch_lead', 'label' => 'Orkiestra: pierwszy, większy akapit (puste = obecny tekst)', 'type' => 'textarea', 'i18n' => true],
    ['name' => 'orch_text', 'label' => 'Orkiestra: drugi akapit (puste = obecny tekst)', 'type' => 'textarea', 'i18n' => true],
    ['name' => 'choir_lead', 'label' => 'Chór: pierwszy, większy akapit (puste = obecny tekst)', 'type' => 'textarea', 'i18n' => true],
    ['name' => 'choir_text', 'label' => 'Chór: drugi akapit (puste = obecny tekst)', 'type' => 'textarea', 'i18n' => true],
  ],
  'koncert' => [
    ['name' => 'photo1', 'label' => 'Idea: zdjęcie 1 (polaroid)', 'type' => 'image'],
    ['name' => 'photo2', 'label' => 'Idea: zdjęcie 2 (polaroid)', 'type' => 'image'],
    ['name' => 'statute_url', 'label' => 'Link do statutu fundacji (PDF)', 'type' => 'url'],
    ['name' => 'gallery', 'label' => 'Galeria „Tak śpiewamy” (do 12 zdjęć)', 'type' => 'images'],
  ],
  'nuty' => [
    ['name' => 'materials', 'label' => 'Materiały do pobrania: jeden w wierszu, „Pieśń | Rok | Rodzaj | link do pliku” (rodzaj: Partytura, Głosy chóru, Akordy, Podkład)', 'type' => 'textarea'],
  ],
];

return ['COMMON' => $COMMON, 'TEMPLATES' => $TEMPLATES, 'SYSTEM_PAGES' => $SYSTEM_PAGES, 'SLUG_FIELDS' => $SLUG_FIELDS];
