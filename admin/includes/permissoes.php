<?php
/**
 * Mapa único de módulos, permissões e hierarquia de cargos do painel administrativo.
 */

if (!function_exists('adminIniciarSessao')) {
    function adminIniciarSessao(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}

if (!function_exists('adminModulosRegistro')) {
    function adminModulosRegistro(): array {
        static $registro = null;
        if ($registro !== null) {
            return $registro;
        }
        $todosGestao = ['fundador', 'desenvolvedor', 'diretor', 'coordenador'];
        $diretoria = ['fundador', 'desenvolvedor', 'diretor'];
        $todosCargos = ['fundador', 'desenvolvedor', 'diretor', 'coordenador'];

        $registro = [
            'dashboard' => [
                'label' => 'Dashboard', 'grupo' => 'geral', 'tabela' => null,
                'href' => '/admin/dashboard.php', 'icon' => 'fa-solid fa-chart-pie', 'roles' => $diretoria,
            ],
            'email' => [
                'label' => 'E-Mail', 'grupo' => 'geral', 'tabela' => null,
                'href' => '/admin/email/', 'icon' => 'fa-solid fa-inbox', 'roles' => $todosCargos,
            ],
            'logs' => [
                'label' => 'Logs', 'grupo' => 'geral', 'tabela' => 'admin_logs',
                'href' => '/admin/logs/', 'icon' => 'fa-solid fa-clipboard-list', 'roles' => $diretoria,
            ],
            'usuarios' => [
                'label' => 'Usuários', 'grupo' => 'geral', 'tabela' => 'usuarios',
                'href' => '/admin/usuarios/', 'icon' => 'fa-solid fa-user-shield', 'roles' => $diretoria,
                'campos_concorrencia' => ['id', 'usuario', 'email', 'email_recuperacao', 'senha', 'equipe_id'],
            ],
            'upload' => [
                'label' => 'Upload', 'grupo' => 'geral', 'tabela' => 'site_uploads',
                'href' => '/admin/upload/', 'icon' => 'fa-solid fa-cloud-arrow-up', 'roles' => $todosGestao,
            ],
            'pedidos' => [
                'label' => 'Pedidos', 'grupo' => 'loja', 'tabela' => 'pedidos',
                'href' => '/admin/pedidos/', 'icon' => 'fa-solid fa-receipt', 'roles' => $diretoria,
            ],
            'vips' => [
                'label' => 'Pacotes VIP', 'grupo' => 'loja', 'tabela' => 'vips',
                'href' => '/admin/vips/', 'icon' => 'fa-solid fa-gem', 'roles' => $diretoria,
            ],
            'chaves' => [
                'label' => 'Chaves & Caixas', 'grupo' => 'loja', 'tabela' => 'chaves',
                'href' => '/admin/chaves/', 'icon' => 'fa-solid fa-key', 'roles' => $diretoria,
            ],
            'cupons' => [
                'label' => 'Cupons', 'grupo' => 'loja', 'tabela' => 'cupons',
                'href' => '/admin/cupons/', 'icon' => 'fa-solid fa-tags', 'roles' => $diretoria,
            ],
            'servidores' => [
                'label' => 'Servidores', 'grupo' => 'rede', 'tabela' => 'servidores',
                'href' => '/admin/servidores/', 'icon' => 'fa-solid fa-server', 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'servername', 'nome', 'title', 'icon', 'bg_image', 'descricao', 'features', 'modpackurl', 'ip', 'themecolor', 'enabled'],
            ],
            'modpacks' => [
                'label' => 'Modpacks', 'grupo' => 'rede', 'tabela' => 'modpacks',
                'href' => '/admin/modpacks/', 'icon' => 'fa-solid fa-cubes', 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'nome', 'slug', 'descricao', 'foto', 'banner', 'ativo'],
            ],
            'equipe' => [
                'label' => 'Equipe', 'grupo' => 'rede', 'tabela' => 'equipe',
                'href' => '/admin/equipe/', 'icon' => 'fa-solid fa-users', 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'nick', 'cargo'],
            ],
            'equipe_manage' => [
                'label' => 'Cargos da Equipe', 'grupo' => 'rede', 'tabela' => 'equipe_cargos',
                'sidebar' => false, 'roles' => $diretoria,
                'campos_concorrencia' => ['id', 'nome', 'cor', 'ordem'],
            ],
            'parceiros' => [
                'label' => 'Parceiros', 'grupo' => 'rede', 'tabela' => 'parceiros',
                'href' => '/admin/parceiros/', 'icon' => 'fa-solid fa-handshake', 'roles' => $todosGestao,
            ],
            'wiki' => [
                'label' => 'Wiki & Tutoriais', 'grupo' => 'rede', 'tabela' => 'wiki_artigos',
                'href' => '/admin/wiki/', 'icon' => 'fa-solid fa-book-open', 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'categoria_id', 'titulo', 'slug', 'conteudo', 'autor', 'publicado'],
            ],
            'wiki_categorias' => [
                'label' => 'Wiki Categorias', 'grupo' => 'rede', 'tabela' => 'wiki_categorias',
                'sidebar' => false, 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'servidor_id', 'nome', 'icone', 'ordem'],
            ],
            'noticias' => [
                'label' => 'Novidades', 'grupo' => 'rede', 'tabela' => 'novidades',
                'href' => '/admin/noticias/', 'icon' => 'fa-solid fa-newspaper', 'roles' => $todosGestao,
                'campos_concorrencia' => ['id', 'titulo', 'conteudo', 'category', 'categoria_envio', 'capa', 'autor'],
            ],
            'webhooks' => [
                'label' => 'Webhooks', 'grupo' => 'rede', 'tabela' => 'servidores_webhooks',
                'href' => '/admin/webhooks/', 'icon' => 'fa-brands fa-discord', 'roles' => $todosGestao,
            ],
            'conta' => [
                'label' => 'Minha Conta', 'grupo' => 'sistema', 'tabela' => null,
                'sidebar' => false, 'roles' => $todosCargos,
            ],
            'auth' => [
                'label' => 'Autenticação', 'grupo' => 'sistema', 'tabela' => null,
                'sidebar' => false, 'roles' => [],
            ],
        ];
        return $registro;
    }
}

