<?php
require_once __DIR__ . '/config.php';
date_default_timezone_set(TZ);

function db(): PDO {
  static $pdo = null; if ($pdo) return $pdo;
  if (DB_TYPE === 'mysql') $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS);
  else { if (!is_dir(__DIR__ . '/data')) mkdir(__DIR__ . '/data', 0755, true); $pdo = new PDO('sqlite:' . __DIR__ . '/data/barberking.sqlite'); $pdo->exec('PRAGMA busy_timeout=5000'); }
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
  install($pdo); upgrade($pdo); return $pdo;
}
function install(PDO $p): void {
  try { $p->query('SELECT 1 FROM settings LIMIT 1'); return; } catch (Throwable $e) {}
  $my = DB_TYPE === 'mysql'; $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; $tx = $my ? 'VARCHAR(255)' : 'TEXT';
  $p->exec("CREATE TABLE settings (k VARCHAR(60) PRIMARY KEY, v TEXT)");
  $p->exec("CREATE TABLE staff (id $pk, name $tx NOT NULL, level VARCHAR(20) NOT NULL, takes_hair INT NOT NULL DEFAULT 1, active INT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0)");
  $p->exec("CREATE TABLE services (id $pk, name $tx NOT NULL, cat $tx NOT NULL, price INT NOT NULL, mins INT NOT NULL, blocks INT NOT NULL DEFAULT 0, level_price INT NOT NULL DEFAULT 0, active INT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0)");
  $p->exec("CREATE TABLE bookings (id $pk, ref VARCHAR(30), bdate VARCHAR(10) NOT NULL, btime VARCHAR(5) NOT NULL, staff_id INT NULL, staff_name $tx, name $tx NOT NULL, phone VARCHAR(20) NOT NULL, notes TEXT, total INT NOT NULL, mins INT NOT NULL, block_mins INT NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending', ip VARCHAR(60), created_at VARCHAR(19) NOT NULL)");
  $p->exec("CREATE TABLE booking_items (id $pk, booking_id INT NOT NULL, service_name $tx NOT NULL, price INT NOT NULL, mins INT NOT NULL)");
  $p->exec("CREATE TABLE blocks (id $pk, kind VARCHAR(8) NOT NULL, bdate VARCHAR(10) NOT NULL, from_time VARCHAR(5) NULL, to_time VARCHAR(5) NULL, staff_id INT NULL, note $tx)");
  $p->exec("CREATE TABLE blocked_phones (phone VARCHAR(20) PRIMARY KEY, reason $tx, created_at VARCHAR(19))");
  $p->exec("CREATE INDEX bk_date ON bookings (bdate, status)");
  $s = $p->prepare('INSERT INTO settings (k, v) VALUES (?, ?)'); $s->execute(['pos_key', bin2hex(random_bytes(16))]);
  $st = $p->prepare('INSERT INTO staff (name, level, takes_hair, sort) VALUES (?, ?, 1, ?)');
  $st->execute(['Farhan', 'super_senior', 1]); $st->execute(['Niranjan', 'senior', 2]);
  $sv = $p->prepare('INSERT INTO services (name, cat, price, mins, blocks, level_price, sort) VALUES (?, ?, ?, ?, ?, ?, ?)'); $i = 0;
  foreach ([
    ['Children\'s haircut', 'Hair & Beard', 500, 20, 1, 1], ['Classic cut', 'Hair & Beard', 800, 30, 1, 1], ['Fade cut', 'Hair & Beard', 1000, 40, 1, 1], ['Beard', 'Hair & Beard', 600, 20, 1, 1],
    ['Normal facial', 'Facial', 2500, 30], ['Cleanup', 'Facial', 2000, 30], ['Gold facial', 'Facial', 4500, 105], ['Diamond facial', 'Facial', 5500, 105], ['Wedding facial', 'Facial', 7000, 120], ['Fruit natural facial', 'Facial', 7000, 105], ['Whitening facial', 'Facial', 8000, 150],
    ['Full face wax', 'Waxing', 2000, 20], ['Arms wax', 'Waxing', 2000, 20], ['Chest wax', 'Waxing', 2500, 20], ['Back wax', 'Waxing', 2500, 20], ['Leg wax (per leg)', 'Waxing', 2000, 20], ['Ears wax (both)', 'Waxing', 500, 20], ['Nose wax (both)', 'Waxing', 500, 20],
    ['Eyebrows (both)', 'Threading', 1000, 25], ['Full face threading', 'Threading', 2500, 25],
    ['Normal massage', 'Head Massage', 400, 10], ['Ice cool massage', 'Head Massage', 700, 10], ['Deep massage', 'Head Massage', 1000, 30],
  ] as $r) $sv->execute([$r[0], $r[1], $r[2], $r[3], $r[4] ?? 0, $r[5] ?? 0, ++$i]);
}

