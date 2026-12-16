<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

function getAuthSecret(): string
{
    return getenv('APP_SECRET') ?: hash('sha256', (getenv('DB_PASS') ?: 'warkop-sarjana-local-key') . '|ws2026');
}

function setStaffAuthCookie(array $user): void
{
    $payload = base64_encode(json_encode([
        'user' => $user,
        'exp' => time() + 86400 * 7,
    ], JSON_UNESCAPED_UNICODE));
    $sig = hash_hmac('sha256', $payload, getAuthSecret());
    $token = $payload . '.' . $sig;

    $_SESSION['staff_user'] = $user;
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    setcookie('ws_staff_token', $token, [
        'expires' => time() + 86400 * 7,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function clearStaffAuthCookie(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_destroy();
    }
    setcookie('ws_staff_token', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function getCurrentStaffUser(): ?array
{
    if (!empty($_SESSION['staff_user'])) {
        return $_SESSION['staff_user'];
    }
    $token = $_COOKIE['ws_staff_token'] ?? '';
    if ($token === '' || !str_contains($token, '.')) {
        return null;
    }
    [$payload, $sig] = explode('.', $token, 2);
    $expected = hash_hmac('sha256', $payload, getAuthSecret());
    if (!hash_equals($expected, $sig)) {
        return null;
    }
    $decoded = json_decode((string) base64_decode($payload, true), true);
    if (!is_array($decoded) || ($decoded['exp'] ?? 0) < time() || empty($decoded['user'])) {
        return null;
    }
    $_SESSION['staff_user'] = $decoded['user'];
    return $decoded['user'];
}

function jsonResponse(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function requireStaffAuth(?array $allowedRoles = null): array
{
    $user = getCurrentStaffUser();
    if (!$user) {
        jsonResponse(['success' => false, 'message' => 'Sesi berakhir. Silakan login kembali.'], 401);
    }
    if ($allowedRoles !== null && !in_array($user['role'], $allowedRoles, true)) {
        jsonResponse(['success' => false, 'message' => 'Anda tidak memiliki hak akses untuk aksi ini.'], 403);
    }
    return $user;
}
