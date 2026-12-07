<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../vips/kit_upload.php";

exigirCSRF();

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    adminResponderErro("ID de VIP inválido.", 400);
}

$stmt = $pdo->prepare("SELECT * FROM vips WHERE id = :id LIMIT 1");
$stmt->execute([':id' => $id]);
$vipAtual = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vipAtual) {
    adminResponderErro("Pacote VIP não encontrado.", 404);
}

$servidor_id = (int)($_POST['servidor_id'] ?? $vipAtual['servidor_id']);
$nome = trim((string)($_POST['nome'] ?? $vipAtual['nome']));
$packageId = trim((string)($_POST['packageId'] ?? ($vipAtual['packageId'] ?? '')));
$preco = (float)str_replace(',', '.', trim((string)($_POST['preco'] ?? (string)$vipAtual['preco'])));
$duracao_dias = max(0, isset($_POST['duracao_dias']) ? (int)$_POST['duracao_dias'] : (int)($vipAtual['duracao_dias'] ?? 30));
$destaque = !empty($_POST['destaque']) ? 1 : 0;
$ativo = !empty($_POST['ativo']) ? 1 : 0;
$cores = adminParseCoresInput(
    $_POST + array_intersect_key($vipAtual, array_flip(['cor_tipo', 'cor_string', 'cor1', 'cor2']))
);

if ($servidor_id > 0) {
    $stmtSrv = $pdo->prepare("SELECT id, servername FROM servidores WHERE id = :id LIMIT 1");
    $stmtSrv->execute([':id' => $servidor_id]);
    if (!$stmtSrv->fetch(PDO::FETCH_ASSOC)) {
        adminResponderErro("Selecione um servidor válido para este pacote VIP.", 400);
    }
}

if ($nome === '' || mb_strlen($nome) < 2) {
    adminResponderErro("Informe um nome válido para o pacote VIP (mínimo 2 caracteres).", 400);
}
if ($preco <= 0) {
    adminResponderErro("O preço deve ser maior que zero.", 400);
}
if ($packageId === '') {
    $packageId = adminGerarPackageId($nome, 'vip_');
}

$vantagensPost = $_POST['vantagens'] ?? null;
if ($vantagensPost !== null) {
    if (is_string($vantagensPost)) {
        $vantagensPost = explode("\n", $vantagensPost);
    }
    $vantagens = array_values(array_filter(array_map('trim', (array)$vantagensPost), static function ($v) {
        if ($v === '') {
            return false;
        }
        return !preg_match('/^\s*kit\s+di[aá]rio,\s*semanal\s+e\s+mensal\b/iu', $v);
    }));
    $vantagensJson = json_encode($vantagens, JSON_UNESCAPED_UNICODE);
} else {
    $vantagensJson = $vipAtual['vantagens'];
}

[$imagemKit, $erroUploadKit] = processarImagemKitVip($vipAtual['imagem_kit'] ?? null);
if ($erroUploadKit !== null) {
    adminResponderErro($erroUploadKit, 400);
}

try {
    $versaoHash = trim((string)($_POST['_versao_hash'] ?? ''));
    $pdo->beginTransaction();
    exigirConcorrenciaEdicao($pdo, 'vips', $id, $versaoHash, [], true);

    $stmtUp = $pdo->prepare("
        UPDATE vips
        SET servidor_id = :servidor_id, nome = :nome, packageId = :packageId, preco = :preco,
            duracao_dias = :duracao_dias, destaque = :destaque,
            vantagens = :vantagens, ativo = :ativo, cor1 = :cor1, cor2 = :cor2,
            cor_tipo = :cor_tipo, cor_string = :cor_string, imagem_kit = :imagem_kit
        WHERE id = :id
    ");
    $stmtUp->execute([
        ':servidor_id'  => ($servidor_id > 0 ? $servidor_id : null),
        ':nome'         => $nome,
        ':packageId'    => $packageId,
        ':preco'        => $preco,
        ':duracao_dias' => $duracao_dias,
        ':destaque'     => $destaque,
        ':vantagens'    => $vantagensJson,
        ':ativo'        => $ativo,
        ':cor1'         => $cores['cor1'],
        ':cor2'         => $cores['cor2'],
        ':cor_tipo'     => $cores['cor_tipo'],
        ':cor_string'   => $cores['cor_string'],
        ':imagem_kit'   => $imagemKit,
        ':id'           => $id,
    ]);
    $pdo->commit();
    adminInvalidarCache('vips');

    $busca = $pdo->prepare("SELECT * FROM vips WHERE id = :id LIMIT 1");
    $busca->execute([':id' => $id]);
    $vipAtualizado = $busca->fetch(PDO::FETCH_ASSOC);
    if ($vipAtualizado) {
        $vipAtualizado['_versao_hash'] = gerarHashRegistro($vipAtualizado);
    }
    registrarLogAdmin($pdo, 'editar', 'vips', "Editou VIP '{$nome}' (#{$id}, R$ {$preco})", $id);

    adminResponderJson([
        "success" => true,
        "mensagem" => "Pacote VIP '{$nome}' atualizado com sucesso!",
        "vip" => $vipAtualizado
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Erro ao atualizar pacote VIP: " . $e->getMessage());
    adminResponderErro("Erro ao salvar VIP no banco de dados.", 500);
}
