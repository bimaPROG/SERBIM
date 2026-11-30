
<?php
// ============================================
// KONFIGURASI & SESSION
// ============================================

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hindari halaman booking tampil dari cache setelah logout.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/login.php');
    exit;
}

// ============================================
// HELPER
// ============================================

function e($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function tanggalValid(string $tanggal): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $tanggal);

    return $date !== false &&
        $date->format('Y-m-d') === $tanggal;
}

function waktuValid(string $waktu): bool {
    $time = DateTime::createFromFormat('!H:i', $waktu);

    return $time !== false &&
        $time->format('H:i') === $waktu;
}

// ============================================
// TOKEN CSRF
// ============================================

if (empty($_SESSION['booking_token'])) {
    $_SESSION['booking_token'] = bin2hex(random_bytes(32));
}

// ============================================
// NILAI FORM
// ============================================

$error = '';

$jenis = $_POST['jenis_perangkat'] ?? '';
$merek = trim($_POST['merek'] ?? '');
$model = trim($_POST['model'] ?? '');
$deskripsi = trim($_POST['deskripsi_kerusakan'] ?? '');
$tanggal = $_POST['tanggal_kunjungan'] ?? '';
$waktu = $_POST['waktu_kunjungan'] ?? '';

// ============================================
// PROSES BOOKING
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['booking_token'], $token)
    ) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';

    } elseif (!in_array($jenis, ['Laptop', 'PC', 'HP'], true)) {
        $error = 'Pilih jenis perangkat yang benar.';

    } elseif (
        $merek === '' ||
        $deskripsi === '' ||
        $tanggal === '' ||
        $waktu === ''
    ) {
        $error = 'Lengkapi seluruh kolom wajib.';

    } elseif (strlen($merek) > 100) {
        $error = 'Merek perangkat maksimal 100 karakter.';

    } elseif (strlen($model) > 150) {
        $error = 'Model perangkat maksimal 150 karakter.';

    } elseif (strlen($deskripsi) > 3000) {
        $error = 'Deskripsi kerusakan maksimal 3000 karakter.';

    } elseif (!tanggalValid($tanggal)) {
        $error = 'Format tanggal tidak valid.';

    } elseif (!waktuValid($waktu)) {
        $error = 'Format waktu tidak valid.';

    } else {

        // Validasi tanggal dan waktu kunjungan.
        $jadwal = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $tanggal . ' ' . $waktu
        );

        $sekarang = new DateTimeImmutable('now');

        if (!$jadwal || $jadwal <= $sekarang) {
            $error = 'Tanggal dan waktu kunjungan harus berada di masa depan.';

        } else {

            try {

                $kode = 'SRB-' .
                    date('ymd') . '-' .
                    strtoupper(bin2hex(random_bytes(3)));

                $stmt = $pdo->prepare("
                    INSERT INTO bookings (
                        kode_booking,
                        customer_id,
                        service_id,
                        teknisi_id,
                        jenis_perangkat,
                        merek,
                        model,
                        deskripsi_kerusakan,
                        tanggal_kunjungan,
                        waktu_kunjungan,
                        status
                    ) VALUES (
                        ?, ?, NULL, NULL, ?, ?, ?, ?, ?, ?,
                        'menunggu_konfirmasi'
                    )
                ");

                $stmt->execute([
                    $kode,
                    (int) $_SESSION['user_id'],
                    $jenis,
                    $merek,
                    $model !== '' ? $model : null,
                    $deskripsi,
                    $tanggal,
                    $waktu
                ]);

                // Regenerasi token setelah booking berhasil.
                $_SESSION['booking_token'] = bin2hex(random_bytes(32));

                header('Location: riwayat.php?booking=berhasil');
                exit;

            } catch (PDOException $exception) {

                error_log(
                    'SERBIM booking error: ' .
                    $exception->getMessage()
                );

                $error = 'Booking gagal disimpan. Silakan coba kembali.';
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
<meta name="theme-color" content="#111318">

<title>Booking Servis — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --bg: #111318;
    --white: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --glass: rgba(255,255,255,.055);
    --border: rgba(255,255,255,.12);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    overflow-x: hidden;
    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.09), transparent 35%),
        radial-gradient(ellipse at 90% 35%, rgba(120,140,255,.07), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

/* NAVBAR */

.nav-wrap {
    position: sticky;
    top: 15px;
    z-index: 100;
    padding: 0 4%;
}

.navbar {
    max-width: 1350px;
    min-height: 72px;
    margin: auto;
    padding: 12px 19px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    border: 1px solid rgba(255,255,255,.14);
    border-radius: 23px;
    background: rgba(30,32,38,.76);
    backdrop-filter: blur(28px);
    -webkit-backdrop-filter: blur(28px);
    box-shadow: 0 15px 50px rgba(0,0,0,.28);
}

.logo {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 25px;
    font-weight: 700;
    letter-spacing: -1.5px;
    white-space: nowrap;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 4px;
}

.nav-links a {
    padding: 11px 12px;
    border-radius: 13px;
    color: #aaa;
    font-size: 11px;
    white-space: nowrap;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--white);
    background: rgba(255,255,255,.10);
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

.logout-btn {
    padding: 10px 13px;
    border: 1px solid rgba(255,100,100,.25);
    border-radius: 12px;
    background: rgba(255,80,80,.07);
    color: #FFAAAA;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
    transition: .25s;
}

.logout-btn:hover {
    background: rgba(255,80,80,.16);
}

/* MAIN */

.container {
    max-width: 1350px;
    padding: 55px 4% 75px;
    margin: auto;
}

.eyebrow {
    margin-bottom: 17px;
    color: var(--lime);
    font: 11px 'DM Mono', monospace;
    letter-spacing: 2px;
}

.heading {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(42px, 6vw, 75px);
    line-height: 1;
    letter-spacing: -4px;
}

.heading span {
    color: var(--lime);
}

.intro {
    max-width: 590px;
    margin-top: 18px;
    color: var(--grey);
    font-size: 13px;
    line-height: 1.9;
}

/* LAYOUT */

.layout {
    display: grid;
    grid-template-columns: minmax(0, 1.65fr) minmax(260px, .8fr);
    gap: 20px;
    margin-top: 48px;
    align-items: start;
}

.form-card,
.info-card {
    border: 1px solid var(--border);
    border-radius: 24px;
    background: var(--glass);
    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);
    box-shadow: 0 20px 60px rgba(0,0,0,.15);
}

.form-card {
    padding: 30px;
}

.section-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 27px;
}

