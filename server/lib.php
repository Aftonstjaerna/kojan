<?php
// Kojan – gemensamma funktioner. Kräver PHP 7.4+ med pdo_sqlite.
error_reporting(E_ALL); ini_set('display_errors', '0');
const VERSION = '1.1.0';
const BUILD = 2;
define('BASE', __DIR__);

function fail($code, $msg) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function now() { return (int) round(microtime(true) * 1000); }
function rid($n = 16) { return substr(bin2hex(random_bytes($n)), 0, $n); }

/** Datamappen får ett slumpat namn så att den inte går att gissa, även på servrar som struntar i .htaccess. */
function datadir() {
    static $d; if ($d) return $d;
    $c = BASE . '/config.php';
    if (!is_file($c)) {
        if (!is_writable(BASE)) fail(500, 'Servern får inte skriva i mappen där Kojan ligger. Ge mappen skrivrättigheter (755 eller 775).');
        $name = 'data_' . rid(32);
        $h = @fopen($c, 'x');
        if ($h) { fwrite($h, "<?php\n// Skapad av Kojan. Radera inte, då hittar appen inte sina data.\nreturn " . var_export(['data' => $name], true) . ";\n"); fclose($h); }
        clearstatcache(); if (function_exists('opcache_invalidate')) @opcache_invalidate($c, true);
    }
    $cfg = include $c; $p = $cfg['data'];
    $d = $p[0] === '/' ? $p : BASE . '/' . $p;
    if (!is_dir($d)) {
        @mkdir($d, 0770, true); @mkdir("$d/files", 0770, true);
        file_put_contents("$d/.htaccess", "Require all denied\nDeny from all\n"); file_put_contents("$d/index.html", '');
    }
    return $d;
}

