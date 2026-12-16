<?php
declare(strict_types=1);
// Server-side, same-origin lookup. Never return the SCB credential or upstream response.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function reply(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    reply(405, ['error' => 'method']);
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($host === '' || $origin !== 'https://' . $host) {
    reply(403, ['error' => 'origin']);
}
if (strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0 ||
    (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024) {
    reply(400, ['error' => 'invalid_request']);
}
$data = json_decode((string)file_get_contents('php://input', false, null, 0, 1024), true);
$nr = is_array($data) && is_string($data['orgnr'] ?? null)
    ? str_replace('-', '', $data['orgnr']) : '';
// Only juridical entities (not personal numbers).
if (!preg_match('/^\d{2}[2-9]\d{7}$/D', $nr)) {
    reply(400, ['error' => 'invalid_orgnr']);
}
$sum = 0;
for ($i = 0; $i < 10; $i++) {
    $value = (int)$nr[$i] * ($i % 2 === 0 ? 2 : 1);
    $sum += $value > 9 ? $value - 9 : $value;
}
if ($sum % 10 !== 0) reply(400, ['error' => 'invalid_orgnr']);

$root = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($root === false) reply(503, ['error' => 'unavailable']);
$privatePath = dirname($root) . '/.worktasker-scb';
$keyFile = $privatePath . '/api-key';
$key = is_readable($keyFile) ? trim((string)file_get_contents($keyFile)) : '';
if ($key === '' || preg_match('/[\r\n]/', $key) || !function_exists('curl_init')) {
    reply(503, ['error' => 'unavailable']);
}
// A cross-process lock, outside the document root, limits calls to SCB
// to one at a time and at most one start per second across both site variants.
$lock = @fopen($privatePath . '/lookup.lock', 'c+');
if ($lock === false) reply(503, ['error' => 'unavailable']);
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    fclose($lock);
    reply(429, ['error' => 'rate_limit']);
}
$last = (float)stream_get_contents($lock);
if (microtime(true) - $last < 1) {
    flock($lock, LOCK_UN);
    fclose($lock);
    header('Retry-After: 1');
    reply(429, ['error' => 'rate_limit']);
}
ftruncate($lock, 0);
rewind($lock);
fwrite($lock, (string)microtime(true));
fflush($lock);

$ch = curl_init('https://apiafr.scb.se/v1/juridiskaenheter/16' . $nr . '/full');
curl_setopt_array($ch, [
    CURLOPT_HTTPHEADER => ['X-API-Key: ' . $key, 'Accept: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);
$result = curl_exec($ch);
$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
flock($lock, LOCK_UN);
fclose($lock);
if ($status === 404) reply(404, ['error' => 'not_found']);
if ($status === 429) reply(429, ['error' => 'rate_limit']);
if ($status !== 200 || !is_string($result)) reply(503, ['error' => 'unavailable']);
$company = json_decode($result, true);
if (!is_array($company) || ($company['peOrgNr'] ?? null) !== '16' . $nr ||
    !is_string($company['namn'] ?? null) || trim($company['namn']) === '') {
    reply(503, ['error' => 'unavailable']);
}
// Annual-report model currently stores only company name and registration number.
reply(200, ['orgnr' => $nr, 'foretagsnamn' => trim($company['namn']), 'source' => 'SCB']);
