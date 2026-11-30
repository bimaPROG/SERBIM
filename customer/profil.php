
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'customer'
) {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success = '';
$error = '';

$stmt = $pdo->prepare("
    SELECT id, nama, email, no_hp, password_hash, foto_profil
    FROM users
    WHERE id = ? AND role = 'customer'
    LIMIT 1
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $nama = trim($_POST['nama'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');

        if ($nama === '') {
            $error = 'Nama tidak boleh kosong.';
        } elseif (strlen($nama) > 100) {
            $error = 'Nama maksimal 100 karakter.';
        } elseif (strlen($noHp) > 20) {
            $error = 'Nomor HP maksimal 20 karakter.';
        } else {
            $fotoPath = $user['foto_profil'];

            if (
                isset($_FILES['foto_profil']) &&
                $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE
            ) {
                $file = $_FILES['foto_profil'];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $error = 'Foto gagal diunggah.';
                } elseif ($file['size'] > 3 * 1024 * 1024) {
                    $error = 'Ukuran foto maksimal 3 MB.';
                } else {
                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    $mime = (new finfo(FILEINFO_MIME_TYPE))
                        ->file($file['tmp_name']);

                    if (!isset($allowed[$mime])) {
                        $error = 'Format foto harus JPG, PNG, atau WEBP.';
                    } else {
                        $uploadDir = __DIR__ . '/../uploads/profil/';

                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }

                        $fileName = 'customer_' . $userId . '_' .
                            bin2hex(random_bytes(8)) . '.' . $allowed[$mime];

                        if (move_uploaded_file(
                            $file['tmp_name'],
                            $uploadDir . $fileName
                        )) {
                            $fotoPath = 'uploads/profil/' . $fileName;
                        } else {
                            $error = 'Foto tidak berhasil disimpan.';
                        }
                    }
                }
            }

            if ($error === '') {
                $update = $pdo->prepare("
                    UPDATE users
                    SET nama = ?, no_hp = ?, foto_profil = ?
                    WHERE id = ? AND role = 'customer'
                ");

                $update->execute([
                    $nama,
                    $noHp !== '' ? $noHp : null,
                    $fotoPath,
                    $userId
                ]);

                $_SESSION['user_nama'] = $nama;

                $success = 'Profil berhasil diperbarui.';

                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }
    }

    if ($action === 'update_password') {
        $passwordLama = $_POST['password_lama'] ?? '';
        $passwordBaru = $_POST['password_baru'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        if (!password_verify($passwordLama, $user['password_hash'])) {
            $error = 'Password lama tidak sesuai.';
        } elseif (strlen($passwordBaru) < 8) {
            $error = 'Password baru minimal 8 karakter.';
        } elseif ($passwordBaru !== $konfirmasi) {
            $error = 'Konfirmasi password tidak sama.';
        } elseif ($passwordLama === $passwordBaru) {
            $error = 'Gunakan password baru yang berbeda.';
        } else {
            $hash = password_hash($passwordBaru, PASSWORD_DEFAULT);

            $update = $pdo->prepare("
                UPDATE users
                SET password_hash = ?
                WHERE id = ? AND role = 'customer'
            ");
            $update->execute([$hash, $userId]);

            $success = 'Password berhasil diperbarui.';

            $stmt->execute([$userId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}

$foto = '';

if (!empty($user['foto_profil'])) {
    $foto = '../' . ltrim($user['foto_profil'], '/');
}

$inisial = strtoupper(substr($user['nama'], 0, 1));
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Profil Customer — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --bg: #111318;
    --white: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --border: rgba(255,255,255,.12);
    --glass: rgba(255,255,255,.055);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.09), transparent 35%),
        radial-gradient(ellipse at 90% 20%, rgba(120,140,255,.08), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

.nav-wrap {
    position: sticky;
    top: 18px;
    z-index: 100;
    padding: 0 5%;
}

.navbar {
    max-width: 1250px;
    min-height: 68px;
    margin: auto;
    padding: 12px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(30,32,38,.72);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    box-shadow: 0 15px 50px rgba(0,0,0,.25);
}

.logo {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -1.5px;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 7px;
}

.nav-links a {
    color: #aaa;
    font-size: 12px;
    padding: 11px 14px;
    border-radius: 13px;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--white);
    background: rgba(255,255,255,.09);
}

.profile-mini {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    color: var(--grey);
}

.mini-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    overflow: hidden;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.mini-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.container {
    max-width: 1100px;
    padding: 55px 5% 80px;
    margin: auto;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
    letter-spacing: 2px;
    margin-bottom: 15px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(35px, 5vw, 58px);
    letter-spacing: -2.5px;
    line-height: 1.05;
}

.subtitle {
    color: var(--grey);
    font-size: 14px;
    margin-top: 13px;
    line-height: 1.7;
}

.alert {
    margin-top: 25px;
    padding: 15px 18px;
    border-radius: 14px;
    font-size: 13px;
}

.alert.success {
    color: #BDF7C8;
    background: rgba(70,220,120,.1);
    border: 1px solid rgba(70,220,120,.2);
}

.alert.error {
    color: #FFB4B4;
    background: rgba(255,80,80,.1);
    border: 1px solid rgba(255,80,80,.2);
}

.profile-layout {
    display: grid;
    grid-template-columns: 310px 1fr;
    gap: 20px;
    margin-top: 38px;
    align-items: start;
}

.card {
    padding: 26px;
    border: 1px solid var(--border);
    border-radius: 23px;
    background: var(--glass);
    backdrop-filter: blur(18px);
    box-shadow: 0 15px 50px rgba(0,0,0,.12);
}

.avatar-area {
    text-align: center;
}

.avatar {
    width: 112px;
    height: 112px;
    margin: 5px auto 20px;
    border-radius: 50%;
    overflow: hidden;
    display: grid;
    place-items: center;
    background: var(--lime);
    color: #111;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 42px;
    font-weight: 700;
    border: 4px solid rgba(229,255,69,.25);
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.avatar-area h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 22px;
}

.role {
    display: inline-block;
    margin-top: 9px;
    padding: 7px 13px;
    color: var(--lime);
    background: rgba(229,255,69,.09);
    border: 1px solid rgba(229,255,69,.2);
    border-radius: 30px;
    font-size: 10px;
    letter-spacing: 1px;
}

.account-info {
    margin-top: 27px;
    padding-top: 20px;
    border-top: 1px solid var(--border);
    text-align: left;
}

.info-label {
    color: var(--grey);
    font-size: 10px;
    margin-bottom: 7px;
}

.info-value {
    font-size: 13px;
    margin-bottom: 18px;
    word-break: break-word;
}

.card-heading {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 21px;
    margin-bottom: 7px;
}

.card-desc {
    color: var(--grey);
    font-size: 12px;
    line-height: 1.7;
    margin-bottom: 24px;
}

.form-group {
    margin-bottom: 19px;
}

label {
    display: block;
    color: #c7c7c7;
    font-size: 11px;
    margin-bottom: 9px;
}

input {
    width: 100%;
    padding: 14px 15px;
    border: 1px solid var(--border);
    border-radius: 13px;
    outline: none;
    background: rgba(0,0,0,.2);
    color: var(--white);
    font-family: 'Inter', sans-serif;
    font-size: 13px;
    transition: .25s;
}

input:focus {
    border-color: var(--lime);
    box-shadow: 0 0 0 3px rgba(229,255,69,.07);
}

input[type="file"] {
    font-size: 11px;
}

input[type="file"]::file-selector-button {
    padding: 8px 11px;
    margin-right: 10px;
    border: 0;
    border-radius: 8px;
    background: var(--lime);
    color: #111;
    font-weight: 700;
    cursor: pointer;
}

.hint {
    color: var(--grey);
    font-size: 10px;
    margin-top: 8px;
}

.btn {
    display: inline-block;
    width: 100%;
    padding: 14px 18px;
    border: 0;
    border-radius: 13px;
    background: var(--lime);
    color: #111;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
    transition: .25s;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(229,255,69,.15);
}

.password-card {
    margin-top: 20px;
}

@media(max-width: 800px) {
    .profile-layout {
        grid-template-columns: 1fr;
    }

    .navbar {
        flex-wrap: wrap;
    }

    .nav-links {
        order: 3;
        width: 100%;
        overflow-x: auto;
    }

    .nav-links a {
        white-space: nowrap;
    }

    .profile-mini span {
        display: none;
    }
}
</style>
</head>

<body>

<nav class="nav-wrap">
    <div class="navbar">
        <a href="dashboard.php" class="logo">SERB<span>BIM</span></a>

        <div class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="booking.php">Booking</a>
            <a href="riwayat.php">Riwayat</a>
            <a href="garansi.php">Garansi</a>
            <a href="profil.php" class="active">Profil</a>
        </div>

        <div class="profile-mini">
            <div class="mini-avatar">
                <?php if ($foto): ?>
                    <img src="<?= e($foto) ?>" alt="Foto profil">
                <?php else: ?>
                    <?= e($inisial) ?>
                <?php endif; ?>
            </div>
            <span><?= e($user['nama']) ?></span>
        </div>
    </div>
</nav>

<main class="container">

    <div class="eyebrow">CUSTOMER / ACCOUNT</div>
    <h1>Profil<br>Akun Kamu.</h1>
    <p class="subtitle">
        Kelola informasi pribadi dan keamanan akun SERBIM kamu.
    </p>

    <?php if ($success): ?>
        <div class="alert success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="profile-layout">

        <aside class="card">
            <div class="avatar-area">
                <div class="avatar">
                    <?php if ($foto): ?>
                        <img src="<?= e($foto) ?>" alt="Foto profil">
                    <?php else: ?>
                        <?= e($inisial) ?>
                    <?php endif; ?>
                </div>

                <h2><?= e($user['nama']) ?></h2>
                <span class="role">CUSTOMER SERBIM</span>
            </div>

            <div class="account-info">
                <div class="info-label">EMAIL AKUN</div>
                <div class="info-value"><?= e($user['email']) ?></div>

                <div class="info-label">NOMOR HANDPHONE</div>
                <div class="info-value">
                    <?= e($user['no_hp'] ?: 'Belum diisi') ?>
                </div>

                <div class="info-label">ID CUSTOMER</div>
                <div class="info-value">#<?= e($user['id']) ?></div>
            </div>
        </aside>

        <div>

            <section class="card">
                <h2 class="card-heading">Informasi Profil</h2>
                <p class="card-desc">
                    Perbarui informasi akun dan foto profil kamu.
                </p>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_profile">

                    <div class="form-group">
                        <label>Nama Lengkap</label>
                        <input
                            type="text"
                            name="nama"
                            maxlength="100"
                            value="<?= e($user['nama']) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input
                            type="email"
                            value="<?= e($user['email']) ?>"
                            disabled
                        >
                        <p class="hint">Email akun tidak dapat diubah dari halaman ini.</p>
                    </div>

                    <div class="form-group">
                        <label>Nomor Handphone</label>
                        <input
                            type="text"
                            name="no_hp"
                            maxlength="20"
                            value="<?= e($user['no_hp']) ?>"
                            placeholder="Contoh: 081234567890"
                        >
                    </div>

                    <div class="form-group">
                        <label>Foto Profil</label>
                        <input
                            type="file"
                            name="foto_profil"
                            accept="image/jpeg,image/png,image/webp"
                        >
                        <p class="hint">JPG, PNG, WEBP. Maksimal 3 MB.</p>
                    </div>

                    <button type="submit" class="btn">
                        SIMPAN PERUBAHAN
                    </button>
                </form>
            </section>

            <section class="card password-card">
                <h2 class="card-heading">Keamanan Akun</h2>
                <p class="card-desc">
                    Gunakan password baru yang kuat untuk menjaga akunmu.
                </p>

                <form method="POST">
                    <input type="hidden" name="action" value="update_password">

                    <div class="form-group">
                        <label>Password Lama</label>
                        <input
                            type="password"
                            name="password_lama"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Password Baru</label>
                        <input
                            type="password"
                            name="password_baru"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Password Baru</label>
                        <input
                            type="password"
                            name="konfirmasi_password"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <button type="submit" class="btn">
                        PERBARUI PASSWORD
                    </button>
                </form>
            </section>

        </div>
    </div>

</main>

</body>
</html>
