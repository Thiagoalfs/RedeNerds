<?php

namespace App\Services\Webmail;

use DOMDocument;
use DOMElement;
use DOMXPath;

class MimeMessageParser
{
    public function decodeHeader(string $raw): string
    {
        $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', trim($raw)) ?? trim($raw);
        if ($unfolded === '') {
            return '';
        }

        if (! str_contains($unfolded, '=?')) {
            return $this->ensureUtf8($unfolded);
        }

        $pattern = '/=\?[^?\s]+\?[QBqb]\?[^?\s]*\?=(?:\s+=\?[^?\s]+\?[QBqb]\?[^?\s]*\?=)*/';
        $decoded = preg_replace_callback($pattern, function (array $matches): string {
            $token = $matches[0];
            $part = false;
            if (function_exists('iconv_mime_decode')) {
                $part = @iconv_mime_decode($token, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            }
            if ($part === false || $part === '') {
                $part = function_exists('mb_decode_mimeheader')
                    ? @mb_decode_mimeheader($token)
                    : $token;
            }

            return (string) $part;
        }, $unfolded);

        return $this->ensureUtf8((string) ($decoded ?? $unfolded));
    }

    /**
     * @return array<int, array{name: string, email: string}>
     */
    public function parseAddressList(string $raw): array
    {
        $raw = preg_replace('/\r?\n[ \t]+/', ' ', trim($raw)) ?? trim($raw);
        if ($raw === '') {
            return [];
        }

        $tokens = $this->splitOutsideQuotes($raw, ',');
        $addresses = [];

        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            // Strip RFC 5322 group prefix like "Undisclosed-recipients:;"
            if (preg_match('/^[^<@]+:(.*)$/', $token, $groupMatch)) {
                $token = trim(rtrim($groupMatch[1], ';'));
                if ($token === '') {
                    continue;
                }
            }

            $name = '';
            $email = '';

            if (preg_match('/^(.*?)<([^<>]+)>\s*$/', $token, $matches)) {
                $namePart = trim($matches[1]);
                $email = trim($matches[2]);
                $name = $this->decodeHeader($this->stripSurroundingQuotes($namePart));
            } else {
                $decodedToken = $this->decodeHeader($token);
                if (preg_match('/^(.*?)<([^<>]+)>\s*$/', $decodedToken, $matches)) {
                    $name = trim($this->stripSurroundingQuotes(trim($matches[1])));
                    $email = trim($matches[2]);
                } else {
                    $email = trim($this->stripSurroundingQuotes($decodedToken), "<> \t\r\n");
                }
            }

            $email = mb_strtolower($email, 'UTF-8');
            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            $addresses[] = [
                'name' => $name,
                'email' => $email,
            ];
        }

        return $addresses;
    }

