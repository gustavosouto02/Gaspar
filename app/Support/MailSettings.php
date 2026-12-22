<?php

namespace App\Support;

use Illuminate\Support\Facades\Mail;

/**
 * Traduz o que o usuário informa sobre o servidor SMTP (de qualquer provedor)
 * para a configuração que o Laravel entende.
 */
class MailSettings
{
    public const SECURITY_OPTIONS = [
        'auto' => 'Automática (recomendado)',
        'ssl' => 'SSL/TLS direto (geralmente porta 465)',
        'tls' => 'STARTTLS (geralmente porta 587)',
    ];

    /**
     * Nas portas padronizadas a porta manda, pois a combinação trocada nunca conecta.
     * Em portas próprias do provedor vale a escolha; no automático, STARTTLS quando oferecido.
     */
    public static function scheme(int $port, ?string $security = null): string
    {
        return match (true) {
            $port === 465 => 'smtps',
            in_array($port, [25, 587, 2525], true) => 'smtp',
            default => $security === 'ssl' ? 'smtps' : 'smtp',
        };
    }

    /**
     * Em vários provedores o usuário não é um e-mail (ex.: "apikey"), por isso o remetente é separado.
     */
    public static function fromAddress(?string $fromAddress, ?string $username, ?string $host): string
    {
        if (filled($fromAddress)) {
            return trim($fromAddress);
        }

        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            return $username;
        }

        $domain = preg_replace('/^(smtp|mail)\./i', '', (string) $host);

        return str_contains($domain, '.') ? "no-reply@{$domain}" : 'no-reply@example.com';
    }

    /**
     * Envia uma mensagem de teste com as variáveis informadas, sem depender do que está salvo.
     * Lança a exceção do servidor quando o envio é recusado.
     */
    public static function sendTest(array $env, string $recipient): void
    {
        Mail::build([
            'transport' => 'smtp',
            'scheme' => $env['MAIL_SCHEME'],
            'host' => $env['MAIL_HOST'],
            'port' => (int) $env['MAIL_PORT'],
            'username' => $env['MAIL_USERNAME'] ?: null,
            'password' => $env['MAIL_PASSWORD'] ?: null,
            'timeout' => config('mail.mailers.smtp.timeout'),
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ])->raw(
            'Este é um e-mail de teste do Gaspar. Se ele chegou, o envio está funcionando.',
            fn ($message) => $message
                ->from($env['MAIL_FROM_ADDRESS'], $env['MAIL_FROM_NAME'])
                ->to($recipient)
                ->subject('Teste de e-mail - Gaspar'),
        );
    }

    /**
     * Variáveis do .env. Sem servidor informado, as mensagens vão só para o log.
     */
    public static function env(array $data): array
    {
        $host = trim((string) ($data['host'] ?? ''));
        $port = (int) (($data['port'] ?? null) ?: 587);
        $username = trim((string) ($data['username'] ?? ''));

        return [
            'MAIL_MAILER' => $host === '' ? 'log' : 'smtp',
            'MAIL_SCHEME' => self::scheme($port, $data['security'] ?? null),
            'MAIL_HOST' => $host,
            'MAIL_PORT' => (string) $port,
            'MAIL_USERNAME' => $username,
            'MAIL_PASSWORD' => (string) ($data['password'] ?? ''),
            'MAIL_FROM_ADDRESS' => self::fromAddress($data['from_address'] ?? null, $username, $host),
            'MAIL_FROM_NAME' => ($data['from_name'] ?? null) ?: 'Sistema Gaspar',
        ];
    }
}
