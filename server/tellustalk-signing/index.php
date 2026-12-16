<?php
declare(strict_types=1);
require __DIR__.'/../betalning/lib.php';
require __DIR__.'/lib.php';
require __DIR__.'/multi.php';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
function reply(array $data,int $status=200): never {http_response_code($status);echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;}
if(!in_array($_SERVER['HTTPS']??'',['on','1'],true))reply(['error'=>'HTTPS required'],403);
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')reply(['error'=>'Method not allowed'],405);
if(($_SERVER['HTTP_ORIGIN']??'')!==WT_ORDER_ORIGIN||!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))reply(['error'=>'Origin rejected'],403);
$home=dirname(__DIR__,2);
function private_config(string $file): array {
    if(!is_readable($file)||is_link($file))throw new RuntimeException('Config unavailable');
    $data=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new RuntimeException('Config unavailable');
    return $data;
}
try{
    $size=(int)($_SERVER['CONTENT_LENGTH']??0);
    if($size<1||$size>12*1024*1024)reply(['error'=>'Invalid body'],413);
    $raw=file_get_contents('php://input',false,null,0,12*1024*1024+1);
    if(!is_string($raw)||strlen($raw)>12*1024*1024)reply(['error'=>'Invalid body'],413);
    $body=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($body))reply(['error'=>'Invalid request'],400);
    $cfg=private_config($home.'/.worktasker-stripe-orders.json');
    $mode=$cfg['mode']??'';$key=$cfg['key']??'';
    if(!in_array($mode,['test','live'],true)||($body['mode']??null)!==$mode||($cfg['enabled']??false)!==true
        ||!is_string($key)||!preg_match('/^(rk|sk)_'.preg_quote($mode,'/').'_[A-Za-z0-9_]+$/D',$key)
        ||($mode==='live'&&($cfg['live_review_complete']??false)!==true))reply(['error'=>'Signing unavailable'],503);
    $sign=private_config($home.'/.worktasker-tellustalk-'.$mode.'.json');
    if(($sign['enabled']??false)!==true||($mode==='live'&&($sign['live_review_complete']??false)!==true))reply(['error'=>'Signing unavailable'],503);
    if($mode==='test'&&!wt_order_test_access($body['test_access']??null,$cfg['test_access_hash']??null))reply(['error'=>'Test access required'],403);
    $token=$body['token']??'';$report=$body['report_hash']??'';$id=$body['order_id']??'';
    if(!is_string($token)||!is_string($report)||!is_string($id)||!wt_order_hex($id,32))reply(['error'=>'Order not found'],404);
    $orders=wt_order_db($home.'/.worktasker-stripe-orders-'.$mode.'.sqlite3');
    $order=wt_order_by($orders,'id',$id);
    if(!$order||!wt_order_authorized($order,$token,$report,$mode))reply(['error'=>'Order not found'],404);
    $order=wt_order_reconcile($orders,$order,$key,$mode);
    if($order['status']!=='paid')reply(['error'=>'Paid order required'],403);
    $db=wt_sign_db($home.'/.worktasker-tellustalk-'.$mode.'.sqlite3');
    $provider=static fn(string $action,array $payload): array=>wt_sign_call($sign,$action,$payload);
    $action=$body['action']??'';
    if($action==='create_multi'){
        if(($sign['multi_enabled']??false)!==true)reply(['error'=>'Multi signing unavailable'],503);
        if(!is_string($body['pdf']??null)||!is_array($body['people']??null)||!is_string($body['request_id']??null))reply(['error'=>'Invalid request'],400);
        $multi=wt_multi_db($home.'/.worktasker-tellustalk-multi-'.$mode.'.sqlite3');
        try{reply(wt_multi_start($multi,$id,$body['request_id'],$body['pdf'],$body['people'],$provider));}
        catch(InvalidArgumentException){reply(['error'=>'Invalid PDF or signers'],400);}
    }
    if($action==='create'){
        if(!is_string($body['pdf']??null))reply(['error'=>'PDF required'],400);
        try{$payload=wt_sign_payload($body['pdf'],$mode);}catch(InvalidArgumentException){reply(['error'=>'Invalid PDF'],400);}
        reply(wt_sign_start($db,$id,$payload,$provider));
    }
    if(!in_array($action,['status','download'],true))reply(['error'=>'Invalid action'],400);
    $job=$body['job_uuid']??null;
    if(!wt_sign_id($job))reply(['error'=>'Job not found'],404);
    $multiPath=$home.'/.worktasker-tellustalk-multi-'.$mode.'.sqlite3';
    if(is_file($multiPath)&&!is_link($multiPath)){
        $multi=wt_multi_db($multiPath);
        $result=wt_multi_result($multi,$job,$id,$action==='download');
        if($result!==null)reply($result);
    }
    if(!wt_sign_job($db,$job,$id))reply(['error'=>'Job not found'],404);
    $data=$provider('get',['job_uuid'=>$job,'include_signed_files'=>$action==='download'?'true':'false']);
    reply(wt_sign_result($job,$data,$action==='download'));
}catch(Throwable){error_log('WorkTasker signing operation failed');reply(['error'=>'Signing temporarily unavailable'],503);}
