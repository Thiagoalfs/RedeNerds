<?php
require_once __DIR__ . "/../../sessao.php";
require_once __DIR__ . "/../../../wiki/wiki_helper.php";

exigirCSRF();

$habilitar = isset($_POST['wiki_habilitada']) && ((string)$_POST['wiki_habilitada'] === '1' || $_POST['wiki_habilitada'] === true);

if (isset($pdo) && $pdo instanceof PDO) {
    setWikiHabilitada($pdo, $habilitar);
    registrarLogAdmin($pdo, 'toggle', 'wiki', ($habilitar ? 'Ativou' : 'Desativou') . ' visualização pública da Wiki');
}

if (adminIsAjax()) {
    adminResponderJson(["success" => true, "wiki_habilitada" => $habilitar]);
}

$statusMsg = $habilitar ? "Visualização pública da Wiki ATIVADA com sucesso!" : "Visualização pública da Wiki DESATIVADA com sucesso (ocultada na navbar)!";
$referer = $_SERVER['HTTP_REFERER'] ?? '/admin/wiki/';
$redirectUrl = (strpos($referer, '?') !== false) ? $referer . '&msg=' . urlencode($statusMsg) : $referer . '?msg=' . urlencode($statusMsg);

header("Location: " . $redirectUrl);
exit;
