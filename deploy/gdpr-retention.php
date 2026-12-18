<?php
declare(strict_types=1);
/** WorkTasker technical-data retention. CLI only; never removes order or accounting records. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
const DAY = 86400;
function wt_retention(PDO $db, int $now, bool $apply): array {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA busy_timeout=5000');
    // Match existing 10-minute rate buckets; outdated buckets cannot affect current limits.
    $rules = [
        ['create_limits', 'bucket', intdiv($now - 7 * DAY, 600)],
        ['events', 'received_at', $now - 90 * DAY],
    ];
    $result = [];
    if ($apply) $db->exec('PRAGMA secure_delete=ON');
    $db->exec($apply ? 'BEGIN IMMEDIATE' : 'BEGIN');
    try {
        foreach ($rules as [$table, $field, $cutoff]) {
            $exists = $db->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name=?");
            $exists->execute([$table]);
            if (!$exists->fetchColumn()) { $result[$table] = 0; continue; }
            $q = $db->prepare(($apply ? 'DELETE' : 'SELECT COUNT(*)').' FROM '.$table.' WHERE '.$field.' < ?');
            $q->execute([$cutoff]);
            $result[$table] = $apply ? $q->rowCount() : (int)$q->fetchColumn();
            $q->closeCursor();
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) { $db->exec('ROLLBACK'); throw $e; }
    return $result;
}
function wt_retention_selftest(): void {
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE create_limits (key TEXT PRIMARY KEY, bucket INTEGER NOT NULL, count INTEGER NOT NULL)');
    $db->exec('CREATE TABLE events (id TEXT PRIMARY KEY, received_at INTEGER NOT NULL)');
    $db->exec('CREATE TABLE orders (id TEXT PRIMARY KEY, status TEXT NOT NULL)');
    $now = 2000000000;
    $b = intdiv($now - 7 * DAY, 600); $e = $now - 90 * DAY;
    $db->exec("INSERT INTO create_limits VALUES ('old',".($b-1).",1),('boundary',$b,1)");
    $db->exec("INSERT INTO events VALUES ('old',".($e-1)."),('boundary',$e)");
    $db->exec("INSERT INTO orders VALUES ('paid','paid'),('pending','pending'),('revoked','revoked')");
    $expected = ['create_limits'=>1,'events'=>1];
    if (wt_retention($db,$now,false)!==$expected || (int)$db->query('SELECT COUNT(*) FROM events')->fetchColumn()!==2) throw new RuntimeException('Dry run failed');
    if (wt_retention($db,$now,true)!==$expected || wt_retention($db,$now,true)!==['create_limits'=>0,'events'=>0]) throw new RuntimeException('Retention failed');
    if ((int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn()!==3) throw new RuntimeException('Order changed');
    echo "Synthetic retention tests passed\n";
}
try {
    if ($argc===2 && $argv[1]==='--self-test') { wt_retention_selftest(); exit(0); }
    if ($argc!==3 || !in_array($argv[1],['test','live'],true) || !in_array($argv[2],['--dry-run','--apply'],true))
        throw new RuntimeException('Usage: gdpr-retention.php test|live --dry-run|--apply');
    $home = getenv('HOME');
    if (!is_string($home) || $home==='' || !is_dir($home)) throw new RuntimeException('Home unavailable');
    $path = $home.'/.worktasker-stripe-orders-'.$argv[1].'.sqlite3';
    if (!is_file($path) || is_link($path)) throw new RuntimeException('Expected private database unavailable');
    umask(0077);
    $db = new PDO('sqlite:'.$path);
    $result = wt_retention($db,time(),$argv[2]==='--apply');
    // Log counts only; no IDs, IPs, tokens, receipts or personal data.
    echo json_encode(['date'=>gmdate('c'),'mode'=>$argv[1],'action'=>$argv[2],'counts'=>$result],JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) { fwrite(STDERR,"Retention failed: ".$e->getMessage()."\n"); exit(1); }
