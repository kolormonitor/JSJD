-- Kategorie dla wpisów zaimportowanych ze starej strony (tam ich nie było).
UPDATE posts SET category = 'plyty' WHERE category IS NULL AND (LOWER(CONVERT(title USING utf8mb4)) LIKE '%płyt%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%pendrive%');
UPDATE posts SET category = 'chor' WHERE category IS NULL AND (LOWER(CONVERT(title USING utf8mb4)) LIKE '%chór%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%chor%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%przesłuchani%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%orkiestr%');
UPDATE posts SET category = 'fundacja' WHERE category IS NULL AND (LOWER(CONVERT(title USING utf8mb4)) LIKE '%fundacj%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%podatk%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%1,5%%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%darczy%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%wolontariu%');
UPDATE posts SET category = 'koncert' WHERE category IS NULL AND (LOWER(CONVERT(title USING utf8mb4)) LIKE '%koncert%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%transmisj%' OR LOWER(CONVERT(title USING utf8mb4)) LIKE '%boże ciało%');
UPDATE posts SET category = 'wydarzenia' WHERE category IS NULL;
