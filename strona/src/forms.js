// Formularze na stronie: zgłoszenia (chór, orkiestra, wolontariusz, akredytacja) i kontakt.
// Wartości zapisują się po polsku (tak widzi je panel), a etykiety są w czterech językach.

const L = (pl, en, de, es) => ({ pl, en, de, es });
const opt = (pl, en, de, es) => ({ value: pl, label: L(pl, en, de, es) });

const PERSON = [
  { section: L('Dane uczestnika', 'Your details', 'Deine Daten', 'Tus datos') },
  { name: 'first_name', type: 'text', required: true, label: L('Imię', 'First name', 'Vorname', 'Nombre') },
  { name: 'last_name', type: 'text', required: true, label: L('Nazwisko', 'Last name', 'Nachname', 'Apellido') },
  { name: 'birth_year', type: 'number', required: true, min: 1930, max: new Date().getFullYear() - 5, label: L('Rok urodzenia', 'Year of birth', 'Geburtsjahr', 'Año de nacimiento') },
  { section: L('Kontakt', 'Contact', 'Kontakt', 'Contacto') },
  { name: 'phone', type: 'tel', required: true, label: L('Telefon', 'Phone', 'Telefon', 'Teléfono') },
  { name: 'email', type: 'email', required: true, label: L('E-mail', 'E-mail', 'E-Mail', 'Correo electrónico') },
  { name: 'city', type: 'text', required: true, label: L('Miejscowość lub parafia', 'Town or parish', 'Ort oder Pfarrei', 'Localidad o parroquia') },
];

const EXPERIENCE = [
  { section: L('Doświadczenie muzyczne', 'Musical experience', 'Musikalische Erfahrung', 'Experiencia musical') },
  {
    name: 'experience', type: 'checkboxes', label: L('Gdzie śpiewasz lub grasz?', 'Where do you sing or play?', 'Wo singst oder spielst du?', '¿Dónde cantas o tocas?'),
    options: [opt('Szkoła muzyczna', 'Music school', 'Musikschule', 'Escuela de música'), opt('Chór', 'Choir', 'Chor', 'Coro'), opt('Zespół', 'Band', 'Band', 'Grupo'), opt('Orkiestra', 'Orchestra', 'Orchester', 'Orquesta'), opt('Inne', 'Other', 'Sonstiges', 'Otro'), opt('Brak', 'None', 'Keine', 'Ninguna')],
  },
  { name: 'experience_years', type: 'number', min: 0, max: 90, label: L('Ile lat?', 'How many years?', 'Wie viele Jahre?', '¿Cuántos años?') },
  { name: 'previous_editions', type: 'text', label: L('Udział we wcześniejszych edycjach JSJD (które lata?)', 'Previous JSJD editions (which years?)', 'Frühere JSJD-Ausgaben (welche Jahre?)', 'Ediciones anteriores de JSJD (¿qué años?)') },
];

const AVAILABILITY = [
  { section: L('Dostępność', 'Availability', 'Verfügbarkeit', 'Disponibilidad') },
  {
    name: 'availability', type: 'checkboxes', required: true, label: L('Zaznacz terminy, w których możesz być', 'Tick the dates you can attend', 'Markiere die Termine, an denen du kannst', 'Marca las fechas en las que puedes estar'),
    options: [opt('Próby w zespołach', 'Section rehearsals', 'Proben in Gruppen', 'Ensayos por grupos'), opt('Próby łączone', 'Joint rehearsals', 'Gesamtproben', 'Ensayos conjuntos'), opt('Próba generalna', 'Dress rehearsal', 'Generalprobe', 'Ensayo general'), opt('Dzień koncertu (cały dzień)', 'Concert day (all day)', 'Konzerttag (ganztägig)', 'Día del concierto (todo el día)')],
  },
];

const EXTRA = [
  { section: L('Dodatkowe informacje', 'Additional information', 'Zusätzliche Informationen', 'Información adicional') },
  { name: 'notes', type: 'textarea', label: L('Wszystko, co chcesz nam przekazać', 'Anything you want to tell us', 'Alles, was du uns mitteilen möchtest', 'Todo lo que quieras contarnos') },
  { name: 'recording', type: 'url', label: L('Link do nagrania (opcjonalnie)', 'Link to a recording (optional)', 'Link zu einer Aufnahme (optional)', 'Enlace a una grabación (opcional)') },
];

