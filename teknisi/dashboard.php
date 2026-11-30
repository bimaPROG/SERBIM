
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// 1. AUTH TEKNISI
// ==========================================

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'teknisi'
) {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$namaTeknisi = $_SESSION['user_nama'] ?? 'Teknisi';

// ==========================================
// 2. HELPER
// ==========================================

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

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
    $classes = [
        'menunggu_konfirmasi' => 'waiting',
        'diterima' => 'accepted',
        'sedang_diperiksa' => 'inspection',
        'menunggu_persetujuan_biaya' => 'waiting',
        'sedang_diperbaiki' => 'repairing',
        'selesai' => 'completed',
        'diambil_customer' => 'completed',
        'dibatalkan' => 'cancelled'
    ];

    return $classes[$status] ?? 'waiting';
}

// ==========================================
// 3. PROFIL TEKNISI
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        t.id AS teknisi_id,
        t.foto,
        t.spesialisasi,
        t.pengalaman,
        u.nama,
        u.email,
        u.no_hp
    FROM technicians t
    INNER JOIN users u ON u.id = t.user_id
    WHERE t.user_id = ?
    LIMIT 1
");

$stmt->execute([$userId]);
$teknisi = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teknisi) {
    die("
        <div style='font-family:Arial;padding:40px;text-align:center'>
            <h2>Profil teknisi belum ditemukan.</h2>
            <p>Hubungi administrator untuk memeriksa data teknisi.</p>
            <a href='../auth/logout.php'>Logout</a>
        </div>
    ");
}

$teknisiId = (int) $teknisi['teknisi_id'];
$namaTeknisi = $teknisi['nama'];

$fotoTeknisi = $teknisi['foto'] ?? '';
$inisial = strtoupper(substr($namaTeknisi, 0, 1));

// ==========================================
// 4. STATISTIK PEKERJAAN
// ==========================================

$stmtStats = $pdo->prepare("
    SELECT
        COUNT(*) AS total,

        SUM(
            CASE
                WHEN status IN (
                    'diterima',
                    'sedang_diperiksa',
                    'menunggu_persetujuan_biaya',
                    'sedang_diperbaiki'
                )
                THEN 1 ELSE 0
            END
        ) AS aktif,

        SUM(
            CASE
                WHEN status IN ('selesai', 'diambil_customer')
                THEN 1 ELSE 0
            END
        ) AS selesai,

        SUM(
            CASE
                WHEN status = 'diterima'
                THEN 1 ELSE 0
            END
        ) AS baru

    FROM bookings
    WHERE teknisi_id = ?
");

$stmtStats->execute([$teknisiId]);
$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

$totalPekerjaan = (int)($stats['total'] ?? 0);
$pekerjaanAktif = (int)($stats['aktif'] ?? 0);
$pekerjaanSelesai = (int)($stats['selesai'] ?? 0);
$pekerjaanBaru = (int)($stats['baru'] ?? 0);

// ==========================================
// 5. PEKERJAAN TERBARU
// ==========================================

$stmtJobs = $pdo->prepare("
    SELECT
        b.id,
        b.kode_booking,
        b.jenis_perangkat,
        b.merek,
        b.model,
        b.deskripsi_kerusakan,
        b.tanggal_kunjungan,
        b.waktu_kunjungan,
        b.status,
        b.created_at,
        u.nama AS nama_customer

    FROM bookings b

    INNER JOIN users u ON u.id = b.customer_id

    WHERE b.teknisi_id = ?

    ORDER BY b.created_at DESC
    LIMIT 6
");

$stmtJobs->execute([$teknisiId]);
$pekerjaanTerbaru = $stmtJobs->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Technician Dashboard — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --dark: #111318;
    --paper: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --white: #FFFFFF;

    --glass: rgba(255,255,255,.065);
    --glass-light: rgba(255,255,255,.09);
    --border: rgba(255,255,255,.12);

    --muted: #858A96;

    --font-heading: 'Space Grotesk', sans-serif;
    --font-body: 'Inter', sans-serif;
    --font-mono: 'DM Mono', monospace;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 12% 0%, rgba(229,255,69,.10), transparent 35%),
        radial-gradient(ellipse at 90% 35%, rgba(80,100,180,.10), transparent 35%),
        var(--dark);
    color: var(--paper);
    font-family: var(--font-body);
}

a {
    color: inherit;
    text-decoration: none;
}

/* =====================================
   LIQUID GLASS NAVBAR
===================================== */

.nav-wrap {
    position: sticky;
    top: 0;
    z-index: 100;
    padding: 17px 5%;
    background: linear-gradient(
        to bottom,
        rgba(17,19,24,.88),
        rgba(17,19,24,.30)
    );
    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);
}

