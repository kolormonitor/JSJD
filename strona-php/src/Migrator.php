<?php
declare(strict_types=1);

namespace Jsjd;

/**
 * Migracje bazy: pliki migrations/NNN_nazwa.sql wykonują się po kolei, raz.
 * Aplikacja sama sprawdza je przy pierwszym wejściu po wgraniu nowej wersji, więc nie trzeba SSH.
 */
final class Migrator
{
    public static function files(): array
    {
        $files = glob(APP_ROOT . '/migrations/*.sql') ?: [];
        sort($files);
        return $files;
    }

    /** Szybkie sprawdzenie na każdym wejściu: znacznik w storage/cache. */
    public static function ensure(): void
    {
        $sig = APP_ROOT . '/storage/cache/schema-' . md5(implode('|', array_map('basename', self::files()))) . '.ok';
        if (is_file($sig)) {
            return;
        }
        self::run();
        @file_put_contents($sig, date('c'));
    }

    /** @return string[] wykonane migracje */
    public static function run(): array
    {
        $pdo = Db::pdo();
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (name VARCHAR(190) PRIMARY KEY, ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $done = array_column(Db::all('SELECT name FROM migrations'), 'name');
        $ran = [];
        foreach (self::files() as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                $pdo->exec($sql);
            }
            Db::insert('migrations', ['name' => $name]);
            $ran[] = $name;
        }
        Content::seedSystemPages();
        return $ran;
    }

    /** Dzieli plik SQL na polecenia (średniki poza cudzysłowami, bez komentarzy „--”). */
    public static function statements(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $sql = preg_replace('/\s--\s.*$/m', '', $sql) ?? $sql;
        $out = [];
        $buf = '';
        $q = null;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($q) {
                if ($ch === $q && $sql[$i - 1] !== '\\') {
                    $q = null;
                }
            } elseif ($ch === "'" || $ch === '"' || $ch === '`') {
                $q = $ch;
            } elseif ($ch === ';') {
                if (trim($buf) !== '') {
                    $out[] = trim($buf);
                }
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }
        if (trim($buf) !== '') {
            $out[] = trim($buf);
        }
        return $out;
    }
}
