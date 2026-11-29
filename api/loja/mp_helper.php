<?php
/**
 * mp_helper.php
 * Cliente HTTP compartilhado para chamadas à API do Mercado Pago.
 */

declare(strict_types=1);

/**
 * Executa uma requisição HTTP JSON à API do Mercado Pago.
 *
 * @return array{ok:bool,http_code:int,data:?array,curl_error:string}
 */
function mpRequisicao(
    string $method,
    string $endpoint,
    string $token,
    ?array $payload = null,
    array $extraHeaders = [],
    int $timeout = 15
): array {
    $url = str_starts_with($endpoint, 'https://')
        ? $endpoint
        : 'https://api.mercadopago.com' . $endpoint;

    $headers = array_merge(["Authorization: Bearer {$token}"], $extraHeaders);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
    ];

    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
    } elseif ($method !== 'GET') {
        $opts[CURLOPT_CUSTOMREQUEST] = $method;
    }

    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
    }

    $opts[CURLOPT_HTTPHEADER] = $headers;

    $ch = curl_init($url);
    curl_setopt_array($ch, $opts);
    $response = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    if (PHP_VERSION_ID < 80500) {
        @curl_close($ch);
    }

    $data = (is_string($response) && $response !== '') ? json_decode($response, true) : null;

    return [
        'ok'         => ($curlError === '' && $httpCode >= 200 && $httpCode < 300),
        'http_code'  => $httpCode,
        'data'       => is_array($data) ? $data : null,
        'curl_error' => $curlError,
    ];
}

/**
 * Busca pagamentos no Mercado Pago por external_reference (txid), do mais recente ao mais antigo.
 */
function mpBuscarPagamentoPorRef(string $token, string $txid, int $timeout = 8): array {
    $res = mpRequisicao(
        'GET',
        '/v1/payments/search?external_reference=' . urlencode($txid) . '&sort=date_created&criteria=desc',
        $token,
        null,
        [],
        $timeout
    );
    if (!$res['ok'] || !is_array($res['data'])) {
        return [];
    }
    return is_array($res['data']['results'] ?? null) ? $res['data']['results'] : [];
}

/**
 * Extrai mensagem de erro legível da resposta do Mercado Pago.
 */
function mpExtrairErro(?array $mpData, string $fallback): string {
    $msg = $mpData['message'] ?? ($mpData['error'] ?? $fallback);
    if (isset($mpData['cause']) && is_array($mpData['cause']) && !empty($mpData['cause'][0]['description'])) {
        $msg .= ' (' . $mpData['cause'][0]['description'] . ')';
    }
    return (string)$msg;
}
