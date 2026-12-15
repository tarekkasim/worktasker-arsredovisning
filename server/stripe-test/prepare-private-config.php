<?php
declare(strict_types=1);
// Run via CLI as the hosting account. Never place this file under a webroot.
if(PHP_SAPI!=="cli" && ((string)($_SERVER["REQUEST_METHOD"]??"")!=="" || (string)getenv("REQUEST_METHOD")!=="")) exit(1);
$home=getenv("HOME") ?: dirname(__DIR__);
if(realpath(dirname(__DIR__))!==realpath($home)) exit(1);
if(!$home||!is_dir($home."/arsredovisning.worktasker.se/betalning-test")) exit(1);
$cfg=$home."/.worktasker-stripe-test.json";
$code=$home."/.worktasker-stripe-test-access-code";
if(file_exists($cfg)||file_exists($code)) exit(2);
umask(0077);
$pass=bin2hex(random_bytes(16));
$data=json_encode(["test_key"=>"PASTE_RESTRICTED_TEST_KEY_HERE","access_hash"=>password_hash($pass,PASSWORD_DEFAULT)],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
$f=fopen($code,"x"); if(!$f) exit(3);
fwrite($f,$pass.PHP_EOL); fclose($f);
$f=fopen($cfg,"x"); if(!$f) exit(4);
fwrite($f,$data.PHP_EOL); fclose($f);
chmod($cfg,0600); chmod($code,0600);
echo "Private Stripe test config prepared".PHP_EOL;
