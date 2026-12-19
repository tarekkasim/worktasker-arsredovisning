<?php
declare(strict_types=1);
require_once __DIR__.'/history-lib.php';

const WT_BV_XBRLI='http://www.xbrl.org/2003/instance';
const WT_BV_IX=['http://www.xbrl.org/2008/inlineXBRL','http://www.xbrl.org/2013/inlineXBRL'];
const WT_BV_METRICS=['Nettoomsattning','ResultatEfterFinansiellaPoster','Soliditet'];
const WT_BV_CHECKS=['Tillgangar','EgetKapital','EgetKapitalSkulder','AretsResultat'];
const WT_BV_TEXTS=['AllmantVerksamheten','RedovisningsVarderingsprinciper',
    'AvskrivningarImmateriellaAnlaggningstillgangarKommentar','AvskrivningarMateriellaAnlaggningstillgangarKommentar',
    'RedovisningsprinciperTjansteOchEntreprenaduppdrag','RedovisningsprinciperAnskaffningsvardeEgentillverkadevaror'];

// Exact decimal normalization; no float rounding, guessing or arithmetic on
// untrusted markup. Only the transformations explicitly understood here.
function wt_bv_comparison_number(DOMElement $n, bool $percent): ?string {
    if ($n->hasAttribute('continuedAt') || $n->hasAttribute('target') ||
        $n->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance','nil')==='true' ||
        $n->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance','nil')==='1') return null;
    // Do not infer the meaning of nested/excluded text.
    foreach ($n->childNodes as $child) if ($child instanceof DOMElement) return null;
    $raw=trim($n->textContent);
    $format=$n->getAttribute('format');
    if ($format!=='') {
        $parts=explode(':',$format);
        if (count($parts)!==2 || !in_array($n->lookupNamespaceURI($parts[0]),[
            'http://www.xbrl.org/inlineXBRL/transformation/2010-04-20',
            'http://www.xbrl.org/inlineXBRL/transformation/2011-07-31',
            'http://www.xbrl.org/inlineXBRL/transformation/2015-02-26',
        ],true)) return null;
        if ($parts[1]==='numspacecomma') {
            if (!preg_match('/^(?:[0-9]+|[0-9]{1,3}(?:[ \x{00a0}\x{202f}][0-9]{3})+)(?:,[0-9]+)?$/uD',$raw)) return null;
            $raw=str_replace([' ', "\u{00a0}", "\u{202f}", ','],['','','','.'],$raw);
        } elseif ($parts[1]==='numcomma') {
            if (!preg_match('/^[0-9]+(?:,[0-9]+)?$/D',$raw)) return null;
            $raw=str_replace(',','.',$raw);
        } elseif ($parts[1]==='numdotdecimal') {
            if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/D',$raw)) return null;
        } else return null;
    }
    if (!preg_match('/^([0-9]{1,16})(?:\.([0-9]{1,8}))?$/D',$raw,$m)) return null;
    $sign=$n->getAttribute('sign');
    if (!in_array($sign,['','-'],true)) return null;
    $scale=$n->getAttribute('scale');
    if ($scale!=='' && !preg_match('/^-?[0-6]$/D',$scale)) return null;
    $fraction=$m[2]??'';
    $digits=$m[1].$fraction;
    $point=strlen($m[1])+(int)$scale+($percent?2:0);
    if ($point<=0) {$digits=str_repeat('0',1-$point).$digits;$point=1;}
    if ($point>strlen($digits)) $digits.=str_repeat('0',$point-strlen($digits));
    $whole=ltrim(substr($digits,0,$point),'0');
    $whole=$whole===''?'0':$whole;
    $tail=rtrim(substr($digits,$point),'0');
    if (strlen($whole)>12 || strlen($tail)>6 || (!$percent && $tail!=='')) return null;
    return (($sign==='-'&&($whole!=='0'||$tail!==''))?'-':'').$whole.($tail!==''?'.'.$tail:'');
}

// Reconcile only K3 monetary duplicates that have an explicitly exact
// whole-currency amount and compatible, explicitly rounded alternatives.
// Never choose between competing exact amounts, ambiguous half-way rounding,
// missing precision metadata or figures not aligned to their declared rounding.
function wt_bv_k3_money_duplicates(array $facts): ?string {
    if (!$facts) return null;
    $first=$facts[0]['value'];
    $allEqual=true;
    foreach ($facts as $fact) if ($fact['value']!==$first) {$allEqual=false;break;}
    if ($allEqual) return $first;
    if (PHP_INT_SIZE<8) return null;
    $exact=null;
    foreach ($facts as $fact) {
        if ($fact['decimals']==='0'||$fact['decimals']==='INF') {
            if ($exact!==null&&$exact!==$fact['value']) return null;
            $exact=$fact['value'];
        }
    }
    if ($exact===null) return null;
    foreach ($facts as $fact) {
        if ($fact['decimals']==='0'||$fact['decimals']==='INF') continue;
        if (!preg_match('/^-[1-6]$/D',$fact['decimals'])) return null;
        $step=10**(-(int)$fact['decimals']);
        $rounded=(int)$fact['value'];
        if ($rounded%$step!==0 || 2*abs((int)$exact-$rounded)>=$step) return null;
    }
    return $exact;
}

function wt_bv_comparison_qname(DOMElement $n,string $value): ?array {
    if (!preg_match('/^([A-Za-z_][A-Za-z0-9_.-]*):([A-Za-z_][A-Za-z0-9_.-]*)$/D',$value,$m)) return null;
    $ns=$n->lookupNamespaceURI($m[1]);
    return $ns===null?null:[$ns,$m[2]];
}
function wt_bv_comp_single(DOMXPath $x,string $query,DOMElement $node): ?DOMElement {
    $items=$x->query($query,$node);
    return $items!==false && $items->length===1 && $items->item(0) instanceof DOMElement?$items->item(0):null;
}

// Read only supported plain narrative markup. Never import HTML, links,
// continuation chains, hidden/excluded text, transforms or embedded objects.
function wt_bv_narrative_text(DOMElement $fact): ?string {
    if ($fact->hasAttribute('continuedAt')||$fact->hasAttribute('target')||
        $fact->hasAttribute('format')||$fact->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance','nil')==='true'||
        $fact->getAttributeNS('http://www.w3.org/2001/XMLSchema-instance','nil')==='1') return null;
    $read=static function(DOMNode $node,int $depth=0) use (&$read): ?string {
        if ($depth>16) return null;
        if ($node instanceof DOMText) return $node->nodeValue;
        if (!$node instanceof DOMElement) return null;
        if ($depth>0 && ($node->namespaceURI!=='http://www.w3.org/1999/xhtml'||
            !in_array($node->localName,['p','div','span','br','strong','b','em','i','ul','ol','li'],true))) return null;
        $out='';
        foreach($node->childNodes as $child) {
            $part=$read($child,$depth+1);
            if ($part===null||strlen($out)+strlen($part)>20000) return null;
            $out.=$part;
        }
        if ($depth>0&&in_array($node->localName,['p','div','br','li'],true)) $out.="\n";
        return $out;
    };
    $text=$read($fact);
    if ($text===null||!preg_match('//u',$text)||preg_match('/[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$text)) return null;
    $text=trim(str_replace(["\r\n","\r"],"\n",$text));
    return $text===''||strlen($text)>12000?null:$text;
}

// K2 and the explicitly supported K3 standalone entry point, for exactly the requested legal entity and
// reporting period. Unit, QName namespaces and context are checked, not prefixes.
function wt_bv_comparison_xml(string $xml,string $org,string $start,string $end,string $currency,bool $reuse=false): ?array {
    if (!class_exists('DOMDocument') || strlen($xml)>4000000 || str_contains($xml,"\0") ||
        stripos($xml,'<!DOCTYPE')!==false || stripos($xml,'<!ENTITY')!==false ||
        !wt_bv_date($start)||!wt_bv_date($end)||$start>$end||!in_array($currency,['SEK','EUR'],true)) return null;
    $old=libxml_use_internal_errors(true);
    try {
        $d=new DOMDocument();
        if (!$d->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING) || $d->doctype!==null) return null;
        $x=new DOMXPath($d);
        $x->registerNamespace('xbrli',WT_BV_XBRLI);
        $x->registerNamespace('link','http://www.xbrl.org/2003/linkbase');
        $version=null;$framework=null;$coa=false;
        foreach ($x->query('//link:schemaRef') as $schema) {
            $href=$schema->getAttributeNS('http://www.w3.org/1999/xlink','href');
            if (preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/gaap/k2/(risbs|risab|raibs|raiab|full|rcoa)/(2017-09-30|2021-10-31)/se-k2-\1-\2\.xsd$~D',$href,$m)) {
                if (($framework!==null&&$framework!=='K2')||($version!==null && $version!==$m[2])) return null;
                $version=$m[2];$framework='K2';
            } elseif (preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/gaap/k2-all/ab/(risbs|risab|raibs|raiab)/2024-09-12/se-k2-ab-\1-2024-09-12\.xsd$~D',$href)) {
                if (($framework!==null&&$framework!=='K2')||($version!==null && $version!=='2024-09-12')) return null;
                $version='2024-09-12';$framework='K2';
            } elseif (preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/gaap/k3/risbs/2021-10-31/se-k3-risbs-2021-10-31\.xsd$~D',$href)) {
                if (($framework!==null&&$framework!=='K3')||($version!==null&&$version!=='2021-10-31')) return null;
                $version='2021-10-31';$framework='K3';
            } elseif (preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/gaap/coa/rplc/2020-12-01/se-coa-rplc-2020-12-01\.xsd$~D',$href)) {
                $coa=true;
            } elseif (!preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/misc/race/(2017-09-30|2021-10-31)/se-misc-race-\1\.xsd$~D',$href)) return null;
        }
        if ($version===null||($coa&&$framework!=='K3')) return null;
        $conceptNamespace='http://www.taxonomier.se/se/fr/gen-base/'.($version==='2024-09-12'?'2021-10-31':$version);
        $contexts=[];$seen=[];
        foreach ($x->query('//xbrli:context') as $context) {
            $id=$context->getAttribute('id');
            if ($id===''||isset($seen[$id])) return null;
            $seen[$id]=true;
            $entity=wt_bv_comp_single($x,'./xbrli:entity/xbrli:identifier',$context);
            if ($entity===null || !in_array($entity->getAttribute('scheme'),['http://www.bolagsverket.se','https://www.bolagsverket.se'],true) ||
                str_replace('-','',trim($entity->textContent))!==$org ||
                $x->query('.//xbrli:segment/*|.//xbrli:scenario/*',$context)->length!==0) continue;
            $s=wt_bv_comp_single($x,'./xbrli:period/xbrli:startDate',$context);
            $e=wt_bv_comp_single($x,'./xbrli:period/xbrli:endDate',$context);
            $i=wt_bv_comp_single($x,'./xbrli:period/xbrli:instant',$context);
            if ($s!==null&&$e!==null&&$i===null&&trim($s->textContent)===$start&&trim($e->textContent)===$end) $contexts[$id]='duration';
            if ($i!==null&&$s===null&&$e===null&&trim($i->textContent)===$end) $contexts[$id]='instant';
        }
        // Require an exact duration even when only soliditet is available.
        if (!in_array('duration',$contexts,true)) return null;
        $units=[];$seen=[];
        foreach ($x->query('//xbrli:unit') as $unit) {
            $id=$unit->getAttribute('id');
            if ($id===''||isset($seen[$id])) return null;
            $seen[$id]=true;
            $measure=wt_bv_comp_single($x,'./xbrli:measure',$unit);
            if ($measure===null || $x->query('./*',$unit)->length!==1) continue;
            $units[$id]=wt_bv_comparison_qname($measure,trim($measure->textContent));
        }
        $values=[];$invalid=[];$texts=[];$invalidTexts=[];$k3Money=[];
        foreach ($x->query('//*[local-name()="nonFraction"]') as $fact) {
            if (!$fact instanceof DOMElement||!in_array($fact->namespaceURI,WT_BV_IX,true)) continue;
            $q=wt_bv_comparison_qname($fact,$fact->getAttribute('name'));
            if ($q===null||$q[0]!==$conceptNamespace||!in_array($q[1],$reuse?array_merge(WT_BV_METRICS,$framework==='K2'?WT_BV_CHECKS:['Tillgangar']):WT_BV_METRICS,true)) continue;
            $metric=$q[1];$percent=$metric==='Soliditet';
            if (($contexts[$fact->getAttribute('contextRef')]??null)!==(($percent||in_array($metric,['Tillgangar','EgetKapital','EgetKapitalSkulder'],true))?'instant':'duration')) continue;
            $unit=$units[$fact->getAttribute('unitRef')]??null;
            $expected=$percent?[WT_BV_XBRLI,'pure']:['http://www.xbrl.org/2003/iso4217',$currency];
            $value=$unit===$expected?wt_bv_comparison_number($fact,$percent):null;
            // Unsupported units/transforms or nil still invalidate the metric.
            if ($value===null) {$invalid[$metric]=true;continue;}
            if ($framework==='K3'&&!$percent) {
                $k3Money[$metric][]=['value'=>$value,'decimals'=>$fact->hasAttribute('precision')?'':$fact->getAttribute('decimals')];
                $values[$metric]=$value;
                continue;
            }
            // K2 and percentage duplicate handling is deliberately unchanged.
            if (isset($values[$metric])&&$values[$metric]!==$value) {$invalid[$metric]=true;continue;}
            $values[$metric]=$value;
        }
        foreach ($k3Money as $metric=>$facts) {
            $value=wt_bv_k3_money_duplicates($facts);
            if ($value===null) $invalid[$metric]=true;
            else $values[$metric]=$value;
        }
        $values=array_diff_key($values,$invalid);
        if (!$reuse) return $values;
        foreach ($x->query('//*[local-name()="nonNumeric"]') as $fact) {
            if (!$fact instanceof DOMElement||!in_array($fact->namespaceURI,WT_BV_IX,true)) continue;
            $q=wt_bv_comparison_qname($fact,$fact->getAttribute('name'));
            if ($q===null||$q[0]!==$conceptNamespace||!in_array($q[1],$framework==='K2'?WT_BV_TEXTS:['AllmantVerksamheten','VerksamhetenArtInriktning'],true)||
                ($contexts[$fact->getAttribute('contextRef')]??null)!=='duration') continue;
            // K3 calls the equivalent historical activity description
            // VerksamhetenArtInriktning. Treat differing aliases as conflicts.
            $key=$framework==='K3'&&$q[1]==='VerksamhetenArtInriktning'?'AllmantVerksamheten':$q[1];
            $value=wt_bv_narrative_text($fact);
            if ($value===null||(isset($texts[$key])&&$texts[$key]!==$value)) {$invalidTexts[$key]=true;continue;}
            $texts[$key]=$value;
        }
        return ($framework==='K3'?['framework'=>'K3']:[])+['values'=>array_intersect_key($values,array_flip(array_merge(WT_BV_METRICS,['Tillgangar']))),
            'checks'=>$framework==='K2'?array_intersect_key($values,array_flip(WT_BV_CHECKS)):[],
            'texts'=>array_diff_key($texts,$invalidTexts)];
    } finally {libxml_clear_errors();libxml_use_internal_errors($old);}
}

// Ignore only an independently classified revision report, never a second
// annual report or an unrecognized XHTML document.
function wt_bv_audit_xml(string $xml): bool {
    if (str_contains($xml,"\0")||stripos($xml,'<!DOCTYPE')!==false||stripos($xml,'<!ENTITY')!==false) return false;
    $old=libxml_use_internal_errors(true);
    try {
        $d=new DOMDocument();
        if (!$d->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)||$d->doctype!==null) return false;
        $x=new DOMXPath($d);
        $x->registerNamespace('link','http://www.xbrl.org/2003/linkbase');
        $refs=$x->query('//link:schemaRef');
        return $refs->length===1 && preg_match('~^https?://xbrl\.taxonomier\.se/se/fr/ar/rar/2017-09-30/se-ar-rar-2017-09-30\.xsd$~D',$refs->item(0)->getAttributeNS('http://www.w3.org/1999/xlink','href'))===1;
    } finally {libxml_clear_errors();libxml_use_internal_errors($old);}
}

// ZIP is read in a private bounded temporary file; no extraction to disk,
// no external XML resources or rendering and no filename supplied by a caller.
function wt_bv_comparison_zip(string $raw,string $private,string $org,string $start,string $end,string $currency,bool $reuse=false): ?array {
    if (!class_exists('ZipArchive') || strlen($raw)>16*1024*1024) return null;
    $old=umask(0077);
    try {$tmp=tempnam($private,'wt-bv-compare-');}
    finally {umask($old);}
    if ($tmp===false) return null;
    try {
        if (file_put_contents($tmp,$raw)!==strlen($raw)) return null;
        $zip=new ZipArchive();
        if ($zip->open($tmp)!==true) return null;
        try {
            if ($zip->numFiles>30) return null;
            $selected=null;$total=0;
            for ($i=0;$i<$zip->numFiles;$i++) {
                $stat=$zip->statIndex($i);
                if (!is_array($stat)||!is_string($stat['name']??null)) return null;
                if (!preg_match('/\.(?:xhtml|html|htm)$/iD',$stat['name'])) continue;
                if ($stat['size']<1||$stat['size']>4000000||($total+=$stat['size'])>8000000) return null;
                $xml=$zip->getFromIndex($i,4000000);
                if (!is_string($xml)||strlen($xml)!==$stat['size']) return null;
                if (wt_bv_audit_xml($xml)) continue;
                $data=wt_bv_comparison_xml($xml,$org,$start,$end,$currency,$reuse);
                if ($data===null||$selected!==null) return null;
                $selected=$data;
            }
            return $selected;
        } finally {$zip->close();}
    } finally {unlink($tmp);}
}
