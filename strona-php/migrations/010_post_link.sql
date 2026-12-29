-- Aktualność może prowadzić prosto do innej strony (np. wydarzenia z biletami) zamiast własnego wpisu.
ALTER TABLE posts ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL;
UPDATE posts SET link = '/wydarzenia/wieczor-koled-z-rodzina-jsjd-2027' WHERE slug = 'wieczor-koled-z-rodzina-jsjd-2027' AND (link IS NULL OR link = '');
