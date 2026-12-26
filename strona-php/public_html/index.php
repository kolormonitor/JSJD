<?php
// Wejście do strony: każde żądanie, które nie jest plikiem (zdjęcia, CSS, JS), trafia tutaj.
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';
Jsjd\App::run();
