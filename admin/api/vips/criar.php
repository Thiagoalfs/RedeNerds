<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../vips/kit_upload.php";

exigirCSRF();

$servidor_id = (int)($_POST['servidor_id'] ?? 0);
$nome = trim((string)($_POST['nome'] ?? ''));
$packageId = trim((string)($_POST['packageId'] ?? ''));
$preco = (float)str_replace(',', '.', trim((string)($_POST['preco'] ?? '0')));
$duracao_dias = max(0, isset($_POST['duracao_dias']) ? (int)$_POST['duracao_dias'] : 30);
$destaque = !empty($_POST['destaque']) ? 1 : 0;
$ativo = !empty($_POST['ativo']) ? 1 : 0;
$cores = adminParseCoresInput($_POST);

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

$vantagensPost = $_POST['vantagens'] ?? [];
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

[$imagemKit, $erroUploadKit] = processarImagemKitVip(null);
if ($erroUploadKit !== null) {
    adminResponderErro($erroUploadKit, 400);
}

try {
    $stmt = $pdo->prepare("
        INSERT INTO vips (servidor_id, nome, packageId, preco, duracao_dias, destaque, vantagens, ativo, cor1, cor2, cor_tipo, cor_string, imagem_kit)
        VALUES (:servidor_id, :nome, :packageId, :preco, :duracao_dias, :destaque, :vantagens, :ativo, :cor1, :cor2, :cor_tipo, :cor_string, :imagem_kit)
    ");
    $stmt->execute([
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
    ]);

    $novoId = (int)$pdo->lastInsertId();
    registrarLogAdmin($pdo, 'criar', 'vips', "Criou VIP '{$nome}' (R$ {$preco})", $novoId ?: null);
    adminInvalidarCache('vips');

    $busca = $pdo->prepare("SELECT * FROM vips WHERE id = :id LIMIT 1");
    $busca->execute([':id' => $novoId]);
    $vip = $busca->fetch(PDO::FETCH_ASSOC);
    if ($vip) {
        $vip['_versao_hash'] = gerarHashRegistro($vip);
    }

    adminResponderJson([
        "success" => true,
        "mensagem" => "Pacote VIP '{$nome}' cadastrado com sucesso!",
        "vip" => $vip
    ]);
} catch (PDOException $e) {
    error_log("Erro ao criar pacote VIP: " . $e->getMessage());
    adminResponderErro("Erro ao salvar VIP no banco de dados.", 500);
}
