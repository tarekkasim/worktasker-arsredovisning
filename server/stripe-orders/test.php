<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
function check(bool $ok,string $label): void { if(!$ok)throw new RuntimeException($label);echo "PASS $label\n"; }
function throws(callable $fn): bool { try{$fn();return false;}catch(Throwable){return true;} }
$path=tempnam(sys_get_temp_dir(),'wt-order-');
try {
  $db=wt_order_db($path);
  $token=str_repeat('a',64);$report=str_repeat('b',64);
  check(wt_order_test_access($token,hash('sha256',$token)),'generated test access token verified');
  check(!wt_order_test_access(str_repeat('b',64),hash('sha256',$token)),'wrong test access token rejected');
  $o=wt_order_get_or_create($db,$token,$report,'test');
  check($o['id']===wt_order_get_or_create($db,$token,$report,'test')['id'],'idempotent order');
  check(wt_order_authorized($o,$token,$report,'test'),'order owner');
  check(!wt_order_authorized($o,str_repeat('c',64),$report,'test'),'wrong token rejected');
  check(!wt_order_authorized($o,$token,str_repeat('c',64),'test'),'wrong report rejected');
  check(!wt_order_authorized($o,$token,$report,'live'),'wrong payment mode rejected');
  $s=['id'=>'cs_test_sample','client_reference_id'=>$o['id'],'metadata'=>['order_id'=>$o['id'],'report_hash'=>$report],
      'livemode'=>false,'mode'=>'payment','amount_total'=>24875,'currency'=>'sek','status'=>'complete','payment_status'=>'paid',
      'payment_intent'=>['id'=>'pi_sample','status'=>'succeeded','livemode'=>false,'currency'=>'sek','amount_received'=>24875,
       'latest_charge'=>['payment_intent'=>'pi_sample','paid'=>true,'livemode'=>false,'currency'=>'sek','amount'=>24875,'amount_refunded'=>0,'refunded'=>false,'disputed'=>false,'receipt_url'=>'https://pay.stripe.com/receipts/example']]];
  $q=$db->prepare('UPDATE orders SET session_id=? WHERE id=?');$q->execute([$s['id'],$o['id']]);$o=wt_order_by($db,'id',$o['id']);
  check(wt_order_evaluate($s,$o,'test')['status']==='paid','verified exact payment');
  $bad=$s;$bad['amount_total']=19900;check(throws(fn()=>wt_order_evaluate($bad,$o,'test')),'wrong amount rejected');
  $bad=$s;$bad['metadata']['report_hash']=str_repeat('c',64);check(throws(fn()=>wt_order_evaluate($bad,$o,'test')),'wrong report metadata rejected');
  $bad=$s;$bad['livemode']=true;check(throws(fn()=>wt_order_evaluate($bad,$o,'test')),'opposite Stripe mode rejected');
  $bad=$s;$bad['payment_intent']='pi_sample';check(throws(fn()=>wt_order_evaluate($bad,$o,'test')),'incomplete charge evidence rejected');
  $bad=$s;$bad['payment_status']='unpaid';check(wt_order_evaluate($bad,$o,'test')['status']==='pending','unpaid order blocked');
  $bad['status']='open';
  $bad['payment_intent']['status']='requires_payment_method';
  $bad['payment_intent']['latest_charge']['paid']=false;
  check(wt_order_evaluate($bad,$o,'test')['status']==='pending','declined card cannot unlock export');
  $bad['payment_intent']=null;
  check(wt_order_evaluate($bad,$o,'test')['status']==='pending','abandoned checkout remains unpaid');
  $bad['status']='expired';
  check(wt_order_evaluate($bad,$o,'test')['status']==='expired','expired checkout cannot unlock export');
  $bad=$s;$bad['payment_intent']['latest_charge']['amount_refunded']=24875;
  $bad['payment_intent']['latest_charge']['refunded']=true;
  check(wt_order_evaluate($bad,$o,'test')['status']==='revoked','full refund revokes export');
  $p=wt_order_apply($db,$o,$s,'test');check($p['status']==='paid','payment recorded');
  $bad=$s;$bad['payment_intent']['latest_charge']['amount_refunded']=1;
  check(wt_order_apply($db,$p,$bad,'test')['status']==='revoked','refund revokes entitlement');
  check(wt_order_apply($db,$p,$s,'test')['status']==='revoked','replayed paid event cannot restore entitlement');
  check(wt_order_receipt('https://example.com/receipts/evil')===null,'foreign receipt rejected');
  $body='{"id":"evt_sample"}';$secret='whsec_test_secret';$now=time();$sig=hash_hmac('sha256',$now.'.'.$body,$secret);
  check(wt_order_signature($body,"t=$now,v1=$sig",$secret,$now),'valid webhook signature');
  check(!wt_order_signature($body.'x',"t=$now,v1=$sig",$secret,$now),'modified webhook rejected');
  check(!wt_order_signature($body,"t=$now,v1=$sig",$secret,$now+301),'stale webhook rejected');
} finally { unset($db); foreach([$path,$path.'-wal',$path.'-shm'] as $f)if(file_exists($f))unlink($f); }
