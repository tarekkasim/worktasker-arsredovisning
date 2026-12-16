<?php
declare(strict_types=1);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $status, array $result): never {
    http_response_code($status);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}
function unavailable(): never { respond(503, ['status' => 'unavailable']); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') respond(405, ['status'=>'unavailable']);
if (!in_array($_SERVER['HTTP_ORIGIN'] ?? '', ['https://arsredovisning.worktasker.se', 'https://test-arsredovisning.worktasker.se'], true)) respond(403, ['status'=>'unavailable']);
// Private deployment must explicitly enable this offline verification worker.
if (getenv('WORKTASKER_SIGN_VERIFY_ENABLED') !== '1' || !function_exists('proc_open')) unavailable();
$python = getenv('WORKTASKER_SIGN_VERIFY_PYTHON');
$script = getenv('WORKTASKER_SIGN_VERIFY_SCRIPT');
$rateDir = getenv('WORKTASKER_SIGN_VERIFY_RATE_DIR');
$rateKey = getenv('WORKTASKER_SIGN_VERIFY_RATE_KEY');
if (!$python || !$script || !$rateDir || !$rateKey || strlen($rateKey) < 32 || !is_executable($python) || !is_readable($script) || !is_dir($rateDir)) unavailable();
// Use a single bounded state file under a private directory. No customer data or raw IPs.
function rateLimit(string $dir, string $key): bool {
    $f = @fopen($dir . '/free-signing-rate.json', 'c+');
    if (!$f || !flock($f, LOCK_EX)) { if ($f) fclose($f); return false; }
    try {
        $now = time();
        $data = json_decode(stream_get_contents($f, 262145) ?: '{}', true);
        if (!is_array($data)) return false;
        $data = array_filter($data, static fn($entry) => is_array($entry) && ($entry['until'] ?? 0) > $now);
        $id = hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown', $key);
        $global = $data['global'] ?? ['until'=>$now+60,'count'=>0];
        $local = $data[$id] ?? ['until'=>$now+60,'count'=>0];
        if ($global['count'] >= 12 || $local['count'] >= 3) return false;
        $global['count']++; $local['count']++;
        $data['global']=$global; $data[$id]=$local;
        rewind($f); ftruncate($f,0); fwrite($f,json_encode($data,JSON_THROW_ON_ERROR)); fflush($f);
        return true;
    } finally { flock($f,LOCK_UN); fclose($f); }
}
$hash = $_POST['original_sha256'] ?? '';
$file = $_FILES['pdf'] ?? null;
if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D',$hash) || !is_array($file) || ($file['error'] ?? null)!==UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name']) || !is_int($file['size'] ?? null) || $file['size']<10 || $file['size']>30*1024*1024) respond(400,['status'=>'not_validated']);
if (!rateLimit($rateDir, $rateKey)) respond(429,['status'=>'unavailable']);
// Only execute the administrator-configured paths, with no shell or file names from the customer.
$pipes=[];
$proc=@proc_open([$python,$script,$file['tmp_name'],$hash],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes,null,['PATH'=>'/usr/bin:/bin','LANG'=>'C','PYTHONNOUSERSITE'=>'1']);
if (!is_resource($proc)) unavailable();
stream_set_blocking($pipes[1],false); $out=''; $deadline=microtime(true)+45;
try {
    while (microtime(true)<$deadline && !feof($pipes[1])) {
        $out .= fread($pipes[1],4096);
        if(strlen($out)>8192) break;
        usleep(20000);
    }
    if (!feof($pipes[1]) || strlen($out)>8192) { proc_terminate($proc,9); unavailable(); }
    $result=json_decode($out,true);
    if (!is_array($result) || !in_array($result['status']??'', ['integrity_checked','not_validated'], true)) unavailable();
} finally { fclose($pipes[1]); proc_close($proc); }
respond(200,$result);
