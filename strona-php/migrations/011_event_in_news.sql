-- Wydarzenie może samo pojawić się w Aktualnościach (kafelek prowadzi na stronę wydarzenia).
ALTER TABLE events ADD COLUMN IF NOT EXISTS in_news TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE posts ADD COLUMN IF NOT EXISTS event_id INT UNSIGNED NULL;
UPDATE events SET in_news = 1 WHERE title LIKE '%Wieczór Kolęd z Rodziną JSJD 2027%';
UPDATE posts SET event_id = (SELECT id FROM events WHERE title LIKE '%Wieczór Kolęd z Rodziną JSJD 2027%' ORDER BY id LIMIT 1) WHERE slug = 'wieczor-koled-z-rodzina-jsjd-2027' AND event_id IS NULL;