.section-heading h2 {
    font: 600 22px 'Space Grotesk', sans-serif;
}

.section-heading span {
    color: var(--lime);
    font: 10px 'DM Mono', monospace;
}

/* FORM */

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0 18px;
}

.field {
    margin-bottom: 22px;
}

label {
    display: block;
    margin-bottom: 10px;
    color: #D9D9D9;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .5px;
}

input,
select,
textarea {
    width: 100%;
    min-height: 49px;
    padding: 14px 15px;
    border: 1px solid var(--border);
    border-radius: 12px;
    outline: none;
    background: rgba(10,12,17,.65);
    color: var(--white);
    font: 12px 'Inter', sans-serif;
    transition: .25s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: var(--lime);
    box-shadow: 0 0 0 3px rgba(229,255,69,.07);
}

input::placeholder,
textarea::placeholder {
    color: #666970;
}

select option {
    background: #191c23;
    color: var(--white);
}

textarea {
    min-height: 145px;
    resize: vertical;
    line-height: 1.7;
}

small {
    display: block;
    margin-top: 9px;
    color: var(--grey);
    font-size: 10px;
    line-height: 1.7;
}

.error {
    margin-bottom: 22px;
    padding: 15px;
    border: 1px solid rgba(255,100,100,.3);
    border-radius: 12px;
    background: rgba(255,80,80,.09);
    color: #FFAAAA;
    font-size: 12px;
}

.submit-btn {
    width: 100%;
    min-height: 53px;
    border: 0;
    border-radius: 13px;
    background: var(--lime);
    color: #111318;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .5px;
    cursor: pointer;
    transition: .25s;
}

