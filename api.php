<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function response($payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE); exit; }

// Jangan tampilkan warning PHP di respons, karena akan merusak format JSON
ini_set('display_errors', '0');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

// --- Konfigurasi database ---------------------------------------------------
// Default sesuai Laragon. Untuk mengganti, buat file config.local.php (lokal) atau
// config.production.php (hosting) yang me-return array: host, name, user, password.
// Kedua file itu diabaikan git sehingga password tidak ikut ter-commit.
$httpHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'localhost')[0]);
$isLocal = in_array($httpHost, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($httpHost, '.test');
$configFile = __DIR__ . ($isLocal ? '/config.local.php' : '/config.production.php');
$config = array_merge(
  ['host' => '127.0.0.1', 'name' => 'kostkita', 'user' => 'root', 'password' => ''],
  is_file($configFile) ? (array)require $configFile : []
);

if (!extension_loaded('pdo_mysql')) {
  response(['error' => 'Driver MySQL belum aktif. Aktifkan extension=pdo_mysql di php.ini, lalu restart Laragon.'], 500);
}
$pdoOptions = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
try {
  try {
    $db = new PDO("mysql:host={$config['host']};dbname={$config['name']};charset=utf8mb4", $config['user'], $config['password'], $pdoOptions);
  } catch (PDOException $e) {
    // 1049 = database belum ada. Hanya dibuat otomatis di lingkungan lokal (hosting biasanya tidak mengizinkan CREATE DATABASE).
    if (!$isLocal || (int)($e->errorInfo[1] ?? 0) !== 1049) throw $e;
    $db = new PDO("mysql:host={$config['host']};charset=utf8mb4", $config['user'], $config['password'], $pdoOptions);
    $db->exec("CREATE DATABASE IF NOT EXISTS `{$config['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("USE `{$config['name']}`");
  }
} catch (PDOException $e) {
  error_log('KostKita DB connect: ' . $e->getMessage());
  response(['error' => 'Tidak dapat terhubung ke MySQL. Periksa MySQL sudah berjalan dan kredensial di config sudah benar.'], 500);
}

$db->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, phone VARCHAR(30), password_hash VARCHAR(255) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'Mahasiswa', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE IF NOT EXISTS kosts (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, owner VARCHAR(150) NOT NULL, price INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Aktif', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
// Tabel kosts versi lama belum punya kolom detail; tambahkan bila belum ada.
$kostColumns = $db->query('SHOW COLUMNS FROM kosts')->fetchAll(PDO::FETCH_COLUMN);
$migrated = false;
$needsContactSeed = !in_array('owner_phone', $kostColumns, true);
foreach ([
  'location' => "VARCHAR(190) NOT NULL DEFAULT ''",
  'campus' => "VARCHAR(120) NOT NULL DEFAULT ''",
  'category' => "VARCHAR(20) NOT NULL DEFAULT 'Campur'",
  'rating' => 'DECIMAL(2,1) NOT NULL DEFAULT 0',
  'facilities' => "VARCHAR(255) NOT NULL DEFAULT ''",
  'description' => 'TEXT NULL',
  'photos' => 'TEXT NULL',
  'owner_phone' => "VARCHAR(30) NOT NULL DEFAULT ''",
  'bank_name' => "VARCHAR(40) NOT NULL DEFAULT ''",
  'bank_account' => "VARCHAR(40) NOT NULL DEFAULT ''",
  'bank_holder' => "VARCHAR(100) NOT NULL DEFAULT ''",
] as $column => $definition) {
  if (!in_array($column, $kostColumns, true)) { $db->exec("ALTER TABLE kosts ADD COLUMN `$column` $definition"); $migrated = true; }
}
$db->exec("CREATE TABLE IF NOT EXISTS bookings (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, kost_id INT NULL, kost_name VARCHAR(150) NOT NULL, tenant_name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(30) NOT NULL, start_date VARCHAR(50) NOT NULL, months INT NOT NULL, monthly_price INT NOT NULL, total_amount INT NOT NULL, note TEXT, status VARCHAR(30) NOT NULL DEFAULT 'Diajukan', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY(kost_id) REFERENCES kosts(id) ON DELETE SET NULL) ENGINE=InnoDB");
$db->exec("CREATE TABLE IF NOT EXISTS payments (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, code VARCHAR(50) NOT NULL UNIQUE, method VARCHAR(50) NOT NULL, total_amount INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Berhasil', paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE) ENGINE=InnoDB");

const KOST_FACILITIES = ['wifi', 'ac', 'km-dalam', 'parkir', 'dapur', 'kasur', 'meja', 'cctv'];
const KOST_CATEGORIES = ['Putra', 'Putri', 'Campur'];

// Data awal kost (sebelumnya tertanam di HTML). Hanya dimasukkan sekali: saat tabel kosong atau baru di-upgrade,
// supaya kost yang dihapus admin tidak muncul lagi. Kost dengan nama yang sudah ada dilewati.
$seedNeeded = $migrated || (int)$db->query("SELECT COUNT(*) FROM kosts")->fetchColumn() === 0;
$photoA = 'https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?w=1200';
$photoB = 'https://images.unsplash.com/photo-1505693416388-ac5ce068fe85?w=1200';
$photoC = 'https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?w=1200';
$kostSeeds = [
  ["Kost D'Kalyana Pogung Baru", 1450000, 'Putra', 'Pogung Baru, Sleman, DI Yogyakarta', '600 meter dari Fakultas Teknik UGM', 4.9, 'wifi,ac,km-dalam,meja,kasur', "Kost D'Kalyana berada di Pogung Baru, Sleman, dengan akses mudah ke Fakultas Teknik UGM. Kost khusus putra, nyaman dan dekat kampus.", [$photoA, $photoB, $photoC]],
  ['Kost Griya Asri Kukusan Estetik', 1650000, 'Putri', 'Kukusan, Beji, Depok', '800 meter dari Vokasi UI', 4.8, 'wifi,dapur,kasur,cctv', 'Kost Griya Asri berada di kawasan Kukusan, Beji, dengan akses dekat ke Vokasi UI. Kost putri dengan suasana tenang dan kamar yang luas.', [$photoB, $photoA, $photoC]],
  ['Kost Paviliun Nirwana Dago Asri', 2100000, 'Campur', 'Dago, Bandung', '500 meter dari Gerbang Utama ITB', 4.9, 'ac,km-dalam,parkir,kasur', 'Paviliun Nirwana menawarkan hunian di kawasan Dago dengan akses mudah ke kampus ITB. Ada balkon taman, water heater, dan parkir mobil dan motor.', [$photoC, $photoA, $photoB]],
  ['Kost Melati Seturan', 1250000, 'Putri', 'Seturan, Depok, Sleman', 'Dekat UGM', 4.7, 'wifi,ac,kasur', 'Kost putri di kawasan Seturan, Sleman, dekat Universitas Gadjah Mada (UGM) dan area Gejayan.', [$photoA, $photoB, $photoC]],
  ['Kost Amarta Kukusan', 950000, 'Putri', 'Kukusan, Beji, Depok', 'Dekat UI', 4.6, 'wifi,dapur,kasur,parkir', 'Kost putri di Kukusan dekat Vokasi Universitas Indonesia (UI), Depok.', [$photoB, $photoA, $photoC]],
  ['Pondok Cendana Dago', 1750000, 'Putra', 'Coblong, Bandung', 'Dekat ITB', 4.8, 'wifi,ac,km-dalam,parkir,kasur', 'Kost putra di kawasan Dago, Coblong, dekat Institut Teknologi Bandung (ITB).', [$photoC, $photoA, $photoB]],
  ['Green House Suhat', 1100000, 'Campur', 'Lowokwaru, Malang', 'Dekat UB', 4.7, 'wifi,ac,dapur,kasur', 'Kost campur di kawasan Soekarno Hatta, dekat Universitas Brawijaya (UB), Malang.', [$photoA, $photoB, $photoC]],
  ['Tembalang Residence', 1350000, 'Putra', 'Tembalang, Semarang', 'Dekat Undip', 4.5, 'wifi,km-dalam,parkir,kasur', 'Kost putra di Tembalang dekat Universitas Diponegoro (Undip), Semarang.', [$photoB, $photoA, $photoC]],
  ['Solo Nest Manahan', 850000, 'Campur', 'Banjarsari, Surakarta', 'Dekat UNS', 4.6, 'wifi,dapur,parkir,kasur', 'Kost campur di Manahan, Banjarsari, dekat Universitas Sebelas Maret (UNS), Surakarta.', [$photoC, $photoA, $photoB]],
];
// Kontak pemilik dan rekening untuk 9 kost awal: DATA CONTOH, ganti lewat panel admin dengan data asli.
$kostContacts = [
  "Kost D'Kalyana Pogung Baru" => ['Ibu Sari', '081234500001', 'BCA', '1234567801'],
  'Kost Griya Asri Kukusan Estetik' => ['Ibu Rina', '081234500002', 'BRI', '1234567802'],
  'Kost Paviliun Nirwana Dago Asri' => ['Bapak Dedi', '081234500003', 'Mandiri', '1234567803'],
  'Kost Melati Seturan' => ['Ibu Wati', '081234500004', 'BCA', '1234567804'],
  'Kost Amarta Kukusan' => ['Bapak Budi', '081234500005', 'BNI', '1234567805'],
  'Pondok Cendana Dago' => ['Ibu Ratna', '081234500006', 'BCA', '1234567806'],
  'Green House Suhat' => ['Bapak Agus', '081234500007', 'BRI', '1234567807'],
  'Tembalang Residence' => ['Ibu Lestari', '081234500008', 'Mandiri', '1234567808'],
  'Solo Nest Manahan' => ['Bapak Joko', '081234500009', 'BNI', '1234567809'],
];
$seedExists = $db->prepare('SELECT 1 FROM kosts WHERE name = ? LIMIT 1');
$seedInsert = $db->prepare("INSERT INTO kosts (name, owner, price, status, category, location, campus, rating, facilities, description, photos) VALUES (?, 'Mitra KostKita', ?, 'Aktif', ?, ?, ?, ?, ?, ?, ?)");
$seedNeeded = $seedNeeded || $needsContactSeed;
foreach ($seedNeeded ? $kostSeeds : [] as [$sName, $sPrice, $sCategory, $sLocation, $sCampus, $sRating, $sFacilities, $sDescription, $sPhotos]) {
  $seedExists->execute([$sName]);
  if (!$seedExists->fetchColumn()) $seedInsert->execute([$sName, $sPrice, $sCategory, $sLocation, $sCampus, $sRating, $sFacilities, $sDescription, implode("\n", $sPhotos)]);
}
if ($needsContactSeed) {
  $contactUpdate = $db->prepare("UPDATE kosts SET owner = ?, owner_phone = ?, bank_name = ?, bank_account = ?, bank_holder = ? WHERE name = ? AND owner_phone = ''");
  foreach ($kostContacts as $cName => [$cOwner, $cPhone, $cBank, $cAccount]) $contactUpdate->execute([$cOwner, $cPhone, $cBank, $cAccount, $cOwner, $cName]);
}

function body(): array { $data = json_decode(file_get_contents('php://input'), true); return is_array($data) ? $data : []; }
// Ambil nilai input sebagai string rapi (mencegah TypeError kalau klien mengirim array/objek)
function text(array $data, string $key, string $default = ''): string { $v = $data[$key] ?? $default; return is_scalar($v) ? trim((string)$v) : $default; }
function required(array $data, array $fields): void {
  foreach ($fields as $field) {
    $value = $data[$field] ?? null;
    $empty = is_array($value) ? count($value) === 0 : ($value === null || trim((string)$value) === '');
    if ($empty) response(['error' => "Field $field wajib diisi"], 422);
  }
}
// Bentuk baris kosts menjadi JSON yang rapi (fasilitas & foto jadi array)
function kostOut(array $r, bool $admin = false): array {
  $out = [
    'id' => (int)$r['id'], 'name' => $r['name'], 'owner' => $r['owner'], 'price' => (int)$r['price'], 'status' => $r['status'],
    'category' => $r['category'], 'location' => $r['location'], 'campus' => $r['campus'], 'rating' => (float)$r['rating'],
    'facilities' => array_values(array_filter(explode(',', (string)$r['facilities']))),
    'description' => (string)($r['description'] ?? ''),
    'photos' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($r['photos'] ?? '')) ?: []))),
  ];
  // Nomor pemilik dan rekening tidak untuk publik: pemilik baru dibuka setelah bayar (lihat orders/payment)
  if ($admin) $out += ['owner_phone' => $r['owner_phone'], 'bank_name' => $r['bank_name'], 'bank_account' => $r['bank_account'], 'bank_holder' => $r['bank_holder']];
  return $out;
}
function currentUser(): ?array { return $_SESSION['user'] ?? null; }
function requireLogin(): array { $user = currentUser(); if (!$user) response(['error' => 'Sesi login tidak ditemukan'], 401); return $user; }

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$input = body();
const PAYMENT_METHODS = ['Transfer Bank'];

