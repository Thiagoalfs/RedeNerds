<?php
/**
 * audit_fixes_test.php
 * Testes comportamentais reais das correções de auditoria e helpers compartilhados.
 */

declare(strict_types=1);

require_once __DIR__ . "/test_bootstrap.php";
require_once __DIR__ . "/../api/loja/delivery_helper.php";
require_once __DIR__ . "/../admin/includes/api_helper.php";
require_once __DIR__ . "/../admin/includes/permissoes.php";
require_once __DIR__ . "/../admin/includes/concorrencia.php";
require_once __DIR__ . "/../admin/includes/image_upload_helper.php";
require_once __DIR__ . "/../admin/noticias/webhook_helper.php";
require_once __DIR__ . "/../admin/upload/upload_helper.php";

echo "==> Executando testes das correções de auditoria...\n";

// 1. Teste de retentarEntregasPendentes
$pdo = criarBancoTestes();
TestSpy::reset();

$pdo->prepare("
    INSERT INTO pedidos (txid, nick, servidor, vip_id, vip_nome, valor, status, entregue)
    VALUES (:txid, :nick, :servidor, :vip_id, :vip_nome, :valor, :status, :entregue)
")->execute([
    ':txid'     => 'NERD-RETRY-01',
    ':nick'     => 'PlayerRetry',
    ':servidor' => 'Survival',
    ':vip_id'   => 1,
    ':vip_nome' => 'VIP Ouro',
    ':valor'    => 30.00,
    ':status'   => 'pago',
    ':entregue' => 0
]);

$resultados = retentarEntregasPendentes($pdo, 10);
assert(($resultados['NERD-RETRY-01'] ?? false) === true, "Falha: pedido pago não entregue deveria ser retentado com sucesso");
echo "  [PASS] retentarEntregasPendentes retenta pedidos pagos com entregue = 0.\n";

// 2. Helpers de pacote/cor do admin: adminGerarPackageId() e adminParseCoresInput()
assert(adminGerarPackageId('VIP Ouro [Promoção de Natal]') === 'vip_ouro_promocao_de_natal', "Falha: adminGerarPackageId deve normalizar acentos e pontuação");
assert(str_starts_with(adminGerarPackageId('!!!', 'vip'), 'vip_'), "Falha: nome sem alfanuméricos deve usar prefixo fallback");

$coresWheel = adminParseCoresInput(['cor_tipo' => 'colorwheel', 'cor1' => '#112233', 'cor2' => 'invalido'], '#AAAAAA', '#BBBBBB');
assert($coresWheel['cor1'] === '#112233' && $coresWheel['cor2'] === '#BBBBBB', "Falha: adminParseCoresInput deve manter hex válido e aplicar fallback no inválido");

$coresString = adminParseCoresInput(['cor_tipo' => 'string', 'cor_string' => '&#ff00aaVIP&#00ccff']);
assert($coresString['cor1'] === '#FF00AA' && $coresString['cor2'] === '#00CCFF', "Falha: adminParseCoresInput deve extrair hex extremos da string");
echo "  [PASS] adminGerarPackageId() e adminParseCoresInput() validados.\n";

// 3. Helpers de loja / Mercado Pago: timezone, formatarDescricaoCheckout, isServidorGlobal, mpExtrairErro
assert(date_default_timezone_get() === 'America/Sao_Paulo', "Falha: timezone deve ser America/Sao_Paulo");
assert(formatarDescricaoCheckout('vip', 'VIP Ouro', 'Survival', 'Steve', 3) === 'Rede Nerd - VIP Ouro (Survival) - Jogador: Steve', "Falha: formato VIP na descrição");
assert(formatarDescricaoCheckout('chave', 'Chave Mítica', 'Rankup', 'Alex', 3) === 'Rede Nerd - 3x Chave Mítica (Rankup) - Jogador: Alex', "Falha: formato Chave na descrição");

foreach (['todos', 'Global', 'REDE', 'Todos os Servidores'] as $srvGlobal) {
    assert(isServidorGlobal($srvGlobal) === true, "Falha: '{$srvGlobal}' deve ser servidor global");
}
assert(isServidorGlobal('Survival') === false, "Falha: 'Survival' não é servidor global");

assert(mpExtrairErro(['message' => 'Invalid card', 'cause' => [['description' => 'bad cvv']]], 'Fallback') === 'Invalid card (bad cvv)', "Falha: mpExtrairErro com cause");
assert(mpExtrairErro(['error' => 'unauthorized'], 'Fallback') === 'unauthorized', "Falha: mpExtrairErro com error");
assert(mpExtrairErro(null, 'Fallback') === 'Fallback', "Falha: mpExtrairErro com null deve usar fallback");
echo "  [PASS] Helpers de checkout, servidor global e mpExtrairErro() validados.\n";

