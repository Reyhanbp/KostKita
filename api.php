<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }
session_start();

$dbHost = '127.0.0.1';
$dbName = 'kostkita';
$dbUser = 'root';
$dbPassword = '';
if (!extension_loaded('pdo_mysql')) {
  http_response_code(500);
  echo json_encode(['error' => 'Driver MySQL belum aktif. Aktifkan extension=pdo_mysql di php.ini, lalu restart Laragon.'], JSON_UNESCAPED_UNICODE);
  exit;
}
$db = new PDO("mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4", $dbUser, $dbPassword);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, phone VARCHAR(30), password_hash VARCHAR(255) NOT NULL, role VARCHAR(30) NOT NULL DEFAULT 'Mahasiswa', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE IF NOT EXISTS kosts (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, owner VARCHAR(150) NOT NULL, price INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Aktif', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB");
$db->exec("CREATE TABLE IF NOT EXISTS bookings (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, kost_id INT NULL, kost_name VARCHAR(150) NOT NULL, tenant_name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(30) NOT NULL, start_date VARCHAR(50) NOT NULL, months INT NOT NULL, monthly_price INT NOT NULL, total_amount INT NOT NULL, note TEXT, status VARCHAR(30) NOT NULL DEFAULT 'Diajukan', created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL, FOREIGN KEY(kost_id) REFERENCES kosts(id) ON DELETE SET NULL) ENGINE=InnoDB");
$db->exec("CREATE TABLE IF NOT EXISTS payments (id INT AUTO_INCREMENT PRIMARY KEY, booking_id INT NOT NULL, code VARCHAR(50) NOT NULL UNIQUE, method VARCHAR(50) NOT NULL, total_amount INT NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Berhasil', paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE) ENGINE=InnoDB");

$seed = $db->query('SELECT COUNT(*) FROM kosts')->fetchColumn();
if ((int)$seed === 0) {
  $stmt = $db->prepare('INSERT INTO kosts (name, owner, price, status) VALUES (?, ?, ?, ?)');
  foreach ([['Kost Dahlia', 'Ibu Sari', 1450000, 'Aktif'], ['Kost Melati', 'Pak Budi', 1200000, 'Aktif'], ['Kost Mawar', 'Ibu Rina', 1100000, 'Pending'], ['Kost Anggrek', 'Pak Dedi', 1350000, 'Aktif']] as $kost) $stmt->execute($kost);
}

function body(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
function response($payload, int $status = 200): never { http_response_code($status); echo json_encode($payload, JSON_UNESCAPED_UNICODE); exit; }
function required(array $data, array $fields): void { foreach ($fields as $field) if (!isset($data[$field]) || trim((string)$data[$field]) === '') response(['error' => "Field $field wajib diisi"], 422); }
function currentUser(): ?array { return $_SESSION['user'] ?? null; }
function requireLogin(): array { $user = currentUser(); if (!$user) response(['error' => 'Sesi login tidak ditemukan'], 401); return $user; }
function requireRole(string $role): array { $user = requireLogin(); if (($user['role'] ?? '') !== $role) response(['error' => 'Akses tidak diizinkan'], 403); return $user; }

$action = $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];
$input = body();

try {
  if ($action === 'me' && $method === 'GET') response(['user' => currentUser()]);
  if ($action === 'logout' && $method === 'POST') { $_SESSION = []; session_destroy(); response(['message' => 'Logout berhasil']); }
  if ($action === 'register' && $method === 'POST') {
    required($input, ['name', 'email', 'password']);
    $role = in_array($input['role'] ?? 'Mahasiswa', ['Mahasiswa', 'Mitra Pemilik'], true) ? $input['role'] : 'Mahasiswa';
    $stmt = $db->prepare('INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([trim($input['name']), strtolower(trim($input['email'])), trim($input['phone'] ?? ''), password_hash($input['password'], PASSWORD_DEFAULT), $role]);
    $newUser = ['id' => (int)$db->lastInsertId(), 'name' => trim($input['name']), 'email' => strtolower(trim($input['email'])), 'role' => $role];
    $_SESSION['user'] = $newUser;
    response(['message' => 'Pendaftaran berhasil', 'user' => $newUser], 201);
  }
  if ($action === 'login' && $method === 'POST') {
    required($input, ['email', 'password']);
    $stmt = $db->prepare('SELECT * FROM users WHERE email = ? OR phone = ? LIMIT 1');
    $value = strtolower(trim($input['email'])); $stmt->execute([$value, $value]); $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user || !password_verify($input['password'], $user['password_hash'])) response(['error' => 'Email/nomor atau kata sandi salah'], 401);
    if (!empty($input['role']) && $user['role'] !== $input['role']) response(['error' => "Akun ini terdaftar sebagai {$user['role']}, bukan {$input['role']}"], 403);
    $loggedUser = ['id' => (int)$user['id'], 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']];
    $_SESSION['user'] = $loggedUser;
    response(['message' => 'Login berhasil', 'user' => $loggedUser]);
  }
  if ($action === 'kosts' && $method === 'GET') response(['data' => $db->query('SELECT * FROM kosts ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)]);
  if ($action === 'booking' && $method === 'POST') {
    $user = requireLogin();
    required($input, ['kost_name', 'tenant_name', 'email', 'phone', 'start_date', 'months', 'monthly_price', 'total_amount']);
    $stmt = $db->prepare('INSERT INTO bookings (user_id, kost_id, kost_name, tenant_name, email, phone, start_date, months, monthly_price, total_amount, note) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([$user['id'], $input['kost_id'] ?? null, $input['kost_name'], $input['tenant_name'], $input['email'], $input['phone'], $input['start_date'], (int)$input['months'], (int)$input['monthly_price'], (int)$input['total_amount'], $input['note'] ?? '']);
    response(['message' => 'Pengajuan sewa tersimpan', 'booking_id' => (int)$db->lastInsertId()], 201);
  }
  if ($action === 'payment' && $method === 'POST') {
    $user = requireLogin();
    required($input, ['booking', 'method']);
    $b = $input['booking'];
    $stmt = $db->prepare('SELECT * FROM bookings WHERE id = ? AND user_id = ? LIMIT 1');
    $stmt->execute([(int)($input['booking_id'] ?? 0), $user['id']]);
    $existingBooking = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existingBooking) {
      $stmt = $db->prepare('SELECT code FROM payments WHERE booking_id = ? LIMIT 1');
      $stmt->execute([$existingBooking['id']]);
      if ($paid = $stmt->fetchColumn()) response(['error' => 'Booking ini sudah dibayar', 'code' => $paid], 409);
      $bookingId = (int)$existingBooking['id'];
    } else {
      $stmt = $db->prepare('INSERT INTO bookings (user_id, kost_name, tenant_name, email, phone, start_date, months, monthly_price, total_amount, note, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
      $stmt->execute([$user['id'], $b['kostName'] ?? 'Kost Dahlia', $b['tenantName'] ?? $user['name'], $b['email'] ?? $user['email'], $b['phone'] ?? '', $b['startDate'] ?? '', (int)($b['months'] ?? 3), (int)($b['monthlyPrice'] ?? 0), (int)($b['totalAmount'] ?? 0), $b['note'] ?? '', 'Disetujui']);
      $bookingId = (int)$db->lastInsertId();
    }
    $db->prepare("UPDATE bookings SET status = 'Disetujui' WHERE id = ? AND user_id = ?")->execute([$bookingId, $user['id']]);
    $code = 'KK-' . date('Y') . '-' . str_pad((string)$bookingId, 5, '0', STR_PAD_LEFT);
    $stmt = $db->prepare('INSERT INTO payments (booking_id, code, method, total_amount) VALUES (?, ?, ?, ?)');
    $stmt->execute([$bookingId, $code, $input['method'], (int)($b['totalAmount'] ?? 0)]);
    response(['message' => 'Pembayaran tersimpan', 'code' => $code, 'booking_id' => $bookingId], 201);
  }
  if ($action === 'orders' && $method === 'GET') {
    $user = requireLogin();
    $stmt = $db->prepare('SELECT b.*, p.code, p.method, p.status AS payment_status FROM bookings b LEFT JOIN payments p ON p.booking_id = b.id WHERE (? = 0 OR b.user_id = ?) ORDER BY b.id DESC');
    $stmt->execute([$user['id'], $user['id']]); response(['data' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
  }
  response(['error' => 'Endpoint tidak ditemukan'], 404);
} catch (PDOException $e) {
  if ((int)$e->errorInfo[1] === 19) response(['error' => 'Email sudah terdaftar'], 409);
  response(['error' => 'Kesalahan database: ' . $e->getMessage()], 500);
}