try {
  if ($action === 'me' && $method === 'GET') response(['user' => currentUser()]);
  if ($action === 'logout' && $method === 'POST') { $_SESSION = []; session_destroy(); response(['message' => 'Logout berhasil']); }
  if ($action === 'register' && $method === 'POST') {
    required($input, ['name', 'email', 'password']);
    $name = text($input, 'name');
    $email = strtolower(text($input, 'email')); // boleh berisi alamat email atau nomor WhatsApp
    $password = (string)($input['password'] ?? '');
    $isEmail = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    $isPhone = preg_match('/^\+?[0-9]{8,15}$/', $email) === 1;
    if (!$isEmail && !$isPhone) response(['error' => 'Masukkan alamat email atau nomor WhatsApp yang valid'], 422);
    if (strlen($password) < 8) response(['error' => 'Kata sandi minimal 8 karakter'], 422);
    $role = text($input, 'role', 'Mahasiswa');
    if (!in_array($role, ['Mahasiswa', 'Mitra Pemilik'], true)) $role = 'Mahasiswa';
    $stmt = $db->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$name, $email, $isPhone ? $email : text($input, 'phone'), password_hash($password, PASSWORD_DEFAULT), $role]);
    $newUser = ['id' => (int)$db->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => $role];
    session_regenerate_id(true);
    $_SESSION['user'] = $newUser;
    response(['message' => 'Pendaftaran berhasil', 'user' => $newUser], 201);
  }
  if ($action === 'login' && $method === 'POST') {
    required($input, ['email', 'password']);
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? OR phone = ? LIMIT 1');
    $value = strtolower(text($input, 'email')); $stmt->execute([$value, $value]); $user = $stmt->fetch();
    if (!$user || !password_verify((string)$input['password'], $user['password_hash'])) response(['error' => 'Email/nomor atau kata sandi salah'], 401);
    $wantedRole = text($input, 'role');
    if ($wantedRole !== '' && $user['role'] !== $wantedRole) response(['error' => "Akun ini terdaftar sebagai {$user['role']}, bukan {$wantedRole}"], 403);
    $loggedUser = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
    session_regenerate_id(true);
    $_SESSION['user'] = $loggedUser;
    response(['message' => 'Login berhasil', 'user' => $loggedUser]);
  }
  if ($action === 'kosts' && $method === 'GET') {
    // Publik: hanya kost berstatus Aktif. Dengan ?id=N mengembalikan satu kost.
    if (isset($_GET['id'])) {
      $stmt = $db->prepare("SELECT * FROM kosts WHERE id = ? AND status = 'Aktif'");
      $stmt->execute([(int)$_GET['id']]);
      $row = $stmt->fetch();
      if (!$row) response(['error' => 'Kost tidak ditemukan'], 404);
      response(['data' => kostOut($row)]);
    }
    response(['data' => array_map('kostOut', $db->query("SELECT * FROM kosts WHERE status = 'Aktif' ORDER BY id")->fetchAll())]);
  }
  if ($action === 'booking' && $method === 'POST') {
    $user = requireLogin();
    required($input, ['kost_id', 'tenant_name', 'email', 'phone', 'start_date', 'months']);
    $months = (int)$input['months'];
    if ($months < 1 || $months > 24) response(['error' => 'Durasi sewa harus 1 sampai 24 bulan'], 422);
    // Nama dan harga kost diambil dari database, bukan dari browser
    $stmt = $db->prepare("SELECT id, name, price FROM kosts WHERE id = ? AND status = 'Aktif'");
    $stmt->execute([(int)$input['kost_id']]);
    $kost = $stmt->fetch();
    if (!$kost) response(['error' => 'Kost tidak ditemukan atau belum aktif'], 404);
    $monthlyPrice = (int)$kost['price'];
    $total = $monthlyPrice * $months;
    $stmt = $db->prepare('INSERT INTO bookings (user_id, kost_id, kost_name, tenant_name, email, phone, start_date, months, monthly_price, total_amount, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$user['id'], $kost['id'], $kost['name'], text($input, 'tenant_name'), text($input, 'email'), text($input, 'phone'), text($input, 'start_date'), $months, $monthlyPrice, $total, text($input, 'note')]);
    response(['message' => 'Pengajuan sewa tersimpan', 'booking_id' => (int)$db->lastInsertId()], 201);
  }
  if ($action === 'payment' && $method === 'POST') {
    $user = requireLogin();
    required($input, ['method', 'booking_id']);
    $payMethod = text($input, 'method');
    if (!in_array($payMethod, PAYMENT_METHODS, true)) response(['error' => 'Metode pembayaran tidak dikenal'], 422);
    $stmt = $db->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([(int)$input['booking_id'], $user['id']]);
    $booking = $stmt->fetch();
    if (!$booking) response(['error' => 'Pengajuan sewa tidak ditemukan. Ajukan sewa dulu dari halaman detail kost.'], 404);
    $stmt = $db->prepare('SELECT code FROM payments WHERE booking_id = ? LIMIT 1');
    $stmt->execute([$booking['id']]);
    if ($paid = $stmt->fetchColumn()) response(['error' => 'Booking ini sudah dibayar', 'code' => $paid], 409);
    $bookingId = (int)$booking['id'];
    $code = 'KK-' . date('Y') . '-' . str_pad((string)$bookingId, 5, '0', STR_PAD_LEFT);
    $db->beginTransaction();
    $db->prepare('INSERT INTO payments (booking_id, code, method, total_amount) VALUES (?, ?, ?, ?)')->execute([$bookingId, $code, $payMethod, (int)$booking['total_amount']]);
    $db->prepare("UPDATE bookings SET status = 'Disetujui' WHERE id = ?")->execute([$bookingId]);
    $db->commit();
    $stmt = $db->prepare('SELECT owner, owner_phone FROM kosts WHERE id = ?');
    $stmt->execute([$booking['kost_id']]);
    $owner = $stmt->fetch() ?: ['owner' => '', 'owner_phone' => ''];
    response(['message' => 'Pembayaran tersimpan', 'code' => $code, 'booking_id' => $bookingId, 'owner' => ['name' => $owner['owner'], 'phone' => $owner['owner_phone']]], 201);
  }
  if ($action === 'orders' && $method === 'GET') {
    $user = requireLogin();
    $stmt = $db->prepare('SELECT b.*, p.code, p.method, p.status AS payment_status, k.owner AS owner_name, k.owner_phone, k.bank_name, k.bank_account, k.bank_holder FROM bookings b LEFT JOIN payments p ON p.booking_id = b.id LEFT JOIN kosts k ON k.id = b.kost_id WHERE b.user_id = ? ORDER BY b.id DESC');
    $stmt->execute([$user['id']]);
    $orders = $stmt->fetchAll();
    // Nomor pemilik hanya diberikan setelah pembayaran tercatat berhasil
    foreach ($orders as &$order) { if (($order['payment_status'] ?? '') !== 'Berhasil') $order['owner_phone'] = null; }
    unset($order);
    response(['data' => $orders]);
  }

  // ---------- Endpoint panel admin (khusus akun Mitra Pemilik) ----------
  if (str_starts_with($action, 'admin_')) {
    $admin = requireLogin();
    if (($admin['role'] ?? '') !== 'Mitra Pemilik') response(['error' => 'Akses hanya untuk akun Mitra Pemilik'], 403);

    if ($action === 'admin_overview' && $method === 'GET') {
      $kosts = array_map(fn($row) => kostOut($row, true), $db->query('SELECT * FROM kosts ORDER BY id')->fetchAll());
      $users = $db->query("SELECT id, name, email, phone, role, created_at FROM users WHERE role = 'Mahasiswa' ORDER BY id")->fetchAll();
      $bookings = $db->query('SELECT id, kost_name, tenant_name, email, phone, start_date, months, total_amount, note, status, created_at FROM bookings ORDER BY id DESC')->fetchAll();
      $payments = $db->query('SELECT p.id, p.booking_id, p.code, p.method, p.total_amount, p.status, p.paid_at, b.tenant_name, b.kost_name FROM payments p JOIN bookings b ON b.id = p.booking_id ORDER BY p.id DESC')->fetchAll();
      response(['kosts' => $kosts, 'users' => $users, 'bookings' => $bookings, 'payments' => $payments]);
    }
    if ($method !== 'POST') response(['error' => 'Endpoint tidak ditemukan'], 404);

    if ($action === 'admin_kost_save') {
      required($input, ['name', 'owner', 'price']);
      $price = (int)preg_replace('/\D/', '', text($input, 'price')); // terima "Rp1.450.000" maupun 1450000
      if ($price < 1) response(['error' => 'Harga kost tidak valid'], 422);
      $status = text($input, 'status', 'Aktif');
      if (!in_array($status, ['Aktif', 'Pending'], true)) $status = 'Aktif';
      $category = text($input, 'category', 'Campur');
      if (!in_array($category, KOST_CATEGORIES, true)) $category = 'Campur';
      $facilities = is_array($input['facilities'] ?? null) ? array_values(array_intersect(KOST_FACILITIES, $input['facilities'])) : [];
      // Foto: satu URL per baris, hanya http(s)
      $photos = array_values(array_filter(array_map('trim', preg_split('/\R/', text($input, 'photos')) ?: []), fn($u) => preg_match('#^https?://\S+$#i', $u) === 1));
      $ownerPhone = preg_replace('/[^0-9+]/', '', text($input, 'owner_phone'));
      $bankAccount = preg_replace('/[^0-9]/', '', text($input, 'bank_account'));
      $fields = [text($input, 'name'), text($input, 'owner'), $price, $status, $category, text($input, 'location'), text($input, 'campus'), implode(',', $facilities), text($input, 'description'), implode("\n", $photos), $ownerPhone, text($input, 'bank_name'), $bankAccount, text($input, 'bank_holder')];
      if (!empty($input['id'])) {
        $stmt = $db->prepare('UPDATE kosts SET name = ?, owner = ?, price = ?, status = ?, category = ?, location = ?, campus = ?, facilities = ?, description = ?, photos = ?, owner_phone = ?, bank_name = ?, bank_account = ?, bank_holder = ? WHERE id = ?');
        $stmt->execute([...$fields, (int)$input['id']]);
        response(['message' => 'Data kost diperbarui']);
      }
      $stmt = $db->prepare('INSERT INTO kosts (name, owner, price, status, category, location, campus, facilities, description, photos, owner_phone, bank_name, bank_account, bank_holder) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
      $stmt->execute($fields);
      response(['message' => 'Data kost ditambahkan', 'id' => (int)$db->lastInsertId()], 201);
    }
    if ($action === 'admin_kost_delete') {
      required($input, ['id']);
      $db->prepare('DELETE FROM kosts WHERE id = ?')->execute([(int)$input['id']]);
      response(['message' => 'Data kost dihapus']);
    }
    if ($action === 'admin_user_save') {
      required($input, ['id', 'name', 'email']);
      $email = strtolower(text($input, 'email'));
      $stmt = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ? AND role = 'Mahasiswa'");
      $stmt->execute([text($input, 'name'), $email, text($input, 'phone'), (int)$input['id']]);
      response(['message' => 'Data pengguna diperbarui']);
    }
    if ($action === 'admin_user_delete') {
      required($input, ['id']);
      $db->prepare("DELETE FROM users WHERE id = ? AND role = 'Mahasiswa'")->execute([(int)$input['id']]);
      response(['message' => 'Pengguna dihapus']);
    }
    if ($action === 'admin_booking_status') {
      required($input, ['id', 'status']);
      if (!in_array($input['status'], ['Diajukan', 'Disetujui', 'Ditolak'], true)) response(['error' => 'Status tidak valid'], 422);
      $db->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$input['status'], (int)$input['id']]);
      response(['message' => 'Status penyewaan diperbarui']);
    }
    if ($action === 'admin_payment_status') {
      required($input, ['id', 'status']);
      if (!in_array($input['status'], ['Berhasil', 'Menunggu', 'Gagal'], true)) response(['error' => 'Status tidak valid'], 422);
      $db->prepare('UPDATE payments SET status = ? WHERE id = ?')->execute([$input['status'], (int)$input['id']]);
      response(['message' => 'Status pembayaran diperbarui']);
    }
  }
  response(['error' => 'Endpoint tidak ditemukan'], 404);
} catch (PDOException $e) {
  if ($db->inTransaction()) $db->rollBack();
  if ((int)($e->errorInfo[1] ?? 0) === 1062) {
    // 1062 = data duplikat: bisa email yang sudah dipakai, atau kode pembayaran yang sudah ada
    if (str_contains($e->getMessage(), 'payments')) response(['error' => 'Booking ini sudah dibayar'], 409);
    response(['error' => 'Email atau nomor sudah terdaftar'], 409);
  }
  error_log('KostKita DB error: ' . $e->getMessage());
  response(['error' => 'Terjadi kesalahan pada database'], 500);
}
