CREATE TABLE IF NOT EXISTS webmail_configuracoes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NOT NULL UNIQUE,
    nome_exibicao VARCHAR(120) NULL,
    assinatura MEDIUMTEXT NULL,
    assinatura_tipo VARCHAR(16) NOT NULL DEFAULT 'texto',
    assinatura_em_respostas TINYINT(1) NOT NULL DEFAULT 1,
    mensagens_por_pagina TINYINT UNSIGNED NOT NULL DEFAULT 25,
    carregar_imagens_externas TINYINT(1) NOT NULL DEFAULT 0,
    densidade VARCHAR(16) NOT NULL DEFAULT 'normal',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
