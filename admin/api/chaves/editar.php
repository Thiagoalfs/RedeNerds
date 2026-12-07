<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../chaves/chave_upload.php";

exigirCSRF();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro("ID de pacote inválido.", 400);
}

$stmt = $pdo->prepare("SELECT * FROM chaves WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$chaveAtual = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$chaveAtual) {
    adminResponderErro("Pacote não encontrado.", 404);
}

$servidor_id = (int)($_POST['servidor_id'] ?? $chaveAtual['servidor_id']);
if (array_key_exists('categoria_id', $_POST)) {
    $categoriaIdRaw = (int)($_POST['categoria_id'] ?? 0);
    $categoria_id = null;
    if ($categoriaIdRaw > 0) {
        $stmtCat = $pdo->prepare("SELECT id FROM categorias_pacotes WHERE id = :id LIMIT 1");
        $stmtCat->execute([':id' => $categoriaIdRaw]);
        if ($stmtCat->fetchColumn()) {
            $categoria_id = $categoriaIdRaw;
        }
    }
} else {
    $categoria_id = !empty($chaveAtual['categoria_id']) ? (int)$chaveAtual['categoria_id'] : null;
}
$nome = trim((string)($_POST['nome'] ?? $chaveAtual['nome']));
$packageId = trim((string)($_POST['packageId'] ?? ($chaveAtual['packageId'] ?? '')));
$preco = (float)str_replace(',', '.', trim((string)($_POST['preco'] ?? (string)$chaveAtual['preco'])));
$destaque = !empty($_POST['destaque']) ? 1 : 0;
$permite_multiplo = array_key_exists('permite_multiplo', $_POST) ? (!empty($_POST['permite_multiplo']) ? 1 : 0) : (!isset($chaveAtual['permite_multiplo']) || !empty($chaveAtual['permite_multiplo']) ? 1 : 0);
$ativo = !empty($_POST['ativo']) ? 1 : 0;
$cores = adminParseCoresInput(
    $_POST + array_intersect_key($chaveAtual, array_flip(['cor_tipo', 'cor_string', 'cor1', 'cor2'])),
    '#FFD700',
    '#FFA500'
);

$stmtSrv = $pdo->prepare("SELECT id, servername FROM servidores WHERE id = :id LIMIT 1");
$stmtSrv->execute([':id' => $servidor_id]);
$srv = $stmtSrv->fetch(PDO::FETCH_ASSOC);

if (!$srv) {
    adminResponderErro("Selecione um servidor válido para este pacote.", 400);
}
if ($nome === '' || mb_strlen($nome) < 2) {
    adminResponderErro("Informe um nome válido para o pacote (mínimo 2 caracteres).", 400);
}
if ($packageId === '') {
    $packageId = adminGerarPackageId($nome, 'chave_');
}
if ($preco <= 0) {
    adminResponderErro("O preço deve ser maior que zero.", 400);
}

[$imagem, $erro_imagem] = processarImagemChave($chaveAtual['imagem'] ?? null);
if ($erro_imagem) {
    adminResponderErro($erro_imagem, 400);
}

$vantagensPost = $_POST['vantagens'] ?? null;
if ($vantagensPost !== null) {
    if (is_string($vantagensPost)) {
        $vantagensPost = explode("\n", $vantagensPost);
    }
    $vantagens = array_values(array_filter(array_map('trim', (array)$vantagensPost), fn($v) => $v !== ''));
    $vantagensJson = !empty($vantagens) ? json_encode($vantagens, JSON_UNESCAPED_UNICODE) : null;
} else {
    $vantagensJson = $chaveAtual['vantagens'];
}

try {
    $versaoHash = trim((string)($_POST['_versao_hash'] ?? ''));
    $pdo->beginTransaction();
    exigirConcorrenciaEdicao($pdo, 'chaves', $id, $versaoHash, [], true);

    $stmtUp = $pdo->prepare("
        UPDATE chaves
        SET servidor_id = :servidor_id, servidor = :servidor, categoria_id = :categoria_id, nome = :nome, imagem = :imagem,
            packageId = :packageId, preco = :preco, destaque = :destaque,
            permite_multiplo = :permite_multiplo,
            vantagens = :vantagens, ativo = :ativo, cor1 = :cor1, cor2 = :cor2,
            cor_tipo = :cor_tipo, cor_string = :cor_string
        WHERE id = :id
    ");
    $stmtUp->execute([
        ':servidor_id'      => $servidor_id,
        ':servidor'         => $srv['servername'],
        ':categoria_id'     => $categoria_id,
        ':nome'             => $nome,
        ':imagem'           => !empty($imagem) ? $imagem : null,
        ':packageId'        => $packageId,
        ':preco'            => $preco,
        ':destaque'         => $destaque,
        ':permite_multiplo' => $permite_multiplo,
        ':vantagens'        => $vantagensJson,
        ':ativo'            => $ativo,
        ':cor1'             => $cores['cor1'],
        ':cor2'             => $cores['cor2'],
        ':cor_tipo'         => $cores['cor_tipo'],
        ':cor_string'       => $cores['cor_string'],
        ':id'               => $id,
    ]);
    $pdo->commit();
    adminInvalidarCache('chaves');

    $busca = $pdo->prepare("SELECT * FROM chaves WHERE id = :id LIMIT 1");
    $busca->execute([':id' => $id]);
    $chaveAtualizada = $busca->fetch(PDO::FETCH_ASSOC);
    if ($chaveAtualizada) {
        $chaveAtualizada['_versao_hash'] = gerarHashRegistro($chaveAtualizada);
    }
    registrarLogAdmin($pdo, 'editar', 'chaves', "Editou chave '{$nome}' (#{$id}, R$ {$preco})", $id);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Pacote '{$nome}' atualizado com sucesso!",
        "chave" => $chaveAtualizada
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao atualizar pacote de chaves: " . $e->getMessage());
    adminResponderErro("Erro ao salvar alterações no banco de dados.", 500);
}
