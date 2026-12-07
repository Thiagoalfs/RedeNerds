-- ====================================================================
-- MIGRAÇÃO: CATEGORIAS DE PACOTES DE CHAVES/CAIXAS
-- Data: 2026-12-07
-- Cria tabela `categorias_pacotes` e coluna `categoria_id` em `chaves`.
-- ====================================================================

CREATE TABLE IF NOT EXISTS `categorias_pacotes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `nome` VARCHAR(60) NOT NULL,
  `slug` VARCHAR(80) NOT NULL UNIQUE,
  `icone` VARCHAR(60) NOT NULL DEFAULT 'fa-solid fa-box-open',
  `ordem` INT NOT NULL DEFAULT 0,
  `ativo` TINYINT(1) NOT NULL DEFAULT 1,
  `criado_em` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @sql_col := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves' AND COLUMN_NAME = 'categoria_id') = 0,
  'ALTER TABLE `chaves` ADD COLUMN `categoria_id` INT NULL DEFAULT NULL AFTER `servidor`',
  'SELECT 1'
);
PREPARE stmt_col FROM @sql_col; EXECUTE stmt_col; DEALLOCATE PREPARE stmt_col;

SET @sql_idx := IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves' AND INDEX_NAME = 'idx_chaves_categoria') = 0,
  'ALTER TABLE `chaves` ADD INDEX `idx_chaves_categoria` (`categoria_id`)',
  'SELECT 1'
);
PREPARE stmt_idx FROM @sql_idx; EXECUTE stmt_idx; DEALLOCATE PREPARE stmt_idx;
