<?php
declare(strict_types=1);

// Resolve the approved deployment layout from the filesystem, never from
// caller-controlled host headers. All layouts keep credentials outside webroots.
function wt_scb_layout(string $directory): ?array {
    if (basename($directory) !== 'scb-lookup') return null;
    $site = dirname($directory);
    if (basename($site) === 'betalning-preview') {
        $site = dirname($site);
        if (basename($site) !== 'arsredovisning.worktasker.se') return null;
    }
    $domain = basename($site);
    if (!in_array($domain, ['arsredovisning.worktasker.se', 'test-arsredovisning.worktasker.se'], true)) return null;
    return ['origin' => 'https://'.$domain, 'private' => dirname($site)];
}

function wt_scb_number(string $number): ?string {
    if (!preg_match('/^(556|559)[0-9]{3}-?[0-9]{4}$/D', $number)) return null;
    $digits = str_replace('-', '', $number);
    $sum = 0;
    for ($i=0; $i<10; $i++) {
        $n=(int)$digits[$i] * ($i%2===0 ? 2 : 1);
        $sum += $n > 9 ? $n-9 : $n;
    }
    return $sum%10===0 ? $digits : null;
}

function wt_scb_name(array $data,string $org): ?string {
    $id = $data['peOrgNr'] ?? $data['orgNr'] ?? null;
    if (!is_string($id) || !in_array(str_replace('-', '', $id), [$org,'16'.$org], true)) return null;
    $name = $data['namn'] ?? null;
    if (!is_string($name) || !preg_match('//u',$name) || strlen($name)>512 || trim($name)==='') return null;
    return trim($name);
}

// One lock for the shared SCB key: max 4 requests/sec and 10/minute per caller.
function wt_scb_limit(string $path,string $caller,float $now): bool {
    $old=umask(0077);
    $f=fopen($path,'c+');
    umask($old);
    if (!$f) return false;
    try {
        if (!flock($f,LOCK_EX)) return false;
        $raw=stream_get_contents($f);
        $data=json_decode($raw ?: '[]',true);
        if (!is_array($data)) return false;
        $data=array_values(array_filter($data,static fn($r)=>is_array($r)&&is_numeric($r[0]??null)&&is_string($r[1]??null)&&$r[0]>$now-60&&$r[0]<=$now));
        if (count(array_filter($data,static fn($r)=>$r[0]>$now-1))>=4 ||
            count(array_filter($data,static fn($r)=>hash_equals($caller,$r[1])))>=10) return false;
        $data[]=[$now,$caller];
        rewind($f);
        if (!ftruncate($f,0) || fwrite($f,json_encode($data,JSON_THROW_ON_ERROR))===false || !fflush($f)) return false;
        return true;
    } finally { flock($f,LOCK_UN); fclose($f); }
}

function wt_scb_request(string $key,string $org): array {
    $ch=curl_init('https://apiafr.scb.se/v1/juridiskaenheter/16'.$org);
    $body='';
    curl_setopt_array($ch,[
        CURLOPT_HTTPHEADER=>['Accept: application/json','X-API-Key: '.$key],
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body): int {
            if (strlen($body)+strlen($chunk)>65536) return 0;
            $body.=$chunk; return strlen($chunk);
        },
    ]);
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($ok===false) return [503,null];
    if ($status===404) return [404,null];
    if ($status===429) return [429,null];
    if ($status!==200) return [503,null];
    $data=json_decode($body,true);
    $name=is_array($data)?wt_scb_name($data,$org):null;
    return $name===null?[503,null]:[200,$name];
}