if (!function_exists('censurarEmail')) {
    function censurarEmail(string $email): string {
        $email = trim($email);
        if ($email === '') {
            return '';
        }
        $pos = strpos($email, '@');
        $local = $pos === false ? $email : substr($email, 0, $pos);
        $dominio = $pos === false ? '' : substr($email, $pos);
        $len = mb_strlen($local, 'UTF-8');
        if ($len <= 1) {
            return $local . '***' . $dominio;
        }
        $primeira = mb_substr($local, 0, 1, 'UTF-8');
        $ultima = mb_substr($local, -1, 1, 'UTF-8');
        return $primeira . '***' . $ultima . $dominio;
    }
}

if (!function_exists('normalizarCargoAdmin')) {
    function normalizarCargoAdmin(?string $cargo): ?string {
        $c = mb_strtolower(trim((string)$cargo), 'UTF-8');
        if ($c === '') {
            return null;
        }
        if (str_contains($c, 'fundad')) {
            return 'fundador';
        }
        if (str_contains($c, 'diretor') || $c === 'diretoria') {
            return 'diretor';
        }
        if (str_contains($c, 'coordena') || str_contains($c, 'design')) {
            return 'coordenador';
        }
        if (str_contains($c, 'desenvolvedor') || str_contains($c, 'developer') || $c === 'dev' || $c === 'devs') {
            return 'desenvolvedor';
        }
        return null;
    }
}

if (!function_exists('usuarioPodeAcessar')) {
    function usuarioPodeAcessar(string $modulo, ?string $cargoNivel): bool {
        if ($cargoNivel === null) {
            return false;
        }
        $mod = adminModulosRegistro()[$modulo] ?? null;
        return $mod !== null && in_array($cargoNivel, $mod['roles'] ?? [], true);
    }
}

if (!function_exists('paginaInicialAdmin')) {
    function paginaInicialAdmin(?string $cargoNivel): string {
        return in_array($cargoNivel, ['fundador', 'desenvolvedor', 'diretor'], true)
            ? '/admin/dashboard.php'
            : '/admin/email/';
    }
}

if (!function_exists('podeCriarUsuarioParaCargo')) {
    function podeCriarUsuarioParaCargo(?string $atorNivel, ?string $alvoNivel): bool {
        if ($alvoNivel === null) {
            return false;
        }
        if (in_array($atorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }
        // Diretoria cria apenas cargos abaixo dela para evitar escalação de privilégio.
        if ($atorNivel === 'diretor') {
            return $alvoNivel === 'coordenador';
        }
        return false;
    }
}

if (!function_exists('podeDeletarUsuario')) {
    function podeDeletarUsuario(?string $atorNivel, int $atorId, ?string $alvoNivel, int $alvoId): bool {
        if ($atorId <= 0 || $alvoId <= 0 || $atorId === $alvoId) {
            return false;
        }
        if (in_array($atorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }
        if ($atorNivel === 'diretor') {
            return !in_array($alvoNivel, ['fundador', 'desenvolvedor', 'diretor'], true);
        }
        return false;
    }
}

if (!function_exists('podeEditarUsuario')) {
    function podeEditarUsuario(?string $atorNivel, int $atorId, ?string $alvoNivel, int $alvoId): bool {
        if ($atorId <= 0 || $alvoId <= 0) {
            return false;
        }
        if (in_array($atorNivel, ['fundador', 'desenvolvedor'], true)) {
            return true;
        }
        if ($atorNivel === 'diretor') {
            return !in_array($alvoNivel, ['fundador', 'desenvolvedor', 'diretor'], true);
        }
        return false;
    }
}

if (!function_exists('coordenadorPodeGerenciarCargo')) {
    function coordenadorPodeGerenciarCargo(?string $atorNivel, ?string $cargoAlvo): bool {
        if (in_array($atorNivel, ['fundador', 'desenvolvedor', 'diretor'], true)) {
            return true;
        }
        if ($atorNivel === 'coordenador') {
            return !in_array(normalizarCargoAdmin($cargoAlvo), ['fundador', 'desenvolvedor', 'diretor'], true);
        }
        return false;
    }
}

if (!function_exists('validarSenhaForte')) {
    function validarSenhaForte(string $senha): ?string {
        if (strlen($senha) < 8) {
            return 'A senha deve ter no mínimo 8 caracteres.';
        }
        if (!preg_match('/[0-9]/', $senha)) {
            return 'A senha deve conter pelo menos 1 número.';
        }
        if (!preg_match('/[^A-Za-z0-9]/', $senha)) {
            return 'A senha deve conter pelo menos 1 caractere especial.';
        }
        return null;
    }
}
