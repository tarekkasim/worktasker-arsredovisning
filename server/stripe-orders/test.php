<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
function check(bool $ok,string $label): void { if(!$ok)throw new RuntimeException($label);echo "PASS $label\n"; }
function throws(callable $fn): bool { try{$fn();return false;}catch(Throwable){return true;} }
check(wt_order_endpoint_mode('/home/account/site/betalning')==='test','test endpoint remains pinned to test');
check(wt_order_endpoint_mode('/home/account/site/betalning-live')==='live','live endpoint is separate');
check(throws(fn()=>wt_order_endpoint_mode('/home/account/site/unknown')),'unknown endpoint fails closed');
$path=tempnam(sys_get_temp_dir(),'wt-order-');
try {
  // Simulate the original database schema and a pending legacy test order.
  $oldDb=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $oldDb->exec("CREATE TABLE orders (id TEXT PRIMARY KEY, token_hash TEXT NOT NULL, report_hash TEXT NOT NULL, mode TEXT NOT NULL, status TEXT NOT NULL, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL, session_id TEXT UNIQUE, payment_intent TEXT UNIQUE, receipt_url TEXT, UNIQUE(token_hash, report_hash, mode))");
  $oldId=str_repeat('d',32);
  $oldToken=str_repeat('c',64);
  $oldReport=str_repeat('d',64);
  $q=$oldDb->prepare('INSERT INTO orders(id,token_hash,report_hash,mode,status,created_at,updated_at) VALUES(?,?,?,?,?,?,?)');
  $q->execute([$oldId,hash('sha256',$oldToken),$oldReport,'test','pending',time(),time()]);
  unset($q,$oldDb);
  $db=wt_order_db($path);
  $migrated=wt_order_by($db,'id',$oldId);
  check(wt_order_amount($migrated)===24875,'legacy database amount migrated without changing history');
  check(wt_order_checkout($db,$migrated,'unused','test')['status']==='expired','legacy pending checkout cannot start at the old price');
  $token=str_repeat('a',64);$report=str_repeat('b',64);
  check(wt_order_test_access($token,hash('sha256',$token)),'generated test access token verified');
  check(!wt_order_test_access(str_repeat('b',64),hash('sha256',$token)),'wrong test access token rejected');
  $o=wt_order_get_or_create($db,$token,$report,'test');
  check($o['id']===wt_order_get_or_create($db,$token,$report,'test')['id'],'idempotent order');
  check(wt_order_amount($o)===124875,'new order costs 1248.75 SEK');
  check(wt_order_authorized($o,$token,$report,'test'),'order owner');
  check(!wt_order_authorized($o,str_repeat('c',64),$report,'test'),'wrong token rejected');
  check(!wt_order_authorized($o,$token,str_repeat('c',64),'test'),'wrong report rejected');
  check(!wt_order_authorized($o,$token,$report,'live'),'wrong payment mode rejected');
  $s=['id'=>'cs_test_sample','client_reference_id'=>$o['id'],'metadata'=>['order_id'=>$o['id'],'report_hash'=>$report],
      'livemode'=>false,'mode'=>'payment','amount_total'=>124875,'currency'=>'sek','status'=>'complete','payment_status'=>'paid',
      'payment_intent'=>['id'=>'pi_sample','status'=>'succeeded','livemode'=>false,'currency'=>'sek','amount_received'=>124875,
       'latest_charge'=>['payment_intent'=>'pi_sample','paid'=>true,'livemode'=>false,'currency'=>'sek','amount'=>124875,'amount_refunded'=>0,'refunded'=>false,'disputed'=>false,'receipt_url'=>'https://pay.stripe.com/receipts/example']]];
  $q=$db->prepare('UPDATE orders SET session_id=? WHERE id=?');$q->execute([$s['id'],$o['id']]);$o=wt_order_by($db,'id',$o['id']);
  check(wt_order_evaluate($s,$o,'test')['status']==='paid','verified exact payment');
  $legacy=$o;$legacy['amount']=24875;
  $old=$s;$old['amount_total']=24875;$old['payment_intent']['amount_received']=24875;$old['payment_intent']['latest_charge']['amount']=24875;
  check(wt_order_evaluate($old,$legacy,'test')['status']==='paid','historical order retains its original price');
  check(throws(fn()=>wt_order_evaluate($old,$o,'test')),'legacy payment cannot unlock a new order');
  $bad=$s;$bad['amount_total']=24875;check(throws(fn()=>wt_order_evaluate($bad,$o,'test')),'wrong amount rejected');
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
  $bad=$s;$bad['payment_intent']['latest_charge']['amount_refunded']=124875;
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
