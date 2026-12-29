-- Plakat Wieczoru Kolęd 2027 (link od Grzegorza 29.12.2026). Można go zastąpić zdjęciem z biblioteki w panelu.
ALTER TABLE events ADD COLUMN IF NOT EXISTS image_url VARCHAR(500) NULL;
UPDATE events SET image_url = 'https://jednegoserca.pl/wp-content/uploads/2026/12/1-2.png' WHERE title LIKE '%Wieczór Kolęd z Rodziną JSJD 2027%' AND image_url IS NULL;
UPDATE posts SET image_url = 'https://jednegoserca.pl/wp-content/uploads/2026/12/1-2.png' WHERE slug = 'wieczor-koled-z-rodzina-jsjd-2027' AND (image_url IS NULL OR image_url = '');
