<?php

/*
 * Proses anak PickupConcurrencyTest (EN-19): boot aplikasi, cetak "ready", tunggu "go" dari stdin,
 * lalu kirim satu request ke kernel HTTP. Semua anak dilepas bersamaan agar request benar-benar balapan.
 * Argumen: method, uri, token Sanctum, body JSON (base64).
 */

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

[, $method, $uri, $token, $body] = $argv;

require __DIR__ . '/../../../vendor/autoload.php';
$app = require __DIR__ . '/../../../bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
DB::connection()->getPdo(); // buka koneksi sebelum dilepas agar waktu koneksi tidak memisahkan request

fwrite(STDOUT, "ready\n");
fgets(STDIN);

$response = $kernel->handle(Request::create($uri, $method, [], [], [], [
    'HTTP_AUTHORIZATION' => "Bearer {$token}",
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
    'HTTP_IDEMPOTENCY_KEY' => bin2hex(random_bytes(16)),
], base64_decode($body)));

fwrite(STDOUT, json_encode([
    'status' => $response->getStatusCode(),
    'code' => json_decode($response->getContent(), true)['code'] ?? null,
]));
