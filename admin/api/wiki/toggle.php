<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();

if ($id <= 0 || !isset($pdo) || !$pdo instanceof PDO) {
    adminResponderErro("Requisição inválida.", 400, '/admin/wiki/');
}

try {
    $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
    $res = executarToggleAtomico($pdo, 'wiki_artigos', 'publicado', $id, 'titulo', $estadoEsperado);
    if (!$res['ok']) {
        adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : '/admin/wiki/');
    }
    $novo = $res['novo'];
    registrarLogAdmin($pdo, 'toggle', 'wiki', ($novo ? 'Publicou' : 'Ocultou') . " artigo da wiki (#{$id})", $id);

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "publicado" => $novo,
            "_versao_hash" => obterHashAtualRegistro($pdo, 'wiki_artigos', $id, 'wiki_artigos')
        ]);
    }
} catch (Exception $e) {
    error_log("Erro ao alternar status artigo wiki: " . $e->getMessage());
    adminResponderErro("Erro ao atualizar status do artigo.", 500, $isAjax ? null : '/admin/wiki/');
}

header("Location: /admin/wiki/");
exit;
