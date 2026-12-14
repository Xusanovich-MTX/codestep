<?php
declare(strict_types=1);

/**
 * TOHIR.DEV portfolio (tokhirdev.uz) aloqa formasi -> Telegram.
 * Token va chat ID kodda emas, Render Environment'da saqlanadi:
 *   TELEGRAM_BOT_TOKEN, TELEGRAM_CHAT_ID
 */

$allowedOrigins = [
    'https://tokhirdev.uz',
    'https://www.tokhirdev.uz',
    'https://xusanovich-mtx.github.io',
    'http://tohir-portfolio.local',
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

function respond(int $code, array $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    respond(204, []);
}
if ($method !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'Method not allowed']);
}
if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    respond(403, ['ok' => false, 'error' => 'Origin not allowed']);
}

$token  = getenv('TELEGRAM_BOT_TOKEN') ?: '';
$chatId = getenv('TELEGRAM_CHAT_ID') ?: '';
if ($token === '' || $chatId === '') {
    respond(500, ['ok' => false, 'error' => 'Telegram is not configured']);
}

$raw = file_get_contents('php://input') ?: '';
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

// Honeypot (botlar to'ldiradi, odamlar ko'rmaydi)
if (!empty($input['website'])) {
    respond(200, ['ok' => true]);
}

$clean = static function ($value, int $max): string {
    $value = trim((string) ($value ?? ''));
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
    return mb_substr($value, 0, $max);
};

$name    = $clean($input['name'] ?? '', 100);
$contact = $clean($input['email'] ?? '', 150);
$scope   = $clean($input['scope'] ?? '', 60);
$message = $clean($input['message'] ?? '', 3000);

if ($name === '' || $contact === '' || $message === '') {
    respond(422, ['ok' => false, 'error' => 'Missing required fields']);
}

// Oddiy rate limit: bitta IP dan 60 soniyada 1 ta xabar
$ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$ip = trim(explode(',', $ip)[0]);
$lockFile = sys_get_temp_dir() . '/pf_contact_' . md5($ip);
if (is_file($lockFile) && (time() - (int) filemtime($lockFile)) < 60) {
    respond(429, ['ok' => false, 'error' => 'Too many requests']);
}
@touch($lockFile);

$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$text  = "📩 <b>TOHIR.DEV — yangi xabar</b>\n\n";
$text .= "👤 <b>Ism:</b> " . $h($name) . "\n";
$text .= "📧 <b>Aloqa:</b> " . $h($contact) . "\n";
if ($scope !== '') {
    $text .= "🧩 <b>Yo'nalish:</b> " . $h($scope) . "\n";
}
$text .= "\n💬 " . $h($message) . "\n\n";
$text .= "🌐 tokhirdev.uz · " . date('d.m.Y H:i', time() + 5 * 3600);

$payload = json_encode([
    'chat_id' => $chatId,
    'text' => $text,
    'parse_mode' => 'HTML',
    'disable_web_page_preview' => true,
], JSON_UNESCAPED_UNICODE);

$ctx = stream_context_create([
    'http' => [
        'method' => 'POST',
        'header' => "Content-Type: application/json\r\n",
        'content' => $payload,
        'timeout' => 10,
        'ignore_errors' => true,
    ],
]);

$result = @file_get_contents("https://api.telegram.org/bot{$token}/sendMessage", false, $ctx);
$decoded = $result ? json_decode($result, true) : null;

if (!is_array($decoded) || empty($decoded['ok'])) {
    @unlink($lockFile);
    respond(502, ['ok' => false, 'error' => 'Telegram delivery failed']);
}

respond(200, ['ok' => true]);
