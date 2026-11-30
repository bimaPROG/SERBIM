
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function wajibLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        header("Location: /SERBIM/auth/login.php");
        exit;
    }
}

function wajibRole(array $roles): void
{
    wajibLogin();

    if (!in_array($_SESSION['user_role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit("403 - Kamu tidak memiliki akses ke halaman ini.");
    }
}
