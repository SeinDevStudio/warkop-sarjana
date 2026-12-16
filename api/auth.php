<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

if ($method === 'GET' && $action === 'me') {
    $user = getCurrentStaffUser();
    jsonResponse(['authenticated' => (bool) $user, 'user' => $user]);
}

if ($method === 'POST' && $action === 'login') {
    $body = getJsonBody();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if ($username === '' || $password === '') {
        jsonResponse(['success' => false, 'message' => 'Username dan password wajib diisi.'], 422);
    }

    $pdo = Database::getConnection();
    $stmt = $pdo->prepare('SELECT idPengguna, nama, username, password, role, shift, noTelepon FROM pengguna WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        jsonResponse(['success' => false, 'message' => 'Username atau password tidak cocok.'], 401);
    }

    unset($user['password']);
    setStaffAuthCookie($user);

    $redirect = $user['role'] === 'owner' ? 'owner.php' : 'kasir.php';
    jsonResponse([
        'success' => true,
        'message' => 'Login berhasil.',
        'user' => $user,
        'redirect' => $redirect,
    ]);
}

if ($method === 'POST' && $action === 'logout') {
    clearStaffAuthCookie();
    jsonResponse(['success' => true, 'message' => 'Logout berhasil.']);
}

jsonResponse(['success' => false, 'message' => 'Endpoint autentikasi tidak ditemukan.'], 404);
