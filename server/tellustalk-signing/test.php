<?php
declare(strict_types=1);
require __DIR__.'/../stripe-orders/lib.php';
require __DIR__.'/lib.php';
function check(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(callable $fn): bool{try{$fn();return false;}catch(Throwable){return true;}}
$pdf=base64_encode("%PDF-1.7\nSynthetic fixture");
$payload=wt_sign_payload($pdf,'test');
check($payload['language']==='sv'&&$payload['redirect_method']===0,'Swedish automatic redirect');
check($payload['success_redirect_url']===WT_ORDER_ORIGIN.'/betalning-preview/?worktasker_signing=success','staging return');
check(wt_sign_return('live','fail')===WT_ORDER_ORIGIN.'/?worktasker_signing=fail','production failure return');
check(rejects(fn()=>wt_sign_payload(base64_encode('not pdf'),'test')),'reject invalid attachment');
check(!wt_sign_url('https://k8api.tellustalk.com.evil.example/menu/v1/'),'reject foreign host');
check(!wt_sign_url('https://k8api.tellustalk.com@evil.example/menu/v1/'),'reject URL credentials');
$id=str_repeat('a',32);$order=str_repeat('b',32);
$job=['job_uuid'=>$id,'redirect_url'=>WT_SIGN_HOST.'/menu/v1/index.html/r/signapp/websign/'.$id];
$db=wt_sign_db($path=tempnam(sys_get_temp_dir(),'wt-sign-'));
$calls=0;$provider=function($action,$p)use(&$calls,$job){$calls++;return $job;};
check(wt_sign_start($db,$order,$payload,$provider)===$job,'create expected job');
check(wt_sign_start($db,$order,$payload,$provider)===$job&&$calls===1,'reuse identical document without duplicate creation');
check(wt_sign_job($db,$id,str_repeat('c',32))===null,'job cannot be read by another order');
check(wt_sign_result($id,['job_uuid'=>$id,'status'=>'EBOX_SIGNATURE_MODE'],true)===['status'=>'pending'],'pending never exposes PDF');
check(rejects(fn()=>wt_sign_result($id,['job_uuid'=>'another','status'=>'EBOX_SUCCESS'],true)),'reject wrong job');
check(rejects(fn()=>wt_sign_result($id,['job_uuid'=>$id,'status'=>'EBOX_SUCCESS','signed_files_list'=>[]],true)),'reject missing signed file');
$data=['job_uuid'=>$id,'status'=>'EBOX_SUCCESS','signed_files_list'=>[['content_type'=>'application/pdf','content_transfer_encoding'=>'base64','payload'=>$pdf]]];
check(wt_sign_result($id,$data,false)===['status'=>'signed'],'status without PDF exposure');
check(wt_sign_result($id,$data,true)===['status'=>'signed','pdf'=>$pdf],'provider signed bytes forwarded without rewriting');

unlink($path);
