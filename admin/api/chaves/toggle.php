<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/chaves/';

if ($id <= 0) {
    adminResponderErro($isAjax ? "ID inválido." : "ID de Chave inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
        $res = executarToggleAtomico($pdo, 'chaves', 'ativo', $id, 'nome', $estadoEsperado);
        if (!$res['ok']) {
            adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : $redirect);
        }
        $chave = $res['row'];
        $novoStatus = $res['novo'];
        registrarLogAdmin($pdo, 'toggle', 'chaves', ($novoStatus ? 'Ativou' : 'Desativou') . " chave '{$chave['nome']}' (#{$id})", $id);
        adminInvalidarCache('chaves');

        if ($isAjax) {
            adminResponderJson([
                "success" => true,
                "ativo" => $novoStatus,
                "_versao_hash" => obterHashAtualRegistro($pdo, 'chaves', $id)
            ]);
        }

        $msg = $novoStatus ? "Chave '{$chave['nome']}' ativada com sucesso!" : "Chave '{$chave['nome']}' desativada com sucesso!";
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        error_log("Erro ao alternar status da chave: " . $e->getMessage());
        adminResponderErro("Erro interno no banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
