<?php
declare(strict_types=1);
// Server-only TellusTalk credentials. Never accept a provider URL or destination from the browser.
const WT_SIGN_HOST = 'https://k8api.tellustalk.com';
const WT_SIGN_MAX_PDF = 8 * 1024 * 1024;
function wt_sign_return(string $mode,string $outcome): string {
    if (!in_array($mode,['test','live'],true)||!in_array($outcome,['success','fail'],true)) throw new InvalidArgumentException('Invalid return');
    return WT_ORDER_ORIGIN.($mode==='test'?'/betalning-preview/':'/').'?worktasker_signing='.$outcome;
}
function wt_sign_payload(string $pdf,string $mode): array {
    $raw=base64_decode($pdf,true);
    if ($raw===false||strlen($raw)>WT_SIGN_MAX_PDF||!str_starts_with($raw,'%PDF-')) throw new InvalidArgumentException('Invalid PDF');
    return [
        'attachment'=>['name'=>'Arsredovisning.pdf','content_transfer_encoding'=>'base64','content_type'=>'application/pdf','payload'=>base64_encode($raw)],
        'job_name'=>'Årsredovisning – WorkTasker',
        'language'=>'sv','redirect_method'=>0,
        'success_redirect_url'=>wt_sign_return($mode,'success'),
        'fail_redirect_url'=>wt_sign_return($mode,'fail')
    ];
}
function wt_sign_id(mixed $id): bool { return is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)===1; }
function wt_sign_url(mixed $url): bool {
    return is_string($url)&&parse_url($url,PHP_URL_SCHEME)==='https'
        &&parse_url($url,PHP_URL_HOST)==='k8api.tellustalk.com'
        &&parse_url($url,PHP_URL_USER)===null&&parse_url($url,PHP_URL_PASS)===null
        &&(parse_url($url,PHP_URL_PORT)===null||parse_url($url,PHP_URL_PORT)===443)
        &&str_starts_with((string)parse_url($url,PHP_URL_PATH),'/menu/v1/');
}
function wt_sign_call(array $config,string $action,array $payload): array {
    $user=$config['username']??null; $password=$config['password']??null;
    if (!is_string($user)||$user===''||str_contains($user,':')||!is_string($password)||$password==='') throw new RuntimeException('Invalid provider configuration');
    $url=WT_SIGN_HOST.($action==='multi_create'?'/api/ebox/v1':($action==='create'?'/ebox/websign/v1':'/ebox/websign/get_job_data?'.http_build_query($payload,'','&',PHP_QUERY_RFC3986)));
    $ch=curl_init($url); $raw='';
    curl_setopt_array($ch,[CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$user.':'.$password,
        CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/json'],
        CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>30,
        CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
        CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$raw): int {
            if(strlen($raw)+strlen($chunk)>48*1024*1024)return 0;
            $raw.=$chunk;return strlen($chunk);
        }]);
    if (in_array($action,['create','multi_create'],true))curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if($ok===false||$status<200||$status>=300)throw new RuntimeException('Provider unavailable');
    $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if(!is_array($data))throw new RuntimeException('Invalid provider response');
    return $data;
}
function wt_sign_db(string $path): PDO {
    if(is_link($path))throw new RuntimeException('Invalid database');
    umask(0077);
    $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    chmod($path,0600);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS jobs (id TEXT PRIMARY KEY, order_id TEXT NOT NULL, pdf_hash TEXT NOT NULL, created_at INTEGER NOT NULL, url TEXT NOT NULL, UNIQUE(order_id,pdf_hash))');
    return $db;
}
function wt_sign_job(PDO $db,string $id,string $order): ?array {
    if(!wt_sign_id($id))return null;
    $q=$db->prepare('SELECT * FROM jobs WHERE id=? AND order_id=?');$q->execute([$id,$order]);
    return $q->fetch(PDO::FETCH_ASSOC)?:null;
}
function wt_sign_start(PDO $db,string $order,array $payload,callable $provider): array {
    $hash=hash('sha256',$payload['attachment']['payload']);
    $db->exec('BEGIN IMMEDIATE');
    try {
        $q=$db->prepare('SELECT * FROM jobs WHERE order_id=? AND pdf_hash=?');$q->execute([$order,$hash]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if($row){$db->exec('COMMIT');return ['job_uuid'=>$row['id'],'redirect_url'=>$row['url']];}
        $q=$db->prepare('SELECT COUNT(*) FROM jobs WHERE order_id=? AND created_at>?');$q->execute([$order,time()-86400]);
        if((int)$q->fetchColumn()>=5)throw new RuntimeException('Signing limit');
        $job=$provider('create',$payload);
        if(!wt_sign_id($job['job_uuid']??null)||!wt_sign_url($job['redirect_url']??null))throw new RuntimeException('Invalid signing job');
        $q=$db->prepare('INSERT INTO jobs(id,order_id,pdf_hash,created_at,url) VALUES(?,?,?,?,?)');
        $q->execute([$job['job_uuid'],$order,$hash,time(),$job['redirect_url']]);
        $db->exec('COMMIT');
        return ['job_uuid'=>$job['job_uuid'],'redirect_url'=>$job['redirect_url']];
    }catch(Throwable $e){$db->exec('ROLLBACK');throw $e;}
}
function wt_sign_result(string $id,array $data,bool $download): array {
    if(($data['job_uuid']??null)!==$id)throw new RuntimeException('Job mismatch');
    if(($data['status']??null)!=='EBOX_SUCCESS')return ['status'=>'pending'];
    $files=$data['signed_files_list']??null;
    if(!is_array($files)||count($files)!==1||($files[0]['content_type']??null)!=='application/pdf')throw new RuntimeException('Signed PDF unavailable');
    if(!$download)return ['status'=>'signed'];
    $encoded=$files[0]['payload']??null;
    if(!is_string($encoded)||($files[0]['content_transfer_encoding']??null)!=='base64')throw new RuntimeException('Signed PDF unavailable');
    $pdf=base64_decode($encoded,true);
    if($pdf===false||!str_starts_with($pdf,'%PDF-')||strlen($pdf)>32*1024*1024)throw new RuntimeException('Invalid signed PDF');
    return ['status'=>'signed','pdf'=>base64_encode($pdf)];
}
