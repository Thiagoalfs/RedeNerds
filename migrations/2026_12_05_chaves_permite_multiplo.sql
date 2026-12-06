-- ====================================================================
-- MIGRAÇÃO: COLUNA permite_multiplo EM chaves
-- Data: 2026-12-05
-- Permite definir por pacote de chaves/caixas se é possível comprar
-- mais de uma unidade por vez no checkout da loja.
-- ====================================================================

SET @sql := IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chaves' AND COLUMN_NAME = 'permite_multiplo') = 0,
  'ALTER TABLE `chaves` ADD COLUMN `permite_multiplo` TINYINT(1) NOT NULL DEFAULT 1 AFTER `destaque`',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
