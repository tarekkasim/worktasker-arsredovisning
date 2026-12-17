<?php
declare(strict_types=1);
function wt_stripe_request(string $key, string $method, string $path, array $params = [], string $idempotency = ''): array {
    if (!preg_match('/^(sk|rk)_test_[A-Za-z0-9_]+$/D', $key) || !in_array($method, ['GET','POST'], true) || !preg_match('~^/v1/checkout/sessions(?:/cs_test_[A-Za-z0-9_]+)?$~D', $path)) throw new RuntimeException('Test mode only');
    $ch = curl_init('https://api.stripe.com'.$path);
    $headers = ['Authorization: Bearer '.$key, 'Content-Type: application/x-www-form-urlencoded'];
    if ($idempotency !== '') $headers[] = 'Idempotency-Key: '.$idempotency;
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    if ($method === 'POST') curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params, '', '&', PHP_QUERY_RFC3986)]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($raw) || $status < 200 || $status >= 300) throw new RuntimeException('Stripe API error');
    $result = json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($result)) throw new RuntimeException('Invalid Stripe response');
    return $result;
}
function wt_paid_test_session(array $s, string $id, string $reference): bool {
    return ($s['id'] ?? null) === $id
        && str_starts_with($id,'cs_test_')
        && ($s['client_reference_id'] ?? null) === $reference
        && ($s['livemode'] ?? null) === false
        && ($s['mode'] ?? null) === 'payment'
        && ($s['status'] ?? null) === 'complete'
        && ($s['payment_status'] ?? null) === 'paid'
        && ($s['amount_total'] ?? null) === 124875
        && ($s['currency'] ?? null) === 'sek';
}
