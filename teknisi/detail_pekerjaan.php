
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'teknisi'
) {
    header("Location: ../auth/login.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function statusLabel($status) {
    $labels = [
        'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
        'diterima' => 'Diterima',
        'sedang_diperiksa' => 'Sedang Diperiksa',
        'menunggu_persetujuan_biaya' => 'Menunggu Persetujuan Biaya',
        'sedang_diperbaiki' => 'Sedang Diperbaiki',
        'selesai' => 'Selesai',
        'diambil_customer' => 'Sudah Diambil',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

$userId = (int) $_SESSION['user_id'];
$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    die('ID pekerjaan tidak valid.');
}

// ========================================
// 1. AMBIL IDENTITAS TEKNISI
// ========================================

$stmt = $pdo->prepare("
    SELECT id, spesialisasi
    FROM technicians
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$userId]);
$teknisi = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teknisi) {
    die('Data teknisi tidak ditemukan.');
}

$teknisiId = (int) $teknisi['id'];

// ========================================
// 2. AMBIL DETAIL BOOKING
// Hanya pekerjaan milik teknisi ini
// ========================================

$stmt = $pdo->prepare("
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

        u.nama AS nama_customer,
        u.email AS email_customer,
        u.no_hp AS hp_customer,

        s.nama_layanan,
        s.harga_estimasi_min,
        s.harga_estimasi_max,
        s.estimasi_waktu

    FROM bookings b

    INNER JOIN users u
        ON u.id = b.customer_id

    LEFT JOIN services s
        ON s.id = b.service_id

    WHERE b.id = ?
      AND b.teknisi_id = ?

    LIMIT 1
");

$stmt->execute([$bookingId, $teknisiId]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    http_response_code(404);
    die('Pekerjaan tidak ditemukan atau bukan milik akun teknisi ini.');
}

$perangkat = trim(
    ($booking['jenis_perangkat'] ?? '') . ' ' .
    ($booking['merek'] ?? '') . ' ' .
    ($booking['model'] ?? '')
);

$tanggal = !empty($booking['tanggal_kunjungan'])
    ? date('d F Y', strtotime($booking['tanggal_kunjungan']))
    : '-';

$waktu = !empty($booking['waktu_kunjungan'])
    ? substr((string)$booking['waktu_kunjungan'], 0, 5)
    : '-';

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Detail Pekerjaan — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --obsidian: #111318;
    --white: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --glass: rgba(255,255,255,.055);
    --border: rgba(255,255,255,.10);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 12% 0%, rgba(229,255,69,.09), transparent 35%),
        radial-gradient(ellipse at 90% 30%, rgba(100,130,190,.10), transparent 35%),
        var(--obsidian);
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
    top: 0;
    z-index: 100;
    padding: 18px 5%;
}

.navbar {
    max-width: 1400px;
    margin: auto;
    min-height: 68px;
    padding: 10px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;

    background: rgba(255,255,255,.075);
    border: 1px solid rgba(255,255,255,.13);
    border-radius: 24px;
    backdrop-filter: blur(28px);
    -webkit-backdrop-filter: blur(28px);
    box-shadow: 0 12px 40px rgba(0,0,0,.2);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 21px;
    font-weight: 700;
    letter-spacing: -1px;
}

.brand-mark {
    width: 34px;
    height: 34px;
    border-radius: 11px;
    background: var(--lime);
    color: var(--obsidian);
    display: grid;
    place-items: center;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.nav-links a {
    padding: 11px 16px;
    border-radius: 14px;
    font-size: 12px;
    color: rgba(255,255,255,.65);
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    background: rgba(255,255,255,.13);
    color: white;
}

.logout {
    padding: 11px 15px;
    border-radius: 13px;
    background: rgba(255,100,100,.10);
    border: 1px solid rgba(255,100,100,.15);
    font-size: 11px;
    color: #ffaaaa;
}

/* MAIN */

.container {
    width: 90%;
    max-width: 1200px;
    margin: 35px auto 70px;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--grey);
    font-size: 12px;
    margin-bottom: 25px;
    transition: .2s;
}

.back-link:hover {
    color: var(--lime);
}

.eyebrow {
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    letter-spacing: 2px;
    color: var(--lime);
    margin-bottom: 12px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(30px, 5vw, 48px);
    letter-spacing: -2px;
}

.subtitle {
    margin-top: 10px;
    color: var(--grey);
    font-size: 13px;
    line-height: 1.7;
}

.heading {
    margin-bottom: 30px;
}

/* LAYOUT */

.content-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: 18px;
}

.card {
    padding: 25px;
    border-radius: 24px;
    background: var(--glass);
    border: 1px solid var(--border);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    margin-bottom: 18px;
}

.card-title {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 19px;
    margin-bottom: 22px;
}

