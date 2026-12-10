<?php

namespace App\Services;

use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class SnappyMailSsoService
{
    public function authenticate(string $email, string $password): bool
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        if ($email === '' || $password === '') {
            return false;
        }

        if (! str_contains($email, '@')) {
            $domain = mb_strtolower(trim((string) config('redenerds.directadmin.domain', 'redenerds.com.br')), 'UTF-8');
            if ($domain !== '') {
                $email .= '@'.$domain;
            }
        }

        $cfg = config('redenerds.snappymail');
        $candidates = $this->candidateUrls($cfg);

        $isHttps = request()?->isSecure() ?? false;
        $forwardHeaders = array_filter([
            'X-Forwarded-Proto' => $isHttps ? 'https' : 'http',
            'X-Real-IP' => request()?->ip(),
            'User-Agent' => request()?->userAgent(),
        ], static fn ($v) => is_string($v) && $v !== '');

        $baseUrl = null;
        $appDataResp = null;

        foreach ($candidates as $candidate) {
            try {
                $resp = Http::connectTimeout(2)
                    ->timeout(3)
                    ->withHeaders($forwardHeaders)
                    ->get($candidate.'/?/AppData/');
                if ($resp->successful() && $resp->body() !== '') {
                    $baseUrl = $candidate;
                    $appDataResp = $resp;
                    break;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        if (! $baseUrl || ! $appDataResp) {
            Log::warning('RNMail auto-login: não foi possível alcançar AppData do SnappyMail para '.$email);

            return false;
        }

        $xToken = (string) ($appDataResp->json('System.token') ?? '');
        $smtoken = $this->extractCookie($this->getSetCookieHeaders($appDataResp), 'smtoken');

        if ($xToken === '' || $smtoken === '') {
            Log::warning('RNMail auto-login: XToken ou smtoken ausente na resposta AppData para '.$email);

            return false;
        }

        try {
            $loginResp = Http::connectTimeout(3)
                ->timeout(8)
                ->withHeaders(array_merge($forwardHeaders, [
                    'X-SM-Token' => $xToken,
                    'Cookie' => 'smtoken='.$smtoken,
                ]))
                ->asForm()
                ->post($baseUrl.'/?/Json/', [
                    'Action' => 'Login',
                    'Email' => $email,
                    'Password' => $password,
                    'XToken' => $xToken,
                ]);
        } catch (\Throwable $e) {
            Log::warning('RNMail auto-login exception for '.$email.': '.$e->getMessage());

            return false;
        }

        $loginBody = $loginResp->json();
        if (! is_array($loginBody) || empty($loginBody['Result'])) {
            Log::warning('RNMail auto-login falhou para '.$email.': '.($loginBody['message'] ?? 'sem resposta'));

            return false;
        }

        $cookies = ['smtoken' => $smtoken];
        foreach ($this->parseSetCookies($this->getSetCookieHeaders($loginResp)) as $name => $value) {
            $cookies[$name] = $value;
        }

        foreach ($cookies as $name => $value) {
            if ($value === '') {
                continue;
            }
            // SnappyMail Set-Cookie values are already URL-encoded; raw=true avoids double-encoding.
            Cookie::queue(new SymfonyCookie($name, $value, 0, '/webmail/', null, $isHttps, true, true, 'lax'));
        }

        return true;
    }

    public function clearCookies(): void
    {
        $cfg = config('redenerds.snappymail');
        foreach ($cfg['cookie_paths'] ?? ['/', '/webmail/'] as $path) {
            foreach ($cfg['cookies'] ?? ['smtoken', 'smsession', 'smaccount', 'smadditional', 'smremember'] as $name) {
                Cookie::queue(Cookie::forget($name, $path));
            }
        }
    }

    /**
     * @return array<int, string>
     */
    protected function candidateUrls(array $cfg): array
    {
        if (! empty($cfg['internal_url'])) {
            return [rtrim((string) $cfg['internal_url'], '/')];
        }

        $host = (string) (request()?->getHost() ?? '');
        $isLocal = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');

        return $isLocal
            ? ['http://127.0.0.1:8888', 'http://snappymail:8888']
            : ($cfg['default_urls'] ?? ['http://snappymail:8888', 'http://127.0.0.1:8888']);
    }

    /**
     * Lê todos os headers Set-Cookie de forma case-insensitive via PSR-7.
     *
     * @return array<int, string>
     */
    protected function getSetCookieHeaders(\Illuminate\Http\Client\Response $response): array
    {
        $psr = $response->toPsrResponse();
        $lines = $psr->getHeader('Set-Cookie');
        if ($lines !== []) {
            return $lines;
        }

        foreach ($response->headers() as $key => $values) {
            if (strcasecmp((string) $key, 'Set-Cookie') === 0) {
                return (array) $values;
            }
        }

        return [];
    }

    /**
     * @param  array<int, string>|string  $headers
     * @return array<string, string>
     */
    protected function parseSetCookies(array|string $headers): array
    {
        $cookies = [];
        foreach ((array) $headers as $line) {
            if (preg_match('/^([^=\s;]+)=([^;\r\n]*)/', trim((string) $line), $m)) {
                $cookies[$m[1]] = $m[2];
            }
        }

        return $cookies;
    }

    /**
     * @param  array<int, string>|string  $headers
     */
    protected function extractCookie(array|string $headers, string $target): string
    {
        return $this->parseSetCookies($headers)[$target] ?? '';
    }
}
