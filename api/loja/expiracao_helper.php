<?php
/**
 * expiracao_helper.php
 * Constantes de janela de expiração e helper para expirar pedidos pendentes em lote.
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

if (!function_exists('expirarPedidosPendentes')) {
    /**
     * Marca como 'expirado' os pedidos 'pendente' que excederam o tempo limite:
     * - 15 minutos (900s) para PIX e demais métodos
     * - 2 horas (7200s) para checkout_pro
     */
    function expirarPedidosPendentes(
        PDO $pdo,
        int $limitePadraoSeg = LOJA_EXPIRACAO_PADRAO_SEG,
        int $limiteCheckoutProSeg = LOJA_EXPIRACAO_CHECKOUT_PRO_SEG
    ): int {
        $sql = "
            UPDATE pedidos
            SET status = 'expirado'
            WHERE status = 'pendente'
              AND (
                (LOWER(COALESCE(metodo_pagamento, 'pix')) = 'checkout_pro' AND TIMESTAMPDIFF(SECOND, criado_em, NOW()) >= :lim_cp)
                OR
                (LOWER(COALESCE(metodo_pagamento, 'pix')) <> 'checkout_pro' AND TIMESTAMPDIFF(SECOND, criado_em, NOW()) >= :lim_padrao)
              )
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':lim_cp' => $limiteCheckoutProSeg,
            ':lim_padrao' => $limitePadraoSeg,
        ]);
        return $stmt->rowCount();
    }
}
