<?php
declare(strict_types=1);

namespace Jsjd;

/** Sprawdzanie i opis zgłoszeń z formularzy (config/forms.php). */
final class Forms
{
    public static function get(string $key): ?array
    {
        return Config::forms()[$key] ?? null;
    }

    public static function label(array $field, string $lang): string
    {
        $l = $field['label'] ?? $field['section'] ?? null;
        return is_array($l) ? ($l[$lang] ?? $l['pl'] ?? '') : (string) ($field['name'] ?? '');
    }

    public static function isMinor(array $body): bool
    {
        $y = (int) ($body['birth_year'] ?? 0);
        return $y > 1900 && (int) date('Y') - $y < 18;
    }

    /** @return array{0: array, 1: array} [dane, błędy] */
    public static function validate(string $formKey, array $body, string $lang = 'pl'): array
    {
        $form = self::get($formKey);
        $data = [];
        $errors = [];
        $minor = self::isMinor($body);
        $msg = ['pl' => 'To pole jest wymagane.', 'en' => 'This field is required.', 'de' => 'Dieses Feld ist erforderlich.', 'es' => 'Este campo es obligatorio.'][$lang] ?? 'To pole jest wymagane.';
        $bad = ['pl' => 'Nieprawidłowa wartość.', 'en' => 'Invalid value.', 'de' => 'Ungültiger Wert.', 'es' => 'Valor no válido.'][$lang] ?? 'Nieprawidłowa wartość.';
        foreach ($form['fields'] as $f) {
            if (empty($f['name'])) {
                continue;
            }
            $name = $f['name'];
            $required = !empty($f['required']) || (!empty($f['requiredIfMinor']) && $minor);
            $v = $body[$name] ?? null;
            if ($f['type'] === 'checkboxes') {
                $allowed = array_column($f['options'], 'value');
                $v = array_values(array_filter(array_map('strval', is_array($v) ? $v : ($v !== null && $v !== '' ? [$v] : [])), fn ($x) => in_array($x, $allowed, true)));
                if ($required && !$v) {
                    $errors[$name] = $msg;
                }
            } elseif ($f['type'] === 'consent') {
                $v = in_array($v, ['on', 'tak', 'true', '1'], true);
                if ($required && !$v) {
                    $errors[$name] = $msg;
                }
            } else {
                $v = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $f['type'] === 'textarea' ? 5000 : 300);
                if ($required && $v === '') {
                    $errors[$name] = $msg;
                } elseif ($v !== '' && $f['type'] === 'email' && !Util::isEmail($v)) {
                    $errors[$name] = $bad;
                } elseif ($v !== '' && $f['type'] === 'number') {
                    if (!is_numeric($v) || (isset($f['min']) && $v < $f['min']) || (isset($f['max']) && $v > $f['max'])) {
                        $errors[$name] = $bad;
                    }
                } elseif ($v !== '' && in_array($f['type'], ['select', 'radio'], true) && !in_array($v, array_column($f['options'], 'value'), true)) {
                    $errors[$name] = $bad;
                } elseif ($v !== '' && $f['type'] === 'url' && !preg_match('#^https?://#i', $v)) {
                    $errors[$name] = $bad;
                }
            }
            $data[$name] = $v;
        }
        if ($minor) {
            $data['minor'] = true;
        }
        return [$data, $errors];
    }

    /** Tekst zgłoszenia do e-maili i eksportu (polskie etykiety). @return array<int, array{0:string,1:string}> */
    public static function describe(string $formKey, array $data): array
    {
        $form = self::get($formKey);
        $lines = [];
        foreach ($form['fields'] ?? [] as $f) {
            if (empty($f['name'])) {
                continue;
            }
            $v = $data[$f['name']] ?? null;
            if ($v === null || $v === '' || (is_array($v) && !$v)) {
                continue;
            }
            if (is_array($v)) {
                $v = implode(', ', $v);
            }
            if (is_bool($v)) {
                $v = $v ? 'tak' : 'nie';
            }
            $lines[] = [$f['label']['pl'], (string) $v];
        }
        return $lines;
    }
}
