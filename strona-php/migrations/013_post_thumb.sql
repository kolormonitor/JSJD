-- Aktualności: miniatura pionowa i wybór, co pokazuje kafelek (jak przy wydarzeniach).
ALTER TABLE posts ADD COLUMN IF NOT EXISTS thumb_id INT UNSIGNED NULL;
ALTER TABLE posts ADD COLUMN IF NOT EXISTS tile VARCHAR(10) NOT NULL DEFAULT 'thumb';
