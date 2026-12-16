<?php
declare(strict_types=1);
// Administrator-only CLI export. Never deploy this file in a public directory.
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require __DIR__.'/lib.php';
$mode=$argv[1]??'';
$home=getenv('HOME');
if (!is_string($home)||!in_array($mode,['test','live'],true)) {
    fwrite(STDERR,"Usage: php history.php test|live\n"); exit(1);
}
$path=$home.'/.worktasker-stripe-orders-'.$mode.'.sqlite3';
if (!is_file($path)||is_link($path)) { fwrite(STDERR,"No private database\n");exit(1); }
$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA query_only=ON');
$out=fopen('php://stdout','w');
fputcsv($out,['order_id','status','created_utc','updated_utc','amount_sek','currency','mode'],';','"','');
$columns=array_column($db->query('PRAGMA table_info(orders)')->fetchAll(PDO::FETCH_ASSOC),'name');
$amountColumn=in_array('amount',$columns,true)?'amount':'24875 AS amount';
foreach($db->query('SELECT id,status,created_at,updated_at,mode,'.$amountColumn.' FROM orders ORDER BY created_at DESC') as $o) {
    fputcsv($out,[$o['id'],$o['status'],gmdate('c',(int)$o['created_at']),gmdate('c',(int)$o['updated_at']),number_format(wt_order_amount($o)/100,2,'.',''),'SEK',$o['mode']],';','"','');
}
