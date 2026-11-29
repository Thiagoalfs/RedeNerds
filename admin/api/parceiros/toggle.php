<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/parceiros/';

if ($id <= 0) {
    adminResponderErro($isAjax ? "ID inválido." : "ID de Parceiro inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
        $res = executarToggleAtomico($pdo, 'parceiros', 'ativo', $id, 'nome', $estadoEsperado);
        if (!$res['ok']) {
            adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : $redirect);
        }
        $parceiro = $res['row'];
        $novoStatus = $res['novo'];
        registrarLogAdmin($pdo, 'toggle', 'parceiros', ($novoStatus ? 'Ativou' : 'Desativou') . " parceiro '{$parceiro['nome']}' (#{$id})", $id);
        adminInvalidarCache('parceiros');

        if ($isAjax) {
            adminResponderJson([
                "success" => true,
                "ativo" => $novoStatus,
                "_versao_hash" => obterHashAtualRegistro($pdo, 'parceiros', $id)
            ]);
        }

        $msg = $novoStatus ? "Parceiro '{$parceiro['nome']}' ativado com sucesso!" : "Parceiro '{$parceiro['nome']}' desativado com sucesso!";
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        error_log("Erro ao alternar status do parceiro: " . $e->getMessage());
        adminResponderErro("Erro interno no banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
