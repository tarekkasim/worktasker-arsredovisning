<?php
declare(strict_types=1);
require_once __DIR__.'/history-lib.php';

function wt_bv_company_text(mixed $value,int $max=512): ?string {
    if (!is_string($value)||strlen($value)>$max||!preg_match('//u',$value)||
        preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f<>]/',$value)) return null;
    $value=trim($value);
    return $value===''?null:$value;
}
function wt_bv_company_field(array $record,string $key,string $field,int $max=512): ?string {
    $data=$record[$key]??null;
    return is_array($data)&&($data['fel']??null)===null
        ?wt_bv_company_text($data[$field]??null,$max):null;
}
function wt_bv_company_parse(array $body,string $org): ?array {
    $records=$body['organisationer']??null;
    if (!is_array($records)||!array_is_list($records)) return null;
    $matches=array_values(array_filter($records,static fn($r)=>is_array($r)&&
        is_string($r['organisationsidentitet']['identitetsbeteckning']??null)&&
        str_replace('-','',$r['organisationsidentitet']['identitetsbeteckning'])===$org));
    if (count($matches)!==1) return null;
    $r=$matches[0];
    $name=wt_bv_name($body,$org);
    if ($name===null||($r['organisationsnamn']['fel']??null)!==null) return null;
    $activity=wt_bv_company_field($r,'verksamhetsbeskrivning','beskrivning',12000);
    $form=wt_bv_company_field($r,'organisationsform','klartext');
    $date=wt_bv_company_field($r,'organisationsdatum','registreringsdatum');
    $active=wt_bv_company_field($r,'verksamOrganisation','kod');
    $sni=[];
    $industry=$r['naringsgrenOrganisation']??null;
    if (is_array($industry)&&($industry['fel']??null)===null&&is_array($industry['sni']??null)) {
        foreach(array_slice($industry['sni'],0,30) as $entry) {
            if (!is_array($entry)) continue;
            $code=$entry['kod']??null;
            $label=wt_bv_company_text($entry['klartext']??null);
            if(is_string($code)&&preg_match('/^[0-9]{2,5}$/D',$code)&&$label!==null)
                $sni[]=['code'=>$code,'label'=>$label];
        }
    }
    return ['orgnr'=>$org,'source'=>'bolagsverket','name'=>$name,'activity'=>$activity,
        'form'=>$form,'registered'=>wt_bv_date($date)?$date:null,
        'active'=>in_array($active,['JA','NEJ'],true)?$active:null,'sni'=>$sni];
}
