<?php
declare(strict_types=1);
require __DIR__.'/../betalning/lib.php';
require __DIR__.'/lib.php';
require __DIR__.'/multi.php';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
function respond(int $status): never {http_response_code($status);echo '{}';exit;}
if(!in_array($_SERVER['HTTPS']??'',['on','1'],true)||($_SERVER['REQUEST_METHOD']??'')!=='POST')respond(403);
$token=$_SERVER['HTTP_X_WORKTASKER_SIGNING_TOKEN']??'';
if(!is_string($token)||!wt_order_hex($token,64))respond(403);
$size=(int)($_SERVER['CONTENT_LENGTH']??0);
if($size<1||$size>48*1024*1024)respond(413);
try{
    $raw=file_get_contents('php://input',false,null,0,48*1024*1024+1);
    if(!is_string($raw)||strlen($raw)>48*1024*1024)respond(413);
    $report=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    $id=$report['job_uuid']??null;
    if(!wt_sign_id($id))respond(400);
    $home=dirname(__DIR__,2);
    foreach(['test','live'] as $mode){
        $path=$home.'/.worktasker-tellustalk-multi-'.$mode.'.sqlite3';
        if(!is_file($path)||is_link($path))continue;
        $db=wt_multi_db($path);
        $q=$db->prepare('SELECT * FROM multi_jobs WHERE id=? AND callback_hash=?');$q->execute([$id,hash('sha256',$token)]);
        if(!$job=$q->fetch(PDO::FETCH_ASSOC))continue;
        $pdf=wt_multi_complete($job,$report,$token);
        if($pdf!==null){
            $q=$db->prepare('UPDATE multi_jobs SET signed_pdf=? WHERE id=? AND signed_pdf IS NULL');
            $q->bindValue(1,$pdf,PDO::PARAM_LOB);$q->bindValue(2,$id);$q->execute();
        }
        respond(200);
    }
    // A provider callback can race the create response; non-200 requests are retried.
    respond(503);
}catch(Throwable){error_log('WorkTasker signing callback rejected');respond(503);}
