<?php
declare(strict_types=1);

// Sidebar de navegação do painel administrativo (wrapper retrocompatível)
require_once __DIR__ . '/../components/ui.php';

$paginaAtiva = (string)($paginaAtiva ?? 'dashboard');
$nome_usuario = (string)($nome_usuario ?? ($_SESSION['usuario_nome'] ?? 'Administrador'));
$cargoExibicao = (string)($_SESSION['cargo'] ?? 'Administrador');
$cargoNivel = $_SESSION['cargo_nivel'] ?? null;

renderAdminSidebar($paginaAtiva, $nome_usuario, $cargoExibicao, $cargoNivel);