const PARENT = [
  { section: L('Zgoda rodzica lub opiekuna (osoby poniżej 18 lat)', 'Parent or guardian consent (under 18)', 'Einverständnis der Eltern (unter 18)', 'Consentimiento de padres o tutores (menores de 18)'), minorOnly: true },
  { name: 'parent_name', type: 'text', requiredIfMinor: true, label: L('Imię i nazwisko rodzica / opiekuna', 'Parent / guardian name', 'Name der Eltern / Erziehungsberechtigten', 'Nombre del padre / tutor') },
  { name: 'parent_phone', type: 'tel', requiredIfMinor: true, label: L('Telefon rodzica / opiekuna', 'Parent / guardian phone', 'Telefon der Eltern / Erziehungsberechtigten', 'Teléfono del padre / tutor') },
  { name: 'parent_consent', type: 'consent', requiredIfMinor: true, label: L('Jako rodzic / opiekun wyrażam zgodę na udział dziecka w próbach i wydarzeniu oraz na przetwarzanie jego danych.', 'As a parent / guardian I consent to my child taking part in rehearsals and the event and to the processing of their data.', 'Als Elternteil / Erziehungsberechtigte(r) stimme ich der Teilnahme meines Kindes an Proben und Veranstaltung sowie der Verarbeitung seiner Daten zu.', 'Como padre / tutor doy mi consentimiento para que mi hijo participe en los ensayos y el evento y para el tratamiento de sus datos.') },
];

const CONSENTS = [
  { section: L('Zgody', 'Consents', 'Einwilligungen', 'Consentimientos') },
  { name: 'rodo', type: 'consent', required: true, label: L('Wyrażam zgodę na przetwarzanie moich danych osobowych przez Fundację Jednego Serca Jednego Ducha w celu organizacji wydarzenia (RODO).', 'I consent to the Jednego Serca Jednego Ducha Foundation processing my personal data to organise the event (GDPR).', 'Ich willige in die Verarbeitung meiner personenbezogenen Daten durch die Stiftung Jednego Serca Jednego Ducha zur Organisation der Veranstaltung ein (DSGVO).', 'Doy mi consentimiento para que la Fundación Jednego Serca Jednego Ducha trate mis datos personales para organizar el evento (RGPD).') },
  { name: 'image_consent', type: 'consent', label: L('Zgadzam się na publikację wizerunku w materiałach z wydarzenia.', 'I agree to my image being published in materials from the event.', 'Ich bin mit der Veröffentlichung meines Bildes in Materialien der Veranstaltung einverstanden.', 'Acepto la publicación de mi imagen en los materiales del evento.') },
];

