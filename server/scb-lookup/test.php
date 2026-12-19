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

require_once __DIR__.'/comparison-lib.php';
$fixture=<<<'XML'
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:ix="http://www.xbrl.org/2013/inlineXBRL"
 xmlns:xbrli="http://www.xbrl.org/2003/instance" xmlns:link="http://www.xbrl.org/2003/linkbase"
 xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:iso4217="http://www.xbrl.org/2003/iso4217"
 xmlns:ixt="http://www.xbrl.org/inlineXBRL/transformation/2011-07-31"
 xmlns:base="http://www.taxonomier.se/se/fr/gen-base/2017-09-30">
 <ix:header><ix:references><link:schemaRef xlink:href="http://xbrl.taxonomier.se/se/fr/gaap/k2/risbs/2017-09-30/se-k2-risbs-2017-09-30.xsd"/></ix:references>
 <ix:resources>
 <xbrli:context id="p"><xbrli:entity><xbrli:identifier scheme="http://www.bolagsverket.se">5560000001</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:startDate>2024-01-01</xbrli:startDate><xbrli:endDate>2024-12-31</xbrli:endDate></xbrli:period></xbrli:context>
 <xbrli:context id="b"><xbrli:entity><xbrli:identifier scheme="http://www.bolagsverket.se">5560000001</xbrli:identifier></xbrli:entity><xbrli:period><xbrli:instant>2024-12-31</xbrli:instant></xbrli:period></xbrli:context>
 <xbrli:context id="group"><xbrli:entity><xbrli:identifier scheme="http://www.bolagsverket.se">5560000001</xbrli:identifier><xbrli:segment><other xmlns="urn:example"/></xbrli:segment></xbrli:entity><xbrli:period><xbrli:startDate>2024-01-01</xbrli:startDate><xbrli:endDate>2024-12-31</xbrli:endDate></xbrli:period></xbrli:context>
 <xbrli:unit id="kr"><xbrli:measure>iso4217:SEK</xbrli:measure></xbrli:unit>
 <xbrli:unit id="pct"><xbrli:measure>xbrli:pure</xbrli:measure></xbrli:unit>
 </ix:resources></ix:header>
 <ix:nonFraction name="base:Nettoomsattning" contextRef="p" unitRef="kr" scale="3" format="ixt:numspacecomma">1 234,5</ix:nonFraction>
 <ix:nonFraction name="base:Nettoomsattning" contextRef="p" unitRef="kr">1234500</ix:nonFraction>
 <ix:nonFraction name="base:Nettoomsattning" contextRef="group" unitRef="kr">987654</ix:nonFraction>
 <ix:nonFraction name="base:ResultatEfterFinansiellaPoster" contextRef="p" unitRef="kr" sign="-">25000</ix:nonFraction>
 <ix:nonFraction name="base:Soliditet" contextRef="b" unitRef="pct" scale="-2" format="ixt:numspacecomma">45,25</ix:nonFraction>
</html>
XML;
$extract=static fn($xml,$org='5560000001',$start='2024-01-01',$end='2024-12-31',$currency='SEK')=>wt_bv_comparison_xml($xml,$org,$start,$end,$currency);
$expected=['Nettoomsattning'=>'1234500','ResultatEfterFinansiellaPoster'=>'-25000','Soliditet'=>'45.25'];
check($extract($fixture)===$expected);
check($extract($fixture,'5560000019')===null);
check($extract($fixture,'5560000001','2024-02-01')===null);
check($extract($fixture,'5560000001','2024-01-01','2024-12-31','EUR')===['Soliditet'=>'45.25']);
check($extract(str_replace('1234500','1234501',$fixture))===['ResultatEfterFinansiellaPoster'=>'-25000','Soliditet'=>'45.25']);
check($extract(str_replace('ixt:numspacecomma','ixt:unknown',$fixture))===['ResultatEfterFinansiellaPoster'=>'-25000']);
check($extract(str_replace('gaap/k2/risbs','gaap/k3/risbs',$fixture))===null);
check($extract('<!DOCTYPE html SYSTEM "file:///etc/passwd">'.$fixture)===null);
check($extract(str_replace('http://www.taxonomier.se/se/fr/gen-base/2017-09-30','urn:fake',$fixture))===[]);
if (class_exists('ZipArchive')) {
    $tmp=tempnam(sys_get_temp_dir(),'wt-bv-test-');
    try {
        $zip=new ZipArchive();
        check($zip->open($tmp,ZipArchive::OVERWRITE)===true);
        $zip->addFromString('report.xhtml',$fixture);
        $zip->close();
        check(wt_bv_comparison_zip(file_get_contents($tmp),sys_get_temp_dir(),'5560000001','2024-01-01','2024-12-31','SEK')===$expected);
        check($zip->open($tmp)===true);
        $audit=str_replace('gaap/k2/risbs/2017-09-30/se-k2-risbs-2017-09-30.xsd','ar/rar/2017-09-30/se-ar-rar-2017-09-30.xsd',$fixture);
        $zip->addFromString('audit.xhtml',$audit);
        $zip->close();
        check(wt_bv_comparison_zip(file_get_contents($tmp),sys_get_temp_dir(),'5560000001','2024-01-01','2024-12-31','SEK')===$expected);
        check($zip->open($tmp)===true);
        $zip->addFromString('other.xhtml',$fixture);
        $zip->close();
        check(wt_bv_comparison_zip(file_get_contents($tmp),sys_get_temp_dir(),'5560000001','2024-01-01','2024-12-31','SEK')===null);
    } finally {unlink($tmp);}
} else throw new RuntimeException('ZIP extension must be enabled for comparison tests');
echo "Bolagsverket comparison security, scale and identity tests passed\n";