// 4. Discord snowflake e URL de webhook
assert(discordMensagemIdValido('123456789012345678') === true, "Falha: snowflake numérico deve ser válido");
assert(discordMensagemIdValido('Novidade de Natal') === false, "Falha: texto não pode ser aceito como mensagem ID");
assert(discordWebhookUrlValida('https://discord.com/api/webhooks/123456789012345678/abc_DEF-123') === true, "Falha: URL válida de webhook Discord rejeitada");
assert(discordWebhookUrlValida('https://evil.example.com/api/webhooks/123/abc') === false, "Falha: URL não-Discord deve ser rejeitada");
echo "  [PASS] Validações de snowflake e URL de webhook do Discord testadas.\n";

// 5. Integração de prepararCheckoutLoja() (VIP, Chave, Cupom válido/expirado/servidor/NULL)
$pdoLoja = new PDO('sqlite::memory:');
$pdoLoja->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdoLoja->exec("CREATE TABLE servidores (id INTEGER PRIMARY KEY, servername TEXT, nome TEXT, enabled INTEGER)");
$pdoLoja->exec("CREATE TABLE vips (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER)");
$pdoLoja->exec("CREATE TABLE chaves (id INTEGER PRIMARY KEY, nome TEXT, preco REAL, servidor_id INTEGER, ativo INTEGER, permite_multiplo INTEGER NOT NULL DEFAULT 1)");
$pdoLoja->exec("CREATE TABLE cupons (id INTEGER PRIMARY KEY, codigo TEXT, porcentagem_desconto REAL, servidor_id INTEGER, ativo INTEGER, expira_em TEXT)");
$pdoLoja->exec("INSERT INTO servidores VALUES (1, 'AeroCity', 'aerocity', 1), (2, 'Pixel', 'pixel', 1)");
$pdoLoja->exec("INSERT INTO vips VALUES (10, 'VIP Ouro', 50.00, 1, 1)");
$pdoLoja->exec("INSERT INTO chaves (id, nome, preco, servidor_id, ativo, permite_multiplo) VALUES (20, 'Chave Mitica', 10.00, 1, 1, 1)");
$pdoLoja->exec("INSERT INTO cupons VALUES (1, 'AERO10', 10, 1, 1, '2099-12-31 23:59:59'), (2, 'EXPIRADO', 20, NULL, 1, '2020-01-01 00:00:00'), (3, 'SO_PIXEL', 15, 2, 1, '2099-12-31 23:59:59'), (4, 'GLOBAL5', 5, NULL, 1, '2099-12-31 23:59:59')");

$okVip = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'quantidade' => 5, 'cupom' => 'aero10']);
assert($okVip['ok'] === true && $okVip['quantidade'] === 1 && $okVip['valor_original'] === 50.0 && $okVip['desconto_aplicado'] === 5.0 && $okVip['valor'] === 45.0, "Falha: cálculo de VIP + cupom");

$okGlobal = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'GLOBAL5']);
assert($okGlobal['ok'] === true && $okGlobal['valor'] === 47.5, "Falha: cupom com servidor_id NULL deve funcionar em qualquer servidor");

$okChave = prepararCheckoutLoja($pdoLoja, ['nick' => 'Alex_99', 'servidor' => 'aerocity', 'tipo_produto' => 'chave', 'chave_id' => 20, 'quantidade' => 3]);
assert($okChave['ok'] === true && $okChave['quantidade'] === 3 && $okChave['valor'] === 30.0, "Falha: cálculo de Chave x3");

$errExp = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'EXPIRADO']);
assert($errExp['ok'] === false && $errExp['status'] === 400, "Falha: cupom expirado deve retornar 400");

$errSrv = prepararCheckoutLoja($pdoLoja, ['nick' => 'Steve_123', 'servidor' => 'AeroCity', 'tipo_produto' => 'vip', 'vip_id' => 10, 'cupom' => 'SO_PIXEL']);
assert($errSrv['ok'] === false && $errSrv['status'] === 400, "Falha: cupom de outro servidor deve retornar 400");
echo "  [PASS] prepararCheckoutLoja() (VIP, Chave, Cupons global/servidor/expirado) validado.\n";

