<?php
declare(strict_types=1);
require __DIR__.'/lib.php';
function check(bool $ok): void { if (!$ok) throw new RuntimeException('SCB regression failed'); }
check(wt_scb_layout('/home/account/arsredovisning.worktasker.se/scb-lookup')===['origin'=>'https://arsredovisning.worktasker.se','private'=>'/home/account']);
check(wt_scb_layout('/home/account/test-arsredovisning.worktasker.se/scb-lookup')===['origin'=>'https://test-arsredovisning.worktasker.se','private'=>'/home/account']);
check(wt_scb_layout('/home/account/arsredovisning.worktasker.se/betalning-preview/scb-lookup')===['origin'=>'https://arsredovisning.worktasker.se','private'=>'/home/account']);
check(wt_scb_layout('/home/account/other.example/scb-lookup')===null);
check(wt_scb_number('556000-0001')==='5560000001');
check(wt_scb_number('556000-0002')===null);
check(wt_scb_number('199001-0100')===null);
check(wt_scb_number('165560000001')===null);
check(wt_scb_name(['peOrgNr'=>'165560000001','namn'=>'Exempel AB','postAdress'=>['gatuAdress'=>'test']],'5560000001')==='Exempel AB');
check(wt_scb_name(['peOrgNr'=>'165560000019','namn'=>'Fel AB'],'5560000001')===null);
check(wt_scb_name(['peOrgNr'=>'165560000001','namn'=>' '],'5560000001')===null);
$file=tempnam(sys_get_temp_dir(),'wt-scb-');
try {
    for ($i=0;$i<4;$i++) check(wt_scb_limit($file,'test',1000.0));
    check(!wt_scb_limit($file,'test',1000.1));
    check(wt_scb_limit($file,'test',1001.1));
    for($i=0;$i<5;$i++) check(wt_scb_limit($file,'test',1003.0+$i*2));
    check(!wt_scb_limit($file,'test',1015.0));
    check(wt_scb_limit($file,'test',1061.0));
} finally { unlink($file); }
echo "SCB validation and throttling passed\n";
