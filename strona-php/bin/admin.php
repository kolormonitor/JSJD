<?php
// Konto administratora z konsoli (SSH): php bin/admin.php e-mail "Imię Nazwisko"
// Jeśli konto istnieje, dostaje nowe losowe hasło. Bez SSH użyj strony /panel/instalacja (działa, dopóki nie ma kont).
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

use Jsjd\Db;
use Jsjd\Migrator;

[$_, $email, $name] = $argv + [null, null, 'Administrator'];
if (!$email) {
    fwrite(STDERR, "Użycie: php bin/admin.php e-mail \"Imię Nazwisko\"\n");
    exit(1);
}
Migrator::run();
$pw = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(18))), 0, 16);
$hash = password_hash($pw, PASSWORD_DEFAULT);
$email = strtolower($email);
if ($u = Db::one('SELECT id FROM users WHERE LOWER(email) = ?', [$email])) {
    Db::update('users', ['password_hash' => $hash, 'failed_attempts' => 0, 'locked_until' => null, 'active' => 1], 'id = ?', [$u['id']]);
    echo "Nowe hasło dla $email: $pw\n";
} else {
    Db::insert('users', ['name' => $name, 'email' => $email, 'password_hash' => $hash, 'role' => 'admin', 'active' => 1]);
    echo "Utworzono administratora $email z hasłem: $pw\n";
}
echo "Zmień je po zalogowaniu (Moje konto).\n";
