<?php
declare(strict_types=1);

namespace Jsjd\Http;

use Jsjd\Db;

/** Sesje w tabeli sessions, żeby nie zależały od ustawień serwera (czas życia, czyszczenie). */
final class DbSessionHandler implements \SessionHandlerInterface, \SessionUpdateTimestampHandlerInterface
{
    public function __construct(private int $lifetime)
    {
    }

    public function setLifetime(int $seconds): void
    {
        $this->lifetime = $seconds;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $row = Db::one('SELECT data FROM sessions WHERE id = ? AND expires > ?', [$id, time()]);
        return $row ? (string) $row['data'] : '';
    }

    public function write(string $id, string $data): bool
    {
        if ($data === '') {
            // Pusta sesja (np. zwykły gość bez koszyka) nie zajmuje miejsca w bazie.
            Db::run('DELETE FROM sessions WHERE id = ?', [$id]);
            return true;
        }
        Db::run('INSERT INTO sessions (id, data, expires) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE data = VALUES(data), expires = VALUES(expires)', [$id, $data, time() + $this->lifetime]);
        return true;
    }

    public function destroy(string $id): bool
    {
        Db::run('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return Db::run('DELETE FROM sessions WHERE expires < ?', [time()])->rowCount();
    }

    public function validateId(string $id): bool
    {
        return (bool) Db::val('SELECT 1 FROM sessions WHERE id = ? AND expires > ?', [$id, time()]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        Db::run('UPDATE sessions SET expires = ? WHERE id = ?', [time() + $this->lifetime, $id]);
        return true;
    }
}
