<?php
/**
 * criar_checkout_internacional.php
 * Endpoint desativado: Mercado Pago Checkout Pro no Brasil ainda exige CPF/documento local.
 */

declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);

header("Content-Type: application/json; charset=utf-8");

require_once __DIR__ . "/config_loja.php";
aplicarCorsLoja();

require_once __DIR__ . "/../bootstrap.php";
apiTratarPreflight();

apiResponderJson([
    "erro" => "Pagamento internacional via Checkout Pro desativado."
], 410);