const FORMS = {
  chor: {
    title: L('Chór', 'Choir', 'Chor', 'Coro'),
    recruit: true,
    fields: [
      ...PERSON,
      { section: L('Twój głos', 'Your voice', 'Deine Stimme', 'Tu voz') },
      { name: 'voice', type: 'radio', required: true, label: L('Głos', 'Voice', 'Stimme', 'Voz'), options: [opt('Sopran', 'Soprano', 'Sopran', 'Soprano'), opt('Alt', 'Alto', 'Alt', 'Contralto'), opt('Tenor', 'Tenor', 'Tenor', 'Tenor'), opt('Bas', 'Bass', 'Bass', 'Bajo'), opt('Nie wiem', "I don't know", 'Weiß nicht', 'No lo sé')] },
      { name: 'reads_music', type: 'radio', label: L('Czy czytasz nuty?', 'Can you read music?', 'Kannst du Noten lesen?', '¿Sabes leer partituras?'), options: [opt('Tak', 'Yes', 'Ja', 'Sí'), opt('Trochę', 'A little', 'Ein wenig', 'Un poco'), opt('Nie', 'No', 'Nein', 'No')] },
      ...EXPERIENCE, ...AVAILABILITY, ...EXTRA, ...PARENT, ...CONSENTS,
    ],
    summary: ['voice', 'city'],
  },
  orkiestra: {
    title: L('Orkiestra', 'Orchestra', 'Orchester', 'Orquesta'),
    recruit: true,
    fields: [
      ...PERSON,
      { section: L('Instrument i poziom', 'Instrument and level', 'Instrument und Niveau', 'Instrumento y nivel') },
      {
        name: 'instrument', type: 'select', required: true, label: L('Instrument', 'Instrument', 'Instrument', 'Instrumento'),
        options: ['Skrzypce', 'Altówka', 'Wiolonczela', 'Kontrabas', 'Flet', 'Obój', 'Klarnet', 'Fagot', 'Saksofon', 'Trąbka', 'Waltornia', 'Puzon', 'Tuba', 'Perkusja', 'Fortepian / klawisze', 'Gitara', 'Gitara basowa', 'Harfa', 'Inny'].map((x) => ({ value: x, label: L(x) })),
      },
      { name: 'instrument_other', type: 'text', label: L('Inny instrument (jaki?)', 'Other instrument (which?)', 'Anderes Instrument (welches?)', 'Otro instrumento (¿cuál?)') },
      { name: 'level', type: 'radio', required: true, label: L('Poziom', 'Level', 'Niveau', 'Nivel'), options: [opt('Amator', 'Amateur', 'Amateur', 'Aficionado'), opt('Uczeń szkoły muzycznej', 'Music school pupil', 'Musikschüler', 'Alumno de escuela de música'), opt('Student', 'Student', 'Student', 'Estudiante'), opt('Zawodowiec', 'Professional', 'Profi', 'Profesional')] },
      { name: 'equipment', type: 'checkboxes', label: L('Sprzęt', 'Equipment', 'Ausrüstung', 'Equipo'), options: [opt('Mam własny instrument', 'I have my own instrument', 'Ich habe ein eigenes Instrument', 'Tengo mi propio instrumento'), opt('Mam własny statyw', 'I have my own music stand', 'Ich habe einen eigenen Notenständer', 'Tengo mi propio atril')] },
      ...EXPERIENCE, ...AVAILABILITY, ...EXTRA, ...PARENT, ...CONSENTS,
    ],
    summary: ['instrument', 'level', 'city'],
  },
  wolontariusz: {
    title: L('Wolontariusz', 'Volunteer', 'Freiwillige(r)', 'Voluntario'),
    recruit: true,
    fields: [
      ...PERSON,
      { section: L('Obszar i umiejętności', 'Area and skills', 'Bereich und Fähigkeiten', 'Área y habilidades') },
      {
        name: 'areas', type: 'checkboxes', required: true, label: L('W czym chcesz pomóc?', 'How would you like to help?', 'Wobei möchtest du helfen?', '¿En qué quieres ayudar?'),
        options: [opt('Social media', 'Social media', 'Social Media', 'Redes sociales'), opt('Fotografia', 'Photography', 'Fotografie', 'Fotografía'), opt('Filmy i montaż', 'Video and editing', 'Video und Schnitt', 'Vídeo y montaje'), opt('Grafika', 'Graphic design', 'Grafik', 'Diseño gráfico'), opt('Obsługa sceny', 'Stage crew', 'Bühnentechnik', 'Equipo de escenario'), opt('Opieka nad chórami', 'Looking after choirs', 'Betreuung der Chöre', 'Atención a los coros'), opt('Porządek i bezpieczeństwo', 'Order and safety', 'Ordnung und Sicherheit', 'Orden y seguridad'), opt('Punkt informacyjny', 'Information desk', 'Infostand', 'Punto de información'), opt('Transmisja na żywo', 'Live stream', 'Livestream', 'Transmisión en directo'), opt('Gdzie będzie trzeba', 'Wherever needed', 'Wo es nötig ist', 'Donde haga falta')],
      },
      { name: 'skills', type: 'textarea', label: L('Twoje umiejętności i doświadczenie', 'Your skills and experience', 'Deine Fähigkeiten und Erfahrung', 'Tus habilidades y experiencia') },
      ...EXTRA.slice(0, 2), ...PARENT, ...CONSENTS,
    ],
    summary: ['areas', 'city'],
  },
  akredytacja: {
    title: L('Akredytacja prasowa', 'Press accreditation', 'Presseakkreditierung', 'Acreditación de prensa'),
    recruit: true,
    fields: [
      { section: L('Dane', 'Details', 'Angaben', 'Datos') },
      { name: 'first_name', type: 'text', required: true, label: L('Imię', 'First name', 'Vorname', 'Nombre') },
      { name: 'last_name', type: 'text', required: true, label: L('Nazwisko', 'Last name', 'Nachname', 'Apellido') },
      { name: 'outlet', type: 'text', required: true, label: L('Redakcja / medium', 'Media outlet', 'Redaktion / Medium', 'Medio') },
      { name: 'role', type: 'radio', required: true, label: L('Funkcja', 'Role', 'Funktion', 'Función'), options: [opt('Dziennikarz', 'Journalist', 'Journalist', 'Periodista'), opt('Fotograf', 'Photographer', 'Fotograf', 'Fotógrafo'), opt('Operator kamery', 'Camera operator', 'Kameramann', 'Operador de cámara')] },
      { name: 'phone', type: 'tel', required: true, label: L('Telefon', 'Phone', 'Telefon', 'Teléfono') },
      { name: 'email', type: 'email', required: true, label: L('E-mail', 'E-mail', 'E-Mail', 'Correo electrónico') },
      { name: 'notes', type: 'textarea', label: L('Uwagi', 'Notes', 'Anmerkungen', 'Observaciones') },
      ...CONSENTS.slice(0, 2),
    ],
    summary: ['outlet', 'role'],
  },
  kontakt: {
    title: L('Kontakt', 'Contact', 'Kontakt', 'Contacto'),
    recruit: false,
    fields: [
      { name: 'first_name', type: 'text', required: true, label: L('Imię i nazwisko', 'Name', 'Name', 'Nombre') },
      { name: 'email', type: 'email', required: true, label: L('E-mail', 'E-mail', 'E-Mail', 'Correo electrónico') },
      { name: 'topic', type: 'select', label: L('Temat', 'Topic', 'Thema', 'Tema'), options: [opt('Pytanie ogólne', 'General question', 'Allgemeine Frage', 'Pregunta general'), opt('Chór i orkiestra', 'Choir and orchestra', 'Chor und Orchester', 'Coro y orquesta'), opt('Sklep i zamówienia', 'Shop and orders', 'Shop und Bestellungen', 'Tienda y pedidos'), opt('Media i współpraca', 'Media and partnership', 'Medien und Zusammenarbeit', 'Medios y colaboración'), opt('Wsparcie i darowizny', 'Support and donations', 'Unterstützung und Spenden', 'Apoyo y donaciones')] },
      { name: 'message', type: 'textarea', required: true, label: L('Wiadomość', 'Message', 'Nachricht', 'Mensaje') },
      { name: 'rodo', type: 'consent', required: true, label: L('Wyrażam zgodę na przetwarzanie danych w celu odpowiedzi na wiadomość.', 'I consent to my data being processed to answer my message.', 'Ich willige in die Verarbeitung meiner Daten zur Beantwortung der Nachricht ein.', 'Doy mi consentimiento para el tratamiento de mis datos para responder al mensaje.') },
    ],
    summary: ['topic'],
  },
};

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