.booking-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.booking-code {
    font-family: 'DM Mono', monospace;
    color: var(--lime);
    font-size: 13px;
}

.status {
    display: inline-block;
    padding: 9px 13px;
    border-radius: 20px;
    background: rgba(255,255,255,.09);
    font-size: 10px;
    font-weight: 700;
}

.status.diterima {
    color: var(--lime);
    background: rgba(229,255,69,.10);
}

.status.sedang_diperiksa,
.status.sedang_diperbaiki {
    color: #8dc7ff;
    background: rgba(90,160,255,.12);
}

.status.menunggu_persetujuan_biaya {
    color: #ffd18a;
    background: rgba(255,190,90,.12);
}

.status.selesai,
.status.diambil_customer {
    color: #8ff0b2;
    background: rgba(80,220,140,.12);
}

.status.dibatalkan {
    color: #ffaaaa;
    background: rgba(255,100,100,.12);
}

/* DETAIL */

.detail-list {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.detail-item {
    padding: 16px;
    border-radius: 16px;
    background: rgba(255,255,255,.035);
    border: 1px solid rgba(255,255,255,.06);
}

.detail-label {
    color: var(--grey);
    font-size: 10px;
    margin-bottom: 9px;
    letter-spacing: .5px;
}

.detail-value {
    font-size: 13px;
    font-weight: 600;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.description {
    padding: 19px;
    border-radius: 17px;
    background: rgba(255,255,255,.035);
    border: 1px solid var(--border);
    font-size: 13px;
    line-height: 1.9;
    color: rgba(255,255,255,.82);
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

/* CUSTOMER */

.customer-box {
    display: flex;
    align-items: center;
    gap: 15px;
    padding: 18px;
    border-radius: 18px;
    background: rgba(255,255,255,.035);
    border: 1px solid var(--border);
    margin-bottom: 20px;
}

.avatar {
    width: 48px;
    height: 48px;
    border-radius: 16px;
    background: var(--lime);
    color: var(--obsidian);
    display: grid;
    place-items: center;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
    font-weight: 700;
}

.customer-name {
    font-weight: 700;
    font-size: 14px;
}

.customer-contact {
    font-size: 11px;
    color: var(--grey);
    margin-top: 6px;
    overflow-wrap: anywhere;
}

.info-note {
    padding: 17px;
    border-radius: 17px;
    border: 1px solid rgba(229,255,69,.15);
    background: rgba(229,255,69,.055);
    color: rgba(255,255,255,.75);
    font-size: 11px;
    line-height: 1.8;
}

.info-note strong {
    color: var(--lime);
}

/* ACTION */

.action-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    padding: 16px;
    margin-top: 18px;
    border-radius: 15px;
    background: var(--lime);
    color: var(--obsidian);
    font-size: 12px;
    font-weight: 800;
    transition: .25s;
}

.action-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 30px rgba(229,255,69,.13);
}

.action-disabled {
    display: block;
    margin-top: 18px;
    padding: 15px;
    text-align: center;
    border-radius: 15px;
    background: rgba(255,255,255,.06);
    color: var(--grey);
    font-size: 11px;
    line-height: 1.7;
}

@media(max-width: 850px) {
    .content-grid {
        grid-template-columns: 1fr;
    }

    .navbar {
        flex-wrap: wrap;
    }

    .nav-links {
        order: 3;
        width: 100%;
    }
}

@media(max-width: 550px) {
    .nav-wrap {
        padding: 10px 4%;
    }

    .container {
        width: 92%;
    }

    .detail-list {
        grid-template-columns: 1fr;
    }

    .card {
        padding: 18px;
    }
}
</style>
</head>

<body>

<div class="nav-wrap">
    <nav class="navbar">

        <a href="dashboard.php" class="brand">
            <span class="brand-mark">S</span>
            SERBIM
        </a>

        <div class="nav-links">
            <a href="dashboard.php">Overview</a>
            <a href="pekerjaan.php" class="active">Pekerjaan</a>
        </div>

        <a href="../auth/logout.php" class="logout">
            Logout ↗
        </a>

    </nav>
</div>

<main class="container">

    <a href="pekerjaan.php" class="back-link">
        ← Kembali ke daftar pekerjaan
    </a>

    <section class="heading">
        <div class="eyebrow">WORKSPACE / JOB DETAIL</div>
        <h1>Detail Pekerjaan.</h1>
        <p class="subtitle">
            Informasi lengkap mengenai perangkat dan permintaan servis pelanggan.
        </p>
    </section>

    <div class="content-grid">

        <div>

            <!-- INFORMASI BOOKING -->
            <section class="card">

                <div class="booking-header">

                    <div>
                        <div class="detail-label">KODE BOOKING</div>
                        <div class="booking-code">
                            <?= e($booking['kode_booking']) ?>
                        </div>
                    </div>

                    <span class="status <?= e($booking['status']) ?>">
                        <?= e(statusLabel($booking['status'])) ?>
                    </span>

                </div>

                <h2 class="card-title">Informasi Perangkat</h2>

                <div class="detail-list">

                    <div class="detail-item">
                        <div class="detail-label">JENIS PERANGKAT</div>
                        <div class="detail-value">
                            <?= e($booking['jenis_perangkat']) ?>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label">MEREK</div>
                        <div class="detail-value">
                            <?= e($booking['merek']) ?>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label">MODEL</div>
                        <div class="detail-value">
                            <?= e($booking['model']) ?>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label">LAYANAN</div>
                        <div class="detail-value">
                            <?= e($booking['nama_layanan'] ?: 'Belum ditentukan') ?>
                        </div>
                    </div>

                </div>

                <h2 class="card-title" style="margin-top:28px;">
                    Keluhan Kerusakan
                </h2>

                <div class="description">
                    <?= e($booking['deskripsi_kerusakan'] ?: 'Tidak ada deskripsi kerusakan.') ?>
                </div>

            </section>

            <!-- JADWAL -->
            <section class="card">

                <h2 class="card-title">Jadwal Kunjungan</h2>

                <div class="detail-list">

                    <div class="detail-item">
                        <div class="detail-label">TANGGAL KUNJUNGAN</div>
                        <div class="detail-value">
                            <?= e($tanggal) ?>
                        </div>
                    </div>

                    <div class="detail-item">
                        <div class="detail-label">WAKTU KUNJUNGAN</div>
                        <div class="detail-value">
                            <?= e($waktu) ?> WIB
                        </div>
                    </div>

                </div>

            </section>

        </div>

        <aside>

            <!-- CUSTOMER -->
            <section class="card">

                <h2 class="card-title">Informasi Pelanggan</h2>

                <div class="customer-box">

                    <div class="avatar">
                        <?= e(strtoupper(substr($booking['nama_customer'], 0, 1))) ?>
                    </div>

                    <div>
                        <div class="customer-name">
                            <?= e($booking['nama_customer']) ?>
                        </div>

                        <div class="customer-contact">
                            <?= e($booking['email_customer']) ?>
                        </div>
                    </div>

                </div>

                <div class="detail-item">
                    <div class="detail-label">NOMOR TELEPON</div>
                    <div class="detail-value">
                        <?= e($booking['hp_customer'] ?: 'Belum tersedia') ?>
                    </div>
                </div>

            </section>

            <!-- INFORMASI LAYANAN -->
            <section class="card">

                <h2 class="card-title">Informasi Layanan</h2>

                <div class="detail-item">
                    <div class="detail-label">ESTIMASI HARGA</div>
                    <div class="detail-value">
                        <?php if ($booking['harga_estimasi_min'] !== null && $booking['harga_estimasi_max'] !== null): ?>
                            Rp<?= number_format((float)$booking['harga_estimasi_min'], 0, ',', '.') ?>
                            – Rp<?= number_format((float)$booking['harga_estimasi_max'], 0, ',', '.') ?>
                        <?php else: ?>
                            Belum tersedia
                        <?php endif; ?>
                    </div>
                </div>

                <div class="info-note" style="margin-top:18px;">
                    <strong>Catatan teknisi</strong><br>
                    Periksa kondisi perangkat terlebih dahulu sebelum membuat estimasi biaya perbaikan. Biaya akhir perlu melalui proses persetujuan pelanggan.
                </div>

                <?php if (in_array($booking['status'], ['diterima', 'sedang_diperiksa'], true)): ?>

                    <a
                        href="pemeriksaan.php?id=<?= (int)$booking['id'] ?>"
                        class="action-btn"
                    >
                        Mulai Pemeriksaan ↗
                    </a>

                <?php elseif ($booking['status'] === 'menunggu_persetujuan_biaya'): ?>

                    <div class="action-disabled">
                        Menunggu proses persetujuan biaya.
                    </div>

                <?php elseif ($booking['status'] === 'sedang_diperbaiki'): ?>

                    <div class="action-disabled">
                        Perangkat sedang dalam proses perbaikan.
                    </div>

                <?php elseif (in_array($booking['status'], ['selesai', 'diambil_customer'], true)): ?>

                    <div class="action-disabled">
                        Pekerjaan ini sudah selesai.
                    </div>

                <?php elseif ($booking['status'] === 'dibatalkan'): ?>

                    <div class="action-disabled">
                        Booking ini telah dibatalkan.
                    </div>

                <?php else: ?>

                    <div class="action-disabled">
                        Pekerjaan belum dapat diperiksa.
                    </div>

                <?php endif; ?>

            </section>

        </aside>

    </div>

</main>

</body>
</html>
