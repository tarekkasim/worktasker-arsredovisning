<?php
declare(strict_types=1);
require __DIR__.'/payment.php';
$id='cs_test_fixture';$ref='fixture';
$valid=['id'=>$id,'client_reference_id'=>$ref,'livemode'=>false,'mode'=>'payment','status'=>'complete','payment_status'=>'paid','amount_total'=>124875,'currency'=>'sek'];
if (!wt_paid_test_session($valid,$id,$ref)) exit(1);
foreach (['id'=>'cs_live_fixture','client_reference_id'=>'other','livemode'=>true,'mode'=>'subscription','status'=>'open','payment_status'=>'unpaid','amount_total'=>1,'currency'=>'usd'] as $field=>$value) {
    $bad=$valid;$bad[$field]=$value;
    if (wt_paid_test_session($bad,$id,$ref)) {fwrite(STDERR,"Rejected check failed: ".$field.PHP_EOL);exit(1);}
}
echo "Payment verification tests passed".PHP_EOL;
