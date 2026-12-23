<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
$a = $_GET['a'] ?? ''; $post = $_SERVER['REQUEST_METHOD'] === 'POST'; $IN = [];
if ($post) {
    if (empty($_SERVER['HTTP_X_KOJAN'])) fail(403, 'Otillåtet anrop.'); // skydd mot anrop från andra webbplatser
    if ($a !== 'chunk') $IN = json_decode(file_get_contents('php://input'), true) ?: [];
}
function ok($x = []) { echo json_encode($x + ['ok' => 1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function bytes($s) { $n = (float) $s; $u = strtoupper(substr(trim($s), -1)); return (int) ($n * (['K' => 1024, 'M' => 1048576, 'G' => 1073741824][$u] ?? 1)); }
function mustpost() { global $post; if (!$post) fail(405, 'Fel sorts anrop.'); }
function checkpass($p) { if (!is_string($p) || mb_strlen($p) < 8) fail(400, 'Lösenordet behöver minst 8 tecken.'); if (strlen($p) > 200) fail(400, 'Lösenordet är för långt.'); return password_hash($p, PASSWORD_DEFAULT); }
function checklogin($l) { $l = trim((string) $l); if (!preg_match('/^[\p{L}\p{N}._-]{2,30}$/u', $l)) fail(400, 'Användarnamnet får ha 2–30 bokstäver, siffror, punkt eller streck.'); return mb_strtolower($l); }
function mkuser($login, $pass, $role, $d) {
    $id = 'u' . rid(8); q('INSERT INTO users VALUES(?,?,?,?,1,?,?)', [$id, $login, $pass, $role, rid(32), now()]);
    store($id, 'user', $id, null, ['name' => mb_substr(trim($d['name'] ?? $login), 0, 40) ?: $login, 'color' => $d['color'] ?? '#1F7A5C', 'emoji' => $d['emoji'] ?? '', 'bday' => $d['bday'] ?? '', 'role' => $role, 'active' => 1]);
    return $id;
}
function invite($uid) { $t = bin2hex(random_bytes(16)); q('DELETE FROM invites WHERE uid=? OR exp<?', [$uid, now()]); q('INSERT INTO invites VALUES(?,?,?)', [hash('sha256', $t), $uid, now() + 7 * 86400000]); return $t; }
function kickuser($uid, $but = '') { q('DELETE FROM sessions WHERE uid=? AND id<>?', [$uid, $but]); }

try {
switch ($a) {
case 'state':
    $post_max = bytes(ini_get('post_max_size')) ?: 8388608; $n = (int) val('SELECT COUNT(*) FROM users'); $m = me();
    ok(['setup' => $n === 0, 'me' => $m ? ['id' => $m['id'], 'login' => $m['login'], 'role' => $m['role']] : null, 'family' => $n ? (fam()['name'] ?? '') : '', 'chunk' => max(65536, min(4194304, (int) ($post_max * .8))), 'v' => VERSION, 'https' => https(), 'apk' => is_file(__DIR__ . '/app/Kojan.apk'), 'apkv' => (int) @file_get_contents(__DIR__ . '/app/version.txt')]);
case 'setup':
    mustpost(); $l = checklogin($IN['login'] ?? ''); $p = checkpass($IN['pass'] ?? '');
    tx(function () use ($l, $p, $IN) {
        if (val('SELECT COUNT(*) FROM users')) fail(403, 'Kojan är redan igång. Logga in i stället.');
        $id = mkuser($l, $p, 'admin', $IN);
        store('family', 'family', $id, null, ['name' => mb_substr(trim($IN['family'] ?? ''), 0, 40) ?: 'Vår familj', 'emoji' => '🏡', 'perm' => ['events' => 1, 'meals' => 1, 'groups' => 1], 'approve' => 1, 'krpoint' => 1, 'hold' => 25]);
        store('familjechatten', 'chat', $id, 'familjechatten', ['name' => 'Alla', 'emoji' => '🏡', 'all' => 1]);
        store('lista-handla', 'list', $id, null, ['name' => 'Handla', 'emoji' => '🛒']);
        startsession($id);
    }); ok();
case 'login':
    mustpost(); $l = mb_strtolower(trim((string) ($IN['login'] ?? ''))); $ip = 'ip' . ($_SERVER['REMOTE_ADDR'] ?? ''); throttle($ip); throttle("l$l");
    $u = one('SELECT * FROM users WHERE login=?', [$l]);
    $good = password_verify((string) ($IN['pass'] ?? ''), $u && $u['pass'] ? $u['pass'] : '$2y$10$abcdefghijklmnopqrstuuW1Yk0fQ3y5n6q7r8s9t0u1v2w3x4y5z');
    if (!$good || !$u || !$u['pass'] || !$u['active']) { throttle($ip, true); throttle("l$l", true); fail(401, 'Fel användarnamn eller lösenord.'); }
    q('DELETE FROM tries WHERE k=?', ["l$l"]); startsession($u['id']); ok();
case 'invited': // visar vem en inbjudan gäller
    throttle('ip' . ($_SERVER['REMOTE_ADDR'] ?? '')); $i = one('SELECT u.* FROM invites i JOIN users u ON u.id=i.uid WHERE i.id=? AND i.exp>?', [hash('sha256', (string) ($_GET['t'] ?? '')), now()]);
    if (!$i) { throttle('ip' . ($_SERVER['REMOTE_ADDR'] ?? ''), true); fail(404, 'Inbjudan har redan använts eller gått ut. Be admin om en ny.'); }
    ok(['name' => uname($i['id']), 'login' => $i['login'], 'family' => fam()['name'] ?? '']);
case 'join':
    mustpost(); $p = checkpass($IN['pass'] ?? '');
    tx(function () use ($IN, $p) {
        $h = hash('sha256', (string) ($IN['t'] ?? '')); $i = one('SELECT * FROM invites WHERE id=? AND exp>?', [$h, now()]);
        if (!$i) fail(404, 'Inbjudan har redan använts eller gått ut. Be admin om en ny.');
        q('UPDATE users SET pass=? WHERE id=? AND active=1', [$p, $i['uid']]); q('DELETE FROM invites WHERE id=?', [$h]); kickuser($i['uid']); startsession($i['uid']);
    }); ok();
case 'logout': mustpost(); $m = need(); q('DELETE FROM sessions WHERE id=?', [$m['sid']]); setck(''); ok();

case 'poll': // väntar tills något händer och svarar då direkt
    $m = need(); $since = (int) ($_GET['since'] ?? 0); $e0 = (int) ($_GET['e'] ?? -1); $hold = min(240, max(0, (int) ($_GET['hold'] ?? 25))); $nf = (int) ($_GET['nf'] ?? 0);
    @set_time_limit($hold + 30); ignore_user_abort(false);
    $f = datadir() . '/tick'; $end = microtime(true) + $hold; $mark = datadir() . '/p_' . substr($m['sid'], 0, 20) . preg_replace('/\W/', '', substr((string) ($_GET['i'] ?? ''), 0, 12)); $tok = rid(8); file_put_contents($mark, $tok); if (random_int(0, 200) === 0) foreach (glob(datadir() . '/p_*') as $x) if (filemtime($x) < time() - 86400) @unlink($x); $i = 0; $ver = val("SELECT v FROM meta WHERE k='updated'");
    while (true) {
        if (val("SELECT v FROM meta WHERE k='updated'") !== $ver) { $end = 0; $newv = val("SELECT v FROM meta WHERE k='ver'"); } // ny version installerad: svara direkt så att enheten frågar om
        $t0 = @file_get_contents($f); $seq = (int) val("SELECT v FROM meta WHERE k='seq'"); $e = (int) val('SELECT COALESCE(MAX(id),0) FROM eph'); if ($e0 < 0) $e0 = $e;
        $c = $since !== $seq ? changes($m, $since) : null;
        $ev = $e > $e0 ? array_values(array_filter(array_map(function ($r) { return json_decode($r['data'], true); }, q('SELECT data FROM eph WHERE id>?', [$e0])->fetchAll()), function ($x) use ($m) { return $x['u'] !== $m['id'] && chatok($m, $x['c']); })) : [];
        $ns = $nf && $c ? notifs($m, $c['rows'], $since) : [];
        if ($nf === 1) { // telefonens bakgrundstjänst väcks bara när det finns något att säga
            $ev = []; $hit = $ns || $since <= 0 || ($c && ($c['full'] || array_filter($c['rows'], function ($r) { return in_array($r['kind'], ['event', 'pref'], true); })));
            if ($hit || microtime(true) >= $end) ok(['seq' => $seq, 'apkv' => (int) @file_get_contents(__DIR__ . '/app/version.txt'), 'me' => $m['id'], 'n' => $ns, 'rem' => reminders($m)]);
            $c = null; if ($since <= 0) $since = $seq;
        }
        if ($since <= 0 || ($c && ($c['items'] || $c['full'])) || $ev || microtime(true) >= $end) {
            ok(['seq' => $seq, 'e' => $e, 'full' => $c ? $c['full'] : false, 'items' => $c ? $c['items'] : [], 'ev' => $ev, 'n' => $ns, 'rem' => $nf ? reminders($m) : [], 'v' => $newv ?? VERSION]);
        }
        $since = $seq; $e0 = $e;
        while (@file_get_contents($f) === $t0 && microtime(true) < $end) {
            usleep(200000);
            if (++$i % 10 === 0) { if (@file_get_contents($mark) !== $tok) ok(['seq' => $since, 'e' => $e0, 'items' => [], 'ev' => [], 'n' => [], 'gone' => 1]); if ($i % 50 === 0 && !val('SELECT 1 FROM sessions s JOIN users u ON u.id=s.uid WHERE s.id=? AND u.active=1', [$m['sid']])) fail(401, 'Du är utloggad.'); }
        }
    }
case 'ops': // flera ändringar i ett svep; varje ändring lyckas eller nekas för sig
    mustpost(); $m = need(); $res = [];
    foreach (array_slice($IN['ops'] ?? [], 0, 200) as $o) {
        try { $r = tx(function () use ($m, $o) { if (!empty($o['del'])) { remove($m, (string) $o['id']); return null; } return put($m, (string) $o['id'], (string) $o['k'], (array) ($o['d'] ?? []), !empty($o['new'])); }); $res[] = $r && !$r['del'] ? ['item' => out($r)] : ['ok' => 1]; }
        catch (Deny $e) { $c = item((string) $o['id']); $res[] = ['error' => $e->getMessage(), 'id' => $o['id'], 'item' => $c && !$c['del'] && visible($m, $c) ? out($c) : null]; }
        catch (PDOException $e) { throw $e; } // tillfälligt fel, klienten försöker igen
        catch (Throwable $e) { error_log('Kojan: ' . $e); $res[] = ['error' => 'Ändringen kunde inte sparas.', 'id' => (string) ($o['id'] ?? '')]; }
    }
    ok(['res' => $res]);
case 'typing': mustpost(); $m = need(); $c = (string) ($IN['c'] ?? ''); if (chatok($m, $c)) { q('INSERT INTO eph(data,ts) VALUES(?,?)', [json_encode(['t' => 'typing', 'c' => $c, 'u' => $m['id']]), now()]); q('DELETE FROM eph WHERE ts<?', [now() - 60000]); tick(); } ok();
case 'history': $m = need(); $c = (string) ($_GET['c'] ?? ''); if (!chatok($m, $c)) fail(403, 'Du är inte med i chatten.'); ok(['items' => history($c, (int) ($_GET['before'] ?? PHP_INT_MAX), 60)]);
case 'search':
    $m = need(); $s = trim((string) ($_GET['q'] ?? '')); $r = []; if (mb_strlen($s) < 2) ok(['items' => []]);
    // SQLite är bara skiftlägesokänsligt för a–z, så å, ä och ö jämförs här.
    foreach (q("SELECT * FROM items WHERE kind='msg' AND del=0 ORDER BY created DESC") as $x) { $x['d'] = json_decode($x['data'], true) ?: []; if (mb_stripos(($x['d']['text'] ?? '') . ' ' . ($x['d']['file']['name'] ?? ''), $s) !== false && visible($m, $x)) { $r[] = out($x); if (count($r) >= 50) break; } }
    ok(['items' => $r]);

case 'upload': // påbörja uppladdning
    mustpost(); $m = need(); $id = rid(24); $scope = 'mine';
    $free = @disk_free_space(datadir()); if ($free !== false && $free < ($IN['size'] ?? 0) + 52428800) fail(507, 'Servern har slut på utrymme.');
    q('INSERT INTO files(id,name,mime,size,owner,scope,created) VALUES(?,?,?,?,?,?,?)', [$id, mb_substr((string) ($IN['name'] ?? 'fil'), 0, 200), preg_match('#^[\w.+-]+/[\w.+-]+$#', $IN['mime'] ?? '') ? strtolower($IN['mime']) : 'application/octet-stream', (int) ($IN['size'] ?? 0), $m['id'], $scope, now()]);
    foreach (q('SELECT id FROM files WHERE done=0 AND created<?', [now() - 86400000 * 2])->fetchAll() as $o) delfile($o['id']);
    @mkdir(dirname(fpath($id)), 0770, true); ok(['id' => $id]);
case 'chunk':
    mustpost(); $m = need(); $f = one('SELECT * FROM files WHERE id=? AND owner=?', [(string) ($_GET['id'] ?? ''), $m['id']]); if (!$f) fail(404, 'Uppladdningen hittades inte.');
    $s = ['t' => '.t', 'm' => '.m'][$_GET['s'] ?? ''] ?? ''; if ($s === '' && $f['done']) ok(); $p = fpath($f['id'], $s); $off = $s ? 0 : (int) ($_GET['off'] ?? 0); $b = file_get_contents('php://input');
    if ($s && strlen($b) > 3000000) fail(400, 'För stor miniatyr.');
    if (!$s && $off + strlen($b) > $f['size']) fail(400, 'Filen är större än angivet.');
    $h = fopen($p, $s ? 'w' : 'c'); fseek($h, $off); $w = fwrite($h, $b); fclose($h); if ($w !== strlen($b)) fail(507, 'Kunde inte spara filen. Är disken full?');
    if ($s) q('UPDATE files SET ' . ($s === '.t' ? 'thumb' : 'mid') . '=1 WHERE id=?', [$f['id']]);
    elseif ($off + strlen($b) >= $f['size']) { clearstatcache(); if (filesize($p) !== (int) $f['size']) fail(400, 'Uppladdningen blev ofullständig.'); q('UPDATE files SET done=1 WHERE id=?', [$f['id']]); }
    ok();

case 'password': mustpost(); $m = need(); throttle('p' . $m['id']); if (!password_verify((string) ($IN['old'] ?? ''), val('SELECT pass FROM users WHERE id=?', [$m['id']]))) { throttle('p' . $m['id'], true); fail(403, 'Det gamla lösenordet stämmer inte.'); }
    q('UPDATE users SET pass=? WHERE id=?', [checkpass($IN['pass'] ?? ''), $m['id']]); kickuser($m['id'], $m['sid']); ok();
case 'account': $m = need(); $u = one('SELECT ics FROM users WHERE id=?', [$m['id']]);
    ok(['ics' => $u['ics'], 'sessions' => array_map(function ($s) use ($m) { return ['id' => $s['id'], 'name' => $s['name'], 'seen' => (int) $s['seen'], 'now' => $s['id'] === $m['sid']]; }, q('SELECT * FROM sessions WHERE uid=? ORDER BY seen DESC', [$m['id']])->fetchAll())]);
case 'kick': mustpost(); $m = need(); q('DELETE FROM sessions WHERE id=? AND (uid=? OR ?)', [(string) $IN['id'], $m['id'], admin($m) ? 1 : 0]); ok();
case 'newics': mustpost(); $m = need(); q('UPDATE users SET ics=? WHERE id=?', [rid(32), $m['id']]); ok();

case 'admin': $m = need(); if (!admin($m)) fail(403, 'Bara för admin.');
    require __DIR__ . '/update.php'; $db = 0; foreach (glob(datadir() . '/kojan.sqlite*') as $x) $db += filesize($x);
    ok(['users' => array_map(function ($u) { return ['id' => $u['id'], 'login' => $u['login'], 'role' => $u['role'], 'active' => (int) $u['active'], 'ready' => (bool) $u['pass'], 'seen' => (int) val('SELECT MAX(seen) FROM sessions WHERE uid=?', [$u['id']]), 'devices' => (int) val('SELECT COUNT(*) FROM sessions WHERE uid=?', [$u['id']])]; }, q('SELECT * FROM users ORDER BY created')->fetchAll()),
        'files' => (int) val('SELECT COALESCE(SUM(size),0) FROM files WHERE done=1'), 'nfiles' => (int) val('SELECT COUNT(*) FROM files WHERE done=1'), 'db' => $db, 'free' => @disk_free_space(datadir()) ?: 0, 'php' => PHP_VERSION, 'upd' => ['chk' => (int) meta('updchk'), 'at' => (int) meta('updated'), 'err' => (string) meta('upderr'), 'w' => writable()], 'v' => VERSION]);
case 'adduser': mustpost(); $m = need(); if (!admin($m)) fail(403, 'Bara admin kan skapa användare.'); $l = checklogin($IN['login'] ?? ''); $role = in_array($IN['role'] ?? '', ['admin', 'adult', 'child'], true) ? $IN['role'] : 'child';
    if (val('SELECT 1 FROM users WHERE login=?', [$l])) fail(400, 'Användarnamnet är upptaget.'); $pw = !empty($IN['pass']) ? checkpass($IN['pass']) : null; $t = null;
    tx(function () use ($l, $pw, $role, $IN, &$t, &$id) { $id = mkuser($l, $pw, $role, $IN); $t = invite($id); }); ok(['id' => $id, 'invite' => $t]);
case 'edituser': mustpost(); $m = need(); if (!admin($m)) fail(403, 'Bara för admin.'); $u = one('SELECT * FROM users WHERE id=?', [(string) $IN['id']]); if (!$u) fail(404, 'Användaren finns inte.'); $t = null;
    tx(function () use ($m, $u, $IN, &$t) {
        $role = in_array($IN['role'] ?? '', ['admin', 'adult', 'child'], true) ? $IN['role'] : $u['role']; $act = isset($IN['active']) ? (int) (bool) $IN['active'] : (int) $u['active'];
        if ($u['id'] === $m['id'] && ($role !== 'admin' || !$act)) fail(400, 'Du kan inte ta bort din egen adminroll. Låt en annan admin göra det.');
        if (isset($IN['login'])) { $l = checklogin($IN['login']); if (val('SELECT 1 FROM users WHERE login=? AND id<>?', [$l, $u['id']])) fail(400, 'Användarnamnet är upptaget.'); q('UPDATE users SET login=? WHERE id=?', [$l, $u['id']]); }
        q('UPDATE users SET role=?,active=? WHERE id=?', [$role, $act, $u['id']]); if (!$act) kickuser($u['id']);
        if (!empty($IN['invite'])) $t = invite($u['id']);
        $i = item($u['id']); $i['d']['role'] = $role; $i['d']['active'] = $act; store($u['id'], 'user', $u['id'], null, $i['d'], $i, false);
    }); ok(['invite' => $t]);
case 'tick': // enheterna ropar hit då och då, eftersom webbhotell sällan har schemalagda jobb
    mustpost(); need(); require __DIR__ . '/update.php'; if ((fam()['autoupd'] ?? 1) && now() - (int) meta('updchk') > 600000) try { checkupdate(); } catch (Throwable $e) { meta('upderr', $e->getMessage()); } ok();
case 'update': mustpost(); $m = need(); if (!admin($m)) fail(403, 'Bara för admin.'); require __DIR__ . '/update.php'; @set_time_limit(120);
    try { $v = isset($_GET['fil']) ? installpkg(base64_decode((string) ($IN['fil'] ?? ''))) : checkupdate(); } catch (Throwable $e) { if (!isset($_GET['fil'])) meta('upderr', $e->getMessage()); fail(400, $e->getMessage()); } ok(['new' => $v]);
case 'backup': $m = need(); if (!admin($m)) fail(403, 'Bara för admin.');
    $p = datadir() . '/b_' . rid(16) . '.sqlite'; db()->exec('VACUUM INTO ' . db()->quote($p)); header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="kojan-' . date('Y-m-d') . '.sqlite"'); header('Content-Length: ' . filesize($p)); readfile($p); unlink($p); exit;
}
fail(404, 'Okänt anrop.');
} catch (Deny $e) { fail(403, $e->getMessage()); }
catch (Throwable $e) { error_log('Kojan: ' . $e); fail(500, 'Något gick fel på servern.'); }
