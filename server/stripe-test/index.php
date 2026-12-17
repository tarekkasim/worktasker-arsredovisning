<?php
declare(strict_types=1);
// Isolerad testkassa. Inga riktiga betalningar och ingen produktionsupplåsning.
require __DIR__ . '/payment.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self' https://checkout.stripe.com; base-uri 'none'; frame-ancestors 'none'");
const WT_TEST_URL = 'https://arsredovisning.worktasker.se/betalning-test/';
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function page(string $title, string $body, int $status=200): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="sv"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – WorkTasker</title><style>body{background:#f3f6fa;font:16px/1.6 system-ui;color:#00102e;margin:0;padding:24px}main{max-width:560px;margin:6vh auto;background:white;border-radius:20px;padding:32px;box-shadow:0 12px 40px #00102e16}header{font-weight:800;font-size:19px;border-bottom:1px solid #dfe6ef;padding-bottom:15px}header b{background:#ffd00a;padding:.4em .65em;border-radius:10px;margin-right:8px}h1{font-size:clamp(28px,6vw,40px);line-height:1.15;letter-spacing:-.04em}p{color:#455369}button{background:#ffd00a;color:#00102e;border:0;border-radius:9px;padding:14px 18px;font:inherit;font-weight:750;width:100%;margin-top:12px;cursor:pointer}input{font:inherit;box-sizing:border-box;width:100%;padding:12px;border:1px solid #aeb9ca;border-radius:8px}.notice{background:#fff3bd;padding:12px;border-radius:8px}a{color:#00102e}</style><main><header><b>W</b>WorkTasker Årsredovisning</header><h1>'.h($title).'</h1>'.$body.'</main></html>';
    exit;
}
if (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['HTTPS'] ?? '') !== '1') {
    page('HTTPS krävs', '<p>Testkassan kan endast användas över en säker anslutning.</p>', 403);
}
$configPath = dirname(__DIR__, 2) . '/.worktasker-stripe-test.json';
if (!is_readable($configPath)) {
    page('Testkassan är inte aktiverad', '<p>WorkTasker förbereder Stripe i en separat testmiljö. Inga betalningar kan göras här ännu.</p><a href="/priser/">Tillbaka till prissidan</a>', 503);
}
$config = json_decode((string) file_get_contents($configPath), true);
$key = is_array($config) ? ($config['test_key'] ?? '') : '';
$accessHash = is_array($config) ? ($config['access_hash'] ?? '') : '';
if (!is_string($key) || !preg_match('/^(sk|rk)_test_[A-Za-z0-9_]+$/D', $key) || !is_string($accessHash) || strlen($accessHash) < 40 || !function_exists('curl_init')) {
    page('Testkassan är inte aktiverad', '<p>Konfiguration eller nödvändig serverfunktion saknas.</p>', 503);
}
session_name('WT_STRIPE_TEST_SESSION');
session_set_cookie_params(['lifetime'=>0,'path'=>'/betalning-test/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
ini_set('session.use_strict_mode','1');
session_start();
if (!isset($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
    page('Ogiltig session', '<a href="/betalning-test/">Ladda om testkassan</a>', 403);
}
if (!($_SESSION['authorized'] ?? false)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $attempts = (int)($_SESSION['attempts'] ?? 0);
        if ($attempts >= 5) page('För många försök', '<p>Starta en ny test-session med ansvarig administratör.</p>', 429);
        $_SESSION['attempts'] = $attempts + 1;
        if (is_string($_POST['access'] ?? null) && password_verify($_POST['access'], $accessHash)) {
            session_regenerate_id(true);
            $_SESSION['authorized'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            header('Location: '.WT_TEST_URL, true, 303); exit;
        }
    }
    page('Stripe – internt testläge', '<p>Endast för WorkTaskers testare. En riktig betalning kan inte genomföras.</p><form method="post">'.$csrf.'<label for="access">Testkod</label><input id="access" name="access" type="password" maxlength="128" required><button>Öppna testkassan</button></form>');
}
if (isset($_GET['session_id'])) {
    $id = $_GET['session_id'];
    if (!is_string($id) || !preg_match('/^cs_test_[A-Za-z0-9_]+$/D', $id) || !is_string($_SESSION['checkout_id'] ?? null) || !hash_equals($_SESSION['checkout_id'], $id)) {
        page('Betalningen kunde inte verifieras', '<a href="/betalning-test/">Tillbaka till testkassan</a>', 403);
    }
    try {
        $checkout = wt_stripe_request($key, 'GET', '/v1/checkout/sessions/'.rawurlencode($id));
        if (wt_paid_test_session($checkout, $id, $_SESSION['reference'])) {
            page('Testbetalning verifierad', '<p class="notice">Stripe bekräftar att testbetalningen på 1 248,75 kr är genomförd. Ingen riktig debitering har skett.</p><p>Det här är ett isolerat test. Ingen produktionsrapport har låsts upp.</p><a href="/betalning-test/">Tillbaka till testkassan</a>');
        }
        page('Betalningen är inte genomförd', '<p>Ingen export låses upp vid obetald eller ofullständig session.</p><a href="/betalning-test/">Tillbaka till testkassan</a>', 409);
    } catch (Throwable $e) {
        error_log('WorkTasker test checkout verification failed');
        page('Verifieringen misslyckades', '<p>Försök igen senare. Ingen export har låsts upp.</p>', 502);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'checkout') {
    if (isset($_SESSION['last_create']) && time() - (int)$_SESSION['last_create'] < 10) page('Vänta en stund', '<a href="/betalning-test/">Tillbaka till testkassan</a>', 429);
    $_SESSION['last_create'] = time();
    $reference = bin2hex(random_bytes(16));
    try {
        $checkout = wt_stripe_request($key, 'POST', '/v1/checkout/sessions', [
            'mode'=>'payment','payment_method_types'=>['card'],
            'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'sek','unit_amount'=>124875,'product_data'=>['name'=>'WorkTasker Årsredovisning – TEST']]]],
            'client_reference_id'=>$reference,
            'success_url'=>WT_TEST_URL.'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'=>WT_TEST_URL,
            'locale'=>'sv'
        ], $reference);
        if (($checkout['livemode'] ?? true) !== false || !is_string($checkout['id'] ?? null) || !str_starts_with($checkout['id'], 'cs_test_')) throw new RuntimeException('Invalid test checkout');
        $url = $checkout['url'] ?? '';
        if (!is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_HOST) !== 'checkout.stripe.com') throw new RuntimeException('Invalid checkout URL');
        $_SESSION['checkout_id'] = $checkout['id'];
        $_SESSION['reference'] = $reference;
        header('Location: '.$url, true, 303); exit;
    } catch (Throwable $e) {
        error_log('WorkTasker test checkout creation failed');
        page('Testkassan gick inte att starta', '<p>Kontrollera Stripe-testkonfigurationen.</p><a href="/betalning-test/">Försök igen</a>', 502);
    }
}
page('Testa betalning', '<p class="notice">Testläge – inga riktiga pengar. Använd aldrig riktiga kortuppgifter här.</p><p>Årsredovisning: <strong>999 kr exkl. moms</strong><br>Totalt inklusive moms: <strong>1 248,75 kr</strong></p><form method="post">'.$csrf.'<input type="hidden" name="action" value="checkout"><button>Öppna Stripe testkassa</button></form><p><a href="/priser/">Tillbaka till prissidan</a></p>');
