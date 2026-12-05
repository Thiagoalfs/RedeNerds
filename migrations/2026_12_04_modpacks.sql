-- ====================================================================
-- MIGRAÇÃO: Módulo de Modpacks e Versionamento
-- Data: 2026-12-04
-- 1. Cria tabela `modpacks` com slug único, capa, status e contador de downloads.
-- 2. Cria tabela `modpack_versoes` com suporte a upload ou URL externa, SHA-256 e latest.
-- ====================================================================

CREATE TABLE IF NOT EXISTS `modpacks` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `nome` VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    `slug` VARCHAR(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    `descricao` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `foto` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `banner` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `downloads_total` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `criado_por` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_modpacks_slug` (`slug`),
    INDEX `idx_modpacks_ativo` (`ativo`),
    INDEX `idx_modpacks_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `modpack_versoes` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `modpack_id` INT UNSIGNED NOT NULL,
    `versao` VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    `changelog` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `tipo_origem` ENUM('upload', 'url') NOT NULL DEFAULT 'upload',
    `arquivo_path` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `arquivo_url` VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `nome_arquivo` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
    `tamanho_bytes` BIGINT UNSIGNED NULL,
    `sha256` CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `is_latest` TINYINT(1) NOT NULL DEFAULT 0,
    `ativo` TINYINT(1) NOT NULL DEFAULT 1,
    `downloads` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `criado_por` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_modpack_versao` (`modpack_id`, `versao`),
    INDEX `idx_versoes_latest` (`modpack_id`, `ativo`, `is_latest`, `created_at`, `id`),
    CONSTRAINT `fk_modpack_versoes_modpack`
        FOREIGN KEY (`modpack_id`) REFERENCES `modpacks` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
