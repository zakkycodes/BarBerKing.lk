<?php
require __DIR__ . '/lib.php';
$a = $_GET['a'] ?? '';
if ($a === 'menu') {
  $d = menu_data(); $days = [];
  for ($i = 0; $i < BOOK_DAYS + 0; $i++) { $dt = date('Y-m-d', strtotime("+$i days")); $days[] = ['date' => $dt, 'state' => day_state($dt)]; }
  $sp = db()->prepare("SELECT bdate FROM blocks WHERE kind='open' AND bdate>=? ORDER BY bdate"); $sp->execute([date('Y-m-d')]);
  foreach ($sp->fetchAll() as $r) if (!in_array($r['bdate'], array_column($days, 'date'))) $days[] = ['date' => $r['bdate'], 'state' => day_state($r['bdate'])];
  $d['dates'] = $days; json_out($d);
}
if ($a === 'wmenu') {
  $svcs = db()->query('SELECT id, name, cat, price FROM services WHERE active=1 ORDER BY sort, id')->fetchAll();
  json_out(['services' => $svcs, 'locs' => WEDDING_LOCS, 'fee' => WEDDING_FEE, 'travel' => WEDDING_TRAVEL, 'wa' => SHOP_WA, 'phone' => SHOP_PHONE]);
}
function pick_services(array $ids): array {
  $ids = array_values(array_unique(array_map('intval', $ids))); if (!$ids) return [];
  $q = db()->prepare('SELECT * FROM services WHERE active=1 AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'); $q->execute($ids); return $q->fetchAll();
}
function totals(array $svs): array { $blk = 0; $all = 0; foreach ($svs as $s) { $all += (int)$s['mins']; if ($s['blocks']) $blk += (int)$s['mins']; } return [$blk, $all]; }
if ($a === 'slots') {
  $svs = pick_services(explode(',', $_GET['s'] ?? '')); if (!$svs) json_out(['slots' => []]);
  [$blk, $all] = totals($svs); $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : '';
  json_out(['slots' => array_keys(free_slots($date, (int)($_GET['staff'] ?? 0), $blk, $all)), 'mins' => $all]);
}
if ($a === 'book' && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $in = json_decode(file_get_contents('php://input'), true) ?: [];
  $svs = pick_services((array)($in['services'] ?? [])); $name = trim((string)($in['name'] ?? '')); $phone = norm_phone((string)($in['phone'] ?? ''));
  $date = (string)($in['date'] ?? ''); $time = (string)($in['time'] ?? ''); $staffId = (int)($in['staff'] ?? 0); $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 300);
  if (!$svs) json_out(['error' => 'Choose at least one service.'], 422);
  if (mb_strlen($name) < 2) json_out(['error' => 'Please enter your name.'], 422);
  if (!$phone) json_out(['error' => 'Enter a valid mobile number, for example 077 123 4567.'], 422);
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !preg_match('/^\d{2}:\d{2}$/', $time)) json_out(['error' => 'Choose a date and time.'], 422);
  $pdo = db();
  $bp = $pdo->prepare('SELECT 1 FROM blocked_phones WHERE phone=?'); $bp->execute([$phone]); if ($bp->fetch()) json_out(['error' => 'Online booking is not available for this number. Please call ' . SHOP_PHONE . '.'], 403);
  $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 60); $rl = $pdo->prepare('SELECT COUNT(*) c FROM bookings WHERE ip=? AND created_at>=?'); $rl->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
  if ($rl->fetch()['c'] >= 6) json_out(['error' => 'Too many requests. Please try again later or call ' . SHOP_PHONE . '.'], 429);
  $act = $pdo->prepare("SELECT 1 FROM bookings WHERE phone=? AND status IN ('pending','confirmed') AND bdate>=?"); $act->execute([$phone, date('Y-m-d')]);
  if ($act->fetch()) json_out(['error' => 'You already have an upcoming booking. To change it, call or WhatsApp ' . SHOP_PHONE . '.'], 409);
  [$blk, $all] = totals($svs);
  $auto = setting('auto_confirm', '1') === '1';
  try {
    $pdo->beginTransaction();
    $slots = free_slots($date, $staffId, $blk, $all);
    if (!isset($slots[$time])) { $pdo->rollBack(); json_out(['error' => 'Sorry, that time was just taken. Please choose another time.'], 409); }
    $sid = $blk > 0 ? $slots[$time][0] : 0; $staff = null;
    if ($sid) { $q = $pdo->prepare('SELECT * FROM staff WHERE id=?'); $q->execute([$sid]); $staff = $q->fetch(); }
    $total = 0; foreach ($svs as $s) $total += unit_price($s, $staff);
    $pdo->prepare('INSERT INTO bookings (bdate, btime, staff_id, staff_name, name, phone, notes, total, mins, block_mins, status, ip, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$date, $time, $sid ?: null, $staff['name'] ?? '', $name, $phone, $notes, $total, $all, $blk, $auto ? 'confirmed' : 'pending', $ip, date('Y-m-d H:i:s')]);
    $id = (int)$pdo->lastInsertId(); $ref = 'BK' . str_pad((string)$id, 4, '0', STR_PAD_LEFT); $pdo->prepare('UPDATE bookings SET ref=? WHERE id=?')->execute([$ref, $id]);
    $it = $pdo->prepare('INSERT INTO booking_items (booking_id, service_name, price, mins) VALUES (?,?,?,?)'); foreach ($svs as $s) $it->execute([$id, $s['name'], unit_price($s, $staff), $s['mins']]);
    $pdo->commit();
    $bk = $pdo->prepare('SELECT * FROM bookings WHERE id=?'); $bk->execute([$id]); $bk = $bk->fetch();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); json_out(['error' => 'Something went wrong. Please call ' . SHOP_PHONE . '.'], 500); }
  notify_owner('New booking ' . $ref . ': ' . $name . ', ' . $date . ' ' . $time, $name . ' · ' . $phone . "\n" . implode(', ', array_map(fn($s) => $s['name'], $svs)) . "\n" . $date . ' ' . $time . ($staff ? ' with ' . $staff['name'] : '') . "\nRs " . $total, booking_ics($bk));
  json_out(['ok' => true, 'status' => $auto ? 'confirmed' : 'pending', 'ref' => $ref, 'date' => $date, 'time' => $time, 'staff' => $staff['name'] ?? '', 'total' => $total, 'mins' => $all, 'items' => array_map(fn($s) => $s['name'], $svs)]);
}
if ($a === 'wquote' || $a === 'wbook') {
  $in = $a === 'wbook' ? (json_decode(file_get_contents('php://input'), true) ?: []) : (json_decode($_GET['q'] ?? '{}', true) ?: []);
  $events = []; foreach ((array)($in['events'] ?? []) as $e) { $events[] = ['kind' => ($e['kind'] ?? '') === 'reception' ? 'reception' : 'wedding', 'date' => (string)($e['date'] ?? ''), 'time' => (string)($e['time'] ?? ''), 'loc' => isset(WEDDING_LOCS[$e['loc'] ?? '']) ? $e['loc'] : 'kathankudi', 'place' => mb_substr(trim((string)($e['place'] ?? '')), 0, 200)]; }
  $q = wedding_quote($events, (array)($in['services'] ?? []));
  if ($a === 'wquote') json_out($q);
  $name = trim((string)($in['name'] ?? '')); $phone = norm_phone((string)($in['phone'] ?? '')); $notes = mb_substr(trim((string)($in['notes'] ?? '')), 0, 400); $pdo = db();
  if (mb_strlen($name) < 2) json_out(['error' => 'Please enter your name.'], 422);
  if (!$phone) json_out(['error' => 'Enter a valid mobile number, for example 077 123 4567.'], 422);
  if (!$events || $events[0]['kind'] !== 'wedding') json_out(['error' => 'Add the wedding date and time.'], 422);
  $min = date('Y-m-d', strtotime('+1 day')); $max = date('Y-m-d', strtotime('+400 days'));
  foreach ($events as $e) { if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $e['date']) || $e['date'] < $min || $e['date'] > $max) json_out(['error' => 'Choose a date from tomorrow onwards.'], 422); if (!preg_match('/^\d{2}:\d{2}$/', $e['time'])) json_out(['error' => 'Choose a start time.'], 422); if ($e['place'] === '') json_out(['error' => 'Enter the place or address.'], 422); }
  $ip = substr($_SERVER['REMOTE_ADDR'] ?? '', 0, 60); $rl = $pdo->prepare('SELECT COUNT(*) c FROM weddings WHERE ip=? AND created_at>=?'); $rl->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]); if ($rl->fetch()['c'] >= 3) json_out(['error' => 'Too many requests. Please call ' . SHOP_PHONE . '.'], 429);
  $dup = $pdo->prepare("SELECT 1 FROM weddings WHERE phone=? AND status IN ('pending','confirmed')"); $dup->execute([$phone]); if ($dup->fetch()) json_out(['error' => 'You already have a wedding booking. To change it, call or WhatsApp ' . SHOP_PHONE . '.'], 409);
  $bar = $pdo->prepare('SELECT id FROM staff WHERE name LIKE ? AND active=1'); $bar->execute([WEDDING_BARBER . '%']); $barId = (int)($bar->fetch()['id'] ?? 0);
  try {
    $pdo->beginTransaction(); $wins = [];
    foreach ($events as $e) { $start = $e['loc'] === 'far' ? 0 : tmin($e['time']); $end = $e['loc'] === 'far' ? 1439 : min(1439, tmin($e['time']) + WEDDING_BLOCK_HOURS * 60); $wins[] = [$e['date'], $start, $end];
      if ($barId) {
        $c = $pdo->prepare("SELECT from_time, to_time FROM blocks WHERE kind='slot' AND bdate=? AND staff_id=? AND note LIKE 'WED:%'"); $c->execute([$e['date'], $barId]); foreach ($c->fetchAll() as $r) if ($start < tmin($r['to_time']) && $end > tmin($r['from_time'])) { $pdo->rollBack(); json_out(['error' => 'Sorry, ' . $e['date'] . ' is already reserved for another wedding. Please choose another date or call ' . SHOP_PHONE . '.'], 409); }
        $c = $pdo->prepare("SELECT btime, block_mins FROM bookings WHERE bdate=? AND staff_id=? AND status IN ('pending','confirmed')"); $c->execute([$e['date'], $barId]); foreach ($c->fetchAll() as $r) if ($start < tmin($r['btime']) + (int)$r['block_mins'] && $end > tmin($r['btime'])) { $pdo->rollBack(); json_out(['error' => 'Our barber already has shop bookings at that time on ' . $e['date'] . '. Please call ' . SHOP_PHONE . ' to arrange it.'], 409); }
      } }
    $pdo->prepare('INSERT INTO weddings (name, phone, notes, total, status, ip, created_at) VALUES (?,?,?,?,?,?,?)')->execute([$name, $phone, $notes, $q['total'], 'pending', $ip, date('Y-m-d H:i:s')]);
    $wid = (int)$pdo->lastInsertId(); $ref = 'WD' . str_pad((string)$wid, 4, '0', STR_PAD_LEFT); $pdo->prepare('UPDATE weddings SET ref=? WHERE id=?')->execute([$ref, $wid]);
    $ie = $pdo->prepare('INSERT INTO wedding_events (wedding_id, kind, edate, etime, loc, place, fee, travel) VALUES (?,?,?,?,?,?,?,?)'); $ib = $pdo->prepare('INSERT INTO blocks (kind, bdate, from_time, to_time, staff_id, note) VALUES (?,?,?,?,?,?)');
    foreach ($events as $i => $e) { $ie->execute([$wid, $e['kind'], $e['date'], $e['time'], $e['loc'], $e['place'], $q['events'][$i]['fee'], $q['events'][$i]['travel']]); if ($barId) $ib->execute(['slot', $e['date'], mint($wins[$i][1]), mint($wins[$i][2]), $barId, 'WED:' . $ref]); }
    $is = $pdo->prepare('INSERT INTO wedding_services (wedding_id, name, price) VALUES (?,?,?)'); foreach ($q['services'] as $s) $is->execute([$wid, $s['name'], $s['price']]);
    $pdo->commit();
  } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); json_out(['error' => 'Something went wrong. Please call ' . SHOP_PHONE . '.'], 500); }
  $w = $pdo->prepare('SELECT * FROM weddings WHERE id=?'); $w->execute([$wid]); $w = $w->fetch();
  notify_owner('New wedding booking ' . $ref . ': ' . $name, $name . ' · ' . $phone . "\n" . implode("\n", array_map(fn($e) => ucfirst($e['kind']) . ': ' . $e['date'] . ' ' . $e['time'] . ' at ' . $e['place'] . ' (' . WEDDING_LOCS[$e['loc']] . ')', $events)) . "\nEstimate Rs " . $q['total'], wedding_ics($w));
  json_out(['ok' => true, 'ref' => $ref, 'total' => $q['total']]);
}
json_out(['error' => 'Not found'], 404);
