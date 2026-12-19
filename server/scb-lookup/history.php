<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once __DIR__.'/lib.php';
require_once __DIR__.'/history-lib.php';
require_once __DIR__.'/comparison-lib.php';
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
$action=is_array($data)?($data['action']??null):null;
$id=is_array($data)?($data['id']??null):null;
$start=is_array($data)?($data['start']??null):null;
$end=is_array($data)?($data['end']??null):null;
$currency=is_array($data)?($data['currency']??null):null;
if ($org===null || !in_array($action,['list','download','compare'],true) ||
    ($action!=='list' && !wt_bv_document_id($id)) ||
    ($action==='compare' && (!wt_bv_date($start)||!wt_bv_date($end)||$start>$end||!in_array($currency,['SEK','EUR'],true)))) wt_bv_reply(400,['error'=>'input']);
// Preview under the production host never gets live keys.
$environment=$layout['origin']==='https://arsredovisning.worktasker.se' &&
    basename(dirname(__DIR__))!=='betalning-preview' ? 'live' : 'test';
$private=$layout['private'];
try {
    // At most ten browser requests/minute globally per environment: each may
    // cause three upstream requests, comfortably below the API's 60/minute.
    if (!wt_scb_limit($private.'/.worktasker-bv-history-rate-'.$environment.'.json','global',microtime(true)))
        wt_bv_reply(429,['error'=>'rate']);
    [$status,$token]=wt_bv_history_token($private,$environment);
    if ($status!==200) wt_bv_reply($status,['error'=>$status===429?'rate':'unavailable']);
    [$status,$docs]=wt_bv_document_list($environment,$token,$org);
    if ($status===404) {if ($action==='list') wt_bv_reply(200,['documents'=>[]]); wt_bv_reply(404,['error'=>'not_found']);}
    if ($status!==200) wt_bv_reply($status,['error'=>$status===429?'rate':'unavailable']);
    if ($action==='list') wt_bv_reply(200,['documents'=>$docs]);
    $selected=null;
    foreach ($docs as $doc) if ($doc['id']===$id) { $selected=$doc; break; }
    if ($selected===null) wt_bv_reply(404,['error'=>'not_found']);
    if ($action==='compare' && $selected['periodEnd']!==$end) wt_bv_reply(422,['error'=>'period']);
    [$status,$archive]=wt_bv_document_download($environment,$token,$id);
    if ($status!==200) wt_bv_reply($status,['error'=>$status===429?'rate':($status===404?'not_found':'unavailable')]);
    if ($action==='compare') {
        $data=wt_bv_comparison_zip($archive,$private,$org,$start,$end,$currency,true);
        if ($data===null) wt_bv_reply(422,['error'=>'unsupported_document']);
        wt_bv_reply(200,['orgnr'=>$org,'start'=>$start,'end'=>$end,'currency'=>$currency,
            'documentId'=>$id,'registered'=>$selected['registered'],'framework'=>$data['framework']??'K2','values'=>(object)$data['values'],'checks'=>(object)$data['checks'],'texts'=>(object)$data['texts']]);
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="arsredovisning-'.$org.'-'.$selected['periodEnd'].'.zip"');
    header('Content-Length: '.strlen($archive));
    echo $archive;
} catch (Throwable $e) { wt_bv_reply(503,['error'=>'unavailable']); }
