<?php
declare(strict_types=1);

namespace Jsjd;

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Wysyłka e-maili. Z ustawieniami SMTP w .env idzie przez SMTP, bez nich przez funkcję mail() serwera.
 * MAIL_TRANSPORT=log tylko zapisuje wiadomości do storage/logs/mail.log (testy, praca lokalna).
 */
final class Mail
{
    /** @var array<int, array> ostatnie wiadomości (testy) */
    public static array $outbox = [];

    public static function send(string $to, string $subject, string $text, ?string $replyTo = null): bool
    {
        if (!Util::isEmail($to)) {
            return false;
        }
        $from = Env::get('MAIL_FROM', 'strona@jednegoserca.pl');
        $fromName = Env::get('MAIL_FROM_NAME', 'Jednego Serca Jednego Ducha');
        $transport = Env::get('MAIL_TRANSPORT', Env::get('SMTP_HOST') ? 'smtp' : 'mail');
        if ($transport === 'log') {
            self::$outbox[] = compact('to', 'subject', 'text', 'replyTo');
            @file_put_contents(APP_ROOT . '/storage/logs/mail.log', date('c') . " do: $to · $subject\n$text\n\n", FILE_APPEND);
            return true;
        }
        try {
            $m = new PHPMailer(true);
            $m->CharSet = 'UTF-8';
            if ($transport === 'smtp') {
                $m->isSMTP();
                $m->Host = (string) Env::get('SMTP_HOST');
                $m->Port = (int) Env::get('SMTP_PORT', '465');
                $secure = Env::get('SMTP_SECURE', $m->Port === 465 ? 'ssl' : 'tls');
                $m->SMTPSecure = $secure === 'none' ? '' : ($secure === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : PHPMailer::ENCRYPTION_SMTPS);
                $m->SMTPAutoTLS = $secure !== 'none';
                if (Env::get('SMTP_USER')) {
                    $m->SMTPAuth = true;
                    $m->Username = (string) Env::get('SMTP_USER');
                    $m->Password = (string) Env::get('SMTP_PASSWORD', '');
                }
                $m->Timeout = 15;
            } else {
                $m->isMail();
            }
            $m->setFrom($from, $fromName);
            $m->addAddress($to);
            if ($replyTo && Util::isEmail($replyTo)) {
                $m->addReplyTo($replyTo);
            }
            $m->Subject = $subject;
            $m->Body = $text;
            $m->isHTML(false);
            $m->send();
            return true;
        } catch (\Throwable $e) {
            error_log('[poczta] błąd wysyłki do ' . $to . ': ' . $e->getMessage());
            return false;
        }
    }
}
