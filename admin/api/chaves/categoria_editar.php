<?php
require_once __DIR__ . "/../../sessao.php";

$redirect = '/admin/chaves/';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    adminResponderJson(["success" => false, "erro" => "Método não permitido. Requisição deve ser POST."], 405);
}
exigirCSRF();

$input = adminLerInput();
$isAjax = adminIsAjax() || (($_POST['ajax'] ?? ($input['ajax'] ?? '')) === '1');

$id = (int)($input['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro("ID de categoria inválido.", 400, $isAjax ? null : $redirect);
}

$nome = trim((string)($input['nome'] ?? ''));
$nomeLen = mb_strlen($nome, 'UTF-8');
if ($nomeLen < 2 || $nomeLen > 60) {
    adminResponderErro("O nome da categoria deve ter entre 2 e 60 caracteres.", 400, $isAjax ? null : $redirect);
}

try {
    $stmtFind = $pdo->prepare("SELECT id, nome, slug, icone, ordem FROM categorias_pacotes WHERE id = :id LIMIT 1");
    $stmtFind->execute([':id' => $id]);
    $catAtual = $stmtFind->fetch(PDO::FETCH_ASSOC);

    if (!$catAtual) {
        adminResponderErro("Categoria não encontrada.", 404, $isAjax ? null : $redirect);
    }

    if (array_key_exists('icone', $input)) {
        $iconeRaw = trim((string)$input['icone']);
        $iconeLimpo = trim((string)preg_replace('/[^a-zA-Z0-9\-\s]/', '', $iconeRaw));
        $icone = $iconeLimpo !== '' ? mb_substr($iconeLimpo, 0, 60, 'UTF-8') : 'fa-solid fa-box-open';
    } else {
        $icone = !empty($catAtual['icone']) ? (string)$catAtual['icone'] : 'fa-solid fa-box-open';
    }

    $ordem = array_key_exists('ordem', $input) ? (int)$input['ordem'] : (int)$catAtual['ordem'];

    $slugFonte = (array_key_exists('slug', $input) && trim((string)$input['slug']) !== '')
        ? trim((string)$input['slug'])
        : $nome;
    $slugTranslit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slugFonte);
    if ($slugTranslit === false || $slugTranslit === '') {
        $slugTranslit = $slugFonte;
    }
    $slugBase = strtolower(trim((string)preg_replace('/[^A-Za-z0-9-]+/', '-', $slugTranslit), '-'));
    $slugBase = (string)preg_replace('/-+/', '-', $slugBase);
    if ($slugBase === '') {
        $slugBase = 'categoria-' . $id;
    }
    $slugBase = substr($slugBase, 0, 70);

    $slug = $slugBase;
    $contador = 1;
    $stmtCheck = $pdo->prepare("SELECT id FROM categorias_pacotes WHERE slug = :slug AND id != :id LIMIT 1");
    while (true) {
        $stmtCheck->execute([':slug' => $slug, ':id' => $id]);
        if (!$stmtCheck->fetchColumn()) {
            break;
        }
        $slug = substr($slugBase, 0, 70) . '-' . (++$contador);
    }

    $stmtUpdate = $pdo->prepare("
        UPDATE categorias_pacotes
        SET nome = :nome, slug = :slug, icone = :icone, ordem = :ordem
        WHERE id = :id
    ");
    $stmtUpdate->execute([
        ':nome'  => $nome,
        ':slug'  => $slug,
        ':icone' => $icone,
        ':ordem' => $ordem,
        ':id'    => $id,
    ]);

    registrarLogAdmin($pdo, 'editar', 'chaves', "Editou categoria de pacotes '{$nome}' (#{$id})", $id);
    adminInvalidarCache('chaves');

    if ($isAjax) {
        adminResponderJson([
            "success" => true,
            "mensagem" => "Categoria '{$nome}' atualizada com sucesso!",
            "categoria" => [
                "id"    => $id,
                "nome"  => $nome,
                "slug"  => $slug,
                "icone" => $icone,
                "ordem" => $ordem,
            ],
        ]);
    }

    header("Location: {$redirect}?msg=" . urlencode("Categoria '{$nome}' atualizada com sucesso!"));
    exit;
} catch (Exception $e) {
    error_log("Erro ao atualizar categoria de pacotes: " . $e->getMessage());
    adminResponderErro("Erro ao atualizar categoria no banco de dados.", 500, $isAjax ? null : $redirect);
}
