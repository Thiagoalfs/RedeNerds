<?php

$todosCargos = ['fundador', 'desenvolvedor', 'diretor', 'coordenador'];
$diretoria = ['fundador', 'desenvolvedor', 'diretor'];

return [
    'site_url' => rtrim((string) env('SITE_URL', 'https://redenerds.com.br'), '/'),

    'directadmin' => [
        'url' => rtrim(trim((string) env('DA_URL', '')), '/'),
        'user' => trim((string) env('DA_USER', '')),
        'key' => (string) env('DA_KEY', ''),
        'domain' => mb_strtolower(trim((string) env('DA_DOMAIN', 'redenerds.com.br')), 'UTF-8'),
    ],

    'webmail' => [
        'imap_host' => trim((string) env('IMAP_HOST', env('SMTP_HOST', ''))),
        'imap_port' => (int) env('IMAP_PORT', 993),
        'imap_encryption' => strtolower(trim((string) env('IMAP_ENCRYPTION', 'ssl'))),
        'imap_validate_cert' => filter_var(env('IMAP_VALIDATE_CERT', true), FILTER_VALIDATE_BOOLEAN),
        'smtp_host' => trim((string) env('SMTP_HOST', env('MAIL_HOST', ''))),
        'smtp_port' => (int) env('SMTP_PORT', env('MAIL_PORT', 465)),
        'smtp_encryption' => strtolower(trim((string) env('SMTP_ENCRYPTION', ((int) env('SMTP_PORT', 465) === 465 ? 'ssl' : 'tls')))),
        'timeout' => (int) env('WEBMAIL_TIMEOUT', 12),
        'max_attachment_mb' => 20,
    ],

    'discord' => [
        'timeout' => (int) env('DISCORD_WEBHOOK_TIMEOUT', 10),
        'connect_timeout' => (int) env('DISCORD_WEBHOOK_CONNECT_TIMEOUT', 5),
        'embed_color' => 3447003,
        'user_agent' => 'DiscordBot (Rede Nerd, 1.0)',
    ],

    'auth' => [
        'max_login_attempts' => 3,
        'lockout_minutes' => 15,
    ],

    /*
    |--------------------------------------------------------------------------
    | Registro único de módulos e permissões (equivalente a adminModulosRegistro)
    |--------------------------------------------------------------------------
    */
    'modules' => [
        'dashboard' => [
            'label' => 'Dashboard',
            'grupo' => 'geral',
            'tabela' => null,
            'href' => '/admin/dashboard',
            'icon' => 'fa-solid fa-chart-pie',
            'roles' => $diretoria,
        ],
        'email' => [
            'label' => 'E-Mail',
            'grupo' => 'geral',
            'tabela' => null,
            'href' => '/admin/email',
            'icon' => 'fa-solid fa-inbox',
            'roles' => $todosCargos,
        ],
        'logs' => [
            'label' => 'Logs',
            'grupo' => 'geral',
            'tabela' => 'admin_logs',
            'href' => '/admin/logs',
            'icon' => 'fa-solid fa-clipboard-list',
            'roles' => $diretoria,
        ],
        'usuarios' => [
            'label' => 'Usuários',
            'grupo' => 'geral',
            'tabela' => 'usuarios',
            'href' => '/admin/usuarios',
            'icon' => 'fa-solid fa-user-shield',
            'roles' => $diretoria,
            'campos_concorrencia' => ['id', 'usuario', 'email', 'email_recuperacao', 'senha', 'equipe_id'],
        ],
        'upload' => [
            'label' => 'Upload',
            'grupo' => 'geral',
            'tabela' => 'site_uploads',
            'href' => '/admin/upload',
            'icon' => 'fa-solid fa-cloud-arrow-up',
            'roles' => $todosCargos,
        ],
        'pedidos' => [
            'label' => 'Pedidos',
            'grupo' => 'loja',
            'tabela' => 'pedidos',
            'href' => '/admin/pedidos',
            'icon' => 'fa-solid fa-receipt',
            'roles' => $diretoria,
        ],
        'vips' => [
            'label' => 'VIPs',
            'grupo' => 'loja',
            'tabela' => 'vips',
            'href' => '/admin/vips',
            'icon' => 'fa-solid fa-gem',
            'roles' => $diretoria,
        ],
        'chaves' => [
            'label' => 'Pacotes',
            'grupo' => 'loja',
            'tabela' => 'chaves',
            'href' => '/admin/chaves',
            'icon' => 'fa-solid fa-key',
            'roles' => $diretoria,
        ],
        'cupons' => [
            'label' => 'Cupons',
            'grupo' => 'loja',
            'tabela' => 'cupons',
            'href' => '/admin/cupons',
            'icon' => 'fa-solid fa-tags',
            'roles' => $diretoria,
        ],
        'servidores' => [
            'label' => 'Servidores',
            'grupo' => 'rede',
            'tabela' => 'servidores',
            'href' => '/admin/servidores',
            'icon' => 'fa-solid fa-server',
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'servername', 'nome', 'title', 'icon', 'bg_image', 'descricao', 'features', 'modpackurl', 'ip', 'themecolor', 'enabled'],
        ],
        'modpacks' => [
            'label' => 'Modpacks',
            'grupo' => 'rede',
            'tabela' => 'modpacks',
            'href' => '/admin/modpacks',
            'icon' => 'fa-solid fa-cubes',
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'nome', 'slug', 'descricao', 'foto', 'banner', 'ativo'],
        ],
        'equipe' => [
            'label' => 'Equipe',
            'grupo' => 'rede',
            'tabela' => 'equipe',
            'href' => '/admin/equipe',
            'icon' => 'fa-solid fa-users',
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'nick', 'cargo'],
        ],
        'equipe_manage' => [
            'label' => 'Cargos da Equipe',
            'grupo' => 'rede',
            'tabela' => 'equipe_cargos',
            'sidebar' => false,
            'roles' => $diretoria,
            'campos_concorrencia' => ['id', 'nome', 'cor', 'ordem'],
        ],
        'parceiros' => [
            'label' => 'Parceiros',
            'grupo' => 'rede',
            'tabela' => 'parceiros',
            'href' => '/admin/parceiros',
            'icon' => 'fa-solid fa-handshake',
            'roles' => $todosCargos,
        ],
        'wiki' => [
            'label' => 'Wiki & Tutoriais',
            'grupo' => 'rede',
            'tabela' => 'wiki_artigos',
            'href' => '/admin/wiki',
            'icon' => 'fa-solid fa-book-open',
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'categoria_id', 'titulo', 'slug', 'conteudo', 'autor', 'publicado'],
        ],
        'wiki_categorias' => [
            'label' => 'Wiki Categorias',
            'grupo' => 'rede',
            'tabela' => 'wiki_categorias',
            'sidebar' => false,
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'servidor_id', 'nome', 'icone', 'ordem'],
        ],
        'noticias' => [
            'label' => 'Novidades',
            'grupo' => 'rede',
            'tabela' => 'novidades',
            'href' => '/admin/noticias',
            'icon' => 'fa-solid fa-newspaper',
            'roles' => $todosCargos,
            'campos_concorrencia' => ['id', 'titulo', 'conteudo', 'category', 'categoria_envio', 'capa', 'autor'],
        ],
        'webhooks' => [
            'label' => 'Webhooks',
            'grupo' => 'rede',
            'tabela' => 'servidores_webhooks',
            'href' => '/admin/webhooks',
            'icon' => 'fa-brands fa-discord',
            'roles' => $todosCargos,
        ],
        'conta' => [
            'label' => 'Minha Conta',
            'grupo' => 'sistema',
            'tabela' => null,
            'sidebar' => false,
            'roles' => $todosCargos,
        ],
        'auth' => [
            'label' => 'Autenticação',
            'grupo' => 'sistema',
            'tabela' => null,
            'sidebar' => false,
            'roles' => [],
        ],
    ],
];
