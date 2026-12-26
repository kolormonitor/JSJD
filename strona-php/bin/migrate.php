<?php
// Migracje bazy z konsoli: php bin/migrate.php (strona robi to też sama przy pierwszym wejściu).
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
$ran = Jsjd\Migrator::run();
echo $ran ? 'Wykonano: ' . implode(', ', $ran) . "\n" : "Baza jest aktualna.\n";
