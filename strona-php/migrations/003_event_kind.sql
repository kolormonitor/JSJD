-- Rodzaj wydarzenia: own = organizujemy, guest = występ gościnny
ALTER TABLE events ADD COLUMN kind VARCHAR(20) NOT NULL DEFAULT 'own';
