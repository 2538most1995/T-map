<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function adminLoggedIn(): bool
{
    return isset($_SESSION['admin_user_id'], $_SESSION['admin_username']);
}

function requireAdminJson(): void
{
    if (adminLoggedIn()) {
        return;
    }

    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'message' => 'กรุณาเข้าสู่ระบบก่อนจัดการข้อมูล',
        'login' => 'login.php',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function requireAdminPage(): void
{
    if (adminLoggedIn()) {
        return;
    }

    header('Location: login.php');
    exit;
}
