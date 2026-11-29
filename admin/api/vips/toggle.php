<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/vips/';

if ($id <= 0) {
    adminResponderErro($isAjax ? "ID inválido." : "ID de VIP inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
        $res = executarToggleAtomico($pdo, 'vips', 'ativo', $id, 'nome', $estadoEsperado);
        if (!$res['ok']) {
            adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : $redirect);
        }
        $vip = $res['row'];
        $novoStatus = $res['novo'];
        registrarLogAdmin($pdo, 'toggle', 'vips', ($novoStatus ? 'Ativou' : 'Desativou') . " VIP '{$vip['nome']}' (#{$id})", $id);
        adminInvalidarCache('vips');

        if ($isAjax) {
            adminResponderJson([
                "success" => true,
                "ativo" => $novoStatus,
                "_versao_hash" => obterHashAtualRegistro($pdo, 'vips', $id)
            ]);
        }

        $msg = $novoStatus ? "VIP '{$vip['nome']}' ativado com sucesso!" : "VIP '{$vip['nome']}' desativado com sucesso!";
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        error_log("Erro ao alternar status do VIP: " . $e->getMessage());
        adminResponderErro("Erro interno no banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
