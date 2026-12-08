<?php
/**
 * discord_loja_helper.php
 * Helper para envio de notificações de compras da loja para o Discord.
 */

if (!defined('DISCORD_WEBHOOKS')) {
    if (!defined('MERCADO_PAGO_ACCESS_TOKEN')) {
        require_once __DIR__ . '/../bootstrap.php';
    }
    if (!defined('DISCORD_WEBHOOKS')) {
        define('DISCORD_WEBHOOKS', []);
    }
}

if (!function_exists('montarPayloadCompraDiscord')) {
/**
 * Monta o payload de webhook Discord para uma compra aprovada (VIP ou Chaves).
 */
function montarPayloadCompraDiscord(PDO $pdo, array $pedido): array {
    $nick = trim((string)($pedido['nick'] ?? 'Jogador'));
    $destinatario = trim((string)($pedido['destinatario'] ?? ''));
    $ehPresente = ($destinatario !== '' && strcasecmp($destinatario, $nick) !== 0);
    $recebedor = $ehPresente ? $destinatario : $nick;
    $servidor = trim((string)($pedido['servidor'] ?? ''));
    $vipNome = trim((string)($pedido['vip_nome'] ?? ($pedido['item_nome'] ?? 'VIP')));
    $valor = (float)($pedido['valor'] ?? 0);
    $txid = trim((string)($pedido['txid'] ?? ''));
    $corHex = trim((string)($pedido['cor_hex'] ?? '#7DB9DF')) ?: '#7DB9DF';
    $metodo = (string)($pedido['metodo_pagamento'] ?? ($pedido['metodo'] ?? 'pix'));
    $parcelas = max(1, (int)($pedido['parcelas'] ?? 1));
    $valorTotal = isset($pedido['valor_total']) ? (float)$pedido['valor_total'] : null;
    $cupomCodigo = $pedido['cupom_codigo'] ?? ($pedido['cupom'] ?? null);
    $descontoAplicado = (float)($pedido['desconto_aplicado'] ?? 0.00);
    $tipoProduto = strtolower(trim((string)($pedido['tipo_produto'] ?? 'vip')));
    $quantidade = max(1, (int)($pedido['quantidade'] ?? 1));

    // Busca cor do tema do servidor se disponível
    if ($corHex === '#7DB9DF' && $servidor !== '') {
        try {
            $stmtCor = $pdo->prepare("SELECT themecolor FROM servidores WHERE servername = :srv OR nome = :srv LIMIT 1");
            $stmtCor->execute([':srv' => $servidor]);
            $srvCor = $stmtCor->fetchColumn();
            if (!empty($srvCor)) {
                $corHex = (string)$srvCor;
            }
        } catch (Exception $e) {}
    }

    $corDecimal = hexdec(ltrim($corHex, '#'));
    if ($corDecimal <= 0) {
        $corDecimal = 8239583; // fallback azul #7DB9DF
    }

    $valorFormatado = number_format($valor, 2, ',', '.');
    $avatarUrl = "https://mc-heads.net/avatar/" . urlencode($nick);

    $metodoLower = strtolower($metodo);
    if ($metodoLower === 'cartao' || $metodoLower === 'cartão' || $metodoLower === 'credit_card') {
        $metodoLabel = '💳 Cartão de Crédito';
        if ($parcelas > 1) {
            $metodoLabel .= " ({$parcelas}x)";
        }
    } elseif ($metodoLower === 'checkout_pro' || $metodoLower === 'internacional' || $metodoLower === 'international') {
        $metodoLabel = '🌐 Pagamento Internacional (Checkout Pro)';
    } else {
        $metodoLabel = '⚡ PIX (Instantâneo)';
    }

    $valorDisplay = "R$ {$valorFormatado}";
    if ($valorTotal && $valorTotal > $valor && $parcelas > 1) {
        $totalFormatado = number_format($valorTotal, 2, ',', '.');
        $valorDisplay .= " (Total: R$ {$totalFormatado})";
    }

    $isChave = ($tipoProduto === 'chave');
    $itemFieldLabel = $isChave ? "🗝️ Pacote de Chaves" : "💎 Pacote VIP";
    $itemFieldValue = ($isChave && $quantidade > 1) ? "**{$quantidade}x {$vipNome}**" : "**{$vipNome}**";

    $fields = [
        ["name" => "👤 Comprador", "value" => "**`{$nick}`**", "inline" => true],
        ["name" => "🎁 Presente", "value" => $ehPresente ? "Sim" : "Não", "inline" => true],
        ["name" => "🎯 Destinatário", "value" => "**`{$recebedor}`**", "inline" => true],
        ["name" => "🌍 Servidor", "value" => "**{$servidor}**", "inline" => true],
        ["name" => $itemFieldLabel, "value" => $itemFieldValue, "inline" => true],
        ["name" => "💰 Valor Pago", "value" => $valorDisplay, "inline" => true],
        ["name" => "🧾 Transação (ID)", "value" => "`{$txid}`", "inline" => true],
        ["name" => "📋 Pagamento", "value" => $metodoLabel, "inline" => true],
    ];

    if (!empty($cupomCodigo)) {
        $descFormatado = number_format($descontoAplicado, 2, ',', '.');
        $fields[] = [
            "name" => "🏷️ Cupom Aplicado",
            "value" => "**`{$cupomCodigo}`** (-R$ {$descFormatado})",
            "inline" => true,
        ];
    }

    $embed = [
        "title" => $isChave ? "🗝️ Nova Compra de Chaves!" : "💎 Nova Compra Aprovada!",
        "description" => $isChave
            ? "Um jogador acabou de adquirir pacotes de chaves via **{$metodoLabel}**!"
            : "Um jogador acabou de adquirir um pacote VIP via **{$metodoLabel}**!",
        "color" => $corDecimal,
        "thumbnail" => ["url" => $avatarUrl],
        "fields" => $fields,
        "footer" => [
            "text" => "Rede Nerd • Loja Oficial",
            "icon_url" => "https://redenerds.com.br/assets/images/logo.webp",
        ],
        "timestamp" => date('c'),
    ];

    return [
        "username" => "Loja Rede Nerd",
        "avatar_url" => "https://redenerds.com.br/assets/images/logo.webp",
        "embeds" => [$embed],
    ];
}
}

if (!function_exists('enviarNotificacaoCompraDiscord')) {
/**
 * Envia notificação de compra aprovada para o canal do Discord.
 */
function enviarNotificacaoCompraDiscord(PDO $pdo, array $pedido): bool {
    $urlWebhook = DISCORD_WEBHOOKS['Loja'] ?? (DISCORD_WEBHOOKS['Atualizações'] ?? null);

    if (empty($urlWebhook)) {
        error_log("AVISO LOJA: Nenhum webhook de 'Loja' configurado no config.php.");
        return false;
    }

    $url = $urlWebhook . (strpos($urlWebhook, '?') !== false ? '&wait=true' : '?wait=true');
    $payload = json_encode(montarPayloadCompraDiscord($pdo, $pedido), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init($url);
    $curlOpts = [
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'User-Agent: DiscordBot (RedeNerdsLoja, 1.0)',
        ],
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_TIMEOUT => 5,
    ];
    if (defined('CURLSSLOPT_NATIVE_CA')) {
        $curlOpts[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
    }
    curl_setopt_array($ch, $curlOpts);

    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        @curl_close($ch);
    }

    if ($curlError) {
        error_log("ERRO cURL DISCORD LOJA: " . $curlError);
        return false;
    }

    return ($httpCode >= 200 && $httpCode < 300);
}
}
