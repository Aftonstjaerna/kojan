<?php
// Kalendern som prenumeration, t.ex. i Google Kalender. Länken är hemlig och personlig.
require __DIR__ . '/lib.php';
$k = (string) ($_GET['k'] ?? ''); $u = strlen($k) === 32 ? one('SELECT * FROM users WHERE ics=? AND active=1', [$k]) : null; if (!$u) fail(404, 'Okänd kalender.');
function esc($s) { return str_replace(["\\", ';', ',', "\r", "\n"], ["\\\\", '\;', '\,', '', '\n'], $s); }
header('Content-Type: text/calendar; charset=utf-8');
$o = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Kojan//SV', 'X-WR-CALNAME:' . esc(fam()['name'] ?? 'Kojan'), 'X-WR-TIMEZONE:Europe/Stockholm'];
$utc = function ($s) { return (new DateTime($s, tz()))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z'); };
foreach (q("SELECT * FROM items WHERE kind='event' AND del=0") as $x) {
    $e = json_decode($x['data'], true) ?: []; if (empty($e['start'])) continue; $rep = $e['repeat'] ?? '';
    $loc = function ($s) { return 'TZID=Europe/Stockholm:' . preg_replace('/[-:]/', '', substr($s, 0, 16)) . '00'; };
    $o[] = 'BEGIN:VEVENT'; $o[] = 'UID:' . $x['id'] . '@kojan'; $o[] = 'DTSTAMP:' . gmdate('Ymd\THis\Z', intdiv($x['updated'], 1000)); $o[] = 'SUMMARY:' . esc($e['title'] ?? '');
    $end = $e['end'] ?? $e['start'];
    if (!empty($e['allday'])) { $o[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', substr($e['start'], 0, 10)); $o[] = 'DTEND;VALUE=DATE:' . (new DateTime(substr($end, 0, 10)))->modify('+1 day')->format('Ymd'); }
    elseif ($rep) { $o[] = 'DTSTART;' . $loc($e['start']); $o[] = 'DTEND;' . $loc($end); } else { $o[] = 'DTSTART:' . $utc($e['start']); $o[] = 'DTEND:' . $utc($end); }
    if ($rep) { $o[] = 'RRULE:' . ['day' => 'FREQ=DAILY', 'week' => 'FREQ=WEEKLY', '2week' => 'FREQ=WEEKLY;INTERVAL=2', 'month' => 'FREQ=MONTHLY', 'year' => 'FREQ=YEARLY', 'weekday' => 'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR'][$rep] . (!empty($e['until']) ? ';UNTIL=' . str_replace('-', '', $e['until']) . (!empty($e['allday']) ? '' : 'T225959Z') : '');
        foreach ($e['ex'] ?? [] as $d) $o[] = !empty($e['allday']) ? 'EXDATE;VALUE=DATE:' . str_replace('-', '', $d) : 'EXDATE;' . $loc($d . substr($e['start'], 10, 6)); }
    if (!empty($e['place'])) $o[] = 'LOCATION:' . esc($e['place']); if (!empty($e['note'])) $o[] = 'DESCRIPTION:' . esc($e['note']);
    $o[] = 'END:VEVENT';
}
$o[] = 'END:VCALENDAR';
foreach ($o as $l) { while (strlen($l) > 73) { $c = mb_strcut($l, 0, 73, 'UTF-8'); echo $c, "\r\n "; $l = substr($l, strlen($c)); } echo $l, "\r\n"; }