// 6. Upload unificado real: adminProcessarUploadImagem()
$tmpBase = sys_get_temp_dir() . '/rn_upload_test_' . bin2hex(random_bytes(4));
$outDir = $tmpBase . '/out/';
mkdir($outDir, 0775, true);
try {
    $resNoFile = adminProcessarUploadImagem(['error' => UPLOAD_ERR_NO_FILE], ['dir' => $outDir]);
    assert($resNoFile['ok'] === false && $resNoFile['status'] === 400, "Falha: UPLOAD_ERR_NO_FILE deve retornar 400");

    $txtFile = $tmpBase . '/nota.txt';
    file_put_contents($txtFile, 'texto simples nao imagem');
    $resBadMime = adminProcessarUploadImagem([
        'error' => UPLOAD_ERR_OK, 'size' => filesize($txtFile), 'tmp_name' => $txtFile, 'type' => 'image/png'
    ], ['dir' => $outDir]);
    assert($resBadMime['ok'] === false && $resBadMime['status'] === 400, "Falha: MIME spoofado deve ser rejeitado via finfo");

    $pngFile = $tmpBase . '/sample.png';
    $img = imagecreatetruecolor(2, 2);
    imagepng($img, $pngFile);

    $resTooBig = adminProcessarUploadImagem([
        'error' => UPLOAD_ERR_OK, 'size' => 1024, 'tmp_name' => $pngFile, 'type' => 'image/png'
    ], ['dir' => $outDir, 'max_bytes' => 10]);
    assert($resTooBig['ok'] === false && $resTooBig['status'] === 400, "Falha: tamanho acima de max_bytes deve retornar 400");

    $resOk = adminProcessarUploadImagem([
        'error' => UPLOAD_ERR_OK, 'size' => filesize($pngFile), 'tmp_name' => $pngFile, 'type' => 'image/png'
    ], ['dir' => $outDir, 'url_prefix' => '/test_uploads', 'prefix' => 'tst_']);
    assert($resOk['ok'] === true && str_starts_with($resOk['filename'], 'tst_') && is_file($outDir . $resOk['filename']), "Falha: upload válido deve gravar imagem em disco");
} finally {
    foreach (glob($outDir . '*') ?: [] as $f) {
        @unlink($f);
    }
    foreach (glob($tmpBase . '/*') ?: [] as $f) {
        if (is_file($f)) @unlink($f);
    }
    @rmdir($outDir);
    @rmdir($tmpBase);
}
echo "  [PASS] adminProcessarUploadImagem() validado (erros, anti-spoof MIME e gravação real).\n";

// 7. Registro único de módulos e permissões: adminModulosRegistro(), usuarioPodeAcessar(), uploadNormalizarPasta()
$registro = adminModulosRegistro();
foreach (['logs', 'webhooks', 'upload', 'vips', 'chaves', 'equipe'] as $modKey) {
    assert(isset($registro[$modKey]['label'], $registro[$modKey]['href'], $registro[$modKey]['roles']), "Falha: módulo {$modKey} incompleto no registro");
}
assert(camposConcorrenciaTabela('equipe_cargos') === $registro['equipe_manage']['campos_concorrencia'], "Falha: camposConcorrenciaTabela deve derivar de adminModulosRegistro");

assert(normalizarCargoAdmin('Co-Fundador') === 'fundador', "Falha: Co-Fundador deve normalizar para fundador");
foreach (['webhooks', 'upload'] as $modGestao) {
    assert(usuarioPodeAcessar($modGestao, 'fundador') === true);
    assert(usuarioPodeAcessar($modGestao, 'desenvolvedor') === true);
    assert(usuarioPodeAcessar($modGestao, 'diretor') === true);
    assert(usuarioPodeAcessar($modGestao, 'coordenador') === true);
}
assert(podeCriarUsuarioParaCargo('desenvolvedor', 'fundador') === true);
assert(podeEditarUsuario('desenvolvedor', 1, 'fundador', 2) === true);
assert(podeDeletarUsuario('desenvolvedor', 1, 'fundador', 2) === true);
assert(podeCriarUsuarioParaCargo('diretor', 'desenvolvedor') === false);

assert(uploadNormalizarPasta('/images/') === 'images');
assert(uploadNormalizarPasta('eventos/2026') === 'eventos/2026');
assert(uploadNormalizarPasta('../config') === null);
assert(uploadNormalizarPasta('fonts') === null);
echo "  [PASS] adminModulosRegistro(), permissões e sanitização de pastas validados.\n";

echo "✔ Todos os testes de correções de auditoria passaram com sucesso!\n";
