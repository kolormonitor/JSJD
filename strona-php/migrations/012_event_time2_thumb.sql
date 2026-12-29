-- Formularz wydarzenia: zamiast „Koniec” godzina drugiego koncertu; osobna miniatura na kafelki i wybór, co pokazuje kafelek.
ALTER TABLE events ADD COLUMN IF NOT EXISTS time2 VARCHAR(5) NULL;
ALTER TABLE events ADD COLUMN IF NOT EXISTS thumb_id INT UNSIGNED NULL;
ALTER TABLE events ADD COLUMN IF NOT EXISTS tile VARCHAR(10) NOT NULL DEFAULT 'thumb';
ALTER TABLE posts ADD COLUMN IF NOT EXISTS img_fit VARCHAR(10) NULL;
UPDATE events SET time2 = LEFT(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(times, '\n', 2), '\n', -1)), 5) WHERE times LIKE '%\n%' AND time2 IS NULL;
