<?php
// Salin file ini menjadi config.local.php (untuk Laragon/lokal) atau
// config.production.php (untuk hosting), lalu isi sesuai database kamu.
// Tanpa file config, api.php memakai default Laragon: 127.0.0.1 / kostkita / root / (tanpa password).
return [
  'host' => '127.0.0.1',
  'name' => 'kostkita',
  'user' => 'root',
  'password' => '',
];
