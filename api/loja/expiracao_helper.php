<?php
/**
 * expiracao_helper.php
 * Constantes de janela de expiração de pedidos da loja.
 */

if (!defined('LOJA_EXPIRACAO_PADRAO_SEG')) {
    define('LOJA_EXPIRACAO_PADRAO_SEG', 900); // 15 minutos (PIX e cartão)
}
if (!defined('LOJA_EXPIRACAO_CHECKOUT_PRO_SEG')) {
    define('LOJA_EXPIRACAO_CHECKOUT_PRO_SEG', 7200); // 2 horas (Checkout Pro Internacional)
}
if (!defined('LOJA_EXPIRACAO_PIX_MP_MIN')) {
    define('LOJA_EXPIRACAO_PIX_MP_MIN', 30); // Mínimo de 30 minutos exigido pela API do Mercado Pago
}
