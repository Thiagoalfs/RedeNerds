<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class DirectAdminService
{
    public function isConfigured(): bool
    {
        $cfg = config('redenerds.directadmin');

        return ! empty($cfg['url']) && ! empty($cfg['user']) && ! empty($cfg['key']);
    }

    /**
     * @return array<int, string>
     */
    public function listEmails(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $cfg = config('redenerds.directadmin');
        $domain = (string) $cfg['domain'];

        try {
            $response = Http::withBasicAuth($cfg['user'], $cfg['key'])
                ->connectTimeout(4)
                ->timeout(8)
                ->get($cfg['url'].'/CMD_API_POP', [
                    'action' => 'list',
                    'domain' => $domain,
                ]);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Não foi possível conectar ao servidor de e-mail: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful() || $response->body() === '') {
            throw new \RuntimeException('Falha ao consultar e-mails no servidor: HTTP '.$response->status());
        }

        parse_str($response->body(), $parsed);
        if (isset($parsed['error']) && $parsed['error'] !== '0') {
            $detail = trim(strip_tags((string) (($parsed['text'] ?? '').' '.($parsed['details'] ?? ''))));
            throw new \RuntimeException($detail !== '' ? $detail : 'HTTP '.$response->status());
        }

        $lista = $parsed['list'] ?? [];
        if (! is_array($lista)) {
            return [];
        }

        $emails = [];
        foreach ($lista as $localPart) {
            $local = trim((string) $localPart);
            if ($local !== '') {
                $emails[] = mb_strtolower($local.'@'.$domain, 'UTF-8');
            }
        }
        sort($emails);

        return $emails;
    }

    public function createEmail(string $email, string $password): bool
    {
        return $this->callPopAction('create', $email, $password);
    }

    public function modifyEmail(string $email, string $password): bool
    {
        return $this->callPopAction('modify', $email, $password);
    }

    public function deleteEmail(string $email): bool
    {
        return $this->callPopAction('delete', $email);
    }

    protected function callPopAction(string $action, string $email, string $password = ''): bool
    {
        if (! $this->isConfigured()) {
            return true;
        }

        $cfg = config('redenerds.directadmin');
        $expectedDomain = (string) $cfg['domain'];
        [$localPart, $domain] = array_pad(explode('@', mb_strtolower(trim($email), 'UTF-8'), 2), 2, '');

        if ($localPart === '' || $domain !== $expectedDomain) {
            throw new \RuntimeException("O e-mail precisa pertencer ao domínio @{$expectedDomain}.");
        }

        $payload = [
            'action' => $action,
            'domain' => $domain,
            'user' => $localPart,
        ];

        if ($action === 'delete') {
            $payload['select0'] = $localPart;
        } else {
            $payload['passwd'] = $password;
            $payload['passwd2'] = $password;
        }

        if ($action === 'create') {
            $payload['quota'] = 0;
        }

        try {
            $response = Http::withBasicAuth($cfg['user'], $cfg['key'])
                ->connectTimeout(4)
                ->timeout(10)
                ->asForm()
                ->post($cfg['url'].'/CMD_API_EMAIL_POP', $payload);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Não foi possível conectar ao servidor de e-mail: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful() || $response->body() === '') {
            throw new \RuntimeException('Falha ao conectar no servidor de e-mail: HTTP '.$response->status());
        }

        parse_str($response->body(), $parsed);
        if (($parsed['error'] ?? '1') !== '0') {
            $detail = trim(strip_tags((string) (($parsed['text'] ?? '').' '.($parsed['details'] ?? ''))));
            throw new \RuntimeException('O servidor recusou a operação no e-mail: '.($detail !== '' ? $detail : 'HTTP '.$response->status()));
        }

        return true;
    }
}
