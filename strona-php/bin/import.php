<?php
// Treści startowe z konsoli: php bin/import.php [tresci|zdjecia|zdjecia-wpisow]
// To samo jest w panelu: Administracja → Treści startowe.
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

use Jsjd\Importer;
use Jsjd\Migrator;

Migrator::run();
$what = $argv[1] ?? 'tresci';
$lines = match ($what) {
    'tresci' => Importer::content(),
    'zdjecia' => Importer::startPhotos(),
    'zdjecia-wpisow' => Importer::downloadImages((int) ($argv[2] ?? 1000)),
    default => ["Nieznana opcja: $what"],
};
echo implode("\n", $lines) . "\n";
