<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../../wiki/wiki_helper.php";

$redirect = '/admin/wiki/categorias.php';
$isAjax = adminIsAjax();
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderErro("Método inválido.", 405, $redirect);
}
exigirCSRF();

$servidorId = (int)($_POST['servidor_id'] ?? 0);
$nome = trim((string)($_POST['nome'] ?? ''));
$icone = trim((string)($_POST['icone'] ?? 'fa-solid fa-folder')) ?: 'fa-solid fa-folder';
$ordem = (int)($_POST['ordem'] ?? 0);

if ($servidorId <= 0 || $nome === '') {
    adminResponderErro(
        $isAjax ? "Preencha o nome da categoria e selecione o servidor." : "Nome da categoria é obrigatório.",
        400,
        "{$redirect}?servidor_id={$servidorId}"
    );
}

$slugBase = strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', (string)@iconv('UTF-8', 'ASCII//TRANSLIT', $nome)), '-'));
if ($slugBase === '') {
    $slugBase = 'categoria-' . time();
}

$slug = $slugBase;
$contador = 1;
while (true) {
    $stmtCheck = $pdo->prepare("SELECT id FROM wiki_categorias WHERE servidor_id = :servidor_id AND slug = :slug LIMIT 1");
    $stmtCheck->execute([':servidor_id' => $servidorId, ':slug' => $slug]);
    if (!$stmtCheck->fetch()) {
        break;
    }
    $slug = $slugBase . '-' . (++$contador);
}

try {
    $stmtInsert = $pdo->prepare("
        INSERT INTO wiki_categorias (servidor_id, nome, slug, icone, ordem)
        VALUES (:servidor_id, :nome, :slug, :icone, :ordem)
    ");
    $stmtInsert->execute([
        ':servidor_id' => $servidorId,
        ':nome'        => $nome,
        ':slug'        => $slug,
        ':icone'       => $icone,
        ':ordem'       => $ordem
    ]);
    $newId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'wiki_categorias', "Criou categoria da wiki '{$nome}'", $newId ?: null);

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "categoria" => ["id" => $newId, "nome" => $nome, "slug" => $slug, "icone" => $icone, "ordem" => $ordem]
        ]);
    }

    header("Location: {$redirect}?servidor_id={$servidorId}&sucesso=criado");
    exit;
} catch (Exception $e) {
    error_log("Erro ao criar categoria da wiki: " . $e->getMessage());
    adminResponderErro("Erro ao cadastrar categoria no banco de dados.", 500, "{$redirect}?servidor_id={$servidorId}");
}