    /**
     * @return array<string, string>
     */
    public function parseRawHeaders(string $rawHeaders): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawHeaders);
        $lines = explode("\n", $normalized);
        $unfolded = [];

        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            if (($line[0] === ' ' || $line[0] === "\t") && $unfolded !== []) {
                $lastIndex = count($unfolded) - 1;
                $unfolded[$lastIndex] .= ' '.ltrim($line);
            } else {
                $unfolded[] = $line;
            }
        }

        $headers = [];
        foreach ($unfolded as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $name = strtolower(trim(substr($line, 0, $pos)));
            $value = ltrim(substr($line, $pos + 1));
            if ($name === '') {
                continue;
            }
            if (isset($headers[$name])) {
                // Keep first for singletons except Received/etc.; join comma-separated address headers
                if (in_array($name, ['to', 'cc', 'bcc', 'from', 'reply-to'], true)) {
                    $headers[$name] .= ', '.$value;
                }
            } else {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    /**
     * @return array{
     *     headers: array<string, mixed>,
     *     text: string,
     *     html: string,
     *     html_sanitized: string,
     *     has_external_images: bool,
     *     attachments: array<int, array{part: string, filename: string, mime: string, size: int, inline: bool, content_id: ?string}>,
     *     raw_attachments: array<string, array{part: string, filename: string, mime: string, size: int, inline: bool, content_id: ?string, content: string}>
     * }
     */
    public function parseMessage(string $rawMessage): array
    {
        [$rawHeaders, $rawBody] = $this->splitHeadersAndBody($rawMessage);
        $headersMap = $this->parseRawHeaders($rawHeaders);

        $textParts = [];
        $htmlParts = [];
        $attachments = [];
        $rawAttachments = [];

        $this->walkPart($rawHeaders, $rawBody, '1', false, $textParts, $htmlParts, $attachments, $rawAttachments);

        $text = trim(implode("\n\n", array_filter($textParts, fn (string $p) => trim($p) !== '')));
        $html = trim(implode("\n", array_filter($htmlParts, fn (string $p) => trim($p) !== '')));

        $sanitized = $this->sanitizeHtml($html);

        $dateIso = $this->parseDateToIso($headersMap['date'] ?? '');

        return [
            'headers' => [
                'subject' => $this->decodeHeader($headersMap['subject'] ?? ''),
                'from' => $this->parseAddressList($headersMap['from'] ?? ''),
                'to' => $this->parseAddressList($headersMap['to'] ?? ''),
                'cc' => $this->parseAddressList($headersMap['cc'] ?? ''),
                'bcc' => $this->parseAddressList($headersMap['bcc'] ?? ''),
                'reply_to' => $this->parseAddressList($headersMap['reply-to'] ?? ''),
                'date' => $dateIso,
                'message_id' => isset($headersMap['message-id']) ? trim($headersMap['message-id']) : null,
                'in_reply_to' => isset($headersMap['in-reply-to']) ? trim($headersMap['in-reply-to']) : null,
                'references' => isset($headersMap['references']) ? trim($headersMap['references']) : null,
                'content_type' => $headersMap['content-type'] ?? '',
            ],
            'text' => $text,
            'html' => $html,
            'html_sanitized' => $sanitized['html'],
            'has_external_images' => $sanitized['has_external_images'],
            'attachments' => $attachments,
            'raw_attachments' => $rawAttachments,
        ];
    }

    /**
     * @return array{html: string, has_external_images: bool}
     */
    public function sanitizeHtml(string $html): array
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return [
                'html' => '',
                'has_external_images' => false,
            ];
        }

        $previousErrors = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<?xml encoding="UTF-8">'
            .'<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head>'
            .'<body>'.$trimmed.'</body></html>';

        $dom->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrors);

        $forbiddenTags = ['script', 'iframe', 'object', 'embed', 'applet', 'form', 'meta', 'link', 'base'];
        foreach ($forbiddenTags as $tag) {
            $nodes = $dom->getElementsByTagName($tag);
            $toRemove = [];
            foreach ($nodes as $node) {
                $toRemove[] = $node;
            }
            foreach ($toRemove as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        $hasExternalImages = false;
        $xpath = new DOMXPath($dom);
        $elements = $xpath->query('//*');

        if ($elements !== false) {
            foreach ($elements as $element) {
                if (! $element instanceof DOMElement) {
                    continue;
                }

                $attrNames = [];
                foreach ($element->attributes as $attr) {
                    $attrNames[] = $attr->name;
                }

                foreach ($attrNames as $attrName) {
                    $lowerAttr = strtolower($attrName);

                    if (str_starts_with($lowerAttr, 'on')) {
                        $element->removeAttribute($attrName);
                        continue;
                    }

                    $value = $element->getAttribute($attrName);

                    if (in_array($lowerAttr, ['href', 'src', 'action', 'formaction', 'xlink:href', 'poster', 'background'], true)) {
                        if ($this->isDangerousUrl($value)) {
                            $element->removeAttribute($attrName);
                            continue;
                        }

                        if (strtolower($element->tagName) === 'img' && $lowerAttr === 'src' && $this->isExternalUrl($value)) {
                            $hasExternalImages = true;
                        }
                    }

                    if ($lowerAttr === 'srcset') {
                        if ($this->isDangerousSrcset($value)) {
                            $element->removeAttribute($attrName);
                            continue;
                        }
                        if (strtolower($element->tagName) === 'img' && $this->srcsetHasExternalUrl($value)) {
                            $hasExternalImages = true;
                        }
                    }

                    if ($lowerAttr === 'style' && $this->isDangerousStyle($value)) {
                        $element->removeAttribute($attrName);
                    }
                }

                if (strtolower($element->tagName) === 'a') {
                    $element->setAttribute('target', '_blank');
                    $element->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }

        $body = $dom->getElementsByTagName('body')->item(0);
        if (! $body) {
            return [
                'html' => '',
                'has_external_images' => $hasExternalImages,
            ];
        }

        $output = '';
        foreach ($body->childNodes as $child) {
            $output .= $dom->saveHTML($child) ?: '';
        }

        return [
            'html' => trim($output),
            'has_external_images' => $hasExternalImages,
        ];
    }

    public function parseDateToIso(string $rawDate): ?string
    {
        $rawDate = trim($rawDate);
        if ($rawDate === '') {
            return null;
        }

        // Remove trailing parenthetical timezone comments like " (UTC)" or " (BRT)"
        $cleaned = preg_replace('/\s*\([^)]*\)\s*$/', '', $rawDate) ?? $rawDate;
        $timestamp = strtotime($cleaned);
        if ($timestamp === false) {
            return null;
        }

        return gmdate('c', $timestamp);
    }

    /**
     * @param  array<int, string>  $textParts
     * @param  array<int, string>  $htmlParts
     * @param  array<int, array<string, mixed>>  $attachments
     * @param  array<string, array<string, mixed>>  $rawAttachments
     */
    protected function walkPart(
        string $rawHeaders,
        string $rawBody,
        string $partId,
        bool $isNestedInMultipart,
        array &$textParts,
        array &$htmlParts,
        array &$attachments,
        array &$rawAttachments
    ): void {
        $headers = $this->parseRawHeaders($rawHeaders);
        $contentTypeRaw = $headers['content-type'] ?? 'text/plain; charset=utf-8';
        [$mimeType, $ctParams] = $this->parseHeaderParameters($contentTypeRaw);
        $mimeType = strtolower($mimeType !== '' ? $mimeType : 'text/plain');

        if (str_starts_with($mimeType, 'multipart/')) {
            $boundary = $ctParams['boundary'] ?? '';
            if ($boundary !== '') {
                $subParts = $this->splitMultipart($rawBody, $boundary);
                foreach ($subParts as $index => $subPartRaw) {
                    $subPartId = $isNestedInMultipart
                        ? $partId.'.'.($index + 1)
                        : (string) ($index + 1);
                    [$subHeaders, $subBody] = $this->splitHeadersAndBody($subPartRaw);
                    $this->walkPart($subHeaders, $subBody, $subPartId, true, $textParts, $htmlParts, $attachments, $rawAttachments);
                }

                return;
            }
        }

        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? '7bit'));
        $decodedBody = $this->decodeTransferEncoding($rawBody, $encoding);

        $dispositionRaw = $headers['content-disposition'] ?? '';
        [$disposition, $dispParams] = $this->parseHeaderParameters($dispositionRaw);
        $disposition = strtolower($disposition);

        $filename = $this->extractFilename($dispParams, $ctParams);
        $contentId = isset($headers['content-id'])
            ? trim($headers['content-id'], "<> \t\r\n")
            : null;
        if ($contentId === '') {
            $contentId = null;
        }

        $isAttachment = $disposition === 'attachment'
            || ($filename !== '' && ! in_array($mimeType, ['text/plain', 'text/html'], true))
            || (! in_array($mimeType, ['text/plain', 'text/html'], true) && $contentId !== null)
            || ($disposition === 'inline' && ! in_array($mimeType, ['text/plain', 'text/html'], true));

        if ($isAttachment) {
            if ($filename === '') {
                $ext = explode('/', $mimeType)[1] ?? 'bin';
                $ext = preg_replace('/[^a-z0-9]/i', '', $ext) ?: 'bin';
                $filename = 'anexo_'.$partId.'.'.$ext;
            }

            $inline = $disposition === 'inline' || ($disposition === '' && $contentId !== null);
            $size = strlen($decodedBody);

            $attachments[] = [
                'part' => $partId,
                'filename' => $filename,
                'mime' => $mimeType,
                'size' => $size,
                'inline' => $inline,
                'content_id' => $contentId,
            ];

            $rawAttachments[$partId] = [
                'part' => $partId,
                'filename' => $filename,
                'mime' => $mimeType,
                'size' => $size,
                'inline' => $inline,
                'content_id' => $contentId,
                'content' => $decodedBody,
            ];

            return;
        }

        $charset = $ctParams['charset'] ?? 'utf-8';
        $utf8Content = $this->convertCharsetToUtf8($decodedBody, $charset);

        if ($mimeType === 'text/html') {
            $htmlParts[] = $utf8Content;
        } elseif ($mimeType === 'text/plain' || str_starts_with($mimeType, 'text/')) {
            $textParts[] = $utf8Content;
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function splitHeadersAndBody(string $raw): array
    {
        $posCrlf = strpos($raw, "\r\n\r\n");
        $posLf = strpos($raw, "\n\n");

        if ($posCrlf !== false && ($posLf === false || $posCrlf <= $posLf)) {
            return [substr($raw, 0, $posCrlf), substr($raw, $posCrlf + 4)];
        }

        if ($posLf !== false) {
            return [substr($raw, 0, $posLf), substr($raw, $posLf + 2)];
        }

        return [$raw, ''];
    }

    /**
     * @return array<int, string>
     */
    protected function splitMultipart(string $body, string $boundary): array
    {
        $delimiter = '--'.$boundary;
        $normalized = str_replace("\r\n", "\n", $body);
        $lines = explode("\n", $normalized);

        $parts = [];
        $current = null;

        foreach ($lines as $line) {
            $trimmedRight = rtrim($line, "\r");
            if ($trimmedRight === $delimiter) {
                if ($current !== null) {
                    $parts[] = implode("\n", $current);
                }
                $current = [];
                continue;
            }

            if ($trimmedRight === $delimiter.'--') {
                if ($current !== null) {
                    $parts[] = implode("\n", $current);
                }
                break;
            }

            if ($current !== null) {
                $current[] = $line;
            }
        }

        return $parts;
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    protected function parseHeaderParameters(string $raw): array
    {
        $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', trim($raw)) ?? trim($raw);
        if ($unfolded === '') {
            return ['', []];
        }

        $segments = $this->splitOutsideQuotes($unfolded, ';');
        $mainValue = trim((string) array_shift($segments));
        $params = [];

        foreach ($segments as $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                continue;
            }
            $eqPos = strpos($segment, '=');
            if ($eqPos === false) {
                continue;
            }
            $key = strtolower(trim(substr($segment, 0, $eqPos)));
            $val = trim(substr($segment, $eqPos + 1));
            $params[$key] = $this->stripSurroundingQuotes($val);
        }

        return [$mainValue, $params];
    }

    /**
     * @param  array<string, string>  $dispParams
     * @param  array<string, string>  $ctParams
     */
    protected function extractFilename(array $dispParams, array $ctParams): string
    {
        // RFC 2231 extended parameter (e.g. filename*=UTF-8''arquivo%20final.pdf)
        foreach ([$dispParams, $ctParams] as $params) {
            if (isset($params['filename*'])) {
                $decoded = $this->decodeRfc2231($params['filename*']);
                if ($decoded !== '') {
                    return $this->sanitizeFilename($decoded);
                }
            }
            if (isset($params['name*'])) {
                $decoded = $this->decodeRfc2231($params['name*']);
                if ($decoded !== '') {
                    return $this->sanitizeFilename($decoded);
                }
            }
        }

        $rawName = $dispParams['filename']
            ?? $ctParams['name']
            ?? $dispParams['name']
            ?? '';

        if ($rawName === '') {
            return '';
        }

        return $this->sanitizeFilename($this->decodeHeader($rawName));
    }

    protected function decodeRfc2231(string $value): string
    {
        if (preg_match("/^([^']*)'([^']*)'(.*)$/", $value, $m)) {
            $charset = $m[1] !== '' ? $m[1] : 'UTF-8';
            $decoded = rawurldecode($m[3]);

            return $this->convertCharsetToUtf8($decoded, $charset);
        }

        return $this->decodeHeader(rawurldecode($value));
    }

    protected function sanitizeFilename(string $filename): string
    {
        $filename = str_replace(["\0", "\r", "\n", '/', '\\'], ['_', '_', '_', '_', '_'], trim($filename));

        return $filename !== '' ? $filename : 'anexo.bin';
    }

    protected function decodeTransferEncoding(string $data, string $encoding): string
    {
        if ($encoding === 'base64') {
            $clean = preg_replace('/\s+/', '', $data) ?? $data;
            $decoded = base64_decode($clean, true);

            return $decoded !== false ? $decoded : (string) base64_decode($data);
        }

        if ($encoding === 'quoted-printable') {
            return quoted_printable_decode($data);
        }

        return $data;
    }

    protected function convertCharsetToUtf8(string $content, string $charset): string
    {
        if ($content === '') {
            return '';
        }

        $normalized = strtoupper(trim($charset, "\"' \t\r\n"));
        $aliases = [
            'UTF8' => 'UTF-8',
            'US-ASCII' => 'ASCII',
            'LATIN1' => 'ISO-8859-1',
            'LATIN-1' => 'ISO-8859-1',
            'CP1252' => 'Windows-1252',
            'WINDOWS-1252' => 'Windows-1252',
        ];
        $normalized = $aliases[$normalized] ?? $normalized;

        if ($normalized === '' || $normalized === 'UTF-8') {
            return $this->ensureUtf8($content);
        }

        if (function_exists('mb_convert_encoding')) {
            $converted = @mb_convert_encoding($content, 'UTF-8', $normalized);
            if (is_string($converted) && $converted !== '') {
                return $this->ensureUtf8($converted);
            }
        }

        if (function_exists('iconv')) {
            $converted = @iconv($normalized, 'UTF-8//IGNORE', $content);
            if (is_string($converted)) {
                return $converted;
            }
        }

        return $this->ensureUtf8($content);
    }

    protected function ensureUtf8(string $text): string
    {
        if ($text === '') {
            return '';
        }

        if (function_exists('mb_check_encoding') && mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        if (function_exists('mb_convert_encoding')) {
            return (string) @mb_convert_encoding($text, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }

        return $text;
    }

    /**
     * @return array<int, string>
     */
    protected function splitOutsideQuotes(string $input, string $delimiter): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;
        $escaped = false;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $ch = $input[$i];

            if ($escaped) {
                $current .= $ch;
                $escaped = false;
                continue;
            }

            if ($ch === '\\' && $inQuotes) {
                $current .= $ch;
                $escaped = true;
                continue;
            }

            if ($ch === '"') {
                $inQuotes = ! $inQuotes;
                $current .= $ch;
                continue;
            }

            if ($ch === $delimiter && ! $inQuotes) {
                $parts[] = $current;
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    protected function stripSurroundingQuotes(string $value): string
    {
        $value = trim($value);
        if (strlen($value) >= 2 && $value[0] === '"' && $value[strlen($value) - 1] === '"') {
            return stripcslashes(substr($value, 1, -1));
        }

        return $value;
    }

    protected function isDangerousUrl(string $url): bool
    {
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? $url;

        return (bool) preg_match('/^(javascript|vbscript):/i', $normalized)
            || (bool) preg_match('/^data:text\/html/i', $normalized);
    }

    protected function isExternalUrl(string $url): bool
    {
        $trimmed = ltrim($url);

        return (bool) preg_match('/^(https?:)?\/\//i', $trimmed);
    }

    protected function isDangerousSrcset(string $srcset): bool
    {
        foreach (explode(',', $srcset) as $candidate) {
            $url = preg_split('/\s+/', trim($candidate))[0] ?? '';
            if ($url !== '' && $this->isDangerousUrl($url)) {
                return true;
            }
        }

        return false;
    }

    protected function srcsetHasExternalUrl(string $srcset): bool
    {
        foreach (explode(',', $srcset) as $candidate) {
            $url = preg_split('/\s+/', trim($candidate))[0] ?? '';
            if ($url !== '' && $this->isExternalUrl($url)) {
                return true;
            }
        }

        return false;
    }

    protected function isDangerousStyle(string $style): bool
    {
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $style) ?? $style;

        return (bool) preg_match('/(expression\s*\(|javascript:|vbscript:|data:text\/html|-moz-binding)/i', $normalized);
    }
}
