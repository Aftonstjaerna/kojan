<?php
// Uppdaterar Kojan. Ett paket installeras bara om det är signerat med Kojans egen nyckel och är nyare än det som körs.
const PUBKEY = '-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEA3F/9HnBLzRM4F9fiGrAc
LhQPQmb7W9RItSQzHXSjGyDyaFsnRnGPMZWXVfOvJydc0pdqYj2BQFvmrBaUUNvR
KWOtZ2iu3mU7GUuMqGtfyyY6rasVxyTW8pkC/QuH8RICI3qpmuaMMr9SZbbxtaG5
j0NHzwzFytoSyNkCNYtHhuT6CdzUlS5Tp4QQEhkEjsO6WexkoFSARX6usE2CBcxi
yUiLyl+ROgj63I1Dd2L3pUXjG9CxDuHRAonTKA7SCGE1STgHGgMT9qiJg55KxnB8
KdIHVZr/UuLWsXFexIUGAaclplM2rEeVlFAbciCsTuQRKk6HUEL4raEnYg8MYmQW
Delr11s7KMqxaeQ8l6Cetr1SvWLHfQF1XT+n1y8Yo0qVF40yqNeTIah8cYDGFOxc
G0ePHqdYcf19zOcme2R4Hg/DqAE5FP64lR7RopqBl9onxKCWzbi5iKKq7T3K+8ym
D4rzNo4KHVJJYfuaFUDOv432oG5uV7OkoAGUgB5rJMSTAgMBAAE=
-----END PUBLIC KEY-----';
const SOURCE = 'https://raw.githubusercontent.com/Aftonstjaerna/kojan/main/dist/';

function meta($k, $v = null) { if ($v !== null) q('INSERT OR REPLACE INTO meta VALUES(?,?)', [$k, (string) $v]); else return val('SELECT v FROM meta WHERE k=?', [$k]); }
function usource() { $c = include BASE . '/config.php'; return $c['update'] ?? SOURCE; }
function fetchurl($u, $max) {
    if (!preg_match('#^(https://|http://localhost[:/])#', $u)) throw new Exception('Uppdateringsadressen måste vara https.');
    if (function_exists('curl_init')) {
        $c = curl_init($u); $b = ''; curl_setopt_array($c, [CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'Kojan', CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$b, $max) { $b .= $d; return strlen($b) > $max ? 0 : strlen($d); }]);
        $ok = curl_exec($c); $s = curl_getinfo($c, CURLINFO_RESPONSE_CODE); if (!$ok) throw new Exception('Kunde inte nå uppdateringsservern.'); 
    } else { $b = @file_get_contents($u, false, stream_context_create(['http' => ['timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => 'Kojan']]), 0, $max); if ($b === false) throw new Exception('Kunde inte nå uppdateringsservern.'); $s = preg_match('# (\d{3})#', $http_response_header[0] ?? '', $m) ? (int) $m[1] : 0; }
    if ($s !== 200) throw new Exception($s === 404 ? 'Inga uppdateringar är publicerade ännu.' : "Uppdateringsservern svarade $s.");
    return $b;
}
function writable() { foreach (['', '/api.php', '/lib.php', '/app.js', '/index.html', '/app', '/fonts'] as $f) if (file_exists(BASE . $f) && !is_writable(BASE . $f)) return false; return true; }
/** Paketet: en rad JSON {n,v,sha,sig} och därefter en gzip-packad lista med filer. */
function installpkg($raw) {
    $i = strpos($raw, "\n"); $h = $i ? json_decode(substr($raw, 0, $i), true) : null; if (!is_array($h) || !isset($h['n'], $h['v'], $h['sha'], $h['sig'])) throw new Exception('Det är inte en uppdatering till Kojan.');
    $body = substr($raw, $i + 1);
    if (!hash_equals((string) $h['sha'], hash('sha256', $body)) || openssl_verify('kojan|' . (int) $h['n'] . '|' . $h['v'] . '|' . $h['sha'], base64_decode($h['sig']), PUBKEY, OPENSSL_ALGO_SHA256) !== 1) throw new Exception('Uppdateringen har fel signatur och installerades inte.');
    if ((int) $h['n'] <= BUILD) throw new Exception('Den versionen, eller en nyare, är redan installerad.');
    $files = json_decode((string) gzdecode($body), true); if (!is_array($files) || !isset($files['lib.php'], $files['index.html'])) throw new Exception('Uppdateringen är trasig.');
    if (!empty($h['php']) && version_compare(PHP_VERSION, $h['php'], '<')) throw new Exception("Uppdateringen kräver PHP {$h['php']}.");
    foreach ($files as $p => $b) {
        if (!preg_match('#^[A-Za-z0-9_.-]+(/[A-Za-z0-9_.-]+)*$#', $p) || strpos($p, '..') !== false || $p === 'config.php' || strncmp($p, 'data_', 5) === 0) throw new Exception('Uppdateringen innehåller en otillåten fil.');
        $files[$p] = base64_decode($b, true); if ($files[$p] === false) throw new Exception('Uppdateringen är trasig.'); if (substr($p, -4) === '.php') token_get_all($files[$p], TOKEN_PARSE);
    }
    $lock = fopen(datadir() . '/upd.lock', 'c'); if (!flock($lock, LOCK_EX | LOCK_NB)) throw new Exception('En uppdatering pågår redan.');
    // Förbered allt först, byt sedan. index.html sist, så att ingen laddar en halv version.
    uksort($files, function ($a, $b) { return ($a === 'index.html') <=> ($b === 'index.html') ?: strcmp($a, $b); }); $old = []; $tmp = [];
    try {
        foreach ($files as $p => $b) { $d = dirname(BASE . "/$p"); if (!is_dir($d) && !@mkdir($d, 0755, true)) throw new Exception('Servern får inte skriva i mappen.'); $t = BASE . "/$p.ny"; $tmp[] = $t; if (@file_put_contents($t, $b) !== strlen($b)) throw new Exception('Servern får inte skriva i mappen, eller så är disken full.'); @chmod($t, is_file(BASE . "/$p") ? fileperms(BASE . "/$p") & 0777 : 0644); }
        foreach ($files as $p => $b) { $f = BASE . "/$p"; $old[$p] = is_file($f) ? file_get_contents($f) : null; if (!@rename("$f.ny", $f)) throw new Exception("Kunde inte byta ut $p."); if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true); }
    } catch (Throwable $e) { foreach ($old as $p => $b) if ($b !== null) { @file_put_contents(BASE . "/$p", $b); if (function_exists('opcache_invalidate')) @opcache_invalidate(BASE . "/$p", true); } throw $e; }
    finally { foreach ($tmp as $t) if (is_file($t)) @unlink($t); flock($lock, LOCK_UN); }
    meta('ver', $h['v']); meta('updated', now()); meta('upderr', ''); tick(); return $h['v'];
}
/** Letar efter en ny version. Returnerar versionen om något installerades. */
function checkupdate() {
    meta('updchk', now()); $h = json_decode(fetchurl(usource() . 'version.json?t=' . intdiv(time(), 60), 20000), true); if (!isset($h['n'])) throw new Exception('Uppdateringsservern svarade konstigt.');
    if ((int) $h['n'] <= BUILD) { meta('upderr', ''); return null; }
    return installpkg(fetchurl(usource() . 'uppdatering.kojan?n=' . (int) $h['n'], 30000000));
}