function label(field, lang) {
  return (field.label && (field.label[lang] || field.label.pl)) || field.name;
}

function isMinor(body) {
  const y = Number(body.birth_year);
  return y > 1900 && new Date().getFullYear() - y < 18;
}

/** Validate a submitted form. Returns {data, errors}. */
function validate(formKey, body, lang = 'pl') {
  const form = FORMS[formKey];
  const data = {};
  const errors = {};
  const minor = isMinor(body);
  const msg = { pl: 'To pole jest wymagane.', en: 'This field is required.', de: 'Dieses Feld ist erforderlich.', es: 'Este campo es obligatorio.' };
  const bad = { pl: 'Nieprawidłowa wartość.', en: 'Invalid value.', de: 'Ungültiger Wert.', es: 'Valor no válido.' };
  for (const f of form.fields) {
    if (!f.name) continue;
    let v = body[f.name];
    if (f.type === 'checkboxes') {
      v = (Array.isArray(v) ? v : v ? [v] : []).map(String);
      const allowed = f.options.map((o) => o.value);
      v = v.filter((x) => allowed.includes(x));
      if ((f.required || (f.requiredIfMinor && minor)) && !v.length) errors[f.name] = msg[lang];
    } else if (f.type === 'consent') {
      v = v === 'on' || v === 'tak' || v === 'true' || v === '1';
      if ((f.required || (f.requiredIfMinor && minor)) && !v) errors[f.name] = msg[lang];
    } else {
      v = String(v ?? '').trim().slice(0, f.type === 'textarea' ? 5000 : 300);
      if ((f.required || (f.requiredIfMinor && minor)) && !v) errors[f.name] = msg[lang];
      else if (v && f.type === 'email' && !EMAIL_RE.test(v)) errors[f.name] = bad[lang];
      else if (v && f.type === 'number') {
        const n = Number(v);
        if (!Number.isFinite(n) || (f.min != null && n < f.min) || (f.max != null && n > f.max)) errors[f.name] = bad[lang];
      } else if (v && (f.type === 'select' || f.type === 'radio') && !f.options.some((o) => o.value === v)) errors[f.name] = bad[lang];
      else if (v && f.type === 'url' && !/^https?:\/\//i.test(v)) errors[f.name] = bad[lang];
    }
    data[f.name] = v;
  }
  if (minor) data.minor = true;
  return { data, errors };
}

/** Text version of a submission for e-mails and exports (Polish labels). */
function describe(formKey, data) {
  const form = FORMS[formKey];
  const lines = [];
  for (const f of form.fields) {
    if (!f.name) continue;
    let v = data[f.name];
    if (v === undefined || v === '' || (Array.isArray(v) && !v.length)) continue;
    if (Array.isArray(v)) v = v.join(', ');
    if (typeof v === 'boolean') v = v ? 'tak' : 'nie';
    lines.push([f.label.pl, String(v)]);
  }
  return lines;
}

module.exports = { FORMS, validate, describe, label, isMinor };
