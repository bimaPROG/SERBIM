
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

echo "<h2>DIAGNOSA SERBIM ADMIN</h2>";

echo "<p>1. PHP berjalan.</p>";

try {
    require_once "../koneksi.php";
    echo "<p>2. Koneksi database berhasil.</p>";
} catch (Throwable $e) {
    die("<p>GAGAL KONEKSI: " . htmlspecialchars($e->getMessage()) . "</p>");
}

try {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    echo "<p>3. Session berhasil dimulai.</p>";

    echo "<p>User ID: " .
        htmlspecialchars((string)($_SESSION['user_id'] ?? 'KOSONG')) .
        "</p>";

    echo "<p>Role: " .
        htmlspecialchars((string)($_SESSION['user_role'] ?? 'KOSONG')) .
        "</p>";

    if (empty($_SESSION['user_id'])) {
        die("<p>MASALAH: Session user_id kosong. Silakan login ulang.</p>");
    }

    $stmt = $pdo->prepare(
        "SELECT nama, email, foto_profil, id_card_completed
         FROM users
         WHERE id = ? AND role = 'admin'
         LIMIT 1"
    );

    $stmt->execute([$_SESSION['user_id']]);
    $admin = $stmt->fetch();

    echo "<p>4. Query database berhasil.</p>";

    if (!$admin) {
        die("<p>MASALAH: Data Admin tidak ditemukan di tabel users.</p>");
    }

    echo "<p>5. Data Admin ditemukan.</p>";
    echo "<p>Nama: " . htmlspecialchars($admin['nama']) . "</p>";
    echo "<p>Email: " . htmlspecialchars($admin['email']) . "</p>";
    echo "<p>Foto: " . htmlspecialchars($admin['foto_profil'] ?? 'Belum ada') . "</p>";
    echo "<p>Status ID Card: " . (int)$admin['id_card_completed'] . "</p>";

    echo "<h3>DIAGNOSA SELESAI</h3>";

} catch (Throwable $e) {
    echo "<h3>TERJADI ERROR</h3>";
    echo "<pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}
