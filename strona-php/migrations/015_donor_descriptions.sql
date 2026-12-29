UPDATE donors SET description = '{"pl":"Części samochodowe"}' WHERE name = 'superparts.pl' AND (description IS NULL OR description = '');
UPDATE donors SET description = '{"pl":"Podłogi i parkiety"}' WHERE name = 'DREWGER' AND (description IS NULL OR description = '');
UPDATE donors SET description = '{"pl":"Karnozyna"}' WHERE name = 'Mitoterapia' AND (description IS NULL OR description = '');
UPDATE donors SET description = '{"pl":"Sklep z częściami samochodowymi"}' WHERE name = 'CZESCIOWO.pl' AND (description IS NULL OR description = '');
UPDATE donors SET link = 'https://www.pgegiek.pl' WHERE name = 'PGE GiEK SA' AND (link IS NULL OR link = '');
UPDATE donors SET link = 'https://superparts.pl' WHERE name = 'superparts.pl' AND (link IS NULL OR link = '');
UPDATE donors SET link = 'https://drewger.com' WHERE name = 'DREWGER' AND (link IS NULL OR link = '');
UPDATE donors SET link = 'https://mitoterapia.com' WHERE name = 'Mitoterapia' AND (link IS NULL OR link = '');
UPDATE donors SET link = 'https://czesciowo.pl' WHERE name = 'CZESCIOWO.pl' AND (link IS NULL OR link = '');
