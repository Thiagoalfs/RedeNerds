<?php
// Garante verificação de sessão
require_once __DIR__ . "/../sessao.php";
require_once __DIR__ . "/../components/ui.php";

$nome_usuario = $_SESSION['usuario_nome'] ?? 'Administrador';
$paginaAtiva = $paginaAtiva ?? 'dashboard';
$tituloPagina = $tituloPagina ?? 'Painel Administrativo';
$cargoExibicao = $_SESSION['cargo'] ?? 'Administrador';
$cargoNivel = $_SESSION['cargo_nivel'] ?? null;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($tituloPagina, ENT_QUOTES, 'UTF-8'); ?> - Rede Nerd</title>
    <link rel="icon" type="image/x-icon" href="/assets/images/logo.webp">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    
    <!-- GOOGLE FONTS -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- FONTAWESOME & BOOTSTRAP -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- FOLHA DE ESTILOS CENTRALIZADA -->
    <link rel="stylesheet" href="/admin/admin.css?v=<?php echo file_exists(__DIR__ . '/../admin.css') ? filemtime(__DIR__ . '/../admin.css') : '6'; ?>">
    <script src="/admin/js/admin_utils.js?v=<?php echo file_exists(__DIR__ . '/../js/admin_utils.js') ? filemtime(__DIR__ . '/../js/admin_utils.js') : '2'; ?>"></script>

    <!-- SCRIPT DE TEMA E SIDEBAR (ANTI-FLICKER - PADRÃO DARK) -->
    <script>
    (function() {
        const savedTheme = localStorage.getItem('admin_theme') || 'dark';
        document.documentElement.setAttribute('data-theme', savedTheme);
        if (localStorage.getItem('admin_sidebar_collapsed') === '1') {
            document.documentElement.classList.add('sidebar-collapsed');
        }
    })();

    function alternarTemaAdmin() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || localStorage.getItem('admin_theme') || 'dark';
        const nextTheme = (currentTheme === 'dark') ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', nextTheme);
        localStorage.setItem('admin_theme', nextTheme);
    }
    </script>
</head>
<body>
    <div class="admin-layout">
        <!-- SIDEBAR -->
        <?php renderAdminSidebar((string)$paginaAtiva, (string)$nome_usuario, (string)$cargoExibicao, $cargoNivel); ?>

        <!-- CONTEÚDO PRINCIPAL -->
        <div class="admin-main">
            <!-- TOPBAR -->
            <?php renderAdminTopbar((string)$tituloPagina, $cargoNivel); ?>

            <main class="admin-content">