function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function json_out($d, int $code = 200): void { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function setting(string $k, $d = null) { $s = db()->prepare('SELECT v FROM settings WHERE k=?'); $s->execute([$k]); $r = $s->fetch(); return $r ? $r['v'] : $d; }
function set_setting(string $k, string $v): void { $s = db()->prepare('SELECT 1 FROM settings WHERE k=?'); $s->execute([$k]); if ($s->fetch()) db()->prepare('UPDATE settings SET v=? WHERE k=?')->execute([$v, $k]); else db()->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]); }
function tmin(string $t): int { [$a, $b] = array_map('intval', explode(':', $t)); return $a * 60 + $b; }
function mint(int $m): string { return sprintf('%02d:%02d', intdiv($m, 60), $m % 60); }
function level_price(int $base, string $level): int { $r = LEVELS[$level] ?? null; if (!$r) return $base; $v = $r[0] === 'pct' ? $base * $r[1] / 100 : $base + $r[1]; return (int)(round($v / 5) * 5); }
function unit_price(array $sv, ?array $staff): int { return ($sv['level_price'] && $staff) ? level_price((int)$sv['price'], $staff['level']) : (int)$sv['price']; }
function norm_phone(string $p): string { $d = preg_replace('/\D/', '', $p); if (strlen($d) === 11 && substr($d, 0, 2) === '94') $d = '0' . substr($d, 2); return preg_match('/^0\d{9}$/', $d) ? $d : ''; }

function staff_end(array $st, int $wd): int { $f = explode(' ', trim($st['name']))[0]; return tmin(STAFF_END[$f][$wd] ?? CLOSE); }
function day_state(string $date): string { // 'ok' | 'past' | 'far' | 'closed'
  $today = date('Y-m-d'); if ($date < $today) return 'past';
  $open = db()->prepare("SELECT 1 FROM blocks WHERE kind='open' AND bdate=?"); $open->execute([$date]); $special = (bool)$open->fetch();
  if ($date >= date('Y-m-d', strtotime("+" . BOOK_DAYS . " days")) && !$special) return 'far';
  $c = db()->prepare("SELECT 1 FROM blocks WHERE kind='close' AND bdate=?"); $c->execute([$date]); if ($c->fetch()) return 'closed';
  if (in_array((int)date('w', strtotime($date)), CLOSED_WEEKDAYS, true) && !$special) return 'closed';
  return 'ok';
}
/* Start times for a date. Returns [time => [staff ids]] */
function free_slots(string $date, int $staffId, int $blockMins, int $totalMins): array {
  if (day_state($date) !== 'ok') return [];
  $wd = (int)date('w', strtotime($date)); $now = $date === date('Y-m-d') ? (int)date('G') * 60 + (int)date('i') + LEAD_MINUTES : -1;
  $bf = tmin(BREAK_FROM); $bt = tmin(BREAK_TO); $out = [];
  $slotBlocks = db()->prepare("SELECT * FROM blocks WHERE kind='slot' AND bdate=?"); $slotBlocks->execute([$date]); $slotBlocks = $slotBlocks->fetchAll();
  if ($blockMins <= 0) { // only add-on services: no barber needed, admin assigns
    $len = max(15, $totalMins); $end = tmin(CLOSE); foreach (db()->query('SELECT * FROM staff WHERE active=1')->fetchAll() as $s) $end = max($end, staff_end($s, $wd));
    for ($t = tmin(OPEN); $t + $len <= $end; $t += STEP) { if ($t < $now || ($t < $bt && $t + $len > $bf)) continue; $hit = false; foreach ($slotBlocks as $b) if (!$b['staff_id'] && $t < tmin($b['to_time']) && $t + $len > tmin($b['from_time'])) $hit = true; if (!$hit) $out[mint($t)] = [0]; }
    return $out;
  }
  if ($staffId) { $q = db()->prepare('SELECT * FROM staff WHERE active=1 AND takes_hair=1 AND id=?'); $q->execute([$staffId]); }
  else $q = db()->query('SELECT * FROM staff WHERE active=1 AND takes_hair=1 ORDER BY sort');
  foreach ($q->fetchAll() as $s) {
    $bk = db()->prepare("SELECT btime, block_mins FROM bookings WHERE bdate=? AND staff_id=? AND status IN ('pending','confirmed')"); $bk->execute([$date, $s['id']]); $busy = [];
    foreach ($bk->fetchAll() as $b) $busy[] = [tmin($b['btime']), tmin($b['btime']) + (int)$b['block_mins']];
    foreach ($slotBlocks as $b) if (!$b['staff_id'] || (int)$b['staff_id'] === (int)$s['id']) $busy[] = [tmin($b['from_time']), tmin($b['to_time'])];
    $end = staff_end($s, $wd);
    for ($t = tmin(OPEN); $t + $blockMins <= $end; $t += STEP) {
      if ($t < $now) continue; if ($t < $bt && $t + $blockMins > $bf) continue;
      $ok = true; foreach ($busy as $b) if ($t < $b[1] && $t + $blockMins > $b[0]) { $ok = false; break; }
      if ($ok) $out[mint($t)][] = (int)$s['id'];
    }
  }
  ksort($out); return $out;
}
function menu_data(): array {
  return ['services' => db()->query('SELECT id, name, cat, price, mins, blocks, level_price FROM services WHERE active=1 ORDER BY sort, id')->fetchAll(),
          'staff' => db()->query('SELECT id, name, level, takes_hair FROM staff WHERE active=1 ORDER BY sort, id')->fetchAll(),
          'levels' => LEVEL_NAMES, 'days' => BOOK_DAYS, 'shop' => ['name' => SHOP_NAME, 'phone' => SHOP_PHONE, 'wa' => SHOP_WA, 'addr' => SHOP_ADDR]];
}

