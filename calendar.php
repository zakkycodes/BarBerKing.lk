<?php
/* Calendar feed for Google Calendar (Other calendars > From URL). Private address with a secret key. */
require __DIR__ . '/lib.php';
if (!hash_equals((string)setting('cal_key'), (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('bad key'); }
$from = date('Y-m-d', strtotime('-30 days')); $o = '';
$q = db()->prepare("SELECT * FROM bookings WHERE bdate>=? AND status IN ('pending','confirmed','completed') ORDER BY bdate, btime"); $q->execute([$from]); foreach ($q->fetchAll() as $b) $o .= booking_ics($b);
$w = db()->prepare("SELECT * FROM weddings WHERE status IN ('pending','confirmed','completed')"); $w->execute(); foreach ($w->fetchAll() as $r) $o .= wedding_ics($r);
header('Content-Type: text/calendar; charset=utf-8'); header('Cache-Control: no-store'); echo ics_wrap($o);