.submit-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(229,255,69,.14);
}

/* INFORMATION */

.info-card {
    position: sticky;
    top: 105px;
    overflow: hidden;
    padding: 26px;
}

.info-card::before {
    content: "";
    position: absolute;
    width: 170px;
    height: 170px;
    top: -90px;
    right: -75px;
    border-radius: 50%;
    background: rgba(229,255,69,.13);
    filter: blur(35px);
}

.info-number {
    position: relative;
    color: var(--lime);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 2px;
}

.info-card h2 {
    position: relative;
    margin-top: 18px;
    font: 600 27px 'Space Grotesk', sans-serif;
    line-height: 1.2;
}

.info-card > p {
    margin-top: 13px;
    color: var(--grey);
    font-size: 11px;
    line-height: 1.8;
}

.info-line {
    height: 1px;
    margin: 21px 0;
    background: var(--border);
}

.step {
    display: flex;
    align-items: flex-start;
    gap: 13px;
}

.step-number {
    width: 28px;
    height: 28px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border: 1px solid rgba(229,255,69,.3);
    border-radius: 9px;
    background: rgba(229,255,69,.07);
    color: var(--lime);
    font: 10px 'DM Mono', monospace;
}

.step p {
    color: #B8B8B8;
    font-size: 11px;
    line-height: 1.7;
}

.note {
    margin-top: 20px;
    padding: 15px;
    border: 1px solid rgba(229,255,69,.18);
    border-radius: 13px;
    background: rgba(229,255,69,.045);
}

.note strong {
    color: var(--lime);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 1px;
}

.note p {
    margin-top: 8px;
    color: #aaa;
    font-size: 10px;
    line-height: 1.8;
}

/* FOOTER */

footer {
    max-width: 1350px;
    margin: auto;
    padding: 25px 4%;
    border-top: 1px solid var(--border);
    color: var(--grey);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 1px;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .navbar {
        flex-wrap: wrap;
    }

    .nav-links {
        order: 3;
        width: 100%;
        overflow-x: auto;
    }
}

@media(max-width: 800px) {
    .layout {
        grid-template-columns: 1fr;
    }

    .info-card {
        position: static;
    }
}

@media(max-width: 550px) {
    .nav-wrap {
        top: 7px;
        padding: 0 3%;
    }

    .navbar {
        gap: 10px;
        padding: 11px;
        border-radius: 18px;
    }

    .logo {
        font-size: 21px;
    }

    .logout-btn {
        padding: 10px;
        font-size: 9px;
    }

    .container {
        padding: 40px 4% 55px;
    }

    .heading {
        letter-spacing: -2px;
    }

    .form-card {
        padding: 20px;
    }

    .grid {
        grid-template-columns: 1fr;
    }

    .section-heading h2 {
        font-size: 19px;
    }
}
</style>
</head>

<body>

<nav class="nav-wrap">
    <div class="navbar">

        <a href="dashboard.php" class="logo">
            SERBIM<span>.</span>
        </a>

        <div class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="booking.php" class="active">Booking</a>
            <a href="riwayat.php">Riwayat</a>
            <a href="garansi.php">Garansi</a>
            <a href="pembayaran.php">Pembayaran</a>
            <a href="profil.php">Profil</a>
        </div>

        <div class="nav-right">
            <a
                href="../auth/logout.php"
                class="logout-btn"
                onclick="return confirm('Apakah kamu yakin ingin keluar dari akun?')"
            >
                ↗ Logout
            </a>
        </div>

    </div>
</nav>

