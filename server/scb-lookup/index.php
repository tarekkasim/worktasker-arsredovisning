<?php
declare(strict_types=1);
ini_set('display_errors','0');
require __DIR__.'/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function reply(int $status,array $body): never {
    http_response_code($status); echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); exit;
}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') reply(405,['error'=>'method']);
$layout=wt_scb_layout(__DIR__);
if ($layout===null) reply(503,['error'=>'unavailable']);
if (($_SERVER['HTTP_ORIGIN']??'')!==$layout['origin']) reply(403,['error'=>'origin']);
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') reply(415,['error'=>'type']);
$raw=file_get_contents('php://input',false,null,0,1025);
if (!is_string($raw)||strlen($raw)>1024) reply(400,['error'=>'input']);
$data=json_decode($raw,true);
$org=is_array($data)&&is_string($data['orgnr']??null)?wt_scb_number($data['orgnr']):null;
if ($org===null) reply(400,['error'=>'orgnr']);
// The API key remains outside every supported document root.
$private=$layout['private'];
$keyFile=$private.'/.worktasker-scb-api-key';
if (!is_file($keyFile)||!is_readable($keyFile)||is_link($keyFile)) reply(503,['error'=>'unavailable']);
$key=trim((string)file_get_contents($keyFile,false,null,0,256));
if (!preg_match('/^[A-Za-z0-9-]{20,128}$/D',$key)) reply(503,['error'=>'unavailable']);
$caller=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'unknown',$key);
try {
    if (!wt_scb_limit($private.'/.worktasker-scb-rate.json',$caller,microtime(true))) reply(429,['error'=>'rate']);
    [$status,$name]=wt_scb_request($key,$org);
    if ($status===200) reply(200,['namn'=>$name]);
    reply($status,['error'=>$status===404?'not_found':($status===429?'rate':'unavailable')]);
} catch (Throwable $e) { reply(503,['error'=>'unavailable']); }