function db() {
    static $db; if ($db) return $db;
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) fail(500, 'PHP-tillägget pdo_sqlite saknas på servern. Slå på det i webbhotellets PHP-inställningar.');
    $f = datadir() . '/kojan.sqlite'; $new = !is_file($f);
    $db = new PDO('sqlite:' . $f, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout=8000');
    if ($new) {
        $db->exec('PRAGMA journal_mode=WAL');
        $db->exec("
        CREATE TABLE IF NOT EXISTS meta(k TEXT PRIMARY KEY, v TEXT);
        CREATE TABLE IF NOT EXISTS users(id TEXT PRIMARY KEY, login TEXT UNIQUE COLLATE NOCASE, pass TEXT, role TEXT, active INT DEFAULT 1, ics TEXT, created INT);
        CREATE TABLE IF NOT EXISTS sessions(id TEXT PRIMARY KEY, uid TEXT, name TEXT, created INT, seen INT);
        CREATE TABLE IF NOT EXISTS items(id TEXT PRIMARY KEY, kind TEXT, owner TEXT, chat TEXT, data TEXT, created INT, updated INT, cseq INT, seq INT, del INT DEFAULT 0);
        CREATE INDEX IF NOT EXISTS i_seq ON items(seq); CREATE INDEX IF NOT EXISTS i_chat ON items(chat,created); CREATE INDEX IF NOT EXISTS i_kind ON items(kind,del);
        CREATE TABLE IF NOT EXISTS files(id TEXT PRIMARY KEY, name TEXT, mime TEXT, size INT, owner TEXT, scope TEXT, created INT, done INT DEFAULT 0, thumb INT DEFAULT 0, mid INT DEFAULT 0);
        CREATE TABLE IF NOT EXISTS invites(id TEXT PRIMARY KEY, uid TEXT, exp INT);
        CREATE TABLE IF NOT EXISTS eph(id INTEGER PRIMARY KEY AUTOINCREMENT, data TEXT, ts INT);
        CREATE TABLE IF NOT EXISTS tries(k TEXT, ts INT);
        INSERT OR IGNORE INTO meta VALUES('seq','0');");
    }
    $db->exec('PRAGMA synchronous=NORMAL');
    return $db;
}
function q($sql, $a = []) { $s = db()->prepare($sql); $s->execute($a); return $s; }
function one($sql, $a = []) { $r = q($sql, $a)->fetch(); return $r ?: null; }
function val($sql, $a = []) { $r = q($sql, $a)->fetch(PDO::FETCH_NUM); return $r ? $r[0] : null; }

/** Kör $f i en skrivtransaktion och väcker alla som väntar på nyheter. */
function tx($f) {
    db()->exec('BEGIN IMMEDIATE');
    try { $r = $f(); db()->exec('COMMIT'); } catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
    tick(); return $r;
}
function tick() { file_put_contents(datadir() . '/tick', rid(12)); }
function nextseq() { q("UPDATE meta SET v=v+1 WHERE k='seq'"); return (int) val("SELECT v FROM meta WHERE k='seq'"); }

// ---------- inloggning ----------
function https() { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'); }
function setck($v) { setcookie('kojan', $v, ['expires' => $v ? time() + 86400 * 390 : 1, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/', 'secure' => https(), 'httponly' => true, 'samesite' => 'Lax']); }
function startsession($uid) {
    $t = bin2hex(random_bytes(32)); $n = mb_substr((string) ($_POST['device'] ?? ($GLOBALS['IN']['device'] ?? 'Okänd enhet')), 0, 60);
    q('INSERT INTO sessions VALUES(?,?,?,?,?)', [hash('sha256', $t), $uid, $n, now(), now()]); setck($t);
}
function me() {
    static $m = false; if ($m !== false) return $m;
    $t = $_COOKIE['kojan'] ?? ''; if (!is_string($t) || strlen($t) !== 64) return $m = null;
    $h = hash('sha256', $t);
    $m = one('SELECT u.id,u.login,u.role,s.id sid,s.seen FROM sessions s JOIN users u ON u.id=s.uid WHERE s.id=? AND u.active=1', [$h]);
    if ($m && now() - $m['seen'] > 600000) { q('UPDATE sessions SET seen=? WHERE id=?', [now(), $h]); setck($t); }
    return $m;
}
function need() { $m = me(); if (!$m) fail(401, 'Du behöver logga in.'); return $m; }
function adult($m) { return $m['role'] !== 'child'; }
function admin($m) { return $m['role'] === 'admin'; }
/** Max 10 misslyckade försök per kvart och adress/namn. */
function throttle($k, $hit = false) {
    $t = now(); q('DELETE FROM tries WHERE ts<?', [$t - 900000]);
    if ($hit) { q('INSERT INTO tries VALUES(?,?)', [$k, $t]); return; }
    if (val('SELECT COUNT(*) FROM tries WHERE k=?', [$k]) >= 10) fail(429, 'För många försök. Vänta en kvart och prova igen.');
}

// ---------- poster ----------
function item($id) { $r = one('SELECT * FROM items WHERE id=?', [$id]); if ($r) $r['d'] = json_decode($r['data'], true) ?: []; return $r; }
function live($id, $kind) { $r = item($id); return $r && !$r['del'] && $r['kind'] === $kind ? $r : null; }
function fam() { static $f; if ($f === null) { $r = item('family'); $f = $r ? $r['d'] : []; } return $f; }
function perm($m, $k) { return adult($m) || !empty((fam()['perm'] ?? [])[$k]); }

function chatok($m, $chat) {
    static $c = []; $k = $m['id'] . $chat;
    if (!isset($c[$k])) { $r = live($chat, 'chat'); $c[$k] = $r && (!empty($r['d']['all']) || in_array($m['id'], $r['d']['members'] ?? [], true)); }
    return $c[$k];
}
/** Får personen se posten? Bestäms alltid här på servern. */
function visible($m, $r) {
    $d = $r['d'];
    switch ($r['kind']) {
        case 'chat': return !empty($d['all']) || in_array($m['id'], $d['members'] ?? [], true);
        case 'msg': case 'read': return chatok($m, $r['chat']);
        case 'note': return empty($d['private']) || $r['owner'] === $m['id'];
        case 'pref': return $r['owner'] === $m['id'];
        case 'hw': return adult($m) || ($d['uid'] ?? '') === $m['id'];
        case 'claim': $w = item($r['d']['wish'] ?? substr($r['id'], 6)); return $w && ($w['d']['uid'] ?? '') !== $m['id'];
        case 'shout': return empty($d['to']) || $r['owner'] === $m['id'] || in_array($m['id'], $d['to'], true);
    }
    return true;
}
function out($r) { return ['id' => $r['id'], 'k' => $r['kind'], 'o' => $r['owner'], 'c' => (int) $r['created'], 'u' => (int) $r['updated'], 's' => (int) $r['seq'], 'd' => (object) $r['d']]; }

/** Allt som ändrats sedan $since och som personen får se. */
function changes($m, $since) {
    $seq = (int) val("SELECT v FROM meta WHERE k='seq'"); $res = []; $rows = [];
    if ($since <= 0 || $since > $seq) {
        $st = q("SELECT * FROM items WHERE del=0 AND kind NOT IN('msg','shout')");
        $full = true;
    } else { $st = q('SELECT * FROM items WHERE seq>? AND seq<=? ORDER BY seq', [$since, $seq]); $full = false; }
    foreach ($st as $r) {
        $r['d'] = json_decode($r['data'], true) ?: [];
        if ($r['del']) { if ($r['kind'] !== 'claim') $res[] = ['id' => $r['id'], 'del' => 1]; continue; }
        if (visible($m, $r)) { $res[] = out($r); $rows[] = $r; }
        elseif (!$full && in_array($r['kind'], ['chat', 'note', 'hw'], true)) $res[] = ['id' => $r['id'], 'del' => 1];
    }
    if ($full) foreach ($res as $c) if ($c['k'] === 'chat') foreach (history($c['id'], PHP_INT_MAX, 40) as $x) $res[] = $x;
    return ['seq' => $seq, 'full' => $full, 'items' => $res, 'rows' => $rows];
}
function history($chat, $before, $n) {
    $r = [];
    foreach (q("SELECT * FROM items WHERE chat=? AND kind='msg' AND del=0 AND created<? ORDER BY created DESC LIMIT " . (int) $n, [$chat, $before]) as $x) { $x['d'] = json_decode($x['data'], true) ?: []; $r[] = out($x); }
    return $r;
}

// Vilka fält varje sorts post får ha. Allt annat kastas.
const FIELDS = [
    'chat' => 'name emoji color members all dm pin',
    'msg' => 'chat text file reply poll loc edited',
    'read' => 'chat ts',
    'event' => 'title start end allday who cat place note repeat until ex remind countdown',
    'album' => 'name', 'photo' => 'file album w h taken cap video',
    'folder' => 'name parent', 'file' => 'file folder name size mime',
    'list' => 'name emoji', 'li' => 'list text qty done by',
    'chore' => 'title emoji who rot days once points', 'cdone' => 'chore date uid points ok title', 'pay' => 'uid points note',
    'meal' => 'title cook recipe note', 'recipe' => 'title ingr how url emoji',
    'note' => 'title text color pin private', 'wish' => 'uid title url price note star', 'claim' => 'wish',
    'hw' => 'uid subject title due type done', 'status' => 'text emoji loc at', 'shout' => 'text emoji to',
    'pref' => 'theme dark auto accent font size round density bubble wall start tabs enter notif mute quiet motion weeknr sound hidden',
    'family' => 'name emoji modules perm approve krpoint hold bday autoupd', 'user' => 'name color emoji avatar bday role active',
];
class Deny extends Exception {}
function deny($s) { throw new Deny($s); }
function clean($v, $depth = 0) {
    if (is_string($v)) return mb_substr($v, 0, 20000);
    if (is_array($v)) { if ($depth > 3 || count($v) > 400) deny('För mycket data.'); foreach ($v as $k => $x) $v[$k] = clean($x, $depth + 1); }
    return $v;
}

/** Skapar eller ändrar en post. $p är bara de fält som ändras; "r.<jag>" och "v.<jag>" är reaktion och röst. */
function put($m, $id, $kind, $p, $create = false) {
    if (!preg_match('/^[A-Za-z0-9_-]{3,80}$/', $id) || !isset(FIELDS[$kind])) deny('Ogiltig post.');
    $old = item($id); $my = $m['id'];
    if ($old && $old['kind'] !== $kind) deny('Ogiltig post.');
    if ($old && $old['del']) { if (!in_array($kind, ['claim', 'cdone', 'meal'], true)) return $old; $old['d'] = []; $old['owner'] = $my; }
    if ($old && !$old['del'] && !visible($m, $old)) deny('Du har inte tillgång till det här.');
    $isnew = !$old || $old['del'];
    if ($create && !$isnew && $old['owner'] === $my) return $old; // samma ändring skickad två gånger
    $d = $isnew ? [] : $old['d']; $own = $isnew || $old['owner'] === $my; $ok = explode(' ', FIELDS[$kind]); $set = [];
    foreach ($p as $k => $v) {
        if ($k === "r.$my" && $kind === 'msg') { if ($v) $d['r'][$my] = mb_substr((string) $v, 0, 16); else unset($d['r'][$my]); continue; }
        if ($k === "v.$my" && $kind === 'msg') { $d['v'][$my] = array_values(array_map('intval', array_slice((array) $v, 0, 20))); continue; }
        if ($k === "l.$my" && $kind === 'photo') { if ($v) $d['l'][$my] = 1; else unset($d['l'][$my]); continue; }
        if (in_array($k, $ok, true)) $set[$k] = clean($v);
    }
    $chat = $old['chat'] ?? null;
    switch ($kind) {
        case 'chat':
            if ($isnew && empty($set['dm']) && !perm($m, 'groups')) deny('Be en vuxen skapa gruppen.');
            unset($set['all']); if (!$isnew) unset($set['dm']);
            if (!empty($d['all']) || !empty($d['dm'])) unset($set['members']);
            if (isset($set['members'])) { $set['members'] = array_values(array_unique(array_filter($set['members'], function ($u) { return live($u, 'user'); }))); if ($isnew && !in_array($my, $set['members'], true)) $set['members'][] = $my; }
            if ($isnew && empty($set['members'])) deny('Välj vilka som ska vara med.');
            if (!empty($set['dm'])) { if (count($set['members']) !== 2) deny('Ogiltig chatt.'); $x = $set['members']; sort($x); if ($id !== 'dm-' . $x[0] . '-' . $x[1]) deny('Ogiltig chatt.'); }
            break;
        case 'msg':
            if ($isnew) { $chat = $set['chat'] ?? ''; if (!chatok($m, $chat)) deny('Du är inte med i chatten.'); }
            elseif ($set) { if (!$own) deny('Du kan bara ändra dina egna meddelanden.'); $set = array_intersect_key($set, ['text' => 1]); $set['edited'] = 1; }
            if ($isnew) unset($set['edited']);
            if (isset($set['file'])) usefile($m, $set['file']['id'] ?? '', $chat);
            break;
        case 'read':
            if ($id !== "read-{$set['chat']}-$my" || !chatok($m, $set['chat'])) deny('Ogiltigt.'); $chat = $set['chat']; $set['ts'] = max((int) ($d['ts'] ?? 0), min((int) $set['ts'], now())); break;
        case 'event': if (!perm($m, 'events') && !$own) deny('Du får inte ändra andras händelser.'); break;
        case 'photo': if ($isnew) usefile($m, $set['file'] ?? '', 'all'); else unset($set['file']); break;
        case 'file': if ($isnew) usefile($m, $set['file'] ?? '', 'all'); else unset($set['file']); break;
        case 'chore': case 'pay': if (!adult($m)) deny('Det här kan bara vuxna ändra.'); break;
        case 'cdone':
            $c = live($set['chore'] ?? ($d['chore'] ?? ''), 'chore'); if (!$c) deny('Sysslan finns inte längre.');
            $u = $isnew ? ($set['uid'] ?? $my) : $d['uid']; if ($u !== $my && !adult($m)) deny('Du kan bara bocka av dina egna sysslor.');
            if (!$isnew && !adult($m)) deny('En vuxen behöver godkänna.');
            if ($isnew) { if ($id !== "cd-{$c['id']}-" . ($set['date'] ?? '') . "-$u" || !preg_match('/^\d{4}-\d\d-\d\d$/', $set['date'])) deny('Ogiltigt.'); $set['uid'] = $u; $set['points'] = (int) ($c['d']['points'] ?? 0); $set['title'] = $c['d']['title'] ?? ''; }
            else { $set = array_intersect_key($set, ['ok' => 1]); }
            if (!adult($m)) $set['ok'] = empty(fam()['approve']) ? 1 : 0;
            break;
        case 'meal': if (!preg_match('/^meal-\d{4}-\d\d-\d\d$/', $id)) deny('Ogiltigt.'); if (!perm($m, 'meals')) deny('Be en vuxen ändra matsedeln.'); break;
        case 'note': if (!$own) unset($set['private']); break;
        case 'wish': if ($isnew) $set['uid'] = adult($m) && !empty($set['uid']) ? $set['uid'] : $my; else { unset($set['uid']); if (!$own && $d['uid'] !== $my) deny('Det är någon annans önskan.'); } break;
        case 'claim': $w = live($set['wish'] ?? '', 'wish'); if (!$w || $id !== 'claim-' . $w['id'] || $w['d']['uid'] === $my) deny('Ogiltigt.'); if (!$isnew && !$own) deny('Någon annan har redan tagit den.'); break;
        case 'hw': if ($isnew) { if (!adult($m) || empty($set['uid'])) $set['uid'] = $my; } else unset($set['uid']); break;
        case 'status': if ($id !== "status-$my") deny('Ogiltigt.'); $set['at'] = now(); break;
        case 'shout': if (!$isnew) deny('Ogiltigt.'); break;
        case 'pref': if ($id !== "pref-$my") deny('Ogiltigt.'); break;
        case 'family': if ($id !== 'family' || !admin($m)) deny('Bara admin kan ändra det här.'); break;
        case 'user':
            if ($isnew) deny('Användare skapas av admin.'); if ($id !== $my && !admin($m)) deny('Du kan bara ändra din egen profil.');
            unset($set['role'], $set['active']); if (isset($set['name']) && trim($set['name']) === '') deny('Namnet får inte vara tomt.');
            if (!empty($set['avatar'])) usefile($m, $set['avatar'], 'all'); break;
    }
    foreach ($set as $k => $v) { if ($v === null) unset($d[$k]); else $d[$k] = $v; }
    return store($id, $kind, $isnew ? $my : $old['owner'], $chat, $d, $old, $isnew);
}
function store($id, $kind, $owner, $chat, $d, $old = null, $isnew = true) {
    $j = json_encode((object) $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); if ($j === false || strlen($j) > 120000) deny('För mycket data.');
    $t = now(); $s = nextseq();
    if ($old) q('UPDATE items SET data=?,owner=?,updated=?,seq=?,del=0' . ($isnew ? ',created=' . $t . ',cseq=' . $s : '') . ' WHERE id=?', [$j, $owner, $t, $s, $id]);
    else q('INSERT INTO items VALUES(?,?,?,?,?,?,?,?,?,0)', [$id, $kind, $owner, $chat, $j, $t, $t, $s, $s]);
    return item($id);
}
function remove($m, $id) {
    $r = item($id); if (!$r || $r['del']) return; $k = $r['kind']; $own = $r['owner'] === $m['id'] || ($r['d']['uid'] ?? '') === $m['id'];
    if (!visible($m, $r)) deny('Du har inte tillgång till det här.');
    $may = $own || adult($m);
    if ($k === 'msg') $may = $r['owner'] === $m['id'];
    if ($k === 'claim' || $k === 'note' && !empty($r['d']['private'])) $may = $r['owner'] === $m['id'];
    if (in_array($k, ['chore', 'pay'], true)) $may = adult($m);
    if ($k === 'cdone') $may = adult($m) || ($own && empty($r['d']['ok'])) || ($own && empty(fam()['approve']));
    if ($k === 'event') $may = $own || perm($m, 'events');
    if ($k === 'meal') $may = perm($m, 'meals');
    if (in_array($k, ['li', 'list', 'recipe'], true)) $may = true;
    if (in_array($k, ['photo', 'file', 'album', 'folder'], true)) $may = $own || perm($m, 'delfiles');
    if (in_array($k, ['user', 'family', 'pref', 'read', 'status'], true)) $may = false;
    if ($k === 'chat') $may = empty($r['d']['all']) && empty($r['d']['dm']) && ($own || admin($m));
    if (!$may) deny('Du får inte ta bort det här.');
    $kids = ['list' => 'li', 'chat' => 'msg', 'wish' => 'claim'];
    if ($k === 'album') foreach (q("SELECT id FROM items WHERE kind='photo' AND del=0 AND data LIKE ?", ['%"album":"' . $id . '"%'])->fetchAll() as $x) { $i = item($x['id']); unset($i['d']['album']); store($i['id'], 'photo', $i['owner'], null, $i['d'], $i, false); }
    if ($k === 'folder') foreach (q("SELECT id FROM items WHERE kind IN('file','folder') AND del=0")->fetchAll() as $x) { $i = item($x['id']); foreach (['folder', 'parent'] as $f) if (($i['d'][$f] ?? '') === $id) { $i['d'][$f] = $r['d']['parent'] ?? ''; store($i['id'], $i['kind'], $i['owner'], null, $i['d'], $i, false); } }
    if ($k === 'chat') foreach (q("SELECT id FROM items WHERE chat=? AND del=0", [$id])->fetchAll() as $x) kill($x['id']);
    if ($k === 'list') foreach (q("SELECT id FROM items WHERE kind='li' AND del=0 AND data LIKE ?", ['%"list":"' . $id . '"%'])->fetchAll() as $x) kill($x['id']);
    if ($k === 'wish') kill('claim-' . $id);
    kill($id);
}
function kill($id) {
    $r = item($id); if (!$r || $r['del']) return;
    q("UPDATE items SET del=1,data='{}',updated=?,seq=? WHERE id=?", [now(), nextseq(), $id]);
    $f = $r['d']['file'] ?? null; if (is_array($f)) $f = $f['id'] ?? null;
    if ($f && !val('SELECT 1 FROM items WHERE del=0 AND data LIKE ? LIMIT 1', ['%"' . $f . '"%'])) delfile($f);
}

// ---------- filer ----------
function fpath($id, $s = '') { return datadir() . '/files/' . substr($id, 0, 2) . '/' . $id . $s; }
function delfile($id) { foreach (['', '.t', '.m'] as $s) @unlink(fpath($id, $s)); q('DELETE FROM files WHERE id=?', [$id]); }
function fileok($m, $f) {
    if ($f['scope'] === 'all' || $f['owner'] === $m['id']) return true;
    foreach (explode(' ', $f['scope']) as $s) if (strncmp($s, 'chat:', 5) === 0 && chatok($m, substr($s, 5))) return true;
    return false;
}
/** Kopplar en uppladdad fil till en chatt eller till hela familjen. */
function usefile($m, $id, $to) {
    $f = one('SELECT * FROM files WHERE id=? AND done=1', [$id]); if (!$f || !fileok($m, $f)) deny('Filen hittades inte.');
    if ($f['scope'] === 'all') return;
    $s = explode(' ', $f['scope']); if (in_array("chat:$to", $s, true)) return;
    q('UPDATE files SET scope=? WHERE id=?', [$to === 'all' ? 'all' : trim(($f['scope'] === 'mine' ? '' : $f['scope']) . " chat:$to"), $id]);
}

// ---------- kalender ----------
function tz() { static $z; return $z ?: $z = new DateTimeZone('Europe/Stockholm'); }
/** Startdatum (Y-m-d) för alla förekomster av en händelse mellan två datum. */
function occurs($e, $from, $to) {
    $s = substr($e['start'] ?? '', 0, 10); if (!preg_match('/^\d{4}-\d\d-\d\d$/', $s)) return [];
    $rep = $e['repeat'] ?? ''; $ex = $e['ex'] ?? []; $until = !empty($e['until']) ? min($e['until'], $to) : $to;
    if (!$rep) return $s >= $from && $s <= $to ? [$s] : [];
    $r = []; $b = new DateTimeImmutable($s, tz()); $step = ['day' => 1, 'week' => 7, '2week' => 14, 'weekday' => 1][$rep] ?? 0;
    $i = 0; if ($step && $from > $s) $i = max(0, (int) floor($b->diff(new DateTimeImmutable($from, tz()))->days / $step) - 1);
    for ($n = 0; $n < 1500; $n++, $i++) {
        if ($step) $x = $b->modify('+' . ($i * $step) . ' days');
        else {
            $y = (int) $b->format('Y'); $mo = (int) $b->format('n') - 1; $dd = (int) $b->format('j');
            if ($rep === 'year') $y += $i; else { $mo += $i; $y += intdiv($mo, 12); $mo %= 12; }
            if (!checkdate($mo + 1, $dd, $y)) { if ($y > 2200) break; continue; }
            $x = $b->setDate($y, $mo + 1, $dd);
        }
        $k = $x->format('Y-m-d'); if ($k > $until) break;
        if ($k < $from || in_array($k, $ex, true) || ($rep === 'weekday' && $x->format('N') > 5)) continue;
        $r[] = $k;
    }
    return $r;
}
/** Kommande påminnelser de närmaste två dygnen, så att telefonen kan ställa egna larm. */
function reminders($m) {
    $r = []; $t = time(); $from = date('Y-m-d', $t - 86400); $to = date('Y-m-d', $t + 86400 * 10);
    $pf = item('pref-' . $m['id']); $n = $pf['d']['notif'] ?? []; if (isset($n['remind']) && !$n['remind']) return [];
    foreach (q("SELECT * FROM items WHERE kind='event' AND del=0") as $x) {
        $e = json_decode($x['data'], true) ?: []; if (!isset($e['remind']) || $e['remind'] === '' ) continue;
        if (!empty($e['who']) && !in_array($m['id'], $e['who'], true)) continue;
        $clock = !empty($e['allday']) ? '09:00' : substr($e['start'], 11, 5);
        foreach (occurs($e, $from, $to) as $day) {
            $s = (new DateTimeImmutable("$day $clock", tz()))->getTimestamp(); $at = $s - 60 * (int) $e['remind'];
            if ($at < $t - 60 || $at > $t + 172800) continue;
            $r[] = ['id' => $x['id'] . $day, 'at' => $at * 1000, 'title' => $e['title'] ?? 'Händelse', 'body' => (!empty($e['allday']) ? 'Hela dagen' : 'Kl. ' . $clock) . (!empty($e['place']) ? ' · ' . $e['place'] : ''), 'url' => '#/kalender/' . $day];
        }
    }
    usort($r, function ($a, $b) { return $a['at'] <=> $b['at']; });
    return array_slice($r, 0, 40);
}

// ---------- notiser ----------
function uname($id) { $u = item($id); return $u ? ($u['d']['name'] ?? 'Någon') : 'Någon'; }
function notifs($m, $rows, $since) {
    if ($since <= 0) return [];
    $pf = item('pref-' . $m['id']); $p = $pf ? $pf['d'] : []; $on = function ($k) use ($p) { return !isset($p['notif'][$k]) || $p['notif'][$k]; };
    $quiet = false; if (!empty($p['quiet']['on'])) { $h = (new DateTime('now', tz()))->format('H:i'); $a = $p['quiet']['from'] ?? '22:00'; $b = $p['quiet']['to'] ?? '07:00'; $quiet = $a <= $b ? ($h >= $a && $h < $b) : ($h >= $a || $h < $b); }
    $r = []; $ph = [];
    foreach ($rows as $x) {
        $d = $x['d']; $new = $x['cseq'] == $x['seq']; $mine = $x['owner'] === $m['id']; $who = uname($x['owner']); $n = null;
        switch ($x['kind']) {
            case 'msg':
                if (!$new || $mine || !$on('chat') || !empty($p['mute'][$x['chat']])) break;
                $rd = item("read-{$x['chat']}-{$m['id']}"); if ($rd && ($rd['d']['ts'] ?? 0) >= $x['created']) break;
                $c = item($x['chat']); $mime = $d['file']['mime'] ?? '';
                $t = $d['text'] ?? ''; if (!empty($d['poll'])) $t = '📊 ' . ($d['poll']['q'] ?? 'Omröstning'); elseif (!empty($d['loc'])) $t = '📍 Delade sin plats';
                elseif ($mime && $t === '') $t = strncmp($mime, 'image/', 6) === 0 ? '📷 Bild' : (strncmp($mime, 'audio/', 6) === 0 ? '🎤 Röstmeddelande' : (strncmp($mime, 'video/', 6) === 0 ? '🎬 Film' : '📎 ' . ($d['file']['name'] ?? 'Fil')));
                $n = ['chan' => 'chat', 'title' => !empty($c['d']['dm']) ? $who : $who . ' · ' . ($c['d']['name'] ?? 'Chatt'), 'body' => $t, 'url' => '#/chatt/' . $x['chat'], 'tag' => $x['chat'], 'chat' => $x['chat']]; break;
            case 'event': if ($new && !$mine && $on('event') && (empty($d['who']) || in_array($m['id'], $d['who'], true))) $n = ['chan' => 'info', 'title' => 'Nytt i kalendern', 'body' => ($d['title'] ?? '') . ' · ' . str_replace('T', ' ', !empty($d['allday']) ? substr($d['start'], 0, 10) : ($d['start'] ?? '')), 'url' => '#/kalender/' . substr($d['start'] ?? '', 0, 10)]; break;
            case 'photo': if ($new && !$mine && $on('photo')) $ph[$who] = ($ph[$who] ?? 0) + 1; break;
            case 'chore': if ($new && !$mine && $on('chore') && in_array($m['id'], $d['who'] ?? [], true)) $n = ['chan' => 'info', 'title' => 'Ny syssla till dig', 'body' => $d['title'] ?? '', 'url' => '#/sysslor']; break;
            case 'cdone': if (!$on('chore')) break;
                if ($new && !$mine && adult($m) && empty($d['ok'])) $n = ['chan' => 'info', 'title' => $who . ' är klar', 'body' => ($d['title'] ?? 'Syssla') . ' – väntar på godkännande', 'url' => '#/sysslor'];
                elseif (!$new && $d['uid'] === $m['id'] && !empty($d['ok'])) $n = ['chan' => 'info', 'title' => 'Godkänt! 🎉', 'body' => ($d['title'] ?? 'Syssla') . ' · ' . ($d['points'] ?? 0) . ' poäng', 'url' => '#/sysslor']; break;
            case 'pay': if ($new && $d['uid'] === $m['id'] && !$mine && $on('chore')) $n = ['chan' => 'info', 'title' => 'Utbetalning', 'body' => ($d['points'] ?? 0) . ' poäng har betalats ut', 'url' => '#/sysslor']; break;
            case 'hw': if ($new && !$mine && $d['uid'] === $m['id'] && $on('hw')) $n = ['chan' => 'info', 'title' => 'Nytt i Skola', 'body' => trim(($d['subject'] ?? '') . ' ' . ($d['title'] ?? '')), 'url' => '#/skola']; break;
            case 'status': if (!$mine && $on('status') && !empty($d['text'])) $n = ['chan' => 'info', 'title' => $who, 'body' => trim(($d['emoji'] ?? '') . ' ' . $d['text']), 'url' => '#/laget', 'tag' => $x['id']]; break;
            case 'shout': if ($new && !$mine && now() - $x['created'] < 1800000) $n = ['chan' => 'rop', 'title' => $who . ' ropar', 'body' => trim(($d['emoji'] ?? '📣') . ' ' . ($d['text'] ?? '')), 'url' => '#/hem']; break;
        }
        if ($n) $r[] = $n + ['tag' => $x['id']];
    }
    foreach ($ph as $w => $c) $r[] = ['chan' => 'info', 'title' => 'Nya bilder', 'body' => "$w lade till " . ($c === 1 ? 'en bild' : "$c bilder"), 'url' => '#/bilder', 'tag' => 'photos'];
    if ($quiet) foreach ($r as &$n) if ($n['chan'] !== 'rop') $n['chan'] = 'tyst';
    return array_slice($r, -25);
}
