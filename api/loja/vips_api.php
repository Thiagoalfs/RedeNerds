<?php
/**
 * vips_api.php
 * Retorna os servidores e seus respectivos pacotes VIP e Chaves disponíveis para compra.
 * Os dados do servidor (nome exibido, cores, ícones) são obtidos dinamicamente da tabela `servidores`.
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../rate_limiter.php";
exigirRateLimit('loja_vips_api', 60, 60);

require_once __DIR__ . "/../bootstrap.php";
require_once __DIR__ . "/../auth_api.php";
verificarAcessoApi();

$servidoresDoBanco = [];
$vipsDoBanco = [];
$chavesDoBanco = [];
$categoriasPacotesMap = [];

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $stmtSrv = $pdo->query("SELECT id, servername, nome, themecolor, icon, bg_image, descricao FROM servidores WHERE enabled = 1 ORDER BY id ASC");
        $servidoresDoBanco = $stmtSrv->fetchAll(PDO::FETCH_ASSOC);

        $stmtVips = $pdo->query("SELECT * FROM vips WHERE ativo = 1 ORDER BY preco ASC");
        $vipsDoBanco = $stmtVips->fetchAll(PDO::FETCH_ASSOC);

        try {
            $stmtChaves = $pdo->query("SELECT * FROM chaves WHERE (ativo = 1 OR ativo IS NULL) ORDER BY preco ASC");
            $chavesDoBanco = $stmtChaves->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $chavesDoBanco = [];
        }

        try {
            $stmtCats = $pdo->query("SELECT id, nome, slug, icone, ordem FROM categorias_pacotes WHERE ativo = 1 ORDER BY ordem ASC, nome ASC");
            foreach ($stmtCats->fetchAll(PDO::FETCH_ASSOC) as $catRow) {
                $categoriasPacotesMap[(int)$catRow['id']] = $catRow;
            }
        } catch (Exception $e) {
            $categoriasPacotesMap = [];
        }
    }
} catch (Exception $e) {
    error_log("Erro ao buscar VIPs, Chaves e Servidores: " . $e->getMessage());
}

$parseVantagens = static function (?string $raw): array {
    if (empty($raw)) {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }
    return array_values(array_filter(array_map('trim', explode("\n", $raw))));
};

$servidoresFormatados = [];

if (!empty($servidoresDoBanco) && (!empty($vipsDoBanco) || !empty($chavesDoBanco))) {
    foreach ($servidoresDoBanco as $srv) {
        $srvNomeLimpo = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $srv['servername']));
        $srvSlug = strtolower(trim($srv['nome']));

        $pertencePorNomeOuId = static function (int $itemSrvId, string $itemSrvRaw) use ($srv, $srvNomeLimpo, $srvSlug): bool {
            $itemSrvLimpo = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $itemSrvRaw));
            return ($itemSrvId > 0 && $itemSrvId === (int)$srv['id'])
                || ($itemSrvId === 0 && (
                    strcasecmp($itemSrvRaw, $srv['servername']) === 0
                    || strcasecmp($itemSrvRaw, $srvSlug) === 0
                    || ($itemSrvLimpo !== '' && $itemSrvLimpo === $srvNomeLimpo)
                ));
        };

        $vipsDoServidor = [];
        foreach ($vipsDoBanco as $v) {
            $vipSrvRaw = trim($v['servidor'] ?? '');
            $vipServidorId = !empty($v['servidor_id']) ? (int)$v['servidor_id'] : 0;
            $isMultiservidor = ($vipServidorId === 0 && ($vipSrvRaw === '' || isServidorGlobal($vipSrvRaw)));

            if ($isMultiservidor || $pertencePorNomeOuId($vipServidorId, $vipSrvRaw)) {
                $vipsDoServidor[] = [
                    "id" => (int)$v['id'],
                    "servidor_id" => $isMultiservidor ? 0 : (int)$srv['id'],
                    "servidor" => $isMultiservidor ? "Todos os Servidores" : $srv['servername'],
                    "multiservidor" => $isMultiservidor,
                    "nome" => $v['nome'],
                    "preco" => (float)$v['preco'],
                    "duracao_dias" => isset($v['duracao_dias']) ? (int)$v['duracao_dias'] : 30,
                    "destaque" => !empty($v['destaque']),
                    "cor1" => !empty($v['cor1']) ? $v['cor1'] : '#ffffff',
                    "cor2" => !empty($v['cor2']) ? $v['cor2'] : '#ffffff',
                    "cor_tipo" => !empty($v['cor_tipo']) ? $v['cor_tipo'] : 'colorwheel',
                    "cor_string" => !empty($v['cor_string']) ? $v['cor_string'] : '',
                    "imagem_kit" => !empty($v['imagem_kit']) ? $v['imagem_kit'] : '',
                    "vantagens" => $parseVantagens($v['vantagens'] ?? null)
                ];
            }
        }

        usort($vipsDoServidor, fn($a, $b) => $a['preco'] <=> $b['preco']);

        $chavesDoServidor = [];
        foreach ($chavesDoBanco as $c) {
            $chaveSrvRaw = trim($c['servidor'] ?? '');
            $chaveServidorId = (int)($c['servidor_id'] ?? 0);

            if ($pertencePorNomeOuId($chaveServidorId, $chaveSrvRaw)) {
                $catId = !empty($c['categoria_id']) ? (int)$c['categoria_id'] : 0;
                $cat = ($catId > 0 && isset($categoriasPacotesMap[$catId])) ? $categoriasPacotesMap[$catId] : null;
                $chavesDoServidor[] = [
                    "id" => (int)$c['id'],
                    "servidor_id" => (int)$srv['id'],
                    "servidor" => $srv['servername'],
                    "categoria_id" => $cat ? (int)$cat['id'] : null,
                    "categoria_nome" => $cat ? (string)$cat['nome'] : '',
                    "categoria_icone" => $cat ? (string)$cat['icone'] : 'fa-solid fa-box-open',
                    "categoria_ordem" => $cat ? (int)$cat['ordem'] : 9999,
                    "nome" => $c['nome'],
                    "imagem" => !empty($c['imagem']) ? $c['imagem'] : '',
                    "preco" => (float)$c['preco'],
                    "destaque" => !empty($c['destaque']),
                    "permite_multiplo" => !isset($c['permite_multiplo']) || !empty($c['permite_multiplo']),
                    "cor1" => !empty($c['cor1']) ? $c['cor1'] : '#ffffff',
                    "cor2" => !empty($c['cor2']) ? $c['cor2'] : '#ffffff',
                    "cor_tipo" => !empty($c['cor_tipo']) ? $c['cor_tipo'] : 'colorwheel',
                    "cor_string" => !empty($c['cor_string']) ? $c['cor_string'] : '',
                    "vantagens" => $parseVantagens($c['vantagens'] ?? null)
                ];
            }
        }

        if (!empty($vipsDoServidor) || !empty($chavesDoServidor)) {
            $servidoresFormatados[] = [
                "id" => $srvSlug ?: $srvNomeLimpo,
                "servidor_id" => (int)$srv['id'],
                "nome" => $srv['servername'],
                "badge" => !empty($srv['descricao']) ? mb_strimwidth(strip_tags($srv['descricao']), 0, 45, '...') : 'Servidor Oficial',
                "descricao" => !empty($srv['descricao']) ? trim($srv['descricao']) : '',
                "cor" => $srv['themecolor'] ?: '#7DB9DF',
                "themecolor" => $srv['themecolor'] ?: '#7DB9DF',
                "icon" => $srv['icon'] ?: 'fa-solid fa-server',
                "icon_type" => tipoDoIcone($srv['icon']),
                "bg_image" => !empty($srv['bg_image']) ? $srv['bg_image'] : '',
                "vips" => $vipsDoServidor,
                "chaves" => $chavesDoServidor
            ];
        }
    }
}

$mpPublicKey = defined('MERCADO_PAGO_PUBLIC_KEY') ? trim(MERCADO_PAGO_PUBLIC_KEY) : '';

apiResponderJson([
    "success" => true,
    "servidores" => $servidoresFormatados,
    "mercadopago_public_key" => $mpPublicKey
]);
