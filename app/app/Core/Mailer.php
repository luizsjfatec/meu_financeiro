<?php

declare(strict_types=1);

namespace App\Core;

/**
 * E-mail transacional via Resend, por API HTTPS (sem SDK, sem SMTP).
 * Configuração só por RESEND_* do ambiente. Se não configurado
 * (placeholders do .env.example), o envio é pulado com aviso no log —
 * o fluxo do usuário (cadastro/reset) não quebra por falta de e-mail.
 */
final class Mailer
{
    public static function isConfigured(): bool
    {
        $key = getenv('RESEND_API_KEY');
        $from = getenv('RESEND_FROM');
        return $key && $from && !str_starts_with($key, 'troque-') && !str_starts_with($from, 'troque-');
    }

    /** @return bool true se a API respondeu 2xx; false caso contrário (nunca lança). */
    public static function send(string $to, string $subject, string $htmlBody): bool
    {
        if (!self::isConfigured()) {
            error_log('Resend não configurado; e-mail para ' . $to . ' não enviado.');
            return false;
        }

        $payload = json_encode([
            'from' => (getenv('RESEND_FROM_NAME') ?: 'meu_financeiro') . ' <' . getenv('RESEND_FROM') . '>',
            'to' => [$to],
            'subject' => $subject,
            'html' => $htmlBody,
        ]);

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . getenv('RESEND_API_KEY'),
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($response === false || $status < 200 || $status >= 300) {
            // Log sem credencial e sem o corpo do e-mail.
            error_log("Falha ao enviar e-mail via Resend (HTTP {$status})" . ($error ? ": {$error}" : ''));
            return false;
        }
        return true;
    }
}
