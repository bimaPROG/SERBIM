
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

// ==========================================
// DATA CUSTOMER
// ==========================================

$stmt = $pdo->prepare("
    SELECT id, nama, email, no_hp, foto_profil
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

$_SESSION['user_nama'] = $user['nama'];

$nama = $user['nama'];
$inisial = strtoupper(substr($nama, 0, 1));

$foto = '';

if (!empty($user['foto_profil'])) {
    $foto = '../' . ltrim($user['foto_profil'], '/');
}

// ==========================================
// STATISTIK BOOKING
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status IN (
            'menunggu_konfirmasi',
            'diterima',
            'sedang_diperiksa',
            'menunggu_persetujuan_biaya',
            'sedang_diperbaiki'
        )) AS proses,
        SUM(status IN ('selesai', 'diambil_customer')) AS selesai,
        SUM(status = 'dibatalkan') AS dibatalkan
    FROM bookings
    WHERE customer_id = ?
");
$stmt->execute([$userId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// ==========================================
// BOOKING TERBARU
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        b.id,
        b.kode_booking,
        b.jenis_perangkat,
        b.merek,
        b.model,
        b.tanggal_kunjungan,
        b.waktu_kunjungan,
        b.status,
        s.nama_layanan
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    WHERE b.customer_id = ?
    ORDER BY b.created_at DESC, b.id DESC
    LIMIT 5
");
$stmt->execute([$userId]);
$recentBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

function statusLabel($status) {
    $labels = [
        'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
        'diterima' => 'Diterima',
        'sedang_diperiksa' => 'Sedang Diperiksa',
        'menunggu_persetujuan_biaya' => 'Menunggu Persetujuan',
        'sedang_diperbaiki' => 'Sedang Diperbaiki',
        'selesai' => 'Selesai',
        'diambil_customer' => 'Sudah Diambil',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function statusClass($status) {
    if (in_array($status, ['selesai', 'diambil_customer'])) {
        return 'done';
    }

    if ($status === 'dibatalkan') {
        return 'cancelled';
    }

    return 'progress';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Dashboard Customer — SERBIM</title>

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
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.10), transparent 35%),
        radial-gradient(ellipse at 90% 20%, rgba(120,140,255,.08), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

button {
    font-family: inherit;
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
    color: #aaa;
    font-size: 11px;
    font-weight: 500;
    padding: 11px 12px;
    border-radius: 13px;
    transition: .25s;
    white-space: nowrap;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--white);
    background: rgba(255,255,255,.10);
}

.nav-links a.active {
    box-shadow: inset 0 0 0 1px rgba(255,255,255,.07);
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-mini {
    display: flex;
    align-items: center;
    gap: 9px;
}

.avatar {
    width: 37px;
    height: 37px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 50%;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.user-mini span {
    max-width: 100px;
    overflow: hidden;
    color: var(--white);
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.logout-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 10px 13px;
    border: 1px solid rgba(255,100,100,.25);
    border-radius: 12px;
    background: rgba(255,80,80,.07);
    color: #FFAAAA;
    font-size: 10px;
    font-weight: 700;
    transition: .25s;
    white-space: nowrap;
}

.logout-btn:hover {
    background: rgba(255,80,80,.16);
    border-color: rgba(255,100,100,.5);
}

/* MAIN */

.container {
    max-width: 1350px;
    padding: 55px 4% 80px;
    margin: auto;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
    letter-spacing: 2px;
    margin-bottom: 17px;
}

.hero {
    position: relative;
    overflow: hidden;
    padding: 43px;
    border: 1px solid var(--border);
    border-radius: 29px;
    background:
        radial-gradient(circle at 85% 20%, rgba(229,255,69,.15), transparent 30%),
        linear-gradient(120deg, rgba(255,255,255,.075), rgba(255,255,255,.02));
    backdrop-filter: blur(20px);
}

.hero::after {
    content: "SERBIM";
    position: absolute;
    right: -10px;
    bottom: -42px;
    color: rgba(255,255,255,.025);
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(100px, 17vw, 220px);
    font-weight: 700;
    letter-spacing: -15px;
    pointer-events: none;
}

.hero-content {
    position: relative;
    z-index: 2;
    max-width: 650px;
}

.hero h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(38px, 5vw, 65px);
    line-height: 1.04;
    letter-spacing: -3px;
}

.hero h1 span {
    color: var(--lime);
}

.hero p {
    max-width: 480px;
    margin-top: 17px;
    color: #aaa;
    font-size: 13px;
    line-height: 1.8;
}

.hero-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 11px;
    margin-top: 27px;
}

.primary-btn,
.secondary-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 14px 19px;
    border-radius: 13px;
    font-size: 11px;
    font-weight: 800;
    transition: .25s;
}

.primary-btn {
    background: var(--lime);
    color: #111;
}

.primary-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 30px rgba(229,255,69,.15);
}

.secondary-btn {
    border: 1px solid var(--border);
    background: rgba(255,255,255,.06);
    color: var(--white);
}

.secondary-btn:hover {
    background: rgba(255,255,255,.12);
}

/* STATS */

.section-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin: 42px 0 18px;
}

