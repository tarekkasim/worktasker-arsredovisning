<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
function reply(array $data,int $status=200): never { http_response_code($status);echo json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit; }
if (!in_array($_SERVER['HTTPS']??'',['on','1'],true))reply(['error'=>'HTTPS required'],403);
if (($_SERVER['REQUEST_METHOD']??'')!=='POST')reply(['error'=>'Method not allowed'],405);
$home=dirname(__DIR__,2);
try {
  $endpointMode=wt_order_endpoint_mode(__DIR__);
  $configFile=$home.($endpointMode==='test'?'/.worktasker-stripe-orders.json':'/.worktasker-stripe-orders-live.json');
  if (!is_readable($configFile)||is_link($configFile))reply(['error'=>'Checkout unavailable'],503);
  $cfg=json_decode((string)file_get_contents($configFile),true,512,JSON_THROW_ON_ERROR);
  $mode=$cfg['mode']??''; $key=$cfg['key']??''; $webhook=$cfg['webhook_secret']??'';
  // A separately enabled configuration and matching webhook key are mandatory for live.
  if ($mode!==$endpointMode||!in_array($mode,['test','live'],true)||!is_string($key)||!preg_match('/^(rk|sk)_'.preg_quote($mode,'/').'_[A-Za-z0-9_]+$/D',$key)
      ||!is_string($webhook)||!str_starts_with($webhook,'whsec_')
      ||($cfg['enabled']??false)!==true||($mode==='live'&&($cfg['live_review_complete']??false)!==true))
      reply(['error'=>'Checkout unavailable'],503);
  $size=(int)($_SERVER['CONTENT_LENGTH']??0);
  if($size<1||$size>262144)reply(['error'=>'Invalid body'],413);
  $raw=file_get_contents('php://input',false,null,0,262145);
  if(!is_string($raw)||strlen($raw)>262144)reply(['error'=>'Invalid body'],413);
  $db=wt_order_db($home.'/.worktasker-stripe-orders-'.$mode.'.sqlite3');
  if (isset($_SERVER['HTTP_STRIPE_SIGNATURE'])) {
    if(!wt_order_signature($raw,(string)$_SERVER['HTTP_STRIPE_SIGNATURE'],$webhook,time()))reply(['error'=>'Invalid signature'],400);
    $e=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    $id=$e['id']??''; $type=$e['type']??'';
    if (!is_string($id)||!preg_match('/^evt_[A-Za-z0-9_]+$/D',$id)||($e['livemode']??null)!==($mode==='live'))reply(['error'=>'Wrong event'],400);
    $q=$db->prepare('SELECT 1 FROM events WHERE id=?');$q->execute([$id]);if($q->fetchColumn())reply(['received'=>true]);
    $obj=$e['data']['object']??[];
    if (in_array($type,['checkout.session.completed','checkout.session.async_payment_succeeded','checkout.session.expired'],true)&&is_string($obj['id']??null)) {
      $o=wt_order_by($db,'session_id',$obj['id']);
      if ($o) wt_order_reconcile($db,$o,$key,$mode);
    } elseif (in_array($type,['charge.refunded','charge.dispute.created'],true)&&is_string($obj['payment_intent']??null)) {
      $q=$db->prepare("UPDATE orders SET status='revoked',updated_at=? WHERE payment_intent=?");
      $q->execute([time(),$obj['payment_intent']]);
    }
    $q=$db->prepare('INSERT OR IGNORE INTO events(id,received_at) VALUES(?,?)');$q->execute([$id,time()]);
    reply(['received'=>true]);
  }
  if (($_SERVER['HTTP_ORIGIN']??'')!==WT_ORDER_ORIGIN||!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'application/json'))reply(['error'=>'Origin rejected'],403);
  $body=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
  if(!is_array($body)||($body['mode']??null)!==$mode)reply(['error'=>'Wrong payment mode'],400);
  // Test API access remains private even if the URL is known.
  if($mode==='test'&&!wt_order_test_access($body['test_access']??null,$cfg['test_access_hash']??null))reply(['error'=>'Test access required'],403);
  $token=$body['token']??''; $report=$body['report_hash']??''; $op=$body['action']??'';
  if(!is_string($token)||!wt_order_hex($token,64)||!is_string($report)||!wt_order_hex($report,64))reply(['error'=>'Invalid order'],400);
  if($op==='create') {
    // Limit new orders per address; a front proxy/WAF should also limit this route before production.
    $rateKey=hash_hmac('sha256',(string)($_SERVER['REMOTE_ADDR']??''),$webhook);
    $db->exec('CREATE TABLE IF NOT EXISTS create_limits (key TEXT PRIMARY KEY, bucket INTEGER NOT NULL, count INTEGER NOT NULL)');
    $bucket=intdiv(time(),600);
    $q=$db->prepare('INSERT INTO create_limits(key,bucket,count) VALUES(?,?,1) ON CONFLICT(key) DO UPDATE SET count=CASE WHEN bucket=excluded.bucket THEN count+1 ELSE 1 END,bucket=excluded.bucket');
    $q->execute([$rateKey,$bucket]);
    $q=$db->prepare('SELECT count FROM create_limits WHERE key=?');$q->execute([$rateKey]);if((int)$q->fetchColumn()>20)reply(['error'=>'Try again later'],429);
    $o=wt_order_get_or_create($db,$token,$report,$mode);
    reply(wt_order_checkout($db,$o,$key,$mode));
  }
  if($op==='status') {
    $id=$body['order_id']??'';
    if(!is_string($id)||!wt_order_hex($id,32))reply(['error'=>'Order not found'],404);
    $o=wt_order_by($db,'id',$id);
    if(!$o||!wt_order_authorized($o,$token,$report,$mode))reply(['error'=>'Order not found'],404);
    $o=wt_order_reconcile($db,$o,$key,$mode);
    reply(['order_id'=>$o['id'],'status'=>$o['status'],'amount'=>wt_order_amount($o),'currency'=>WT_ORDER_CURRENCY,'mode'=>$mode,'receipt_url'=>$o['receipt_url']]);
  }
  reply(['error'=>'Invalid action'],400);
} catch(Throwable $e) { error_log('WorkTasker order API operation failed');reply(['error'=>'Checkout temporarily unavailable'],503); }
