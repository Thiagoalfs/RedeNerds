<?php

require_once __DIR__ . "/../api/bootstrap.php";
require_once __DIR__ . "/includes/permissoes.php";
require_once __DIR__ . "/includes/logger.php";
require_once __DIR__ . "/includes/email_integration.php";

adminIniciarSessao();

if (isset($_SESSION['usuario_id']) && isset($_SESSION['admin']) && $_SESSION['admin'] == 1 && !empty($_SESSION['cargo_nivel'])) {
    header("Location: " . paginaInicialAdmin($_SESSION['cargo_nivel']));
    exit;
}

$mensagem_erro = "";

// --- Configurações do rate limit ---
const MAX_TENTATIVAS = 3;
const BLOQUEIO_MINUTOS = 15;

function getIdentificador(string $usuario): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconhecido';
    return $ip . '|' . strtolower($usuario);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . "/../api/rate_limiter.php";
    exigirRateLimit('admin_login_post', 5, 300);

    // CSRF do formulário de login
    $csrfValido = !empty($_POST['csrf_token']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
    if (!$csrfValido) {
        $mensagem_erro = "Sessão expirada. Recarregue a página e tente novamente.";
    } else {

    $usuario = trim($_POST['usuario'] ?? '');
    $senha = $_POST['senha'] ?? '';

    if ($usuario === '' || $senha === '') {
        $mensagem_erro = "Preencha todos os campos.";
    } elseif (!isset($pdo) || !($pdo instanceof PDO)) {
        $mensagem_erro = "Conexão com o banco de dados indisponível no momento.";
    } else {
        $identificador = getIdentificador($usuario);

        // Verifica se está bloqueado
        $stmt = $pdo->prepare("SELECT tentativas, bloqueado_ate FROM tentativas_login WHERE identificador = :id");
        $stmt->execute([':id' => $identificador]);
        $registro = $stmt->fetch(PDO::FETCH_ASSOC);

        $bloqueado = false;
        if ($registro && $registro['bloqueado_ate'] !== null) {
            if (strtotime($registro['bloqueado_ate']) > time()) {
                $bloqueado = true;
                $minutosRestantes = ceil((strtotime($registro['bloqueado_ate']) - time()) / 60);
                $mensagem_erro = "Muitas tentativas. Tente novamente em {$minutosRestantes} " . ($minutosRestantes == 1 ? "minuto." : "minutos.");
                registrarLogAdmin($pdo, 'login_falha', 'auth', 'Tentativa de login bloqueada para "' . $usuario . '"', null, ['bloqueado' => true], ['usuario_nome' => $usuario]);
            }
        }

        if (!$bloqueado) {
            try {
                $stmt = $pdo->prepare("
                    SELECT u.id, u.usuario, u.email, u.senha, u.admin, e.id AS equipe_id, e.nick, e.cargo
                    FROM usuarios u
                    INNER JOIN equipe e ON (u.equipe_id = e.id OR (u.equipe_id IS NULL AND LOWER(e.nick) COLLATE utf8mb4_unicode_ci = LOWER(u.usuario) COLLATE utf8mb4_unicode_ci))
                    WHERE LOWER(u.usuario) = LOWER(:identificador)
                       OR (u.email IS NOT NULL AND u.email <> '' AND LOWER(u.email) = LOWER(:identificador2))
                    LIMIT 1
                ");
                $stmt->execute([
                    ':identificador' => $usuario,
                    ':identificador2' => $usuario,
                ]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                $cargoNivel = $user ? normalizarCargoAdmin($user['cargo']) : null;

                if ($user && password_verify($senha, $user['senha']) && (int)$user['admin'] === 1 && $cargoNivel !== null) {
                    // Login OK -> limpa tentativas
                    $pdo->prepare("DELETE FROM tentativas_login WHERE identificador = :id")
                        ->execute([':id' => $identificador]);

                    session_regenerate_id(true);
                    $_SESSION['usuario_id'] = (int)$user['id'];
                    $_SESSION['usuario_nome'] = $user['nick'];
                    $_SESSION['usuario_email'] = $user['email'] ?? null;
                    $_SESSION['equipe_id'] = (int)$user['equipe_id'];
                    $_SESSION['cargo'] = $user['cargo'];
                    $_SESSION['cargo_nivel'] = $cargoNivel;
                    $_SESSION['admin'] = 1;

                    registrarLogAdmin($pdo, 'login', 'auth', 'Login no painel administrativo', (int)$user['id']);

                    if (empty($user['email']) || !autenticarSnappyMail((string)$user['email'], $senha)) {
                        limparCookiesSnappyMail();
                    }

                    header("Location: " . paginaInicialAdmin($cargoNivel));
                    exit;
                } else {
                    // Falha de credencial OU usuário sem permissão: mensagem genérica
                    // (não revela a existência do usuário) e conta como tentativa
                    // Login falhou -> incrementa tentativas
                    $novasTentativas = ($registro['tentativas'] ?? 0) + 1;

                    if ($novasTentativas >= MAX_TENTATIVAS) {
                        $bloqueadoAte = date('Y-m-d H:i:s', strtotime('+' . BLOQUEIO_MINUTOS . ' minutes'));
                        $mensagem_erro = "Muitas tentativas. Tente novamente em " . BLOQUEIO_MINUTOS . " minutos.";
                    } else {
                        $bloqueadoAte = null;
                        $mensagem_erro = "Usuário ou senha inválidos. Tentativa {$novasTentativas} de " . MAX_TENTATIVAS . ".";
                    }
                    registrarLogAdmin(
                        $pdo,
                        'login_falha',
                        'auth',
                        'Tentativa de login falha para "' . $usuario . '"',
                        $user ? (int)$user['id'] : null,
                        ['tentativa' => $novasTentativas],
                        ['usuario_id' => $user ? (int)$user['id'] : null, 'usuario_nome' => $user ? ($user['nick'] ?: $usuario) : $usuario, 'cargo' => $user['cargo'] ?? null]
                    );

                    $stmt = $pdo->prepare("
                        INSERT INTO tentativas_login (identificador, tentativas, bloqueado_ate, ultima_tentativa)
                        VALUES (:id, :tentativas, :bloqueado_ate, NOW())
                        ON DUPLICATE KEY UPDATE
                            tentativas = :tentativas2,
                            bloqueado_ate = :bloqueado_ate2,
                            ultima_tentativa = NOW()
                    ");
                    $stmt->execute([
                        ':id' => $identificador,
                        ':tentativas' => $novasTentativas,
                        ':bloqueado_ate' => $bloqueadoAte,
                        ':tentativas2' => $novasTentativas,
                        ':bloqueado_ate2' => $bloqueadoAte,
                    ]);
                }
            } catch (PDOException $e) {
                $mensagem_erro = "Erro ao consultar o banco de dados.";
            }
        }
    }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Painel Administrativo | Rede Nerd</title>
    <link rel="icon" type="image/x-icon" href="/assets/images/logo.webp">
    
    <!-- GOOGLE FONTS -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- FONTAWESOME & BOOTSTRAP -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- FOLHA DE ESTILOS CENTRALIZADA DO PAINEL -->
    <link rel="stylesheet" href="/admin/admin.css?v=<?php echo file_exists(__DIR__ . '/admin.css') ? filemtime(__DIR__ . '/admin.css') : '6'; ?>">
</head>
<body class="admin-login-body">
    <!-- CARD PRINCIPAL DE LOGIN -->
    <main class="card admin-login-card mx-auto">
        <div class="card-body p-4">
            <!-- CABEÇALHO DO LOGIN -->
            <div class="login-header">
                <div class="login-brand-row">
                    <div class="login-logo-wrap">
                        <img src="/assets/images/logo.webp" alt="Rede Nerd" width="36" height="36">
                    </div>
                    <div>
                        <h1 class="login-title">Rede Nerd</h1>
                        <p class="login-subtitle">Painel administrativo</p>
                    </div>
                </div>
            </div>

            <!-- FEEDBACK DE ERRO / TENTATIVAS -->
            <?php if (!empty($mensagem_erro)): ?>
                <div class="login-alert d-flex align-items-center gap-2" role="alert">
                    <i class="fa-solid fa-circle-exclamation flex-shrink-0"></i>
                    <div><?php echo htmlspecialchars($mensagem_erro, ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>

            <!-- FORMULÁRIO DE LOGIN -->
            <form method="POST" action="index.php" autocomplete="off" id="form-admin-login">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                <div class="mb-3">
                    <label for="usuario" class="login-label d-block">Usuário ou E-Mail</label>
                    <div class="input-group login-input-group">
                        <span class="input-group-text"><i class="fa-solid fa-user"></i></span>
                        <input type="text" class="form-control" id="usuario" name="usuario" placeholder="Seu nick ou e-mail da empresa" required autofocus autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" value="<?php echo htmlspecialchars($_POST['usuario'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                </div>

                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="senha" class="login-label mb-0">Senha</label>
                        <a href="/admin/esqueci_senha.php" class="login-forgot-link">Esqueci minha senha</a>
                    </div>
                    <div class="input-group login-input-group">
                        <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                        <input type="password" class="form-control" id="senha" name="senha" placeholder="Sua chave de acesso" required autocomplete="current-password" autocapitalize="none" autocorrect="off" spellcheck="false">
                        <button type="button" class="btn-toggle-password" id="btn-toggle-senha" title="Mostrar ou ocultar senha" aria-label="Mostrar ou ocultar senha">
                            <i class="fa-solid fa-eye" id="icone-toggle-senha"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-login-submit w-100 d-flex align-items-center justify-content-center gap-2" id="btn-submit-login">
                    <i class="fa-solid fa-arrow-right-to-bracket"></i>
                    <span>Entrar no Painel</span>
                </button>
            </form>
        </div>
    </main>

    <!-- SCRIPT DE INTERATIVIDADE -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const btnToggleSenha = document.getElementById('btn-toggle-senha');
        const inputSenha = document.getElementById('senha');
        const iconeToggle = document.getElementById('icone-toggle-senha');
        const formLogin = document.getElementById('form-admin-login');
        const btnSubmit = document.getElementById('btn-submit-login');

        // Mostrar / Ocultar Senha
        if (btnToggleSenha && inputSenha && iconeToggle) {
            btnToggleSenha.addEventListener('click', function() {
                const isPassword = inputSenha.getAttribute('type') === 'password';
                inputSenha.setAttribute('type', isPassword ? 'text' : 'password');
                iconeToggle.className = isPassword ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
            });
        }

        // Feedback de carregamento ao submeter
        if (formLogin && btnSubmit) {
            formLogin.addEventListener('submit', function() {
                btnSubmit.disabled = true;
                btnSubmit.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>Autenticando...</span>';
            });
        }
    });
    </script>
</body>
</html>
