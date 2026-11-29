<?php
/**
 * Integrações de e-mail do painel: SMTP, DirectAdmin POP, reset de senha e SSO SnappyMail.
 */

if (!function_exists('enviarEmailAdmin')) {
    function enviarEmailAdmin(string $para, string $assunto, string $corpoHtml): bool {
        $host = trim((string)(getenv('SMTP_HOST') ?: ''));
        $port = (int)(getenv('SMTP_PORT') ?: 587);
        $user = trim((string)(getenv('SMTP_USER') ?: ''));
        $pass = (string)(getenv('SMTP_PASS') ?: '');
        $from = trim((string)(getenv('SMTP_FROM') ?: ($user !== '' ? $user : 'noreply@redenerds.com.br')));
        $fromName = 'Rede Nerd';

        $encodedSubj = '=?UTF-8?B?' . base64_encode($assunto) . '?=';
        $headers = "From: {$fromName} <{$from}>\r\n"
            . "To: <{$para}>\r\n"
            . "Subject: {$encodedSubj}\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n";

        if ($host === '') {
            return @mail($para, $encodedSubj, $corpoHtml, "From: {$fromName} <{$from}>\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n");
        }

        $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $sock = @stream_socket_client($remote, $errno, $errstr, 8);
        if (!$sock) {
            error_log("SMTP connect error ($host:$port): $errstr");
            return false;
        }
        stream_set_timeout($sock, 8);

        $ler = static function($s): string {
            $out = '';
            while (($line = fgets($s, 515)) !== false) {
                $out .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $out;
        };
        $cmd = static function($s, string $c, string $okPrefix) use ($ler): bool {
            if ($c !== '') {
                fwrite($s, $c . "\r\n");
            }
            return str_starts_with($ler($s), $okPrefix);
        };

        $ok = $cmd($sock, '', '220') && $cmd($sock, 'EHLO localhost', '250');
        if ($ok && $port !== 465 && $cmd($sock, 'STARTTLS', '220')) {
            $ok = @stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)
                && $cmd($sock, 'EHLO localhost', '250');
        }
        if ($ok && $user !== '' && $pass !== '') {
            $ok = $cmd($sock, 'AUTH LOGIN', '334')
                && $cmd($sock, base64_encode($user), '334')
                && $cmd($sock, base64_encode($pass), '235');
        }
        if ($ok) {
            $body = str_replace(["\r\n.", "\n."], ["\r\n..", "\n.."], $corpoHtml);
            $ok = $cmd($sock, "MAIL FROM:<{$from}>", '250')
                && $cmd($sock, "RCPT TO:<{$para}>", '250')
                && $cmd($sock, 'DATA', '354')
                && $cmd($sock, $headers . "\r\n" . $body . "\r\n.", '250');
        }
        @fwrite($sock, "QUIT\r\n");
        @fclose($sock);
        return $ok;
    }
}

if (!function_exists('chamarDirectAdminEmailPop')) {
    function chamarDirectAdminEmailPop(string $action, string $email, string $senha = '', ?string &$erro = null): bool {
        $daUrl = rtrim(trim((string)(getenv('DA_URL') ?: '')), '/');
        $daUser = trim((string)(getenv('DA_USER') ?: ''));
        $daKey = (string)(getenv('DA_KEY') ?: '');
        if ($daUrl === '' || $daUser === '' || $daKey === '') {
            return true;
        }
        if (!function_exists('curl_init')) {
            $erro = 'Extensão cURL indisponível para conectar ao servidor de e-mail.';
            return false;
        }

        [$localPart, $domain] = array_pad(explode('@', mb_strtolower(trim($email), 'UTF-8'), 2), 2, '');
        $dominioEsperado = mb_strtolower(trim((string)(getenv('DA_DOMAIN') ?: 'redenerds.com.br')), 'UTF-8');
        if ($localPart === '' || $domain !== $dominioEsperado) {
            $erro = "O e-mail precisa pertencer ao domínio @{$dominioEsperado}.";
            return false;
        }

        $payload = [
            'action' => $action,
            'domain' => $domain,
            'user' => $localPart,
        ];
        if ($action === 'delete') {
            $payload['select0'] = $localPart;
        } else {
            $payload['passwd'] = $senha;
            $payload['passwd2'] = $senha;
        }
        if ($action === 'create') {
            $payload['quota'] = 0;
        }

        $ch = curl_init($daUrl . '/CMD_API_EMAIL_POP');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => $daUser . ':' . $daKey,
            CURLOPT_POSTFIELDS => http_build_query($payload),
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 10,
        ]);
        $resp = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($resp) || $resp === '') {
            $erro = 'Falha ao conectar no servidor de e-mail: ' . ($curlErr ?: "HTTP {$httpCode}");
            return false;
        }

        parse_str($resp, $parsed);
        if (($parsed['error'] ?? '1') !== '0') {
            $detalhe = trim(strip_tags((string)(($parsed['text'] ?? '') . ' ' . ($parsed['details'] ?? ''))));
            $erro = 'O servidor recusou a operação no e-mail: ' . ($detalhe !== '' ? $detalhe : "HTTP {$httpCode}");
            return false;
        }

        return true;
    }
}

