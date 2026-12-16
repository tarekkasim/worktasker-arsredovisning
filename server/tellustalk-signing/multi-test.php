<?php
declare(strict_types=1);
require __DIR__.'/../stripe-orders/lib.php';
require __DIR__.'/lib.php';
require __DIR__.'/multi.php';
function check(bool $ok,string $label): void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function rejects(callable $fn): bool{try{$fn();return false;}catch(Throwable){return true;}}
$people=[['name'=>'Test Ett','email'=>'first@example.invalid','personal_id'=>'19900101-1234'],['name'=>'Test Två','email'=>'second@example.invalid','personal_id'=>'19920202-5678']];
$token=str_repeat('a',64);
$pdf=base64_encode("%PDF-1.7\nSynthetic fixture");
$payload=wt_multi_payload($pdf,$people,$token);
check($payload['config']['language']==='sv'&&$payload['config']['events']['job_completed']['report_to'][0]['headers']['X-WorkTasker-Signing-Token']===$token,'Swedish EBOX payload and per-job authentication');
check(count($payload['members'])===2&&$payload['members'][0]['signature_options']['signature_methods'][0]['personal_id']===$people[0]['personal_id'],'both signers locked to BankID identity');
check(rejects(fn()=>wt_multi_members([$people[0],$people[0]])),'reject duplicate signers');
$ids=array_column($payload['members'],'member_id');
$id=str_repeat('b',32);$order=str_repeat('c',32);$providerKey='test-provider-key';
$row=['id'=>$id,'callback_hash'=>hash('sha256',$token),'provider_key_hash'=>hash('sha256',$providerKey),'expected_ids'=>json_encode($ids)];
$data=['job_uuid'=>$id,'ebox_job_key'=>$providerKey,'event'=>'job_completed','signed_files_list'=>[['members_expected_to_sign_ids'=>$ids,'members_signed_ids'=>$ids,'members_pending_to_sign_ids'=>[],'content_type'=>'application/pdf','content_transfer_encoding'=>'base64','payload'=>$pdf]]];
check(wt_multi_complete($row,$data,$token)===base64_decode($pdf),'complete event returns untouched PDF');
$partial=$data;$partial['signed_files_list'][0]['members_signed_ids']=[$ids[0]];
check(rejects(fn()=>wt_multi_complete($row,$partial,$token)),'partial signing cannot unlock PDF');
check(rejects(fn()=>wt_multi_complete($row,$data,str_repeat('f',64))),'reject forged callback');
$wrong=$data;$wrong['ebox_job_key']='wrong';
check(rejects(fn()=>wt_multi_complete($row,$wrong,$token)),'reject wrong provider key');
$notDone=$data;$notDone['event']='signature_occured';
check(wt_multi_complete($row,$notDone,$token)===null,'partial event ignored');
$path=tempnam(sys_get_temp_dir(),'wt-multi-');
try{
  $db=wt_multi_db($path);$request=str_repeat('d',64);$calls=0;
  $provider=function($action,$payload)use(&$calls,$id,$providerKey){$calls++;if($action!=='multi_create')throw new RuntimeException('Wrong endpoint');return ['job_uuid'=>$id,'ebox_job_key'=>$providerKey];};
  check(wt_multi_start($db,$order,$request,$pdf,$people,$provider)['job_uuid']===$id,'create multi job');
  check(wt_multi_start($db,$order,$request,$pdf,$people,$provider)['job_uuid']===$id&&$calls===1,'retry does not send duplicate invitations');
  check(wt_multi_result($db,$id,$order,true)===['status'=>'pending'],'pending result not downloadable');
  check(wt_multi_result($db,$id,str_repeat('f',32),true)===null,'different order denied');
  $q=$db->prepare('UPDATE multi_jobs SET signed_pdf=? WHERE id=?');$q->execute([base64_decode($pdf),$id]);
  check(wt_multi_result($db,$id,$order,true)===['status'=>'signed','pdf'=>$pdf],'final PDF only for paid order owner');
}finally{unset($db);unlink($path);}
