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

require __DIR__.'/bolagsverket.php';
check(wt_bv_endpoints('test')['token']==='https://portal-accept2.api.bolagsverket.se/oauth2/token');
check(wt_bv_endpoints('live')['org']==='https://gw.api.bolagsverket.se/vardefulla-datamangder/v1/organisationer');
check(wt_bv_endpoints('invalid')===null);
$org='5560000001';
$record=['organisationsidentitet'=>['identitetsbeteckning'=>$org],
  'organisationsnamn'=>['organisationsnamnLista'=>[
    ['namn'=>'Exempel Företagsnamn AB','organisationsnamntyp'=>['kod'=>'FORETAGSNAMN']],
    ['namn'=>'Särskilt namn','organisationsnamntyp'=>['kod'=>'SARSKILT_FORETAGSNAMN']]
  ]]];
check(wt_bv_name(['organisationer'=>[$record]],$org)==='Exempel Företagsnamn AB');
check(wt_bv_name(['organisationer'=>[$record]],'5560000019')===null);
check(wt_bv_name(['organisationer'=>[]],$org)===null);
check(wt_bv_name(['organisationer'=>[$record, array_replace_recursive($record,['organisationsnamn'=>['organisationsnamnLista'=>[['namn'=>'Fel AB']]]])]],$org)===null);
$dir=sys_get_temp_dir().'/wt-bv-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
  $path=$dir.'/.worktasker-bolagsverket-test.json';
  check(wt_bv_credentials($dir,'test')===null);
  file_put_contents($path,'{"client_id":"synthetic-id","client_secret":"synthetic-secret"}');
  chmod($path,0600);
  check(wt_bv_credentials($dir,'test')===['client_id'=>'synthetic-id','client_secret'=>'synthetic-secret']);
  check(wt_bv_credentials($dir,'live')===null);
  chmod($path,0644); clearstatcache(true,$path);
  check(wt_bv_credentials($dir,'test')===null);
} finally { if (is_file($path)) unlink($path); rmdir($dir); }
echo "Bolagsverket adapter offline validation passed\n";

require __DIR__.'/history-lib.php';
check(wt_bv_document_id('abcdef-1234'));
check(!wt_bv_document_id('../invalid'));
check(!wt_bv_document_id('a/b'));
check(!wt_bv_date('2025-02-29'));
check(wt_bv_date('2024-02-29'));
$first=['dokumentId'=>'abc1','rapporteringsperiodTom'=>'2024-12-31','registreringstidpunkt'=>'2025-04-04','filformat'=>'application/zip'];
$second=['dokumentId'=>'abc2','rapporteringsperiodTom'=>'2025-12-31','registreringstidpunkt'=>'2026-04-09T12:30:00Z','filformat'=>'application/zip'];
$items=wt_bv_parse_documents(['dokument'=>[$first,$second]]);
check(is_array($items) && $items[0]['id']==='abc2' && $items[0]['registered']==='2026-04-09');
check(wt_bv_parse_documents(['dokument'=>[]])===[]);
check(wt_bv_parse_documents(['dokument'=>[$first,$first]])===null);
check(wt_bv_parse_documents(['dokument'=>[array_replace($first,['dokumentId'=>'../'])]])===null);
check(wt_bv_parse_documents(['unknown'=>[]])===null);
echo "Bolagsverket annual report list validation passed\n";