function upgrade(PDO $p): void {
  try { $p->query('SELECT 1 FROM weddings LIMIT 1'); return; } catch (Throwable $e) {}
  $my = DB_TYPE === 'mysql'; $pk = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT'; $tx = $my ? 'VARCHAR(255)' : 'TEXT';
  $p->exec("CREATE TABLE weddings (id $pk, ref VARCHAR(20), name $tx NOT NULL, phone VARCHAR(20) NOT NULL, notes TEXT, total INT NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending', ip VARCHAR(60), created_at VARCHAR(19) NOT NULL)");
  $p->exec("CREATE TABLE wedding_events (id $pk, wedding_id INT NOT NULL, kind VARCHAR(10) NOT NULL, edate VARCHAR(10) NOT NULL, etime VARCHAR(5) NOT NULL, loc VARCHAR(12) NOT NULL, place $tx, fee INT NOT NULL, travel INT NOT NULL)");
  $p->exec("CREATE TABLE wedding_services (id $pk, wedding_id INT NOT NULL, name $tx NOT NULL, price INT NOT NULL)");
  if (setting('cal_key') === null) set_setting('cal_key', bin2hex(random_bytes(16)));
}
/* ---- wedding price ---- */
function wedding_quote(array $events, array $svcIds): array {
  $out = ['events' => [], 'services' => [], 'total' => 0];
  foreach ($events as $e) { $loc = $e['loc'] ?? 'kathankudi'; if (!isset(WEDDING_FEE[$loc])) $loc = 'kathankudi'; $fee = WEDDING_FEE[$loc]; $tr = WEDDING_TRAVEL[$loc]; $out['events'][] = ['fee' => $fee, 'travel' => $tr]; $out['total'] += $fee + $tr; }
  $svcIds = array_values(array_unique(array_map('intval', $svcIds)));
  if ($svcIds) { $q = db()->prepare('SELECT name, price FROM services WHERE active=1 AND id IN (' . implode(',', array_fill(0, count($svcIds), '?')) . ')'); $q->execute($svcIds); foreach ($q->fetchAll() as $s) { $out['services'][] = ['name' => $s['name'], 'price' => (int)$s['price']]; $out['total'] += (int)$s['price']; } }
  return $out;
}
/* ---- iCalendar ---- */
function ics_esc(string $s): string { return str_replace(["\\", ";", ",", "\r\n", "\n", "\r"], ["\\\\", "\;", "\\,", "\\n", "\\n", ""], $s); }
function ics_fold(string $l): string { $o = ''; while (strlen($l) > 74) { $cut = 74; while ($cut > 0 && (ord($l[$cut]) & 0xC0) === 0x80) $cut--; $o .= substr($l, 0, $cut) . "\r\n "; $l = substr($l, $cut); } return $o . $l; }
function ics_utc(string $date, int $min): string { $t = new DateTime($date . ' 00:00:00', new DateTimeZone(TZ)); $t->modify("+$min minutes"); $t->setTimezone(new DateTimeZone('UTC')); return $t->format('Ymd\THis\Z'); }
function ics_event(string $uid, string $date, int $startMin, int $durMin, string $summary, string $desc, string $loc, bool $tentative, array $alarms = [60]): string {
  $l = ['BEGIN:VEVENT', 'UID:' . $uid, 'DTSTAMP:' . gmdate('Ymd\THis\Z'), 'DTSTART:' . ics_utc($date, $startMin), 'DTEND:' . ics_utc($date, $startMin + $durMin), 'SUMMARY:' . ics_esc($summary), 'DESCRIPTION:' . ics_esc($desc), 'LOCATION:' . ics_esc($loc), 'STATUS:' . ($tentative ? 'TENTATIVE' : 'CONFIRMED')];
  foreach ($alarms as $m) { $l[] = 'BEGIN:VALARM'; $l[] = 'ACTION:DISPLAY'; $l[] = 'DESCRIPTION:' . ics_esc($summary); $l[] = 'TRIGGER:-PT' . $m . 'M'; $l[] = 'END:VALARM'; }
  $l[] = 'END:VEVENT'; return implode("\r\n", array_map('ics_fold', $l)) . "\r\n";
}
function ics_wrap(string $events, string $name = 'Barber King bookings', string $method = 'PUBLISH'): string { return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Barber King//Bookings//EN\r\nCALSCALE:GREGORIAN\r\nMETHOD:$method\r\nX-WR-CALNAME:" . ics_esc($name) . "\r\nX-WR-TIMEZONE:" . TZ . "\r\n" . $events . "END:VCALENDAR\r\n"; }
function booking_ics(array $b): string {
  $it = db()->prepare('SELECT service_name FROM booking_items WHERE booking_id=?'); $it->execute([$b['id']]); $sv = implode(', ', array_column($it->fetchAll(), 'service_name'));
  return ics_event('booking-' . $b['id'] . '@barberking', $b['bdate'], tmin($b['btime']), max(15, (int)$b['mins']), $b['name'] . ': ' . $sv . ($b['staff_name'] ? ' (' . $b['staff_name'] . ')' : ''), 'Ref ' . $b['ref'] . "\nPhone " . $b['phone'] . "\nRs " . $b['total'] . ($b['notes'] ? "\n" . $b['notes'] : ''), SHOP_NAME . ', ' . SHOP_ADDR, $b['status'] === 'pending');
}
function wedding_ics(array $w): string {
  $ev = db()->prepare('SELECT * FROM wedding_events WHERE wedding_id=? ORDER BY edate, etime'); $ev->execute([$w['id']]); $sv = db()->prepare('SELECT name FROM wedding_services WHERE wedding_id=?'); $sv->execute([$w['id']]); $svc = implode(', ', array_column($sv->fetchAll(), 'name')); $o = '';
  foreach ($ev->fetchAll() as $e) $o .= ics_event('wedding-' . $e['id'] . '@barberking', $e['edate'], tmin($e['etime']), 240, ($e['kind'] === 'reception' ? 'Reception' : 'Wedding') . ' grooming: ' . $w['name'], 'Ref ' . $w['ref'] . "\nPhone " . $w['phone'] . "\n" . WEDDING_LOCS[$e['loc']] . "\nServices: " . $svc . "\nTotal Rs " . $w['total'] . ($w['notes'] ? "\n" . $w['notes'] : ''), $e['place'], $w['status'] === 'pending', [1440, 120]);
  return $o;
}
function notify_owner(string $subject, string $body, string $icsEvents): void {
  if (!OWNER_EMAIL) return; $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'barberking.lk'); $host = preg_replace('/:\d+$/', '', $host); $bd = 'bk' . bin2hex(random_bytes(6));
  $h = "From: " . SHOP_NAME . " <noreply@$host>\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$bd\"\r\n";
  $m = "--$bd\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $body . "\r\n--$bd\r\nContent-Type: text/calendar; charset=UTF-8; method=PUBLISH; name=\"booking.ics\"\r\nContent-Disposition: attachment; filename=\"booking.ics\"\r\n\r\n" . ics_wrap($icsEvents) . "\r\n--$bd--";
  try { @mail(OWNER_EMAIL, '=?UTF-8?B?' . base64_encode($subject) . '?=', $m, $h); } catch (Throwable $e) {}
}
