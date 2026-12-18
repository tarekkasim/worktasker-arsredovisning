<?php
declare(strict_types=1);
require_once __DIR__.'/bolagsverket.php';

function wt_bv_document_id(mixed $id): bool {
    return is_string($id) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._~-]{0,255}$/D',$id)===1;
}
function wt_bv_date(mixed $date): bool {
    if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$m)) return false;
    return checkdate((int)$m[2],(int)$m[3],(int)$m[1]);
}
function wt_bv_parse_documents(array $data): ?array {
    if (!isset($data['dokument']) || !is_array($data['dokument']) || !array_is_list($data['dokument']) || count($data['dokument'])>500) return null;
    $result=[]; $seen=[];
    foreach ($data['dokument'] as $entry) {
        if (!is_array($entry)) return null;
        $id=$entry['dokumentId']??null;
        $end=$entry['rapporteringsperiodTom']??null;
        $registered=$entry['registreringstidpunkt']??null;
        $format=$entry['filformat']??null;
        if (!wt_bv_document_id($id) || !wt_bv_date($end) ||
            !is_string($registered) || strlen($registered)>64 || !wt_bv_date(substr($registered,0,10)) ||
            !is_string($format) || !preg_match('/^[A-Za-z0-9.+\/_-]{1,80}$/D',$format) || isset($seen[$id])) return null;
        $seen[$id]=true;
        $result[]=['id'=>$id,'periodEnd'=>$end,'registered'=>substr($registered,0,10),'format'=>$format];
    }
    usort($result,static fn($a,$b)=>strcmp($b['periodEnd'],$a['periodEnd']) ?: strcmp($b['registered'],$a['registered']) ?: strcmp($a['id'],$b['id']));
    return $result;
}
function wt_bv_history_token(string $private,string $environment): array {
    $endpoints=wt_bv_endpoints($environment);
    $credentials=wt_bv_credentials($private,$environment);
    if ($endpoints===null || $credentials===null) return [503,null];
    [$status,$body]=wt_bv_post($endpoints['token'],[
        'Accept: application/json','Content-Type: application/x-www-form-urlencoded',
    ],http_build_query(['grant_type'=>'client_credentials','scope'=>'vardefulla-datamangder:read']),$credentials);
    if ($status===429) return [429,null];
    $token=is_array($body)?($body['access_token']??null):null;
    if ($status!==200 || !is_string($token) || !preg_match('/^[A-Za-z0-9._~+\/=\-]{1,16384}$/D',$token)) return [503,null];
    return [200,$token];
}
function wt_bv_document_list(string $environment,string $token,string $org): array {
    $endpoint=wt_bv_endpoints($environment);
    if ($endpoint===null) return [503,null];
    [$status,$body]=wt_bv_post(dirname($endpoint['org']).'/dokumentlista',[
        'Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token,
    ],json_encode(['identitetsbeteckning'=>$org],JSON_THROW_ON_ERROR));
    if ($status===404) return [404,null];
    if ($status===429) return [429,null];
    if ($status!==200 || !is_array($body)) return [503,null];
    $docs=wt_bv_parse_documents($body);
    return $docs===null?[503,null]:[200,$docs];
}
// Called only after checking the document's ID against this organisation's
// current results. Respond with a bounded raw archive, never execute/extract it.
function wt_bv_document_download(string $environment,string $token,string $id): array {
    if (!wt_bv_document_id($id)) return [400,null];
    $endpoint=wt_bv_endpoints($environment);
    if ($endpoint===null) return [503,null];
    $ch=curl_init(dirname($endpoint['org']).'/dokument/'.rawurlencode($id));
    $body='';
    curl_setopt_array($ch,[
        CURLOPT_HTTPHEADER=>['Accept: application/zip','Authorization: Bearer '.$token],
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>20,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body): int {
            if (strlen($body)+strlen($chunk)>16*1024*1024) return 0;
            $body.=$chunk; return strlen($chunk);
        },
    ]);
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($status===404) return [404,null];
    if ($status===429) return [429,null];
    if ($ok===false || $status!==200 || !str_starts_with($body,"PK\x03\x04")) return [503,null];
    return [200,$body];
}