<main class="container">

    <div class="eyebrow">SERBIM / CUSTOMER PORTAL / BOOKING</div>

    <h1 class="heading">
        BOOK A<br>
        SERVICE<span>.</span>
    </h1>

    <p class="intro">
        Perangkat bermasalah? Ceritakan kendalanya kepada kami.
        Tim SERBIM akan membantu memeriksa dan menangani perangkatmu.
        Isi informasi berikut untuk mengajukan jadwal servis.
    </p>

    <div class="layout">

        <section class="form-card">

            <div class="section-heading">
                <h2>Informasi Perangkat</h2>
                <span>01 / FORM</span>
            </div>

            <?php if ($error): ?>
                <div class="error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="token"
                    value="<?= e($_SESSION['booking_token']) ?>"
                >

                <div class="grid">

                    <div class="field">
                        <label>JENIS PERANGKAT *</label>

                        <select name="jenis_perangkat" required>
                            <option value="">Pilih perangkat</option>
                            <option value="Laptop" <?= $jenis === 'Laptop' ? 'selected' : '' ?>>Laptop</option>
                            <option value="PC" <?= $jenis === 'PC' ? 'selected' : '' ?>>PC / Komputer</option>
                            <option value="HP" <?= $jenis === 'HP' ? 'selected' : '' ?>>Handphone</option>
                        </select>
                    </div>

                    <div class="field">
                        <label>MEREK *</label>

                        <input
                            type="text"
                            name="merek"
                            maxlength="100"
                            placeholder="Contoh: ASUS"
                            value="<?= e($merek) ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label>MODEL PERANGKAT</label>

                        <input
                            type="text"
                            name="model"
                            maxlength="150"
                            placeholder="Contoh: VivoBook 14"
                            value="<?= e($model) ?>"
                        >
                    </div>

                    <div class="field">
                        <label>TANGGAL KUNJUNGAN *</label>

                        <input
                            type="date"
                            name="tanggal_kunjungan"
                            min="<?= date('Y-m-d') ?>"
                            value="<?= e($tanggal) ?>"
                            required
                        >
                    </div>

                    <div class="field">
                        <label>WAKTU KUNJUNGAN *</label>

                        <input
                            type="time"
                            name="waktu_kunjungan"
                            value="<?= e($waktu) ?>"
                            required
                        >
                    </div>

                </div>

                <div class="field">
                    <label>DESKRIPSI KERUSAKAN *</label>

                    <textarea
                        name="deskripsi_kerusakan"
                        maxlength="3000"
                        placeholder="Ceritakan masalah yang terjadi pada perangkatmu..."
                        required
                    ><?= e($deskripsi) ?></textarea>

                    <small>
                        Jelaskan gejala, kendala, atau kondisi perangkat
                        agar teknisi lebih mudah memahami masalahnya.
                    </small>
                </div>

                <button type="submit" class="submit-btn">
                    KIRIM BOOKING &nbsp; →
                </button>

            </form>

        </section>

        <aside class="info-card">

            <div class="info-number">01 / BOOKING GUIDE</div>

            <h2>Bagaimana prosesnya?</h2>

            <p>
                Ikuti tahapan servis SERBIM dari pengajuan hingga perangkat selesai diperbaiki.
            </p>

            <div class="info-line"></div>

            <div class="step">
                <div class="step-number">01</div>
                <p>Isi formulir booking dengan informasi perangkat dan jadwal kunjungan.</p>
            </div>

            <div class="info-line"></div>

            <div class="step">
                <div class="step-number">02</div>
                <p>Admin memeriksa permintaan booking dan jadwal yang kamu pilih.</p>
            </div>

            <div class="info-line"></div>

            <div class="step">
                <div class="step-number">03</div>
                <p>Teknisi memeriksa perangkat dan membuat estimasi biaya perbaikan.</p>
            </div>

            <div class="info-line"></div>

            <div class="step">
                <div class="step-number">04</div>
                <p>Perbaikan dimulai setelah kamu menyetujui estimasi biaya.</p>
            </div>

            <div class="note">
                <strong>IMPORTANT NOTE</strong>
                <p>
                    Booking belum menentukan harga akhir.
                    Biaya akan diinformasikan setelah pemeriksaan perangkat.
                    Pembayaran dilakukan langsung di lokasi servis.
                </p>
            </div>

        </aside>

    </div>

</main>

<footer>
    SERBIM — YOUR DEVICE, OUR EXPERTISE.
</footer>

</body>
</html>
