-- ====================================================================
-- MIGRAÇÃO: COLUNA imagem_kit EM vips
-- Data: 2026-12-06
-- Armazena a imagem de prévia dos kits (Diário, Semanal e Mensal)
-- exibida no ícone de informação ("i") da linha fixa de kit na loja.
-- ====================================================================

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vips' AND COLUMN_NAME = 'imagem_kit') = 0,
  'ALTER TABLE `vips` ADD COLUMN `imagem_kit` VARCHAR(500) NULL DEFAULT NULL AFTER `cor_string`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
