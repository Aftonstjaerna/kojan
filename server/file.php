<?php
require __DIR__ . '/lib.php';
$m = need(); $f = one('SELECT * FROM files WHERE id=? AND done=1', [(string) ($_GET['id'] ?? '')]);
if (!$f || !fileok($m, $f)) fail(404, 'Filen hittades inte.');
$s = $_GET['s'] ?? ''; $x = $s === 't' && $f['thumb'] ? '.t' : (($s === 'm' || $s === 't') && $f['mid'] ? '.m' : '');
$p = fpath($f['id'], $x); if (!is_file($p)) fail(404, 'Filen hittades inte.');
$size = filesize($p); $mime = $x ? 'image/jpeg' : $f['mime'];
// Bara ofarliga typer visas direkt, allt annat laddas ner.
$safe = $x || preg_match('#^(image/(jpeg|png|gif|webp|avif|bmp)|video/.+|audio/.+|application/pdf|text/plain)$#', $mime);
header('Content-Type: ' . ($safe ? $mime . ($mime === 'text/plain' ? '; charset=utf-8' : '') : 'application/octet-stream'));
header('X-Content-Type-Options: nosniff'); header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; media-src 'self'; img-src 'self'; object-src 'self'; plugin-types application/pdf");
header('Cache-Control: private, max-age=31536000, immutable'); header('Accept-Ranges: bytes');
header('Content-Disposition: ' . (!$safe || !empty($_GET['dl']) ? 'attachment' : 'inline') . "; filename*=UTF-8''" . rawurlencode($f['name']));
$a = 0; $b = $size - 1;
if (preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'] ?? '', $r) && ($r[1] !== '' || $r[2] !== '')) {
    if ($r[1] === '') $a = max(0, $size - (int) $r[2]); else { $a = (int) $r[1]; if ($r[2] !== '') $b = min($b, (int) $r[2]); }
    if ($a > $b) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206); header("Content-Range: bytes $a-$b/$size");
}
header('Content-Length: ' . ($b - $a + 1)); @set_time_limit(0); while (ob_get_level()) ob_end_clean();
$h = fopen($p, 'rb'); fseek($h, $a); $n = $b - $a + 1;
while ($n > 0 && !connection_aborted()) { $d = fread($h, min(262144, $n)); if ($d === '' || $d === false) break; echo $d; flush(); $n -= strlen($d); }
