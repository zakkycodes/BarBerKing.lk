<?php
/* JSON API for the React admin. Session login, CSRF header on every write. */
require __DIR__ . '/lib.php';
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]); session_start();
$pdo = db(); $hash = setting('admin_hash'); $a = $_GET['a'] ?? '';
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$csrf = $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
function need_auth(): void { if (empty($_SESSION['ok'])) json_out(['error' => 'Please sign in.', 'auth' => false], 401); }
function need_csrf(): void { global $csrf; if (!hash_equals($csrf, $_SERVER['HTTP_X_CSRF'] ?? '')) json_out(['error' => 'Session expired. Refresh the page.'], 400); }
function base_url(): string { return (!empty($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\'); }
$today = date('Y-m-d');
if ($a === 'state') json_out(['setup' => !$hash, 'authed' => !empty($_SESSION['ok']), 'csrf' => $csrf, 'owner' => OWNER_EMAIL, 'levels' => LEVEL_NAMES, 'locs' => WEDDING_LOCS]);
if ($_SERVER['REQUEST_METHOD'] === 'POST') need_csrf();
if ($a === 'setup' && !$hash) {
  $pw = (string)($in['pw'] ?? ''); if (strlen($pw) < 8) json_out(['error' => 'Use at least 8 characters.'], 422); if ($pw !== ($in['pw2'] ?? '')) json_out(['error' => 'The two passwords do not match.'], 422);
  set_setting('admin_hash', password_hash($pw, PASSWORD_DEFAULT)); session_regenerate_id(true); $_SESSION['ok'] = 1; json_out(['ok' => true, 'csrf' => $_SESSION['csrf'] ??= bin2hex(random_bytes(16))]);
}
if ($a === 'login') {
  if ($hash && password_verify((string)($in['pw'] ?? ''), $hash)) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(16)); json_out(['ok' => true, 'csrf' => $_SESSION['csrf']]); }
  sleep(1); json_out(['error' => 'Wrong password.'], 401);
}
if ($a === 'logout') { session_destroy(); json_out(['ok' => true]); }
need_auth();
/* ---- reads ---- */
if ($a === 'bookings') {
  $all = !empty($_GET['all']); $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'] ?? '') ? $_GET['date'] : $today;
  $q = $all ? $pdo->prepare('SELECT * FROM bookings WHERE bdate>=? ORDER BY bdate, btime') : $pdo->prepare('SELECT * FROM bookings WHERE bdate=? ORDER BY btime'); $q->execute([$date]); $rows = $q->fetchAll();
  $it = $pdo->prepare('SELECT service_name FROM booking_items WHERE booking_id=?');
  foreach ($rows as &$b) { $it->execute([$b['id']]); $b['services'] = implode(', ', array_column($it->fetchAll(), 'service_name')); } unset($b);
  $n = $pdo->prepare("SELECT COUNT(*) c FROM bookings WHERE status='pending' AND bdate>=?"); $n->execute([$today]);
  json_out(['rows' => $rows, 'date' => $date, 'auto' => setting('auto_confirm', '1') === '1', 'pending' => (int)$n->fetch()['c']]);
}
if ($a === 'services') json_out(['rows' => $pdo->query('SELECT * FROM services ORDER BY sort, id')->fetchAll()]);
if ($a === 'staff') json_out(['rows' => $pdo->query('SELECT * FROM staff ORDER BY sort, id')->fetchAll()]);
if ($a === 'calendar') {
  $st = $pdo->query('SELECT id, name FROM staff WHERE active=1')->fetchAll(); $l = $pdo->prepare('SELECT * FROM blocks WHERE bdate>=? ORDER BY bdate'); $l->execute([$today]);
  json_out(['staff' => $st, 'blocks' => $l->fetchAll(), 'phones' => $pdo->query('SELECT * FROM blocked_phones')->fetchAll()]);
}
if ($a === 'weddings') {
  $ws = $pdo->query('SELECT * FROM weddings ORDER BY id DESC')->fetchAll();
  $ev = $pdo->prepare('SELECT * FROM wedding_events WHERE wedding_id=? ORDER BY edate, etime'); $sv = $pdo->prepare('SELECT name, price FROM wedding_services WHERE wedding_id=?');
  foreach ($ws as &$w) { $ev->execute([$w['id']]); $w['events'] = $ev->fetchAll(); $sv->execute([$w['id']]); $w['services'] = implode(', ', array_column($sv->fetchAll(), 'name')); } unset($w);
  json_out(['rows' => $ws]);
}
if ($a === 'info') json_out(['calendarUrl' => base_url() . '/calendar.php?key=' . setting('cal_key'), 'owner' => OWNER_EMAIL]);
/* ---- writes ---- */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Not found'], 404);
if ($a === 'status') {
  $id = (int)($in['id'] ?? 0); $st = $in['status'] ?? '';
  if (in_array($st, ['pending', 'confirmed', 'cancelled', 'completed', 'noshow'], true)) {
    $pdo->prepare('UPDATE bookings SET status=? WHERE id=?')->execute([$st, $id]);
    if ($st === 'noshow') { $r = $pdo->prepare('SELECT phone FROM bookings WHERE id=?'); $r->execute([$id]); $ph = $r->fetch()['phone'] ?? ''; $c = $pdo->prepare("SELECT COUNT(*) c FROM bookings WHERE phone=? AND status='noshow'"); $c->execute([$ph]); if ($ph && $c->fetch()['c'] >= 3) { $pdo->prepare('DELETE FROM blocked_phones WHERE phone=?')->execute([$ph]); $pdo->prepare('INSERT INTO blocked_phones (phone, reason, created_at) VALUES (?,?,?)')->execute([$ph, '3 no-shows', date('Y-m-d H:i:s')]); } }
  }
  json_out(['ok' => true]);
}
if ($a === 'delete') { $id = (int)($in['id'] ?? 0); $pdo->prepare('DELETE FROM booking_items WHERE booking_id=?')->execute([$id]); $pdo->prepare('DELETE FROM bookings WHERE id=?')->execute([$id]); json_out(['ok' => true]); }
if ($a === 'wstatus') {
  $id = (int)($in['id'] ?? 0); $st = $in['status'] ?? '';
  if (in_array($st, ['confirmed', 'cancelled', 'completed'], true)) { $pdo->prepare('UPDATE weddings SET status=? WHERE id=?')->execute([$st, $id]); if ($st === 'cancelled') { $r = $pdo->prepare('SELECT ref FROM weddings WHERE id=?'); $r->execute([$id]); $pdo->prepare('DELETE FROM blocks WHERE note=?')->execute(['WED:' . ($r->fetch()['ref'] ?? '')]); } }
  json_out(['ok' => true]);
}
if ($a === 'wdelete') {
  $id = (int)($in['id'] ?? 0); $r = $pdo->prepare('SELECT ref FROM weddings WHERE id=?'); $r->execute([$id]); $ref = $r->fetch()['ref'] ?? ''; $pdo->prepare('DELETE FROM blocks WHERE note=?')->execute(['WED:' . $ref]);
  foreach (['wedding_events', 'wedding_services'] as $t) $pdo->prepare("DELETE FROM $t WHERE wedding_id=?")->execute([$id]); $pdo->prepare('DELETE FROM weddings WHERE id=?')->execute([$id]); json_out(['ok' => true]);
}
if ($a === 'auto') { set_setting('auto_confirm', !empty($in['on']) ? '1' : '0'); json_out(['ok' => true]); }
if ($a === 'svc') {
  foreach ((array)($in['rows'] ?? []) as $r) $pdo->prepare('UPDATE services SET name=?, price=?, mins=?, active=? WHERE id=?')->execute([trim((string)$r['name']), max(0, (int)$r['price']), max(5, (int)$r['mins']), !empty($r['active']) ? 1 : 0, (int)$r['id']]);
  $n = $in['new'] ?? []; if (trim((string)($n['name'] ?? '')) !== '') $pdo->prepare('INSERT INTO services (name, cat, price, mins, blocks, level_price, sort) VALUES (?,?,?,?,?,?,?)')->execute([trim($n['name']), trim((string)($n['cat'] ?? '')) ?: 'Other', max(0, (int)($n['price'] ?? 0)), max(5, (int)($n['mins'] ?? 30)), !empty($n['blocks']) ? 1 : 0, !empty($n['level']) ? 1 : 0, 999]);
  json_out(['ok' => true]);
}
if ($a === 'staffsave') {
  foreach ((array)($in['rows'] ?? []) as $r) $pdo->prepare('UPDATE staff SET name=?, level=?, takes_hair=?, active=? WHERE id=?')->execute([trim((string)$r['name']), isset(LEVEL_NAMES[$r['level'] ?? '']) ? $r['level'] : 'junior', !empty($r['takes_hair']) ? 1 : 0, !empty($r['active']) ? 1 : 0, (int)$r['id']]);
  $n = $in['new'] ?? []; if (trim((string)($n['name'] ?? '')) !== '') $pdo->prepare('INSERT INTO staff (name, level, takes_hair, sort) VALUES (?,?,1,99)')->execute([trim($n['name']), isset(LEVEL_NAMES[$n['level'] ?? '']) ? $n['level'] : 'junior']);
  json_out(['ok' => true]);
}
if ($a === 'block') {
  $k = in_array($in['kind'] ?? '', ['close', 'slot', 'open'], true) ? $in['kind'] : 'close'; $d = $in['bdate'] ?? '';
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_out(['error' => 'Choose a date.'], 422);
  $pdo->prepare('INSERT INTO blocks (kind, bdate, from_time, to_time, staff_id, note) VALUES (?,?,?,?,?,?)')->execute([$k, $d, $k === 'slot' ? (($in['from'] ?? '') ?: '10:00') : null, $k === 'slot' ? (($in['to'] ?? '') ?: '19:00') : null, (int)($in['staff'] ?? 0) ?: null, trim((string)($in['note'] ?? ''))]); json_out(['ok' => true]);
}
if ($a === 'unblock') { $pdo->prepare('DELETE FROM blocks WHERE id=?')->execute([(int)($in['id'] ?? 0)]); json_out(['ok' => true]); }
if ($a === 'unphone') { $pdo->prepare('DELETE FROM blocked_phones WHERE phone=?')->execute([(string)($in['phone'] ?? '')]); json_out(['ok' => true]); }
if ($a === 'blockphone') {
  $ph = norm_phone((string)($in['phone'] ?? '')); if (!$ph) json_out(['error' => 'Enter a valid mobile number.'], 422);
  $pdo->prepare('DELETE FROM blocked_phones WHERE phone=?')->execute([$ph]); $pdo->prepare('INSERT INTO blocked_phones (phone, reason, created_at) VALUES (?,?,?)')->execute([$ph, trim((string)($in['reason'] ?? '')), date('Y-m-d H:i:s')]); json_out(['ok' => true]);
}
if ($a === 'newpw') { $pw = (string)($in['pw'] ?? ''); if (strlen($pw) < 8) json_out(['error' => 'Use at least 8 characters.'], 422); set_setting('admin_hash', password_hash($pw, PASSWORD_DEFAULT)); json_out(['ok' => true]); }
json_out(['error' => 'Not found'], 404);
