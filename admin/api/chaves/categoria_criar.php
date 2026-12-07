<?php
require_once __DIR__ . "/../../sessao.php";

$redirect = '/admin/chaves/';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderJson(["success" => false, "erro" => "Método não permitido. Requisição deve ser POST."], 405);
}
exigirCSRF();

$input = adminLerInput();
$isAjax = adminIsAjax() || (($_POST['ajax'] ?? ($input['ajax'] ?? '')) === '1');

$nome = trim((string)($input['nome'] ?? ''));
$nomeLen = mb_strlen($nome, 'UTF-8');
if ($nomeLen < 2 || $nomeLen > 60) {
    adminResponderErro("O nome da categoria deve ter entre 2 e 60 caracteres.", 400, $isAjax ? null : $redirect);
}

$iconeRaw = trim((string)($input['icone'] ?? ''));
$iconeLimpo = trim((string)preg_replace('/[^a-zA-Z0-9\-\s]/', '', $iconeRaw));
$icone = $iconeLimpo !== '' ? mb_substr($iconeLimpo, 0, 60, 'UTF-8') : 'fa-solid fa-box-open';
$ordem = (int)($input['ordem'] ?? 0);

$slugTranslit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome);
if ($slugTranslit === false || $slugTranslit === '') {
    $slugTranslit = $nome;
}
$slugBase = strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $slugTranslit), '-'));
$slugBase = (string)preg_replace('/-+/', '-', $slugBase);
if ($slugBase === '') {
    $slugBase = 'categoria-' . time();
}
$slugBase = substr($slugBase, 0, 70);

try {
    $slug = $slugBase;
    $contador = 1;
    $stmtCheck = $pdo->prepare("SELECT id FROM categorias_pacotes WHERE slug = :slug LIMIT 1");
    while (true) {
        $stmtCheck->execute([':slug' => $slug]);
        if (!$stmtCheck->fetchColumn()) {
            break;
        }
        $slug = substr($slugBase, 0, 70) . '-' . (++$contador);
    }

    $stmtInsert = $pdo->prepare("
        INSERT INTO categorias_pacotes (nome, slug, icone, ordem)
        VALUES (:nome, :slug, :icone, :ordem)
    ");
    $stmtInsert->execute([
        ':nome'  => $nome,
        ':slug'  => $slug,
        ':icone' => $icone,
        ':ordem' => $ordem,
    ]);

    $newId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'chaves', "Criou categoria de pacotes '{$nome}'", $newId ?: null);
    adminInvalidarCache('chaves');

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "mensagem" => "Categoria '{$nome}' criada com sucesso!",
            "categoria" => [
                "id"    => $newId,
                "nome"  => $nome,
                "slug"  => $slug,
                "icone" => $icone,
                "ordem" => $ordem,
            ],
        ]);
    }

    header("Location: {$redirect}?msg=" . urlencode("Categoria '{$nome}' criada com sucesso!"));
    exit;
} catch (Exception $e) {
    error_log("Erro ao criar categoria de pacotes: " . $e->getMessage());
    adminResponderErro("Erro ao cadastrar categoria no banco de dados.", 500, $isAjax ? null : $redirect);
}
