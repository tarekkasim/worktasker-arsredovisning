<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/lib.php';
require_once __DIR__.'/history-lib.php';
require_once __DIR__.'/company-lib.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function wt_bv_reply(int $status,array $body): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    exit;
}
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wt_bv_reply(405,['error'=>'method']);
$layout=wt_scb_layout(__DIR__);
if ($layout===null) wt_bv_reply(503,['error'=>'unavailable']);
if (($_SERVER['HTTP_ORIGIN']??'')!==$layout['origin']) wt_bv_reply(403,['error'=>'origin']);
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') wt_bv_reply(415,['error'=>'type']);
$raw=file_get_contents('php://input',false,null,0,2049);
if (!is_string($raw)||strlen($raw)>2048) wt_bv_reply(400,['error'=>'input']);
$data=json_decode($raw,true);
$org=is_array($data)&&is_string($data['orgnr']??null)?wt_scb_number($data['orgnr']):null;
if ($org===null) wt_bv_reply(400,['error'=>'input']);
$environment=$layout['origin']==='https://arsredovisning.worktasker.se' &&
    basename(dirname(__DIR__))!=='betalning-preview'?'live':'test';
$private=$layout['private'];
try {
    if (!wt_scb_limit($private.'/.worktasker-bv-history-rate-'.$environment.'.json','global',microtime(true)))
        wt_bv_reply(429,['error'=>'rate']);
    [$status,$token]=wt_bv_history_token($private,$environment);
    if ($status!==200) wt_bv_reply($status,['error'=>'unavailable']);
    $endpoint=wt_bv_endpoints($environment);
    [$status,$data]=wt_bv_post($endpoint['org'],[
        'Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token,
    ],json_encode(['identitetsbeteckning'=>$org],JSON_THROW_ON_ERROR));
    if ($status===429) wt_bv_reply(429,['error'=>'rate']);
    // Organisation and filing datasets can have different coverage, especially in test.
    // Never use an unrelated name; return independently verified documents even if
    // the organisation service can't provide this organisation's metadata.
    $company=$status===200&&is_array($data)?wt_bv_company_parse($data,$org):null;
    [$status,$docs]=wt_bv_document_list($environment,$token,$org);
    if ($company===null && $status!==200 && $status!==404)
        wt_bv_reply($status===429?429:503,['error'=>'unavailable']);
    $company??=['orgnr'=>$org,'source'=>'bolagsverket','name'=>null];
    // Null means the document service failed, not that there are no reports.
    $company['documents']=$status===200?$docs:($status===404?[]:null);
    wt_bv_reply(200,$company);
} catch(Throwable $e) { wt_bv_reply(503,['error'=>'unavailable']); }
