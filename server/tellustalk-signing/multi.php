<?php
declare(strict_types=1);
// EBOX uses asynchronous reporting. A per-job, random callback credential plus
// the provider job key binds the report to the exact authorized job.
function wt_multi_members(array $people): array {
    if(!array_is_list($people)||count($people)<2||count($people)>20)throw new InvalidArgumentException('Invalid members');
    $members=[];$emails=[];$pnrs=[];
    foreach($people as $person){
        if(!is_array($person))throw new InvalidArgumentException('Invalid member');
        $name=$person['name']??null;$email=$person['email']??null;$pnr=$person['personal_id']??null;
        if(!is_string($name)||trim($name)===''||strlen($name)>240||preg_match('/[\x00-\x1f\x7f]/',$name)
            ||!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)
            ||!is_string($pnr)||!preg_match('/^\d{8}-\d{4}$/D',$pnr))throw new InvalidArgumentException('Invalid member');
        $email=strtolower($email);
        if(isset($emails[$email])||isset($pnrs[$pnr]))throw new InvalidArgumentException('Duplicate member');
        $emails[$email]=true;$pnrs[$pnr]=true;
        $members[]=['member_id'=>bin2hex(random_bytes(16)),'acl'=>['view'],'authorizations'=>['view'],
            'name'=>trim($name),'review'=>false,'edit_file'=>false,
            'addresses'=>[['address'=>'email:'.$email]],
            'signature_options'=>['signature_methods'=>[['type'=>'bankid','personal_id'=>$pnr,'hide_personal_id'=>true]],'signature_order'=>1]];
    }
    return $members;
}
function wt_multi_payload(string $pdf,array $people,string $callbackToken): array {
    if(!wt_order_hex($callbackToken,64))throw new InvalidArgumentException('Invalid callback');
    $base=wt_sign_payload($pdf,'test');
    $attachment=$base['attachment']+['attachment_id'=>bin2hex(random_bytes(16)),'acl'=>['view'],'attachment_purpose'=>'SIGNATORY'];
    return ['config'=>['job_name'=>'Årsredovisning – WorkTasker','acl'=>['view'],'language'=>'sv',
       'events'=>['job_completed'=>['report_to'=>[['address'=>WT_ORDER_ORIGIN.'/signering/callback.php',
         'headers'=>['X-WorkTasker-Signing-Token'=>$callbackToken]]]]]],
       'members'=>wt_multi_members($people),'attachments'=>[$attachment]];
}
function wt_multi_db(string $path): PDO {
    if(is_link($path))throw new RuntimeException('Invalid database');
    umask(0077);$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    chmod($path,0600);$db->exec('PRAGMA busy_timeout=1000');
    $db->exec('CREATE TABLE IF NOT EXISTS multi_jobs (id TEXT PRIMARY KEY, order_id TEXT NOT NULL, request_id TEXT NOT NULL, callback_hash TEXT NOT NULL, provider_key_hash TEXT NOT NULL, expected_ids TEXT NOT NULL, created_at INTEGER NOT NULL, signed_pdf BLOB, UNIQUE(order_id,request_id))');
    return $db;
}
function wt_multi_start(PDO $db,string $order,string $request,string $pdf,array $people,callable $provider): array {
    if(!wt_order_hex($request,64))throw new InvalidArgumentException('Invalid request ID');
    $token=bin2hex(random_bytes(32));$payload=wt_multi_payload($pdf,$people,$token);
    $expected=array_column($payload['members'],'member_id');
    $db->exec('BEGIN IMMEDIATE');
    try{
        $q=$db->prepare('SELECT id FROM multi_jobs WHERE order_id=? AND request_id=?');$q->execute([$order,$request]);
        if($id=$q->fetchColumn()){$db->exec('COMMIT');return ['job_uuid'=>$id];}
        $q=$db->prepare('SELECT COUNT(*) FROM multi_jobs WHERE order_id=? AND created_at>?');$q->execute([$order,time()-86400]);
        if((int)$q->fetchColumn()>=3)throw new RuntimeException('Signing limit');
        $result=$provider('multi_create',$payload);
        $id=$result['job_uuid']??null;$key=$result['ebox_job_key']??null;
        if(!wt_sign_id($id)||!is_string($key)||strlen($key)<8||strlen($key)>4096)throw new RuntimeException('Invalid provider job');
        $q=$db->prepare('INSERT INTO multi_jobs(id,order_id,request_id,callback_hash,provider_key_hash,expected_ids,created_at) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$id,$order,$request,hash('sha256',$token),hash('sha256',$key),json_encode($expected,JSON_THROW_ON_ERROR),time()]);
        $db->exec('COMMIT');return ['job_uuid'=>$id];
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function wt_multi_set(mixed $value): ?array {
    if(!is_array($value)||!array_is_list($value))return null;
    foreach($value as $id)if(!wt_sign_id($id))return null;
    if(count(array_unique($value))!==count($value))return null;
    sort($value,SORT_STRING);return $value;
}
function wt_multi_complete(array $job,array $report,string $token): ?string {
    if(!wt_order_hex($token,64)||!hash_equals($job['callback_hash'],hash('sha256',$token))
        ||($report['job_uuid']??null)!==$job['id']||!is_string($report['ebox_job_key']??null)
        ||!hash_equals($job['provider_key_hash'],hash('sha256',$report['ebox_job_key'])))throw new RuntimeException('Invalid callback');
    if(($report['event']??null)!=='job_completed')return null;
    $files=$report['signed_files_list']??null;
    if(!is_array($files)||count($files)!==1||!is_array($files[0]))throw new RuntimeException('Invalid files');
    $file=$files[0];
    $expected=wt_multi_set(json_decode($job['expected_ids'],true,512,JSON_THROW_ON_ERROR));
    if($expected===null||count($expected)<2||wt_multi_set($file['members_expected_to_sign_ids']??null)!==$expected
       ||wt_multi_set($file['members_signed_ids']??null)!==$expected||($file['members_pending_to_sign_ids']??null)!==[])throw new RuntimeException('Missing signatures');
    if(($file['content_type']??null)!=='application/pdf'||($file['content_transfer_encoding']??null)!=='base64'||!is_string($file['payload']??null))throw new RuntimeException('Signed PDF unavailable');
    $pdf=base64_decode($file['payload'],true);
    if($pdf===false||strlen($pdf)>32*1024*1024||!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Invalid signed PDF');
    return $pdf;
}
function wt_multi_result(PDO $db,string $id,string $order,bool $download): ?array {
    $q=$db->prepare('SELECT signed_pdf FROM multi_jobs WHERE id=? AND order_id=?');$q->execute([$id,$order]);
    $job=$q->fetch(PDO::FETCH_ASSOC);
    if(!$job)return null;
    if($job['signed_pdf']===null)return ['status'=>'pending'];
    return $download?['status'=>'signed','pdf'=>base64_encode($job['signed_pdf'])]:['status'=>'signed'];
}