// K2 2024 entry points retain the 2021 base concepts (official package rev20250312).
foreach (['risbs','risab','raibs','raiab'] as $entry) {
    $modern=str_replace(['gaap/k2/risbs/2017-09-30/se-k2-risbs-2017-09-30.xsd','gen-base/2017-09-30'],['gaap/k2-all/ab/'.$entry.'/2024-09-12/se-k2-ab-'.$entry.'-2024-09-12.xsd','gen-base/2021-10-31'],$fixture);
    check($extract($modern)===$expected);
    check($extract(str_replace('gen-base/2021-10-31','gen-base/2024-09-12',$modern))===[]);
    check($extract(str_replace('k2-all/ab/','k3-all/ab/',$modern))===null);
}
echo "K2 2024 entry point regression passed\n";

require_once __DIR__.'/company-lib.php';
$companyRecord=$record;
$companyRecord['verksamhetsbeskrivning']=['beskrivning'=>"IT-konsultverksamhet.\nUtbildning.",'fel'=>null];
$companyRecord['organisationsform']=['klartext'=>'Aktiebolag'];
$companyRecord['organisationsdatum']=['registreringsdatum'=>'2020-01-02'];
$companyRecord['naringsgrenOrganisation']=['sni'=>[['kod'=>'62020','klartext'=>'IT-konsultverksamhet']]];
$company=wt_bv_company_parse(['organisationer'=>[$companyRecord]],$org);
check($company!==null && $company['activity']==="IT-konsultverksamhet.\nUtbildning." && $company['registered']==='2020-01-02');
check(wt_bv_company_parse(['organisationer'=>[$companyRecord]],'5560000019')===null);
check(wt_bv_company_parse(['organisationer'=>[$companyRecord,$companyRecord]],$org)===null);
$companyRecord['verksamhetsbeskrivning']['beskrivning']='<script>bad</script>';
check(wt_bv_company_parse(['organisationer'=>[$companyRecord]],$org)['activity']===null);
$companyRecord['verksamhetsbeskrivning']=['beskrivning'=>'Felaktig aktivitet','fel'=>['typ'=>'error']];
check(wt_bv_company_parse(['organisationer'=>[$companyRecord]],$org)['activity']===null);
echo "Unified company parser validation passed\n";

