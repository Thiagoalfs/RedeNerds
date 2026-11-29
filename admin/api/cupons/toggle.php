<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/cupons/';

if ($id <= 0) {
    adminResponderErro("ID inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
        $res = executarToggleAtomico($pdo, 'cupons', 'ativo', $id, 'codigo', $estadoEsperado);
        if (!$res['ok']) {
            adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : $redirect);
        }
        $cupom = $res['row'];
        $novoStatus = $res['novo'];
        registrarLogAdmin($pdo, 'toggle', 'cupons', ($novoStatus ? 'Ativou' : 'Desativou') . " cupom '{$cupom['codigo']}' (#{$id})", $id);

        if ($isAjax) {
            adminResponderJson([
                "success" => true,
                "ativo" => $novoStatus,
                "_versao_hash" => obterHashAtualRegistro($pdo, 'cupons', $id)
            ]);
        }

        $msg = $novoStatus ? "Cupom '{$cupom['codigo']}' ativado com sucesso!" : "Cupom '{$cupom['codigo']}' desativado com sucesso!";
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        error_log("Erro ao alternar cupom: " . $e->getMessage());
        adminResponderErro("Erro ao atualizar status.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
