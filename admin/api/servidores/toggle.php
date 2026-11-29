<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;
$isAjax = adminIsAjax();
$redirect = '/admin/servidores/';

if ($id <= 0) {
    adminResponderErro($isAjax ? "ID inválido." : "ID de servidor inválido.", 400, $isAjax ? null : $redirect);
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $estadoEsperado = isset($input['estado_esperado']) && $input['estado_esperado'] !== '' ? (int)$input['estado_esperado'] : null;
        $res = executarToggleAtomico($pdo, 'servidores', 'enabled', $id, 'servername', $estadoEsperado);
        if (!$res['ok']) {
            adminResponderErro((string)$res['erro'], (int)$res['status'], $isAjax ? null : $redirect);
        }
        $srv = $res['row'];
        $novoStatus = $res['novo'];
        registrarLogAdmin($pdo, 'toggle', 'servidores', ($novoStatus ? 'Ativou' : 'Desativou') . " servidor '{$srv['servername']}' (#{$id})", $id);
        adminInvalidarCache('servidores');

        if ($isAjax) {
            adminResponderJson([
                "success" => true,
                "ativo" => $novoStatus,
                "_versao_hash" => obterHashAtualRegistro($pdo, 'servidores', $id, 'servidores')
            ]);
        }

        $msg = $novoStatus
            ? "Servidor '{$srv['servername']}' ativado com sucesso!"
            : "Servidor '{$srv['servername']}' ocultado com sucesso!";
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        error_log("Erro ao alternar status do servidor: " . $e->getMessage());
        adminResponderErro("Erro no banco de dados.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