$reuseFixture=str_replace('</html>','
 <ix:nonNumeric name="base:AllmantVerksamheten" contextRef="p"><p>Bolaget bedriver konsultverksamhet.</p><p>Bolaget har sitt säte i Uppsala.</p></ix:nonNumeric>
 <ix:nonNumeric name="base:RedovisningsVarderingsprinciper" contextRef="p">K2 enligt tillämpliga regler.</ix:nonNumeric>
 <ix:nonFraction name="base:Tillgangar" contextRef="b" unitRef="kr" decimals="0">100000</ix:nonFraction>
 <ix:nonFraction name="base:EgetKapital" contextRef="b" unitRef="kr" decimals="0">30000</ix:nonFraction>
 <ix:nonFraction name="base:EgetKapitalSkulder" contextRef="b" unitRef="kr" decimals="0">100000</ix:nonFraction>
 <ix:nonFraction name="base:AretsResultat" contextRef="p" unitRef="kr" decimals="0">20000</ix:nonFraction>
 </html>',$fixture);
$reuse=static fn($xml,$org='5560000001',$start='2024-01-01',$end='2024-12-31',$currency='SEK')=>wt_bv_comparison_xml($xml,$org,$start,$end,$currency,true);
$reused=$reuse($reuseFixture);
check($reused!==null&&$reused['texts']['AllmantVerksamheten']==="Bolaget bedriver konsultverksamhet.\nBolaget har sitt säte i Uppsala.");
check($reused['texts']['RedovisningsVarderingsprinciper']==='K2 enligt tillämpliga regler.');
check($reused['checks']===['Tillgangar'=>'100000','EgetKapital'=>'30000','EgetKapitalSkulder'=>'100000','AretsResultat'=>'20000']);
check($reused['values']['Tillgangar']==='100000');
check($reuse($reuseFixture,'5560000019')===null);
check($reuse($reuseFixture,'5560000001','2024-02-01')===null);
check($reuse($reuseFixture,'5560000001','2024-01-01','2024-12-31','EUR')['checks']===[]);
$badText=str_replace('<p>Bolaget bedriver konsultverksamhet.</p>','<script>bad</script>',$reuseFixture);
check(!isset($reuse($badText)['texts']['AllmantVerksamheten']));
$badContext=str_replace('name="base:AllmantVerksamheten" contextRef="p"','name="base:AllmantVerksamheten" contextRef="group"',$reuseFixture);
check(!isset($reuse($badContext)['texts']['AllmantVerksamheten']));
$continued=str_replace('name="base:AllmantVerksamheten" contextRef="p"','name="base:AllmantVerksamheten" contextRef="p" continuedAt="c"',$reuseFixture);
check(!isset($reuse($continued)['texts']['AllmantVerksamheten']));
$conflicting=str_replace('</html>','<ix:nonNumeric name="base:AllmantVerksamheten" contextRef="p">Annan text</ix:nonNumeric></html>',$reuseFixture);
check(!isset($reuse($conflicting)['texts']['AllmantVerksamheten']));
$modern=str_replace(['gaap/k2/risbs/2017-09-30/se-k2-risbs-2017-09-30.xsd','gen-base/2017-09-30'],['gaap/k2-all/ab/risbs/2024-09-12/se-k2-ab-risbs-2024-09-12.xsd','gen-base/2021-10-31'],$reuseFixture);
check($reuse($modern)===$reused);
$k3=str_replace(['gaap/k2/risbs/2017-09-30/se-k2-risbs-2017-09-30.xsd','gen-base/2017-09-30','format="ixt:numspacecomma">45,25'],['gaap/k3/risbs/2021-10-31/se-k3-risbs-2021-10-31.xsd','gen-base/2021-10-31','format="ixt:numcomma">45,25'],$reuseFixture);
$k3Result=$reuse($k3);
check($k3Result!==null&&$k3Result['framework']==='K3'&&$k3Result['values']['Soliditet']==='45.25');
check($k3Result['checks']===[]&&array_keys($k3Result['texts'])===['AllmantVerksamheten']);
check($reuse($k3,'5560000019')===null);
echo "Historical narrative, balance checks and K2 reuse safety passed\n";

// Reproduce the structure of a real K3 report without storing company data.
$roundingFixture=str_replace(
    ['scale="3" format="ixt:numspacecomma">1 234,5','unitRef="kr">1234500','unitRef="kr" sign="-">25000','decimals="0">100000</ix:nonFraction>','name="base:AllmantVerksamheten"'],
    ['decimals="-3" scale="3" format="ixt:numspacecomma">1 235','unitRef="kr" decimals="0">1234954','unitRef="kr" sign="-" decimals="0">1786029','decimals="0">1000167</ix:nonFraction>','name="base:VerksamhetenArtInriktning"'],
    $k3
);
$roundedFacts='
 <ix:nonFraction name="base:ResultatEfterFinansiellaPoster" contextRef="p" unitRef="kr" decimals="-3" scale="3" sign="-">1786</ix:nonFraction>
 <ix:nonFraction name="base:Tillgangar" contextRef="b" unitRef="kr" decimals="-3" scale="3">1000</ix:nonFraction>
';
$roundingFixture=str_replace('</html>',$roundedFacts.'</html>',$roundingFixture);
$roundingResult=$reuse($roundingFixture);
check($roundingResult['values']===['Nettoomsattning'=>'1234954','ResultatEfterFinansiellaPoster'=>'-1786029','Soliditet'=>'45.25','Tillgangar'=>'1000167']);
check($roundingResult['checks']===[]&&array_keys($roundingResult['texts'])===['AllmantVerksamheten']);
check($extract($roundingFixture)===array_diff_key($roundingResult['values'],['Tillgangar'=>true]));
foreach (['1234400','1234500','1235500'] as $wrong) {
    check(!isset($reuse(str_replace('1234954',$wrong,$roundingFixture))['values']['Nettoomsattning']));
}
check(!isset($reuse(str_replace('decimals="0">1234954','>1234954',$roundingFixture))['values']['Nettoomsattning']));
check(!isset($reuse(str_replace('decimals="-3" scale="3" format="ixt:numspacecomma">1 235','decimals="-2" scale="3" format="ixt:numspacecomma">1 235',$roundingFixture))['values']['Nettoomsattning']));
$extraExact='<ix:nonFraction name="base:Nettoomsattning" contextRef="p" unitRef="kr" decimals="0">1234955</ix:nonFraction>';
check(!isset($reuse(str_replace('</html>',$extraExact.'</html>',$roundingFixture))['values']['Nettoomsattning']));
check(!isset($reuse(str_replace('</html>',str_replace('unitRef="kr"','unitRef="invalid"',$extraExact).'</html>',$roundingFixture))['values']['Nettoomsattning']));
$aliasConflict='<ix:nonNumeric name="base:AllmantVerksamheten" contextRef="p">Annan verksamhet.</ix:nonNumeric>';
check(!isset($reuse(str_replace('</html>',$aliasConflict.'</html>',$roundingFixture))['texts']['AllmantVerksamheten']));
$roundingK2=str_replace('gaap/k3/risbs/2021-10-31/se-k3-risbs-2021-10-31.xsd','gaap/k2/risbs/2021-10-31/se-k2-risbs-2021-10-31.xsd',$roundingFixture);
check(!isset($reuse($roundingK2)['values']['Nettoomsattning']));
echo "K3 exact/rounded duplicates and activity alias passed\n";

$noteFixture=str_replace('</html>','
 <ix:nonNumeric name="base:AvskrivningarImmateriellaAnlaggningstillgangarKommentar" contextRef="p">Immateriella tillgångar skrivs av linjärt.</ix:nonNumeric>
 <ix:nonNumeric name="base:AvskrivningarMateriellaAnlaggningstillgangarKommentar" contextRef="p">Materiella tillgångar skrivs av linjärt.</ix:nonNumeric>
 <ix:nonNumeric name="base:RedovisningsprinciperTjansteOchEntreprenaduppdrag" contextRef="p">Uppdrag redovisas enligt huvudregeln.</ix:nonNumeric>
 <ix:nonNumeric name="base:RedovisningsprinciperAnskaffningsvardeEgentillverkadevaror" contextRef="p">Direkta tillverkningskostnader ingår.</ix:nonNumeric>
 <ix:nonNumeric name="base:NotExceptionellaIntakterKostnaderKommentar" contextRef="p">Ska inte återanvändas automatiskt.</ix:nonNumeric>
 </html>',$modern);
$noteResult=$reuse($noteFixture);
check(count($noteResult['texts'])===6);
check($noteResult['texts']['AvskrivningarMateriellaAnlaggningstillgangarKommentar']==='Materiella tillgångar skrivs av linjärt.');
check($noteResult['texts']['RedovisningsprinciperTjansteOchEntreprenaduppdrag']==='Uppdrag redovisas enligt huvudregeln.');
check(!isset($noteResult['texts']['NotExceptionellaIntakterKostnaderKommentar']));
$noteConflict=str_replace('</html>','<ix:nonNumeric name="base:RedovisningsprinciperTjansteOchEntreprenaduppdrag" contextRef="p">Annan uppgift</ix:nonNumeric></html>',$noteFixture);
check(!isset($reuse($noteConflict)['texts']['RedovisningsprinciperTjansteOchEntreprenaduppdrag']));
$noteWrongContext=str_replace('name="base:AvskrivningarMateriellaAnlaggningstillgangarKommentar" contextRef="p"','name="base:AvskrivningarMateriellaAnlaggningstillgangarKommentar" contextRef="group"',$noteFixture);
check(!isset($reuse($noteWrongContext)['texts']['AvskrivningarMateriellaAnlaggningstillgangarKommentar']));
echo "Additional K2 note allowlist and conflicts passed\n";
