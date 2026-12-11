<?php

namespace App\Services\Webmail;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class SmtpSenderService
{
    /**
     * @param  array{
     *     to: array<int, string>,
     *     cc?: array<int, string>,
     *     bcc?: array<int, string>,
     *     subject: string,
     *     body: string,
     *     html?: ?string,
     *     from_name?: ?string,
     *     in_reply_to?: ?string,
     *     references?: ?string,
     *     attachments?: array<int, UploadedFile>
     * }  $payload
     */
    public function send(string $email, string $password, array $payload): string
    {
        $cfg = config('redenerds.webmail', []);
        $host = trim((string) ($cfg['smtp_host'] ?? ''));
        $port = (int) ($cfg['smtp_port'] ?? 465);
        $encryption = strtolower(trim((string) ($cfg['smtp_encryption'] ?? ($port === 465 ? 'ssl' : 'tls'))));
        $timeout = max(30, (int) ($cfg['smtp_timeout'] ?? $cfg['timeout'] ?? 30));

        if ($host === '') {
            throw new \RuntimeException('Servidor SMTP não configurado.');
        }

        $useImplicitTls = $encryption === 'ssl' || $port === 465;

        $transport = new EsmtpTransport($host, $port, $useImplicitTls ? true : null);
        $transport->setUsername($email);
        $transport->setPassword($password);

        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout($timeout);
            $stream->setStreamOptions([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'peer_name' => $host,
                ],
            ]);
        }

        $fromName = isset($payload['from_name']) ? trim((string) $payload['from_name']) : '';
        $from = $fromName !== ''
            ? new Address($email, $this->sanitizeSingleLine($fromName))
            : new Address($email);

        $subject = $this->sanitizeSingleLine((string) ($payload['subject'] ?? ''));

        $message = (new Email())
            ->from($from)
            ->subject($subject);

        foreach ($payload['to'] ?? [] as $addr) {
            $addr = trim((string) $addr);
            if ($addr !== '') {
                $message->addTo($addr);
            }
        }

        foreach ($payload['cc'] ?? [] as $addr) {
            $addr = trim((string) $addr);
            if ($addr !== '') {
                $message->addCc($addr);
            }
        }

        foreach ($payload['bcc'] ?? [] as $addr) {
            $addr = trim((string) $addr);
            if ($addr !== '') {
                $message->addBcc($addr);
            }
        }

        $inReplyTo = $this->sanitizeSingleLine((string) ($payload['in_reply_to'] ?? ''));
        if ($inReplyTo !== '') {
            $message->getHeaders()->addTextHeader('In-Reply-To', $inReplyTo);
        }

        $references = $this->sanitizeSingleLine((string) ($payload['references'] ?? ''));
        if ($references !== '') {
            $message->getHeaders()->addTextHeader('References', $references);
        }

        $body = (string) ($payload['body'] ?? '');
        $explicitHtml = isset($payload['html']) ? trim((string) $payload['html']) : '';

        if ($explicitHtml !== '') {
            $bodyWithCids = $this->embedInlineImages($message, $explicitHtml);
            $message->html($bodyWithCids);
            if (trim($body) !== '') {
                $message->text($body);
            } else {
                $plain = preg_replace('/<\s*(br|\/p|\/div|\/li|\/tr|\/blockquote)\b[^>]*>/i', "\n", $explicitHtml) ?? $explicitHtml;
                $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $message->text(trim($plain));
            }
        } elseif ($body !== '' && $this->looksLikeHtml($body)) {
            $bodyWithCids = $this->embedInlineImages($message, $body);
            $message->html($bodyWithCids);
            $plain = preg_replace('/<\s*(br|\/p|\/div|\/li|\/tr|\/blockquote)\b[^>]*>/i', "\n", $body) ?? $body;
            $plain = html_entity_decode(strip_tags($plain), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $message->text(trim($plain));
        } else {
            $message->text($body);
        }

        foreach ($payload['attachments'] ?? [] as $file) {
            if (! $file instanceof UploadedFile || ! $file->isValid()) {
                continue;
            }
            $realPath = $file->getRealPath();
            if ($realPath === false) {
                continue;
            }
            $message->attachFromPath(
                $realPath,
                $file->getClientOriginalName(),
                $file->getMimeType() ?: 'application/octet-stream'
            );
        }

        (new Mailer($transport))->send($message);

        return $message->toString();
    }

    /**
     * Converte imagens embutidas (data:image/...;base64) e logos hospedados em
     * redenerds.com.br em partes inline CID (multipart/related) para exibição
     * imediata no Gmail, Outlook e Apple Mail sem bloqueio de imagens remotas.
     */
    public function embedInlineImages(Email $message, string $html): string
    {
        $maxImages = 5;
        $maxBytes = 1024 * 1024; // 1 MB por imagem
        $embeddedBySrc = [];
        $count = 0;

        return preg_replace_callback(
            '/(<img\b[^>]*\bsrc\s*=\s*)(["\'])([^"\']+)\2/i',
            function (array $matches) use ($message, $maxImages, $maxBytes, &$embeddedBySrc, &$count): string {
                $prefix = $matches[1];
                $quote = $matches[2];
                $src = html_entity_decode(trim($matches[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (isset($embeddedBySrc[$src])) {
                    return $prefix.$quote.'cid:'.$embeddedBySrc[$src].$quote;
                }

                if ($count >= $maxImages) {
                    return $matches[0];
                }

                $resolved = $this->resolveEmbeddableImage($src, $maxBytes);
                if ($resolved === null) {
                    return $matches[0];
                }

                $count++;
                $cidName = "inline-img-{$count}.{$resolved['ext']}";
                $message->embed($resolved['bytes'], $cidName, $resolved['mime']);
                $embeddedBySrc[$src] = $cidName;

                return $prefix.$quote.'cid:'.$cidName.$quote;
            },
            $html
        ) ?? $html;
    }

    /**
     * @return array{bytes: string, mime: string, ext: string}|null
     */
    protected function resolveEmbeddableImage(string $src, int $maxBytes): ?array
    {
        $allowedMimes = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        // 1) data:image/...;base64,...
        if (preg_match('/^data:(image\/(?:png|jpeg|jpg|gif|webp));base64,([A-Za-z0-9+\/=\s]+)$/i', $src, $m)) {
            $mime = strtolower($m[1]);
            $bytes = base64_decode(preg_replace('/\s+/', '', $m[2]) ?? '', true);
            if ($bytes === false || $bytes === '' || strlen($bytes) > $maxBytes) {
                return null;
            }
            $normalizedMime = $mime === 'image/jpg' ? 'image/jpeg' : $mime;

            return [
                'bytes' => $bytes,
                'mime' => $normalizedMime,
                'ext' => $allowedMimes[$mime],
            ];
        }

        // 2) URL HTTPS hospedada no próprio domínio (redenerds.com.br ou subdomínios)
        if (! preg_match('/^https:\/\//i', $src)) {
            return null;
        }

        $host = strtolower((string) parse_url($src, PHP_URL_HOST));
        if ($host !== 'redenerds.com.br' && ! str_ends_with($host, '.redenerds.com.br')) {
            return null;
        }

        try {
            $response = Http::timeout(5)->get($src);
            if (! $response->successful()) {
                return null;
            }
            $bytes = $response->body();
            if ($bytes === '' || strlen($bytes) > $maxBytes) {
                return null;
            }
            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            if (! isset($allowedMimes[$contentType])) {
                return null;
            }

            return [
                'bytes' => $bytes,
                'mime' => $contentType === 'image/jpg' ? 'image/jpeg' : $contentType,
                'ext' => $allowedMimes[$contentType],
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Detecta apenas tags HTML reais, evitando falso positivo com endereços
     * no formato "Nome <email@dominio.com>" em respostas texto puro.
     */
    protected function looksLikeHtml(string $value): bool
    {
        return preg_match('/<\s*\/?\s*(?:div|p|br|table|tbody|tr|td|th|span|strong|em|b|i|u|a|img|blockquote|ul|ol|li|hr|h[1-6]|html|body)\b[^>]*>/i', $value) === 1;
    }

    protected function sanitizeSingleLine(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }
}
