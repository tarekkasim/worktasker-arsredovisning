<?php
declare(strict_types=1);
// Server-side order state. No accounts, report contents or card data are stored here.
const WT_ORDER_AMOUNT = 124875;
const WT_LEGACY_ORDER_AMOUNT = 24875;
const WT_ORDER_CURRENCY = 'sek';
const WT_ORDER_ORIGIN = 'https://arsredovisning.worktasker.se';

// Explicitly pin each installed endpoint to its own Stripe environment.
function wt_order_endpoint_mode(string $dir): string {
    return match(basename(rtrim($dir, '/\\'))) {
        'betalning' => 'test',
        'betalning-live' => 'live',
        default => throw new RuntimeException('Unknown payment endpoint'),
    };
}
function wt_order_hex(string $s, int $len): bool {
    return strlen($s) === $len && ctype_xdigit($s) && strtolower($s) === $s;
}
// High-entropy 256-bit generated test tokens are not human passwords.
function wt_order_test_access(mixed $token,mixed $hash): bool {
    return is_string($token)&&is_string($hash)&&wt_order_hex($token,64)&&wt_order_hex($hash,64)
        && hash_equals($hash,hash('sha256',$token));
}
function wt_order_db(string $path): PDO {
    if (is_link($path)) throw new RuntimeException('Invalid database path');
    umask(0077);
    $db = new PDO('sqlite:'.$path, null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    chmod($path, 0600);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('PRAGMA journal_mode=WAL');
    $db->exec('CREATE TABLE IF NOT EXISTS orders (
      id TEXT PRIMARY KEY, token_hash TEXT NOT NULL, report_hash TEXT NOT NULL,
      mode TEXT NOT NULL, status TEXT NOT NULL, created_at INTEGER NOT NULL,
      updated_at INTEGER NOT NULL, session_id TEXT UNIQUE, payment_intent TEXT UNIQUE,
      receipt_url TEXT, amount INTEGER NOT NULL DEFAULT 124875, UNIQUE(token_hash, report_hash, mode)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS events (
      id TEXT PRIMARY KEY, received_at INTEGER NOT NULL
    )');
    // Existing orders retain the agreed price; all new orders store the current price explicitly.
    $db->exec('BEGIN IMMEDIATE');
    try {
        $columns = array_column($db->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if (!in_array('amount', $columns, true)) $db->exec('ALTER TABLE orders ADD COLUMN amount INTEGER NOT NULL DEFAULT 24875');
        $db->exec('COMMIT');
    } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
    return $db;
}
function wt_order_amount(array $o): int {
    $amount = (int)($o['amount'] ?? 0);
    if (!in_array($amount, [WT_ORDER_AMOUNT, WT_LEGACY_ORDER_AMOUNT], true)) throw new RuntimeException('Invalid order amount');
    return $amount;
}
function wt_order_by(PDO $db, string $field, string $value): ?array {
    if (!in_array($field, ['id','session_id','payment_intent'], true)) throw new InvalidArgumentException('Invalid field');
    $q=$db->prepare('SELECT * FROM orders WHERE '.$field.' = ?');
    $q->execute([$value]);
    $o=$q->fetch(PDO::FETCH_ASSOC);
    return is_array($o)?$o:null;
}
function wt_order_get_or_create(PDO $db, string $token, string $report, string $mode): array {
    if (!wt_order_hex($token,64) || !wt_order_hex($report,64) || !in_array($mode,['test','live'],true)) throw new InvalidArgumentException('Invalid order');
    $now=time(); $tokenHash=hash('sha256',$token); $id=bin2hex(random_bytes(16));
    $q=$db->prepare('INSERT OR IGNORE INTO orders(id,token_hash,report_hash,mode,status,created_at,updated_at,amount) VALUES(?,?,?,?,?,?,?,?)');
    $q->execute([$id,$tokenHash,$report,$mode,'pending',$now,$now,WT_ORDER_AMOUNT]);
    $q=$db->prepare('SELECT * FROM orders WHERE token_hash=? AND report_hash=? AND mode=?');
    $q->execute([$tokenHash,$report,$mode]);
    $o=$q->fetch(PDO::FETCH_ASSOC);
    if (!is_array($o)) throw new RuntimeException('Order unavailable');
    return $o;
}
function wt_order_authorized(array $order, string $token, string $report, string $mode): bool {
    return wt_order_hex($token,64) && wt_order_hex($report,64)
      && hash_equals($order['token_hash'],hash('sha256',$token))
      && hash_equals($order['report_hash'],$report) && $order['mode']===$mode;
}
function wt_order_stripe(string $key, string $mode, string $method, string $path, array $params=[], string $idem=''): array {
    if (!in_array($mode,['test','live'],true) || !preg_match('/^(rk|sk)_'.preg_quote($mode,'/').'_[A-Za-z0-9_]+$/D',$key)
      || !in_array($method,['GET','POST'],true)
      || !preg_match('~^/v1/checkout/sessions(?:/cs_'.preg_quote($mode,'~').'_[A-Za-z0-9_]+)?$~D',$path)) throw new RuntimeException('Invalid Stripe request');
    $url='https://api.stripe.com'.$path;
    if ($method==='GET' && $params) $url.='?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
    $ch=curl_init($url);
    $headers=['Authorization: Bearer '.$key,'Content-Type: application/x-www-form-urlencoded'];
    if ($idem!=='') $headers[]='Idempotency-Key: '.$idem;
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    if ($method==='POST') curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($params,'','&',PHP_QUERY_RFC3986)]);
    $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
    if (!is_string($raw)||$status<200||$status>=300) throw new RuntimeException('Stripe request failed');
    $result=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (!is_array($result)) throw new RuntimeException('Invalid Stripe response');
    return $result;
}
function wt_order_matches(array $s, array $o, string $mode): bool {
    return $o['mode']===$mode && is_string($s['id']??null)
      && preg_match('/^cs_'.preg_quote($mode,'/').'_[A-Za-z0-9_]+$/D',$s['id'])
      && ($o['session_id']===null || $o['session_id']===$s['id'])
      && ($s['client_reference_id']??null)===$o['id']
      && ($s['metadata']['order_id']??null)===$o['id']
      && ($s['metadata']['report_hash']??null)===$o['report_hash']
      && ($s['livemode']??null)===($mode==='live') && ($s['mode']??null)==='payment'
      && ($s['amount_total']??null)===wt_order_amount($o) && ($s['currency']??null)===WT_ORDER_CURRENCY;
}
function wt_order_receipt(mixed $url): ?string {
    return is_string($url) && parse_url($url,PHP_URL_SCHEME)==='https'
      && parse_url($url,PHP_URL_HOST)==='pay.stripe.com' && str_starts_with((string)parse_url($url,PHP_URL_PATH),'/receipts/')
      ?$url:null;
}
function wt_order_evaluate(array $s, array $o, string $mode): array {
    if (!wt_order_matches($s,$o,$mode)) throw new RuntimeException('Session mismatch');
    if (($s['status']??null)==='expired') return ['status'=>'expired','intent'=>null,'receipt'=>null];
    if (($s['status']??null)!=='complete' || ($s['payment_status']??null)!=='paid') return ['status'=>'pending','intent'=>null,'receipt'=>null];
    $p=$s['payment_intent']??null; $c=is_array($p)?($p['latest_charge']??null):null;
    // Fail closed on missing expanded charge, disputes, partial refunds, or wrong amounts.
    if (!is_array($p)||!is_array($c)||!is_string($p['id']??null)||!str_starts_with($p['id'],'pi_')
      || ($p['status']??null)!=='succeeded'||($p['livemode']??null)!==($mode==='live')
      || ($p['currency']??null)!==WT_ORDER_CURRENCY||($p['amount_received']??null)!==wt_order_amount($o)
      || ($c['payment_intent']??null)!==$p['id']||($c['paid']??null)!==true
      || ($c['livemode']??null)!==($mode==='live')||($c['currency']??null)!==WT_ORDER_CURRENCY
      || ($c['amount']??null)!==wt_order_amount($o)||!is_int($c['amount_refunded']??null)
      || !is_bool($c['disputed']??null)||!is_bool($c['refunded']??null)) throw new RuntimeException('Charge verification incomplete');
    $status=($c['amount_refunded']>0||$c['refunded']||$c['disputed'])?'revoked':'paid';
    return ['status'=>$status,'intent'=>$p['id'],'receipt'=>wt_order_receipt($c['receipt_url']??null)];
}
function wt_order_apply(PDO $db, array $o, array $s, string $mode): array {
    $v=wt_order_evaluate($s,$o,$mode);
    // Revocation is terminal; a delayed webhook cannot restore access.
    $q=$db->prepare("UPDATE orders SET status=CASE WHEN status='revoked' THEN 'revoked' ELSE ? END, payment_intent=COALESCE(?,payment_intent),receipt_url=COALESCE(?,receipt_url),updated_at=? WHERE id=? AND session_id=?");
    $q->execute([$v['status'],$v['intent'],$v['receipt'],time(),$o['id'],$s['id']]);
    return wt_order_by($db,'id',$o['id'])??throw new RuntimeException('Order not found');
}
function wt_order_reconcile(PDO $db,array $o,string $key,string $mode): array {
    if ($o['session_id']===null) return $o;
    $s=wt_order_stripe($key,$mode,'GET','/v1/checkout/sessions/'.$o['session_id'],['expand'=>['payment_intent.latest_charge']]);
    return wt_order_apply($db,$o,$s,$mode);
}
function wt_order_checkout(PDO $db,array $o,string $key,string $mode): array {
    if ($o['session_id']!==null) {
        $s=wt_order_stripe($key,$mode,'GET','/v1/checkout/sessions/'.$o['session_id'],['expand'=>['payment_intent.latest_charge']]);
        $o=wt_order_apply($db,$o,$s,$mode);
        if ($o['status']!=='pending') return ['status'=>$o['status'],'order_id'=>$o['id'],'url'=>null];
    }
    // Never reopen a pending checkout at an obsolete price. The client can create a new order.
    if (wt_order_amount($o) !== WT_ORDER_AMOUNT) return ['status'=>'expired','order_id'=>$o['id'],'url'=>null];
    if ($o['session_id']===null) {
        $s=wt_order_stripe($key,$mode,'POST','/v1/checkout/sessions',[
          'mode'=>'payment','payment_method_types'=>['card'],
          'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>WT_ORDER_CURRENCY,'unit_amount'=>wt_order_amount($o),'product_data'=>['name'=>'WorkTasker Årsredovisning'.($mode==='test'?' – TEST':'')]]]],
          'client_reference_id'=>$o['id'],'metadata'=>['order_id'=>$o['id'],'report_hash'=>$o['report_hash']],
          'payment_intent_data'=>['metadata'=>['order_id'=>$o['id']]],
          'success_url'=>WT_ORDER_ORIGIN.($mode==='test'?'/betalning-preview/':'/').'?worktasker_payment=success#/',
          'cancel_url'=>WT_ORDER_ORIGIN.($mode==='test'?'/betalning-preview/':'/').'?worktasker_payment=cancel#/',
          'locale'=>'sv'
        ],'wt-order-'.$o['id']);
        if (!wt_order_matches($s,$o,$mode)) throw new RuntimeException('Invalid checkout');
        $q=$db->prepare('UPDATE orders SET session_id=?,updated_at=? WHERE id=? AND session_id IS NULL');
        $q->execute([$s['id'],time(),$o['id']]);
        $stored=wt_order_by($db,'id',$o['id']);
        if (($stored['session_id']??null)!==$s['id']) throw new RuntimeException('Checkout conflict');
    }
    $url=$s['url']??null;
    if (!is_string($url)||parse_url($url,PHP_URL_SCHEME)!=='https'||parse_url($url,PHP_URL_HOST)!=='checkout.stripe.com'||parse_url($url,PHP_URL_USER)!==null) throw new RuntimeException('Invalid checkout URL');
    return ['status'=>'pending','order_id'=>$o['id'],'url'=>$url];
}
function wt_order_signature(string $raw,string $header,string $secret,int $now): bool {
    if (!str_starts_with($secret,'whsec_')||strlen($header)>4096) return false;
    $timestamp=null; $signatures=[];
    foreach(explode(',',$header) as $part) {
        $p=explode('=',trim($part),2);
        if(count($p)!==2) continue;
        if($p[0]==='t'&&ctype_digit($p[1])) { if($timestamp!==null)return false;$timestamp=(int)$p[1]; }
        if($p[0]==='v1'&&wt_order_hex($p[1],64)) $signatures[]=$p[1];
    }
    if ($timestamp===null||abs($now-$timestamp)>300) return false;
    $expected=hash_hmac('sha256',$timestamp.'.'.$raw,$secret);
    foreach($signatures as $sig) if(hash_equals($expected,$sig))return true;
    return false;
}