.navbar {
    max-width: 1450px;
    min-height: 72px;
    margin: auto;
    padding: 10px 17px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;

    background: rgba(255,255,255,.075);
    border: 1px solid rgba(255,255,255,.14);
    border-radius: 24px;

    box-shadow:
        0 15px 45px rgba(0,0,0,.24),
        inset 0 1px 0 rgba(255,255,255,.10);

    backdrop-filter: blur(28px);
    -webkit-backdrop-filter: blur(28px);
}

.brand {
    display: flex;
    align-items: center;
    gap: 11px;
    flex-shrink: 0;
}

.brand-symbol {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;
    border-radius: 13px;
    background: var(--lime);
    color: var(--dark);
    font-family: var(--font-heading);
    font-size: 21px;
    font-weight: 800;
}

.brand-name {
    font-family: var(--font-heading);
    font-size: 20px;
    font-weight: 700;
    letter-spacing: .5px;
}

.brand-name span {
    color: var(--lime);
}

.nav-menu {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 12px 14px;

    color: #A4A7AF;
    font-size: 11px;
    font-weight: 600;

    border-radius: 14px;
    white-space: nowrap;
    transition: .25s;
}

.nav-link:hover,
.nav-link.active {
    color: var(--lime);
    background: rgba(229,255,69,.12);
}

.nav-icon {
    font-size: 15px;
}

.nav-profile {
    display: flex;
    align-items: center;
    gap: 11px;
    flex-shrink: 0;
}

.avatar {
    width: 40px;
    height: 40px;
    overflow: hidden;
    display: grid;
    place-items: center;

    background: var(--lime);
    color: var(--dark);
    border-radius: 13px;

    font-family: var(--font-heading);
    font-weight: 800;
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-info strong {
    display: block;
    font-size: 11px;
    margin-bottom: 4px;
}

.profile-info span {
    color: var(--muted);
    font-size: 9px;
}

.logout {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    margin-left: 3px;

    color: #FF9999;
    background: rgba(255,100,100,.08);
    border: 1px solid rgba(255,100,100,.13);
    border-radius: 12px;

    transition: .25s;
}

.logout:hover {
    background: rgba(255,100,100,.2);
    transform: translateY(-2px);
}

/* =====================================
   MAIN
===================================== */

.container {
    width: min(1450px, 100%);
    margin: auto;
    padding: 32px 5% 60px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 27px;
}

.breadcrumb {
    color: var(--grey);
    font-family: var(--font-mono);
    font-size: 10px;
    letter-spacing: 1.5px;
    margin-bottom: 10px;
}

.page-title {
    font-family: var(--font-heading);
    font-size: clamp(28px, 4vw, 40px);
    letter-spacing: -1.8px;
}

.page-title span {
    color: var(--lime);
}

.date-label {
    color: var(--grey);
    font-family: var(--font-mono);
    font-size: 10px;
}

/* =====================================
   WELCOME HERO
===================================== */

.welcome {
    position: relative;
    overflow: hidden;

    min-height: 220px;
    padding: 35px;

    margin-bottom: 25px;

    background:
        radial-gradient(circle at 85% 50%, rgba(229,255,69,.13), transparent 30%),
        linear-gradient(115deg, #242830, #15171D);

    border: 1px solid rgba(255,255,255,.12);
    border-radius: 27px;

    box-shadow: 0 20px 60px rgba(0,0,0,.18);
}

.welcome::before {
    content: "";
    position: absolute;
    width: 320px;
    height: 320px;
    right: -80px;
    top: -140px;

    border: 1px solid rgba(229,255,69,.22);
    border-radius: 50%;

    box-shadow:
        0 0 0 25px rgba(229,255,69,.025),
        0 0 0 55px rgba(229,255,69,.025),
        0 0 0 90px rgba(229,255,69,.018);

    pointer-events: none;
}

.welcome-content {
    position: relative;
    z-index: 2;
}

.welcome-label {
    color: var(--lime);
    font-family: var(--font-mono);
    font-size: 10px;
    letter-spacing: 2px;
    margin-bottom: 18px;
}

.welcome h2 {
    font-family: var(--font-heading);
    font-size: clamp(27px, 4vw, 39px);
    letter-spacing: -1.5px;
    margin-bottom: 12px;
}

.welcome h2 span {
    color: var(--lime);
}

.welcome p {
    max-width: 540px;
    color: #A9ABB3;
    font-size: 12px;
    line-height: 1.9;
}

/* =====================================
   STATS
===================================== */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 26px;
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 23px;

    background: var(--glass);
    border: 1px solid var(--border);
    border-radius: 22px;

    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);

    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    border-color: rgba(229,255,69,.35);
    background: var(--glass-light);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.stat-label {
    color: var(--grey);
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .7px;
}

.stat-icon {
    width: 40px;
    height: 40px;
    display: grid;
    place-items: center;

    background: rgba(229,255,69,.12);
    color: var(--lime);
    border: 1px solid rgba(229,255,69,.13);
    border-radius: 14px;

    font-size: 18px;
}

.stat-number {
    font-family: var(--font-heading);
    font-size: 35px;
    font-weight: 700;
    line-height: 1;
}

.stat-number.lime {
    color: var(--lime);
}

.stat-caption {
    color: var(--grey);
    font-size: 10px;
    margin-top: 11px;
}

/* =====================================
   CONTENT CARD
===================================== */

.content-card {
    padding: 26px;

    background: var(--glass);
    border: 1px solid var(--border);
    border-radius: 25px;

    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);
}

