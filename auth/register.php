
<?php
require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit;
}

$error = '';

if (empty($_SESSION['register_token'])) {
    $_SESSION['register_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama = trim($_POST['nama'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $no_hp = trim($_POST['no_hp'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';
    $token = $_POST['token'] ?? '';

    if (
        !hash_equals(
            $_SESSION['register_token'],
            $token
        )
    ) {
        $error = "Formulir tidak valid. Silakan muat ulang halaman.";

    } elseif ($nama === '' || $email === '' || $password === '') {
        $error = "Nama, email, dan password wajib diisi.";

    } elseif (strlen($nama) > 100) {
        $error = "Nama maksimal 100 karakter.";

    } elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";

    } elseif (strlen($no_hp) > 20) {
        $error = "Nomor HP maksimal 20 karakter.";

    } elseif (strlen($password) < 8) {
        $error = "Password minimal 8 karakter.";

    } elseif ($password !== $konfirmasi) {
        $error = "Konfirmasi password tidak cocok.";

    } else {

        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("
                INSERT INTO users
                (nama, email, no_hp, password_hash, role, status)
                VALUES (?, ?, ?, ?, 'customer', 'aktif')
            ");

            $stmt->execute([
                $nama,
                $email,
                $no_hp !== '' ? $no_hp : null,
                $hash
            ]);

            unset($_SESSION['register_token']);

            header("Location: login.php?registered=1");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === '23000') {
                $error = "Email sudah terdaftar.";
            } else {
                error_log("SERBIM Register Error: " . $e->getMessage());
                $error = "Pendaftaran gagal. Silakan coba kembali.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Daftar Customer | SERBIM</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<main class="auth-container">

    <h1>Buat Akun SERBIM</h1>

    <p>Daftar untuk mulai menggunakan layanan servis kami.</p>

    <?php if ($error): ?>
        <p style="color:#d9534f;">
            <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
        </p>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="token"
            value="<?= htmlspecialchars($_SESSION['register_token'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <input
            type="text"
            name="nama"
            placeholder="Nama lengkap"
            maxlength="100"
            value="<?= htmlspecialchars($_POST['nama'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            required
        >

        <input
            type="email"
            name="email"
            placeholder="Alamat email"
            maxlength="150"
            value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            required
        >

        <input
            type="tel"
            name="no_hp"
            placeholder="Nomor HP"
            maxlength="20"
            value="<?= htmlspecialchars($_POST['no_hp'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
        >

        <input
            type="password"
            name="password"
            placeholder="Password (minimal 8 karakter)"
            minlength="8"
            required
        >

        <input
            type="password"
            name="konfirmasi"
            placeholder="Konfirmasi password"
            minlength="8"
            required
        >

        <button type="submit">Daftar Sekarang</button>

    </form>

    <p>
        Sudah punya akun?
        <a href="login.php">Login</a>
    </p>

    <p>
        <a href="../index.php">Kembali ke beranda</a>
    </p>

</main>

</body>
</html>
