<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../chaves/chave_upload.php";

exigirCSRF();

$servidor_id = (int)($_POST['servidor_id'] ?? 0);
$categoriaIdRaw = (int)($_POST['categoria_id'] ?? 0);
$categoria_id = null;
if ($categoriaIdRaw > 0) {
    $stmtCat = $pdo->prepare("SELECT id FROM categorias_pacotes WHERE id = :id LIMIT 1");
    $stmtCat->execute([':id' => $categoriaIdRaw]);
    if ($stmtCat->fetchColumn()) {
        $categoria_id = $categoriaIdRaw;
    }
}
$nome = trim((string)($_POST['nome'] ?? ''));
$packageId = trim((string)($_POST['packageId'] ?? ''));
$preco = (float)str_replace(',', '.', trim((string)($_POST['preco'] ?? '0')));
$destaque = !empty($_POST['destaque']) ? 1 : 0;
$permite_multiplo = array_key_exists('permite_multiplo', $_POST) ? (!empty($_POST['permite_multiplo']) ? 1 : 0) : 1;
$ativo = !empty($_POST['ativo']) ? 1 : 0;
$cores = adminParseCoresInput($_POST, '#FFD700', '#FFA500');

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

[$imagem, $erro_imagem] = processarImagemChave(null);
if ($erro_imagem) {
    adminResponderErro($erro_imagem, 400);
}

$vantagensPost = $_POST['vantagens'] ?? [];
if (is_string($vantagensPost)) {
    $vantagensPost = explode("\n", $vantagensPost);
}
$vantagens = array_values(array_filter(array_map('trim', (array)$vantagensPost), fn($v) => $v !== ''));
$vantagensJson = !empty($vantagens) ? json_encode($vantagens, JSON_UNESCAPED_UNICODE) : null;

try {
    $stmt = $pdo->prepare("
        INSERT INTO chaves (servidor_id, servidor, categoria_id, nome, imagem, packageId, preco, destaque, permite_multiplo, vantagens, ativo, cor1, cor2, cor_tipo, cor_string)
        VALUES (:servidor_id, :servidor, :categoria_id, :nome, :imagem, :packageId, :preco, :destaque, :permite_multiplo, :vantagens, :ativo, :cor1, :cor2, :cor_tipo, :cor_string)
    ");
    $stmt->execute([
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
    ]);

    $novoId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'chaves', "Criou chave '{$nome}' (R$ {$preco})", $novoId ?: null);
    adminInvalidarCache('chaves');

    $busca = $pdo->prepare("SELECT * FROM chaves WHERE id = :id LIMIT 1");
    $busca->execute([':id' => $novoId]);
    $chave = $busca->fetch(PDO::FETCH_ASSOC);
    if ($chave) {
        $chave['_versao_hash'] = gerarHashRegistro($chave);
    }

    adminResponderJson([
        "success" => true,
        "mensagem" => "Pacote '{$nome}' cadastrado com sucesso!",
        "chave" => $chave
    ]);
} catch (PDOException $e) {
    error_log("Erro ao criar pacote de chaves: " . $e->getMessage());
    adminResponderErro("Erro ao salvar no banco de dados.", 500);
}