if (!function_exists('obterDestinoResetSenha')) {
    /**
     * Prefere email_recuperacao; se vazio, usa o email da empresa (nunca os dois).
     */
    function obterDestinoResetSenha(array $usuario): ?string {
        $rec = trim((string)($usuario['email_recuperacao'] ?? ''));
        if ($rec !== '' && filter_var($rec, FILTER_VALIDATE_EMAIL)) {
            return $rec;
        }
        $corp = trim((string)($usuario['email'] ?? ''));
        if ($corp !== '' && filter_var($corp, FILTER_VALIDATE_EMAIL)) {
            return $corp;
        }
        return null;
    }
}

if (!function_exists('enviarResetSenhaUsuario')) {
    function enviarResetSenhaUsuario(PDO $pdo, array $usuario): array {
        $destino = obterDestinoResetSenha($usuario);
        if ($destino === null) {
            return ['ok' => false, 'destino' => null, 'erro' => 'Este usuário não possui um e-mail válido cadastrado.'];
        }

        $token = bin2hex(random_bytes(32));
        $upd = $pdo->prepare("
            UPDATE usuarios
            SET reset_token_hash = :hash, reset_expira_em = DATE_ADD(NOW(), INTERVAL 1 HOUR)
            WHERE id = :id
            LIMIT 1
        ");
        $upd->execute([
            ':hash' => hash('sha256', $token),
            ':id' => (int)$usuario['id'],
        ]);

        $baseUrl = (defined('SITE_URL') && !empty(SITE_URL)) ? rtrim((string)SITE_URL, '/') : 'https://redenerds.com.br';
        $link = $baseUrl . '/admin/redefinir_senha.php?token=' . urlencode($token);

        $nickSafe = htmlspecialchars((string)($usuario['nick'] ?? $usuario['usuario'] ?? ''), ENT_QUOTES, 'UTF-8');
        $linkSafe = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $corpo = "<p>Olá, <strong>{$nickSafe}</strong>.</p>"
            . "<p>Foi solicitada a redefinição da sua senha no Painel Administrativo da Rede Nerd.</p>"
            . "<p><a href=\"{$linkSafe}\" style=\"display:inline-block;padding:10px 18px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;\">Redefinir minha senha</a></p>"
            . "<p>Ou acesse: <br><code>{$linkSafe}</code></p>"
            . "<p>Este link expira em <strong>1 hora</strong> e pode ser usado apenas uma vez.</p>";

        if (!enviarEmailAdmin($destino, 'Redefinição de Senha - Painel Rede Nerd', $corpo)) {
            return ['ok' => false, 'destino' => $destino, 'erro' => 'Falha ao enviar o e-mail. Verifique as variáveis SMTP_HOST, SMTP_PORT, SMTP_USER e SMTP_PASS no .env.'];
        }

        return ['ok' => true, 'destino' => $destino, 'erro' => null];
    }
}

if (!function_exists('listarEmailsDirectAdmin')) {
    function listarEmailsDirectAdmin(?string &$erro = null): array {
        $daUrl = rtrim(trim((string)(getenv('DA_URL') ?: '')), '/');
        $daUser = trim((string)(getenv('DA_USER') ?: ''));
        $daKey = (string)(getenv('DA_KEY') ?: '');
        $domain = mb_strtolower(trim((string)(getenv('DA_DOMAIN') ?: 'redenerds.com.br')), 'UTF-8');

        if ($daUrl === '' || $daUser === '' || $daKey === '' || !function_exists('curl_init')) {
            return [];
        }

        $ch = curl_init($daUrl . '/CMD_API_POP?action=list&domain=' . urlencode($domain));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $daUser . ':' . $daKey,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
        ]);
        $resp = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($resp) || $resp === '') {
            $erro = 'Falha ao consultar e-mails no servidor: ' . ($curlErr ?: "HTTP {$httpCode}");
            return [];
        }

        parse_str($resp, $parsed);
        if (isset($parsed['error']) && $parsed['error'] !== '0') {
            $detalhe = trim(strip_tags((string)(($parsed['text'] ?? '') . ' ' . ($parsed['details'] ?? ''))));
            $erro = $detalhe !== '' ? $detalhe : "HTTP {$httpCode}";
            return [];
        }

        $lista = $parsed['list'] ?? [];
        if (!is_array($lista)) {
            return [];
        }

        $emails = [];
        foreach ($lista as $localPart) {
            $local = trim((string)$localPart);
            if ($local !== '') {
                $emails[] = mb_strtolower($local . '@' . $domain, 'UTF-8');
            }
        }
        sort($emails);
        return $emails;
    }
}