.content-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 23px;
}

.content-heading h3 {
    font-family: var(--font-heading);
    font-size: 21px;
    margin-bottom: 7px;
}

.content-heading p {
    color: var(--grey);
    font-size: 11px;
}

.view-all {
    padding: 12px 16px;

    background: var(--lime);
    color: var(--dark);

    border-radius: 13px;
    font-family: var(--font-mono);
    font-size: 10px;
    font-weight: 700;

    transition: .25s;
    white-space: nowrap;
}

.view-all:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 25px rgba(229,255,69,.16);
}

/* =====================================
   TABLE
===================================== */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 750px;
    border-collapse: collapse;
}

th {
    padding: 15px 12px;
    text-align: left;

    color: var(--grey);
    font-family: var(--font-mono);
    font-size: 9px;
    font-weight: 400;
    letter-spacing: 1px;

    border-bottom: 1px solid var(--border);
}

td {
    padding: 17px 12px;
    border-bottom: 1px solid rgba(255,255,255,.07);
    font-size: 11px;
    vertical-align: middle;
}

tr:last-child td {
    border-bottom: none;
}

.booking-code {
    color: var(--lime);
    font-family: var(--font-mono);
    font-size: 10px;
}

.customer-name {
    font-weight: 700;
    margin-bottom: 5px;
}

.device-name {
    color: var(--grey);
    font-size: 10px;
}