.section-title h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    letter-spacing: -.7px;
}

.section-title span {
    color: var(--grey);
    font-size: 11px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: var(--glass);
    backdrop-filter: blur(18px);
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    border-color: rgba(229,255,69,.35);
}

.stat-card::after {
    content: "";
    position: absolute;
    width: 90px;
    height: 90px;
    right: -35px;
    bottom: -35px;
    border-radius: 50%;
    background: rgba(229,255,69,.055);
    filter: blur(10px);
}

.stat-label {
    color: var(--grey);
    font-size: 11px;
}

.stat-number {
    display: block;
    margin-top: 15px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 34px;
    font-weight: 700;
}

.stat-number.lime {
    color: var(--lime);
}

/* CONTENT GRID */

.content-grid {
    display: grid;
    grid-template-columns: 1.65fr 1fr;
    gap: 18px;
    margin-top: 35px;
}

.panel {
    min-width: 0;
    padding: 25px;
    border: 1px solid var(--border);
    border-radius: 23px;
    background: var(--glass);
    backdrop-filter: blur(18px);
}

.panel-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 22px;
}

.panel-heading h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.panel-heading a {
    color: var(--lime);
    font-size: 10px;
    font-weight: 700;
}

/* BOOKING LIST */

.booking-list {
    display: grid;
    gap: 11px;
}

.booking-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 17px;
    border: 1px solid rgba(255,255,255,.08);
    border-radius: 16px;
    background: rgba(255,255,255,.025);
    transition: .25s;
}

.booking-item:hover {
    border-color: rgba(229,255,69,.3);
    background: rgba(255,255,255,.05);
}

.booking-code {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
}

.booking-name {
    margin-top: 7px;
    font-size: 12px;
    font-weight: 700;
}

.booking-device {
    margin-top: 5px;
    color: var(--grey);
    font-size: 10px;
}

.booking-status {
    display: inline-block;
    max-width: 145px;
    padding: 8px 10px;
    border-radius: 30px;
    text-align: center;
    font-size: 9px;
    font-weight: 700;
}

.booking-status.progress {
    color: #FFE08A;
    background: rgba(255,190,60,.11);
}

.booking-status.done {
    color: #BDF7C8;
    background: rgba(70,220,120,.11);
}

.booking-status.cancelled {
    color: #FFB4B4;
    background: rgba(255,80,80,.11);
}

.empty {
    padding: 35px 15px;
    text-align: center;
}

.empty-icon {
    margin-bottom: 12px;
    font-size: 35px;
}

.empty h3 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 17px;
}

.empty p {
    margin-top: 9px;
    color: var(--grey);
    font-size: 11px;
    line-height: 1.7;
}

.empty a {
    display: inline-block;
    margin-top: 17px;
    color: var(--lime);
    font-size: 11px;
    font-weight: 700;
}

/* PROFILE PANEL */

.profile-card {
    position: relative;
    overflow: hidden;
}

.profile-cover {
    height: 95px;
    margin: -25px -25px 0;
    background:
        radial-gradient(circle at 75% 20%, rgba(229,255,69,.35), transparent 35%),
        linear-gradient(120deg, #282d31, #17191f);
}

.profile-body {
    position: relative;
    margin-top: -40px;
}

.profile-avatar {
    width: 75px;
    height: 75px;
    display: grid;
    place-items: center;
    overflow: hidden;
    border: 4px solid #202229;
    border-radius: 22px;
    background: var(--lime);
    color: #111;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 28px;
    font-weight: 700;
}

.profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-name {
    margin-top: 15px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 21px;
}

.profile-email {
    margin-top: 6px;
    color: var(--grey);
    font-size: 11px;
    word-break: break-word;
}

.profile-details {
    display: grid;
    gap: 15px;
    margin-top: 25px;
    padding-top: 20px;
    border-top: 1px solid var(--border);
}

.detail-row {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    font-size: 11px;
}

.detail-row span:first-child {
    color: var(--grey);
}

.detail-row span:last-child {
    text-align: right;
}

.profile-btn {
    display: block;
    margin-top: 22px;
    padding: 13px;
    border: 1px solid rgba(229,255,69,.25);
    border-radius: 12px;
    background: rgba(229,255,69,.07);
    color: var(--lime);
    text-align: center;
    font-size: 10px;
    font-weight: 800;
    transition: .25s;
}

.profile-btn:hover {
    background: rgba(229,255,69,.14);
}

/* QUICK ACCESS */

.quick-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 13px;
}

