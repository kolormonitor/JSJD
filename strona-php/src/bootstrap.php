<?php
// Start aplikacji: ścieżki, ustawienia z .env, autoloader i obsługa błędów.
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('PUBLIC_DIR', is_dir(APP_ROOT . '/public_html') ? APP_ROOT . '/public_html' : APP_ROOT . '/public');

require APP_ROOT . '/vendor/autoload.php';

Jsjd\Env::load(APP_ROOT . '/.env');

date_default_timezone_set(Jsjd\Env::get('TZ', 'Europe/Warsaw'));
mb_internal_encoding('UTF-8');

if (Jsjd\Env::isProd()) {
    ini_set('display_errors', '0');
}
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-errors.log');
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $no)) {
        return false;
    }
    if ($no === E_DEPRECATED || $no === E_USER_DEPRECATED) {
        return true;
    }
    throw new ErrorException($msg, 0, $no, $file, $line);
});