.status {
    display: inline-block;
    padding: 8px 10px;
    border-radius: 9px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.status.waiting {
    color: #FFD98A;
    background: rgba(255,190,80,.12);
}

.status.accepted {
    color: #A6C8FF;
    background: rgba(90,140,255,.13);
}

.status.inspection {
    color: #8DDCFF;
    background: rgba(50,180,255,.12);
}

.status.repairing {
    color: var(--lime);
    background: rgba(229,255,69,.12);
}

.status.completed {
    color: #9AF0B2;
    background: rgba(65,220,120,.12);
}

.status.cancelled {
    color: #FF9999;
    background: rgba(255,90,90,.12);
}

.detail-link {
    color: var(--lime);
    font-family: var(--font-mono);
    font-size: 10px;
    font-weight: 700;
}

.detail-link:hover {
    text-decoration: underline;
}

/* =====================================
   EMPTY STATE
===================================== */

.empty-state {
    text-align: center;
    padding: 55px 15px;
}

.empty-icon {
    width: 65px;
    height: 65px;
    display: grid;
    place-items: center;
    margin: 0 auto 17px;

    color: var(--lime);
    background: rgba(229,255,69,.09);
    border: 1px solid rgba(229,255,69,.15);
    border-radius: 20px;

    font-size: 26px;
}

.empty-state h4 {
    font-family: var(--font-heading);
    font-size: 18px;
    margin-bottom: 9px;
}

.empty-state p {
    color: var(--grey);
    font-size: 11px;
    line-height: 1.8;
}

/* =====================================
   FOOTER
===================================== */

.footer {
    text-align: center;
    color: #656A75;
    font-family: var(--font-mono);
    font-size: 9px;
    letter-spacing: 1px;
    padding: 30px 0 5px;
}

/* =====================================
   RESPONSIVE
===================================== */

@media(max-width: 1100px) {
    .navbar {
        flex-wrap: wrap;
    }

    .nav-menu {
        order: 3;
        width: 100%;
        justify-content: flex-start;
        overflow-x: auto;
        padding-top: 5px;
    }

    .nav-link {
        flex-shrink: 0;
    }

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .nav-wrap {
        padding: 10px 3%;
    }

    .navbar {
        padding: 12px;
        border-radius: 20px;
        gap: 10px;
    }

    .brand-name {
        font-size: 17px;
    }

    .profile-info {
        display: none;
    }

    .nav-menu {
        gap: 3px;
    }

    .nav-link {
        padding: 10px 12px;
        font-size: 10px;
    }

    .container {
        padding: 25px 4% 45px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome {
        padding: 27px 22px;
        min-height: 200px;
    }

    .stats-grid {
        gap: 10px;
    }

    .stat-card {
        padding: 17px;
    }

    .stat-number {
        font-size: 29px;
    }

    .stat-label {
        font-size: 9px;
    }

    .content-card {
        padding: 19px 14px;
    }

    .content-heading {
        align-items: flex-start;
        flex-direction: column;
    }
}

@media(max-width: 380px) {
    .stats-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>

<body>

<!-- =====================================
     TOP LIQUID GLASS NAVBAR
===================================== -->

<header class="nav-wrap">

    <nav class="navbar">

        <a href="dashboard.php" class="brand">
            <div class="brand-symbol">S.</div>
            <div class="brand-name">SERBIM<span>.</span></div>
        </a>

        <div class="nav-menu">

            <a href="dashboard.php" class="nav-link active">
                <span class="nav-icon">⌂</span>
                Dashboard
            </a>

            <a href="pekerjaan.php" class="nav-link">
                <span class="nav-icon">▤</span>
                Pekerjaan
            </a>

            <a href="pemeriksaan.php" class="nav-link">
                <span class="nav-icon">⌕</span>
                Pemeriksaan
            </a>

            <a href="riwayat.php" class="nav-link">
                <span class="nav-icon">◷</span>
                Riwayat
            </a>

            <a href="garansi.php" class="nav-link">
                <span class="nav-icon">◇</span>
                Garansi
            </a>

        </div>

        <div class="nav-profile">

            <div class="avatar">

                <?php if (!empty($fotoTeknisi)): ?>

                    <img
                        src="../<?= e(ltrim($fotoTeknisi, '/')) ?>"
                        alt="Foto teknisi"
                    >

                <?php else: ?>

                    <?= e($inisial) ?>

                <?php endif; ?>

            </div>

            <div class="profile-info">
                <strong><?= e($namaTeknisi) ?></strong>
                <span>Technician Account</span>
            </div>

            <a
                href="../auth/logout.php"
                class="logout"
                title="Logout"
                onclick="return confirm('Apakah kamu yakin ingin logout?')"
            >
                ↗
            </a>

        </div>

    </nav>

</header>


<!-- =====================================
     MAIN DASHBOARD
===================================== -->

<main class="container">

    <header class="topbar">

        <div>
            <div class="breadcrumb">
                SERBIM / TECHNICIAN / OVERVIEW
            </div>

            <h1 class="page-title">
                Technician <span>Dashboard.</span>
            </h1>
        </div>

        <div class="date-label">
            TECHNICIAN WORKSPACE / 2026
        </div>

    </header>


    <!-- WELCOME -->

    <section class="welcome">

        <div class="welcome-content">

            <div class="welcome-label">
                SERBIM TECHNICIAN SYSTEM
            </div>

            <h2>
                Welcome back,
                <span><?= e($namaTeknisi) ?>.</span>
            </h2>

            <p>
                Selamat bekerja! Pantau pekerjaan servis yang ditugaskan
                kepadamu dan kelola proses pemeriksaan perangkat pelanggan
                melalui dashboard SERBIM.
            </p>

        </div>

    </section>


    <!-- STATISTICS -->

    <section class="stats-grid">

        <article class="stat-card">

            <div class="stat-top">
                <span class="stat-label">TOTAL PEKERJAAN</span>
                <span class="stat-icon">▤</span>
            </div>

            <div class="stat-number lime">
                <?= $totalPekerjaan ?>
            </div>

            <div class="stat-caption">
                Seluruh pekerjaan yang ditugaskan
            </div>

        </article>


        <article class="stat-card">

            <div class="stat-top">
                <span class="stat-label">PEKERJAAN AKTIF</span>
                <span class="stat-icon">⚙</span>
            </div>

            <div class="stat-number">
                <?= $pekerjaanAktif ?>
            </div>

            <div class="stat-caption">
                Pekerjaan yang sedang berjalan
            </div>

        </article>


        <article class="stat-card">

            <div class="stat-top">
                <span class="stat-label">PEKERJAAN BARU</span>
                <span class="stat-icon">✳</span>
            </div>

            <div class="stat-number">
                <?= $pekerjaanBaru ?>
            </div>

            <div class="stat-caption">
                Pekerjaan dengan status diterima
            </div>

        </article>


        <article class="stat-card">

            <div class="stat-top">
                <span class="stat-label">PEKERJAAN SELESAI</span>
                <span class="stat-icon">✓</span>
            </div>

            <div class="stat-number">
                <?= $pekerjaanSelesai ?>
            </div>

            <div class="stat-caption">
                Pekerjaan yang telah diselesaikan
            </div>

        </article>

    </section>


    <!-- RECENT ASSIGNMENTS -->

    <section class="content-card">

        <div class="content-heading">

            <div>
                <h3>Recent Assignments.</h3>

                <p>
                    Daftar pekerjaan terbaru yang ditugaskan kepadamu.
                </p>
            </div>

            <a href="pekerjaan.php" class="view-all">
                VIEW ALL ↗
            </a>

        </div>


        <?php if (count($pekerjaanTerbaru) > 0): ?>

            <div class="table-wrap">

                <table>

                    <thead>
                        <tr>
                            <th>KODE BOOKING</th>
                            <th>PELANGGAN</th>
                            <th>PERANGKAT</th>
                            <th>TANGGAL</th>
                            <th>STATUS</th>
                            <th>DETAIL</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($pekerjaanTerbaru as $job): ?>

                            <tr>

                                <td>
                                    <span class="booking-code">
                                        <?= e($job['kode_booking']) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="customer-name">
                                        <?= e($job['nama_customer']) ?>
                                    </div>
                                </td>

                                <td>
                                    <div class="customer-name">
                                        <?= e($job['jenis_perangkat']) ?>
                                    </div>

                                    <div class="device-name">
                                        <?= e(trim(
                                            ($job['merek'] ?? '') . ' ' .
                                            ($job['model'] ?? '')
                                        )) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= !empty($job['tanggal_kunjungan'])
                                        ? e(date(
                                            'd M Y',
                                            strtotime($job['tanggal_kunjungan'])
                                        ))
                                        : '-' ?>
                                </td>

                                <td>
                                    <span class="status <?= e(statusClass($job['status'])) ?>">
                                        <?= e(statusLabel($job['status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <a
                                        href="detail_pekerjaan.php?id=<?= (int)$job['id'] ?>"
                                        class="detail-link"
                                    >
                                        DETAIL ↗
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-icon">▤</div>

                <h4>Belum Ada Pekerjaan</h4>

                <p>
                    Saat administrator menugaskan pekerjaan kepadamu,
                    data pekerjaan akan muncul secara otomatis di sini.
                </p>

            </div>

        <?php endif; ?>

    </section>


    <footer class="footer">
        SERBIM TECHNICIAN WORKSPACE © 2026
    </footer>

</main>

</body>
</html>
