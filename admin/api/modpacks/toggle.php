<?php
declare(strict_types=1);

require_once __DIR__ . '/../../sessao.php';
require_once __DIR__ . '/../../includes/api_helper.php';
require_once __DIR__ . '/../../includes/logger.php';
require_once __DIR__ . '/../../includes/modpacks_helper.php';
require_once __DIR__ . '/_helper.php';

exigirCSRF();

$pdo = modpackAdminExigirPdo();
$input = adminLerInput();
$id = isset($input['id']) ? (int)$input['id'] : 0;

if ($id <= 0) {
    adminResponderErro('ID do modpack inválido.', 400);
}

try {
    $estadoEsperado = (isset($input['estado_esperado']) && $input['estado_esperado'] !== '')
        ? (int)$input['estado_esperado']
        : null;

    $res = executarToggleAtomico($pdo, 'modpacks', 'ativo', $id, 'nome', $estadoEsperado);
    if (!$res['ok']) {
        adminResponderErro((string)$res['erro'], (int)$res['status']);
    }

    $row = $res['row'];
    $novoValor = (int)$res['novo'];
    $nomeModpack = (string)($row['nome'] ?? "#{$id}");

    registrarLogAdmin(
        $pdo,
        'toggle',
        'modpacks',
        ($novoValor ? 'Ativou' : 'Desativou') . " modpack '{$nomeModpack}' (#{$id})",
        $id
    );
    adminInvalidarCache('modpacks');

    $msg = $novoValor
        ? "Modpack '{$nomeModpack}' ativado com sucesso!"
        : "Modpack '{$nomeModpack}' desativado com sucesso!";

    adminResponderJson([
        'status' => 'ok',
        'success' => true,
        'message' => $msg,
        'mensagem' => $msg,
        'ativo' => $novoValor,
        'novo_valor' => $novoValor,
        '_versao_hash' => obterHashAtualRegistro($pdo, 'modpacks', $id, 'modpacks'),
    ]);
} catch (PDOException $e) {
    error_log('admin/api/modpacks/toggle.php erro PDO: ' . $e->getMessage());
    adminResponderErro('Erro ao alterar status do modpack.', 500);
}