if (!function_exists('autenticarSnappyMail')) {
    function autenticarSnappyMail(string $email, string $senha): bool {
        if ($email === '' || $senha === '' || !function_exists('curl_init')) {
            return false;
        }

        $envUrl = trim((string)(getenv('SNAPPYMAIL_INTERNAL_URL') ?: ''));
        $ehLocal = str_starts_with((string)($_SERVER['HTTP_HOST'] ?? ''), 'localhost') || str_starts_with((string)($_SERVER['HTTP_HOST'] ?? ''), '127.0.0.1');
        $candidatos = $envUrl !== ''
            ? [rtrim($envUrl, '/')]
            : ($ehLocal ? ['http://127.0.0.1:8888', 'http://snappymail:8888'] : ['http://snappymail:8888', 'http://127.0.0.1:8888']);

        $isHttps = (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        $baseUrl = '';
        $resp = '';
        $headerSize = 0;
        foreach ($candidatos as $cand) {
            $ch = curl_init($cand . '/?/AppData/');
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
            ]);
            $r = curl_exec($ch);
            $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            curl_close($ch);
            if (is_string($r) && $r !== '') {
                $baseUrl = $cand;
                $resp = $r;
                $headerSize = $hs;
                break;
            }
        }

        if ($baseUrl === '' || $resp === '') {
            return false;
        }

        $rawHeaders = substr($resp, 0, $headerSize);
        $body = substr($resp, $headerSize);
        $data = json_decode($body, true);
        $xToken = is_array($data) ? ($data['System']['token'] ?? '') : '';

        $smtoken = '';
        if (preg_match('/^Set-Cookie:\s*smtoken=([^;\r\n]+)/mi', $rawHeaders, $m)) {
            $smtoken = $m[1];
        }
        if ($xToken === '' || $smtoken === '') {
            return false;
        }

        $ch = curl_init($baseUrl . '/?/Json/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'Action' => 'Login',
                'Email' => $email,
                'Password' => $senha,
                'XToken' => $xToken,
            ]),
            CURLOPT_HTTPHEADER => [
                'X-SM-Token: ' . $xToken,
                'Cookie: smtoken=' . $smtoken,
            ],
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
        ]);
        $loginResp = curl_exec($ch);
        $loginHeaderSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        if (!is_string($loginResp) || $loginResp === '') {
            return false;
        }

        $loginHeaders = substr($loginResp, 0, $loginHeaderSize);
        $loginBody = json_decode(substr($loginResp, $loginHeaderSize), true);
        if (!is_array($loginBody) || empty($loginBody['Result'])) {
            error_log('RNMail auto-login falhou para ' . $email . ': ' . ($loginBody['message'] ?? 'sem resposta'));
            return false;
        }

        // Set-Cookie do SnappyMail já vem URL-encoded; usar setrawcookie() evita double-encoding.
        $cookies = ['smtoken' => $smtoken];
        if (preg_match_all('/^Set-Cookie:\s*([^=\s;]+)=([^;\r\n]*)/mi', $loginHeaders, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $cookies[$m[1]] = $m[2];
            }
        }
        foreach ($cookies as $nome => $valor) {
            if ($valor === '') {
                continue;
            }
            setrawcookie($nome, $valor, [
                'expires' => 0,
                'path' => '/webmail/',
                'domain' => '',
                'secure' => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        return true;
    }
}

if (!function_exists('limparCookiesSnappyMail')) {
    function limparCookiesSnappyMail(): void {
        $isHttps = (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        foreach (['/', '/webmail/'] as $cookiePath) {
            foreach (['smtoken', 'smsession', 'smaccount', 'smadditional', 'smremember'] as $nome) {
                setcookie($nome, '', [
                    'expires' => time() - 42000,
                    'path' => $cookiePath,
                    'domain' => '',
                    'secure' => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }
    }
}
