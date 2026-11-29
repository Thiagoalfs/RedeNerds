<?php
require_once __DIR__ . "/../../sessao.php";

exigirCSRF();

$input = adminLerInput();
$membroCargos = isset($input['membro_cargos']) && is_array($input['membro_cargos']) ? $input['membro_cargos'] : null;
$isAjax = adminIsAjax();
$redirect = '/admin/equipe/';

if (empty($membroCargos)) {
    if ($isAjax) {
        adminResponderJson(["success" => true, "mensagem" => "Nenhuma alteração de cargo pendente."]);
    }
    header("Location: {$redirect}?msg=" . urlencode("Nenhuma alteração de cargo pendente."));
    exit;
}

if (isset($pdo) && $pdo instanceof PDO) {
    try {
        $cargosValidos = $pdo->query("SELECT nome FROM equipe_cargos")->fetchAll(PDO::FETCH_COLUMN);
        $emUso = $pdo->query("SELECT DISTINCT cargo FROM equipe WHERE cargo IS NOT NULL AND cargo != ''")->fetchAll(PDO::FETCH_COLUMN);
        $cargosValidos = array_unique(array_merge($cargosValidos, $emUso));

        $pdo->beginTransaction();

        $atorNivel = $_SESSION['cargo_nivel'] ?? null;
        $cargosAtuais = $pdo->query("SELECT id, cargo FROM equipe")->fetchAll(PDO::FETCH_KEY_PAIR);

        $upd = $pdo->prepare("UPDATE equipe SET cargo = :cargo WHERE id = :id AND cargo != :cargo_check");
        $atualizados = 0;
        foreach ($membroCargos as $membroId => $cargo) {
            $membroId = (int)$membroId;
            $cargo = trim((string)$cargo);
            if ($membroId <= 0 || $cargo === '' || !in_array($cargo, $cargosValidos, true)) {
                continue;
            }
            $cargoAtual = $cargosAtuais[$membroId] ?? null;
            if ($cargoAtual === null || !coordenadorPodeGerenciarCargo($atorNivel, $cargoAtual) || !coordenadorPodeGerenciarCargo($atorNivel, $cargo)) {
                continue;
            }
            $upd->execute([':cargo' => $cargo, ':id' => $membroId, ':cargo_check' => $cargo]);
            if ($upd->rowCount() > 0) {
                $atualizados++;
            }
        }

        $pdo->commit();
        if ($atualizados > 0) {
            registrarLogAdmin($pdo, 'editar', 'equipe', "Atualizou cargos de {$atualizados} membro(s) da equipe");
            adminInvalidarCache('equipe');
        }

        $msg = $atualizados > 0
            ? "Atribuição de cargos salva com sucesso! (" . pluralizar($atualizados, 'membro atualizado', 'membros atualizados') . ")"
            : "Nenhuma alteração necessária.";

        if ($isAjax) {
            adminResponderJson(["success" => true, "mensagem" => $msg]);
        }
        header("Location: {$redirect}?msg=" . urlencode($msg));
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Erro ao salvar atribuição de cargos: " . $e->getMessage());
        adminResponderErro("Erro ao salvar atribuição de cargos.", 500, $isAjax ? null : $redirect);
    }
}

header("Location: {$redirect}");
exit;
