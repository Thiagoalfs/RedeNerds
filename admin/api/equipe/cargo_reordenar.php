<?php
require_once __DIR__ . "/../../sessao.php";

if (!in_array($_SESSION['cargo_nivel'] ?? null, ['fundador', 'desenvolvedor', 'diretor'], true)) {
    adminResponderErro("Apenas Fundadores, Desenvolvedores e Diretoria podem gerenciar cargos.", 403);
}

$redirect = '/admin/equipe/manage.php';
$isAjax = adminIsAjax();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método não permitido.", 405, $redirect);
}
exigirCSRF();

if (!isset($pdo) || !$pdo instanceof PDO) {
    adminResponderErro("Erro de conexão com o banco de dados.", 500, $redirect);
}

$input = adminLerInput();

try {
    // Modo 1: Array ordenado de IDs (Drag-and-Drop ou envio em lote)
    $ordemIds = $input['ordem_ids'] ?? null;
    if (is_array($ordemIds) && !empty($ordemIds)) {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE equipe_cargos SET ordem = :ordem WHERE id = :id AND ordem != :ordem_check");
        $pos = 1;
        $alterados = 0;
        foreach ($ordemIds as $cid) {
            $cid = (int)$cid;
            if ($cid > 0) {
                $stmt->execute([':ordem' => $pos, ':id' => $cid, ':ordem_check' => $pos]);
                if ($stmt->rowCount() > 0) {
                    $alterados++;
                }
                $pos++;
            }
        }
        $pdo->commit();
        if ($alterados > 0) {
            registrarLogAdmin($pdo, 'reordenar', 'equipe', "Reordenou {$alterados} cargo(s) da equipe");
            adminInvalidarCache('equipe');
        }

        if ($isAjax) {
            adminResponderJson(["success" => true, "mensagem" => "Hierarquia reordenada com sucesso."]);
        }
        header("Location: {$redirect}?sucesso=reordenado");
        exit;
    }

    // Modo 2: Ação individual 'subir' ou 'descer'
    $id = (int)($input['id'] ?? 0);
    $acao = (string)($input['acao'] ?? '');

    if ($id > 0 && in_array($acao, ['subir', 'descer'], true)) {
        $cargos = $pdo->query("SELECT id, ordem FROM equipe_cargos ORDER BY ordem ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

        $index = -1;
        foreach ($cargos as $i => $c) {
            if ((int)$c['id'] === $id) {
                $index = $i;
                break;
            }
        }

        if ($index !== -1) {
            $targetIndex = ($acao === 'subir') ? $index - 1 : $index + 1;

            if ($targetIndex >= 0 && $targetIndex < count($cargos)) {
                $pdo->beginTransaction();
                $stmtNorm = $pdo->prepare("UPDATE equipe_cargos SET ordem = :ordem WHERE id = :id");

                $temp = $cargos[$index];
                $cargos[$index] = $cargos[$targetIndex];
                $cargos[$targetIndex] = $temp;

                foreach ($cargos as $pos => $c) {
                    $stmtNorm->execute([':ordem' => $pos + 1, ':id' => (int)$c['id']]);
                }
                $pdo->commit();

                $alterados = 2;
                registrarLogAdmin($pdo, 'reordenar', 'equipe', "Reordenou {$alterados} cargo(s) da equipe");
                adminInvalidarCache('equipe');

                if ($isAjax) {
                    adminResponderJson(["success" => true, "mensagem" => "Posição alterada com sucesso."]);
                }
                header("Location: {$redirect}?sucesso=reordenado");
                exit;
            }
        }
    }

    adminResponderErro("Parâmetros de reordenação inválidos.", 400, $redirect);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao reordenar cargos: " . $e->getMessage());
    adminResponderErro("Erro ao reordenar cargos no banco de dados.", 500, $redirect);
}