.quick-card {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 18px;
    border: 1px solid var(--border);
    border-radius: 17px;
    background: var(--glass);
    transition: .25s;
}

.quick-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.35);
}

.quick-icon {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: rgba(229,255,69,.10);
    color: var(--lime);
    font-size: 17px;
}

.quick-card strong {
    display: block;
    font-size: 11px;
}

.quick-card small {
    display: block;
    margin-top: 5px;
    color: var(--grey);
    font-size: 9px;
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

    .nav-links a {
        white-space: nowrap;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .quick-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 800px) {
    .content-grid {
        grid-template-columns: 1fr;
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

    .user-mini span {
        display: none;
    }

    .logout-btn {
        padding: 10px;
        font-size: 0;
    }

    .logout-btn::after {
        content: "Keluar";
        font-size: 10px;
    }

    .container {
        padding: 38px 4% 55px;
    }

    .hero {
        padding: 28px 22px;
        border-radius: 23px;
    }

    .hero h1 {
        letter-spacing: -2px;
    }

    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 17px;
    }

    .stat-number {
        font-size: 28px;
    }

    .quick-grid {
        grid-template-columns: 1fr 1fr;
    }

    .quick-card {
        padding: 13px;
        gap: 9px;
    }

    .booking-item {
        align-items: flex-start;
        flex-direction: column;
    }

    .panel {
        padding: 19px;
    }
}
</style>
</head>

<body>

<!-- NAVBAR -->

<nav class="nav-wrap">
    <div class="navbar">

        <a href="dashboard.php" class="logo">
            SERB<span>BIM</span>
        </a>

        <div class="nav-links">
            <a href="dashboard.php" class="active">Dashboard</a>
            <a href="booking.php">Booking</a>
            <a href="riwayat.php">Riwayat</a>
            <a href="garansi.php">Garansi</a>
            <a href="pembayaran.php">Pembayaran</a>
            <a href="profil.php">Profil</a>
        </div>

        <div class="nav-right">

            <a href="profil.php" class="user-mini">
                <div class="avatar">
                    <?php if ($foto): ?>
                        <img src="<?= e($foto) ?>" alt="Foto profil">
                    <?php else: ?>
                        <?= e($inisial) ?>
                    <?php endif; ?>
                </div>

                <span><?= e($nama) ?></span>
            </a>

            <a
                href="../auth/logout.php"
                class="logout-btn"
                onclick="return confirm('Apakah kamu yakin ingin keluar dari akun?')"
                title="Logout"
            >
                ↗ Logout
            </a>

        </div>

    </div>
</nav>

<main class="container">

    <!-- HERO -->

    <section class="hero">

        <div class="hero-content">

            <div class="eyebrow">SERBIM / CUSTOMER PORTAL</div>

            <h1>
                Halo, <?= e($nama) ?>.<br>
                <span>Welcome Back.</span>
            </h1>

            <p>
                Selamat datang di dashboard SERBIM.
                Pantau proses servis perangkatmu, lihat riwayat
                transaksi, dan kelola akunmu dalam satu tempat.
            </p>

            <div class="hero-actions">
                <a href="booking.php" class="primary-btn">
                    + BUAT BOOKING
                </a>

                <a href="riwayat.php" class="secondary-btn">
                    LIHAT RIWAYAT
                </a>
            </div>

        </div>

    </section>

    <!-- STATISTICS -->

    <div class="section-title">
        <h2>Overview Aktivitas</h2>
        <span>Ringkasan akun kamu</span>
    </div>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">TOTAL BOOKING</div>
            <span class="stat-number">
                <?= (int)($stats['total'] ?? 0) ?>
            </span>
        </div>

        <div class="stat-card">
            <div class="stat-label">SEDANG DIPROSES</div>
            <span class="stat-number lime">
                <?= (int)($stats['proses'] ?? 0) ?>
            </span>
        </div>

        <div class="stat-card">
            <div class="stat-label">BOOKING SELESAI</div>
            <span class="stat-number">
                <?= (int)($stats['selesai'] ?? 0) ?>
            </span>
        </div>

        <div class="stat-card">
            <div class="stat-label">DIBATALKAN</div>
            <span class="stat-number">
                <?= (int)($stats['dibatalkan'] ?? 0) ?>
            </span>
        </div>

    </section>

    <!-- BOOKING AND PROFILE -->

    <div class="content-grid">

        <section class="panel">

            <div class="panel-heading">
                <h2>Booking Terbaru</h2>
                <a href="riwayat.php">LIHAT SEMUA ↗</a>
            </div>

            <?php if (empty($recentBookings)): ?>

                <div class="empty">
                    <div class="empty-icon">⌁</div>

                    <h3>Belum Ada Booking</h3>

                    <p>
                        Kamu belum memiliki booking servis.
                        Mulai booking pertama untuk perangkatmu.
                    </p>

                    <a href="booking.php">BUAT BOOKING SEKARANG ↗</a>
                </div>

            <?php else: ?>

                <div class="booking-list">

                    <?php foreach ($recentBookings as $booking): ?>

                        <a
                            href="detail_booking.php?id=<?= (int)$booking['id'] ?>"
                            class="booking-item"
                        >

                            <div>
                                <div class="booking-code">
                                    <?= e($booking['kode_booking']) ?>
                                </div>

                                <div class="booking-name">
                                    <?= e($booking['nama_layanan'] ?: 'Layanan Servis') ?>
                                </div>

                                <div class="booking-device">
                                    <?= e($booking['jenis_perangkat']) ?>
                                    · <?= e($booking['merek']) ?>
                                    <?= e($booking['model']) ?>
                                </div>
                            </div>

                            <span class="booking-status <?= e(statusClass($booking['status'])) ?>">
                                <?= e(statusLabel($booking['status'])) ?>
                            </span>

                        </a>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <!-- PROFILE -->

        <aside class="panel profile-card">

            <div class="profile-cover"></div>

            <div class="profile-body">

                <div class="profile-avatar">
                    <?php if ($foto): ?>
                        <img src="<?= e($foto) ?>" alt="Foto customer">
                    <?php else: ?>
                        <?= e($inisial) ?>
                    <?php endif; ?>
                </div>

                <h2 class="profile-name">
                    <?= e($nama) ?>
                </h2>

                <div class="profile-email">
                    <?= e($user['email']) ?>
                </div>

                <div class="profile-details">

                    <div class="detail-row">
                        <span>Nomor HP</span>
                        <span><?= e($user['no_hp'] ?: 'Belum diisi') ?></span>
                    </div>

                    <div class="detail-row">
                        <span>ID Customer</span>
                        <span>#<?= (int)$user['id'] ?></span>
                    </div>

                    <div class="detail-row">
                        <span>Status Akun</span>
                        <span style="color:var(--lime)">Aktif</span>
                    </div>

                </div>

                <a href="profil.php" class="profile-btn">
                    KELOLA PROFIL ↗
                </a>

            </div>

        </aside>

    </div>

    <!-- QUICK ACCESS -->

    <div class="section-title">
        <h2>Akses Cepat</h2>
        <span>Semua fitur customer</span>
    </div>

    <section class="quick-grid">

        <a href="booking.php" class="quick-card">
            <div class="quick-icon">＋</div>
            <div>
                <strong>Booking Servis</strong>
                <small>Buat jadwal servis</small>
            </div>
        </a>

        <a href="riwayat.php" class="quick-card">
            <div class="quick-icon">◷</div>
            <div>
                <strong>Riwayat</strong>
                <small>Lihat booking sebelumnya</small>
            </div>
        </a>

        <a href="pembayaran.php" class="quick-card">
            <div class="quick-icon">Rp</div>
            <div>
                <strong>Pembayaran</strong>
                <small>Pantau transaksi</small>
            </div>
        </a>

        <a href="garansi.php" class="quick-card">
            <div class="quick-icon">◇</div>
            <div>
                <strong>Garansi</strong>
                <small>Lihat garansi servis</small>
            </div>
        </a>

    </section>

</main>

</body>
</html>
