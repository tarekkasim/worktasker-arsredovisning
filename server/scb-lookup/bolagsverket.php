<?php
declare(strict_types=1);

// Bolagsverket High Value Datasets v1. Credentials reside outside all web roots.
// The environment is selected by the server, never by a request parameter.
function wt_bv_endpoints(string $environment): ?array {
    return match ($environment) {
        'test' => [
            'token' => 'https://portal-accept2.api.bolagsverket.se/oauth2/token',
            'org' => 'https://gw-accept2.api.bolagsverket.se/vardefulla-datamangder/v1/organisationer',
        ],
        'live' => [
            'token' => 'https://portal.api.bolagsverket.se/oauth2/token',
            'org' => 'https://gw.api.bolagsverket.se/vardefulla-datamangder/v1/organisationer',
        ],
        default => null,
    };
}

function wt_bv_credentials(string $private, string $environment): ?array {
    if (wt_bv_endpoints($environment) === null) return null;
    $path = $private.'/.worktasker-bolagsverket-'.$environment.'.json';
    if (!is_file($path) || is_link($path) || !is_readable($path)) return null;
    // Refuse credentials accessible to group or other local users.
    $mode = fileperms($path);
    if ($mode === false || ($mode & 0077) !== 0) return null;
    $raw = file_get_contents($path, false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) return null;
    $data = json_decode($raw, true);
    if (!is_array($data)) return null;
    foreach (['client_id','client_secret'] as $field) {
        if (!is_string($data[$field] ?? null) ||
            !preg_match('/^[\x21-\x7e]{1,2048}$/D', $data[$field])) return null;
    }
    // A colon is not valid in the Basic authentication username.
    if (str_contains($data['client_id'], ':')) return null;
    return ['client_id'=>$data['client_id'], 'client_secret'=>$data['client_secret']];
}

function wt_bv_name(array $data, string $org): ?string {
    $records = $data['organisationer'] ?? null;
    if (!is_array($records)) return null;
    $matches = [];
    foreach ($records as $record) {
        if (!is_array($record)) continue;
        $id = $record['organisationsidentitet']['identitetsbeteckning'] ?? null;
        if (!is_string($id) || str_replace('-', '', $id) !== $org) continue;
        $names = $record['organisationsnamn']['organisationsnamnLista'] ?? null;
        if (!is_array($names)) continue;
        foreach ($names as $item) {
            if (!is_array($item) || ($item['organisationsnamntyp']['kod'] ?? null) !== 'FORETAGSNAMN') continue;
            $name = $item['namn'] ?? null;
            if (is_string($name) && trim($name) !== '' && strlen($name) <= 512 &&
                preg_match('//u', $name) && !preg_match('/[\x00-\x1f\x7f]/', $name))
                $matches[] = trim($name);
        }
    }
    $matches = array_values(array_unique($matches));
    return count($matches) === 1 ? $matches[0] : null;
}

// Bound requests to fixed HTTPS endpoints. Never expose response bodies, tokens
// or client credentials to the browser or logs.
function wt_bv_post(string $url, array $headers, string $payload, ?array $credentials=null): array {
    $ch = curl_init($url);
    $body = '';
    $options = [
        CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$payload, CURLOPT_HTTPHEADER=>$headers,
        CURLOPT_FOLLOWLOCATION=>false, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>8,
        CURLOPT_WRITEFUNCTION=>static function($ch, string $chunk) use (&$body): int {
            if (strlen($body)+strlen($chunk)>1048576) return 0;
            $body.=$chunk;
            return strlen($chunk);
        },
    ];
    if ($credentials !== null) {
        $options[CURLOPT_HTTPAUTH]=CURLAUTH_BASIC;
        $options[CURLOPT_USERPWD]=$credentials['client_id'].':'.$credentials['client_secret'];
    }
    curl_setopt_array($ch,$options);
    $ok=curl_exec($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$ok===false ? 503 : $status, json_decode($body,true)];
}

function wt_bv_lookup(string $private, string $environment, string $org): array {
    if (!preg_match('/^[0-9]{10}$/D', $org)) return [400,null];
    $endpoints=wt_bv_endpoints($environment);
    $credentials=wt_bv_credentials($private,$environment);
    if ($endpoints===null || $credentials===null) return [503,null];
    // Caller must enforce a shared per-environment limit before using this adapter.
    [$status,$tokenResponse]=wt_bv_post($endpoints['token'],[
        'Accept: application/json','Content-Type: application/x-www-form-urlencoded',
    ],http_build_query(['grant_type'=>'client_credentials','scope'=>'vardefulla-datamangder:read']),$credentials);
    if ($status===429) return [429,null];
    $token=is_array($tokenResponse)?($tokenResponse['access_token']??null):null;
    if ($status!==200 || !is_string($token) || !preg_match('/^[A-Za-z0-9._~+\/=\-]{1,16384}$/D',$token)) return [503,null];
    [$status,$response]=wt_bv_post($endpoints['org'],[
        'Accept: application/json','Content-Type: application/json','Authorization: Bearer '.$token,
    ],json_encode(['identitetsbeteckning'=>$org],JSON_THROW_ON_ERROR));
    if ($status===404) return [404,null];
    if ($status===429) return [429,null];
    if ($status!==200 || !is_array($response)) return [503,null];
    if (($response['organisationer']??null)===[]) return [404,null];
    $name=wt_bv_name($response,$org);
    return $name===null?[503,null]:[200,$name];
}
