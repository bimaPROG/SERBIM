
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId || $bookingId < 1) {
    http_response_code(400);
    exit('ID booking tidak valid.');
}

function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($value): string {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function tanggal($value): string {
    if (!$value) return '-';
    return date('d M Y', strtotime($value));
}

function waktu($value): string {
    if (!$value) return '-';
    return date('H:i', strtotime($value));
}

function statusLabel($status): string {
    $labels = [
        'menunggu_konfirmasi' => 'Menunggu Konfirmasi',
        'diterima' => 'Booking Diterima',
        'sedang_diperiksa' => 'Sedang Diperiksa',
        'menunggu_persetujuan_biaya' => 'Menunggu Persetujuan Biaya',
        'sedang_diperbaiki' => 'Sedang Diperbaiki',
        'selesai' => 'Selesai',
        'diambil_customer' => 'Sudah Diambil',
        'dibatalkan' => 'Dibatalkan',
        'draft' => 'Draft',
        'menunggu_persetujuan_admin' => 'Menunggu Persetujuan Admin',
        'disetujui_admin' => 'Disetujui Admin',
        'disetujui' => 'Disetujui',
        'ditolak' => 'Ditolak',
        'belum_dibayar' => 'Belum Dibayar',
        'lunas' => 'Lunas',
        'aktif' => 'Aktif',
        'kedaluwarsa' => 'Kedaluwarsa'
    ];

    return $labels[$status] ?? ucwords(str_replace('_', ' ', (string)$status));
}

try {
    // Detail booking milik customer yang sedang login
    $stmt = $pdo->prepare("
        SELECT
            b.*,
            s.nama_layanan,
            s.harga_estimasi_min,
            s.harga_estimasi_max,
            u.nama AS nama_customer,
            u.email AS email_customer,
            u.no_hp AS hp_customer,
            tu.nama AS nama_teknisi,
            t.spesialisasi AS spesialisasi_teknisi,
            t.pengalaman AS pengalaman_teknisi
        FROM bookings b
        LEFT JOIN services s ON s.id = b.service_id
        LEFT JOIN users u ON u.id = b.customer_id
        LEFT JOIN technicians t ON t.id = b.teknisi_id
        LEFT JOIN users tu ON tu.id = t.user_id
        WHERE b.id = :booking_id
          AND b.customer_id = :customer_id
        LIMIT 1
    ");

    $stmt->execute([
        ':booking_id' => $bookingId,
        ':customer_id' => $userId
    ]);

    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        http_response_code(404);
        exit('Booking tidak ditemukan atau bukan milik akun kamu.');
    }

    // Pemeriksaan terbaru
    $stmt = $pdo->prepare("
        SELECT i.*, u.nama AS nama_teknisi
        FROM inspections i
        LEFT JOIN technicians t ON t.id = i.technician_id
        LEFT JOIN users u ON u.id = t.user_id
        WHERE i.booking_id = ?
        ORDER BY i.id DESC
        LIMIT 1
    ");
    $stmt->execute([$bookingId]);
    $inspection = $stmt->fetch(PDO::FETCH_ASSOC);

    // Estimasi biaya terbaru
    $stmt = $pdo->prepare("
        SELECT *
        FROM price_estimates
        WHERE booking_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$bookingId]);
    $estimate = $stmt->fetch(PDO::FETCH_ASSOC);

    // Seluruh pembayaran booking
    $stmt = $pdo->prepare("
        SELECT *
        FROM payments
        WHERE booking_id = ?
        ORDER BY id DESC
    ");
    $stmt->execute([$bookingId]);
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Garansi booking
    $stmt = $pdo->prepare("
        SELECT *
        FROM warranties
        WHERE booking_id = ?
          AND customer_id = ?
        LIMIT 1
    ");
    $stmt->execute([$bookingId, $userId]);
    $warranty = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $exception) {
    error_log('Detail booking error: ' . $exception->getMessage());
    http_response_code(500);
    exit('Terjadi kesalahan saat mengambil detail booking. Silakan coba lagi.');
}

$fotoProfil = $_SESSION['user_foto'] ?? '';
$namaCustomer = $_SESSION['user_nama'] ?? $booking['nama_customer'] ?? 'Customer';

$steps = [
    'menunggu_konfirmasi',
    'diterima',
    'sedang_diperiksa',
    'menunggu_persetujuan_biaya',
    'sedang_diperbaiki',
    'selesai',
    'diambil_customer'
];

$currentStep = array_search($booking['status'], $steps, true);
$isCancelled = $booking['status'] === 'dibatalkan';

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">
<title>Detail Booking — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --bg: #111318;
    --surface: rgba(255,255,255,.055);
    --surface2: rgba(255,255,255,.035);
    --white: #F2F0EA;
    --muted: #85868C;
    --lime: #E5FF45;
    --line: rgba(255,255,255,.10);
    --glass: rgba(25,27,34,.78);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 15% 0%, rgba(229,255,69,.07), transparent 35%),
        radial-gradient(ellipse at 90% 20%, rgba(105,120,255,.08), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
    padding: 24px 5%;
}

a {
    color: inherit;
    text-decoration: none;
}

.navbar {
    position: sticky;
    top: 16px;
    z-index: 50;
    max-width: 1400px;
    margin: 0 auto 38px;
    padding: 12px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    background: var(--glass);
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 22px;
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    box-shadow: 0 12px 40px rgba(0,0,0,.2);
}

.logo {
    font: 700 23px 'Space Grotesk';
    letter-spacing: -1.5px;
    white-space: nowrap;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    flex-wrap: wrap;
}

.nav-links a {
    color: #aaa;
    font-size: 12px;
    padding: 10px 12px;
    border-radius: 12px;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--lime);
    background: rgba(229,255,69,.08);
}

.nav-user {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    color: var(--muted);
    white-space: nowrap;
}

.avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    object-fit: cover;
    background: #333;
    border: 1px solid var(--line);
}

.container {
    max-width: 1200px;
    margin: auto;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 28px;
}

.eyebrow {
    font: 11px 'DM Mono';
    color: var(--lime);
    letter-spacing: 2px;
    text-transform: uppercase;
    margin-bottom: 12px;
}

h1, h2, h3 {
    font-family: 'Space Grotesk', sans-serif;
}

h1 {
    font-size: clamp(30px, 5vw, 48px);
    letter-spacing: -2px;
}

.subtitle {
    color: var(--muted);
    font-size: 13px;
    margin-top: 9px;
    line-height: 1.7;
}

.code-box {
    background: rgba(229,255,69,.08);
    border: 1px solid rgba(229,255,69,.2);
    border-radius: 16px;
    padding: 14px 18px;
    text-align: right;
}

.code-box small {
    display: block;
    color: var(--muted);
    font: 10px 'DM Mono';
    margin-bottom: 6px;
}

.code-box strong {
    color: var(--lime);
    font: 15px 'DM Mono';
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 18px;
}

.card {
    background: linear-gradient(145deg, rgba(255,255,255,.065), rgba(255,255,255,.025));
    border: 1px solid var(--line);
    border-radius: 23px;
    padding: 24px;
    backdrop-filter: blur(16px);
    box-shadow: 0 15px 45px rgba(0,0,0,.12);
}

.card.full {
    grid-column: 1 / -1;
}

.card-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 22px;
}

.card-head h2 {
    font-size: 19px;
    letter-spacing: -.5px;
}

.card-head small {
    color: var(--muted);
    font: 10px 'DM Mono';
    letter-spacing: 1px;
}

.status {
    display: inline-flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 30px;
    background: rgba(229,255,69,.10);
    border: 1px solid rgba(229,255,69,.2);
    color: var(--lime);
    font-size: 11px;
    font-weight: 700;
}

.status.danger {
    background: rgba(255,90,90,.1);
    border-color: rgba(255,90,90,.2);
    color: #ff8585;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 20px;
}

.info-item small {
    display: block;
    color: var(--muted);
    font-size: 11px;
    margin-bottom: 8px;
}

.info-item strong {
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.info-item.wide {
    grid-column: 1 / -1;
}

.description {
    color: #c5c5c8;
    font-size: 13px;
    line-height: 1.8;
    white-space: pre-line;
}

.timeline {
    display: flex;
    gap: 0;
    margin-top: 28px;
    overflow-x: auto;
    padding-bottom: 12px;
}

.timeline-item {
    min-width: 125px;
    flex: 1;
    position: relative;
    text-align: center;
}

.timeline-item:not(:last-child)::after {
    content: '';
    position: absolute;
    height: 2px;
    background: rgba(255,255,255,.12);
    top: 10px;
    left: 58%;
    width: 84%;
}

.timeline-item.done:not(:last-child)::after {
    background: var(--lime);
}

.dot {
    width: 21px;
    height: 21px;
    border: 2px solid #555;
    background: var(--bg);
    border-radius: 50%;
    margin: 0 auto 12px;
    position: relative;
    z-index: 2;
}

.done .dot {
    background: var(--lime);
    border-color: var(--lime);
    box-shadow: 0 0 18px rgba(229,255,69,.25);
}

.timeline-item span {
    display: block;
    font-size: 10px;
    line-height: 1.5;
    color: var(--muted);
}

.timeline-item.done span {
    color: var(--white);
}

.money-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 0;
    border-bottom: 1px solid var(--line);
    color: #c8c8ca;
    font-size: 13px;
}

.money-row.total {
    border: 0;
    padding-top: 20px;
    color: var(--lime);
    font-size: 17px;
    font-weight: 800;
}

.empty {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.8;
    padding: 15px 0;
}

.note {
    background: rgba(229,255,69,.055);
    border: 1px solid rgba(229,255,69,.15);
    padding: 16px;
    border-radius: 14px;
    color: #d4d4ce;
    font-size: 13px;
    line-height: 1.8;
    white-space: pre-line;
}

.payment {
    padding: 16px 0;
    border-bottom: 1px solid var(--line);
}

.payment:last-child {
    border-bottom: 0;
}

.payment-top {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 10px;
}

.payment-top strong {
    font: 12px 'DM Mono';
}

.payment-meta {
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    margin-top: 25px;
    padding: 13px 19px;
    border-radius: 13px;
    background: var(--lime);
    color: #151515;
    font-size: 12px;
    font-weight: 800;
    transition: .25s;
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(229,255,69,.15);
}

.footer {
    text-align: center;
    padding: 45px 0 20px;
    color: #65666d;
    font: 10px 'DM Mono';
    letter-spacing: 1px;
}

@media(max-width: 850px) {
    .navbar {
        align-items: flex-start;
        flex-wrap: wrap;
    }
    .nav-links {
        order: 3;
        width: 100%;
        justify-content: flex-start;
        overflow-x: auto;
        flex-wrap: nowrap;
    }
    .nav-links a {
        white-space: nowrap;
    }
    .grid {
        grid-template-columns: 1fr;
    }
    .card.full {
        grid-column: auto;
    }
}

@media(max-width: 550px) {
    body {
        padding: 14px;
    }
    .heading {
        align-items: flex-start;
        flex-direction: column;
    }
    .info-grid {
        grid-template-columns: 1fr;
    }
    .info-item.wide {
        grid-column: auto;
    }
    .card {
        padding: 19px;
    }
    .nav-user span {
        display: none;
    }
}
</style>
</head>

<body>

<nav class="navbar">
    <a href="dashboard.php" class="logo">SERBIM<span>.</span></a>

    <div class="nav-links">
        <a href="dashboard.php">Dashboard</a>
        <a href="booking.php">Booking</a>
        <a href="riwayat.php" class="active">Riwayat</a>
        <a href="garansi.php">Garansi</a>
        <a href="pembayaran.php">Pembayaran</a>
        <a href="profil.php">Profil</a>
        <a href="../auth/logout.php">Logout</a>
    </div>

    <div class="nav-user">
        <?php if ($fotoProfil): ?>
            <img class="avatar" src="../<?= e(ltrim($fotoProfil, '/')) ?>" alt="Foto profil">
        <?php else: ?>
            <div class="avatar"></div>
        <?php endif; ?>
        <span><?= e($namaCustomer) ?></span>
    </div>
</nav>

<main class="container">

    <div class="heading">
        <div>
            <div class="eyebrow">Customer / Booking Detail</div>
            <h1>Detail Booking.</h1>
            <p class="subtitle">Pantau proses servis perangkat kamu secara lengkap.</p>
        </div>

        <div class="code-box">
            <small>KODE BOOKING</small>
            <strong><?= e($booking['kode_booking']) ?></strong>
        </div>
    </div>

    <div class="grid">

        <section class="card full">
            <div class="card-head">
                <h2>Status Pengerjaan</h2>
                <span class="status <?= $isCancelled ? 'danger' : '' ?>">
                    <?= e(statusLabel($booking['status'])) ?>
                </span>
            </div>

            <?php if ($isCancelled): ?>
                <div class="note">Booking ini telah dibatalkan.</div>
            <?php else: ?>
                <div class="timeline">
                    <?php
                    $stepLabels = [
                        'Booking',
                        'Diterima',
                        'Pemeriksaan',
                        'Persetujuan Biaya',
                        'Perbaikan',
                        'Selesai',
                        'Diambil'
                    ];
                    foreach ($stepLabels as $index => $label):
                        $done = $currentStep !== false && $index <= $currentStep;
                    ?>
                        <div class="timeline-item <?= $done ? 'done' : '' ?>">
                            <div class="dot"></div>
                            <span><?= e($label) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Informasi Perangkat</h2>
                <small>01 / DEVICE</small>
            </div>

            <div class="info-grid">
                <div class="info-item">
                    <small>Jenis Perangkat</small>
                    <strong><?= e($booking['jenis_perangkat']) ?></strong>
                </div>
                <div class="info-item">
                    <small>Merek</small>
                    <strong><?= e($booking['merek']) ?></strong>
                </div>
                <div class="info-item">
                    <small>Model</small>
                    <strong><?= e($booking['model'] ?: '-') ?></strong>
                </div>
                <div class="info-item">
                    <small>Layanan</small>
                    <strong><?= e($booking['nama_layanan'] ?: 'Belum ditentukan') ?></strong>
                </div>
                <div class="info-item wide">
                    <small>Keluhan / Kerusakan</small>
                    <div class="description"><?= e($booking['deskripsi_kerusakan']) ?></div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Jadwal Kunjungan</h2>
                <small>02 / SCHEDULE</small>
            </div>

            <div class="info-grid">
                <div class="info-item">
                    <small>Tanggal</small>
                    <strong><?= e(tanggal($booking['tanggal_kunjungan'])) ?></strong>
                </div>
                <div class="info-item">
                    <small>Waktu</small>
                    <strong><?= e(waktu($booking['waktu_kunjungan'])) ?> WIB</strong>
                </div>
                <div class="info-item wide">
                    <small>Dibuat Pada</small>
                    <strong><?= e(tanggal($booking['created_at'])) ?></strong>
                </div>
            </div>

            <div style="margin-top:24px">
                <div class="info-item">
                    <small>Teknisi</small>
                    <strong><?= e($booking['nama_teknisi'] ?: 'Belum ditugaskan') ?></strong>
                </div>

                <?php if (!empty($booking['spesialisasi_teknisi'])): ?>
                    <p class="subtitle">
                        <?= e($booking['spesialisasi_teknisi']) ?>
                        <?php if (!empty($booking['pengalaman_teknisi'])): ?>
                            · <?= e($booking['pengalaman_teknisi']) ?> pengalaman
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Hasil Pemeriksaan</h2>
                <small>03 / INSPECTION</small>
            </div>

            <?php if ($inspection): ?>
                <div class="info-grid">
                    <div class="info-item wide">
                        <small>Kondisi Awal</small>
                        <div class="description"><?= e($inspection['kondisi_awal']) ?></div>
                    </div>
                    <div class="info-item wide">
                        <small>Hasil Pemeriksaan</small>
                        <div class="description"><?= e($inspection['hasil_pemeriksaan']) ?></div>
                    </div>
                    <div class="info-item wide">
                        <small>Penyebab Kerusakan</small>
                        <div class="description"><?= e($inspection['penyebab_kerusakan'] ?: '-') ?></div>
                    </div>
                    <div class="info-item wide">
                        <small>Rekomendasi Perbaikan</small>
                        <div class="description"><?= e($inspection['rekomendasi_perbaikan'] ?: '-') ?></div>
                    </div>
                    <div class="info-item">
                        <small>Status Pemeriksaan</small>
                        <strong><?= e(statusLabel($inspection['status'])) ?></strong>
                    </div>
                    <div class="info-item">
                        <small>Teknisi Pemeriksa</small>
                        <strong><?= e($inspection['nama_teknisi'] ?: '-') ?></strong>
                    </div>
                </div>
            <?php else: ?>
                <p class="empty">Belum ada hasil pemeriksaan dari teknisi.</p>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Estimasi Biaya</h2>
                <small>04 / ESTIMATE</small>
            </div>

            <?php if ($estimate): ?>
                <div class="money-row">
                    <span>Biaya Jasa</span>
                    <strong><?= rupiah($estimate['biaya_jasa']) ?></strong>
                </div>
                <div class="money-row">
                    <span>Biaya Sparepart</span>
                    <strong><?= rupiah($estimate['biaya_sparepart']) ?></strong>
                </div>
                <div class="money-row">
                    <span>Biaya Pemeriksaan</span>
                    <strong><?= rupiah($estimate['biaya_pemeriksaan']) ?></strong>
                </div>
                <div class="money-row total">
                    <span>Total Estimasi</span>
                    <strong><?= rupiah($estimate['total_biaya']) ?></strong>
                </div>

                <div style="margin-top:15px">
                    <span class="status"><?= e(statusLabel($estimate['status'])) ?></span>
                </div>

                <?php if (!empty($estimate['catatan'])): ?>
                    <div class="note" style="margin-top:16px">
                        <?= e($estimate['catatan']) ?>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <p class="empty">Estimasi biaya belum tersedia. Rincian akan muncul setelah pemeriksaan selesai diproses.</p>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Riwayat Pembayaran</h2>
                <small>05 / PAYMENT</small>
            </div>

            <?php if ($payments): ?>
                <?php foreach ($payments as $payment): ?>
                    <div class="payment">
                        <div class="payment-top">
                            <strong><?= e($payment['kode_transaksi']) ?></strong>
                            <span class="status"><?= e(statusLabel($payment['status'])) ?></span>
                        </div>
                        <div class="payment-meta">
                            Total: <?= rupiah($payment['total_biaya']) ?><br>
                            Metode: <?= e($payment['metode_pembayaran'] ?: 'Belum ditentukan') ?><br>
                            Tanggal: <?= e($payment['tanggal_pembayaran'] ? date('d M Y H:i', strtotime($payment['tanggal_pembayaran'])) : '-') ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="empty">Belum ada transaksi pembayaran untuk booking ini.</p>
            <?php endif; ?>

            <a href="pembayaran.php" class="btn">Lihat Pembayaran</a>
        </section>

        <section class="card">
            <div class="card-head">
                <h2>Garansi Servis</h2>
                <small>06 / WARRANTY</small>
            </div>

            <?php if ($warranty): ?>
                <div class="info-grid">
                    <div class="info-item wide">
                        <small>Kode Garansi</small>
                        <strong><?= e($warranty['kode_garansi']) ?></strong>
                    </div>
                    <div class="info-item">
                        <small>Durasi</small>
                        <strong><?= (int)$warranty['durasi_hari'] ?> Hari</strong>
                    </div>
                    <div class="info-item">
                        <small>Status</small>
                        <strong><?= e(statusLabel($warranty['status'])) ?></strong>
                    </div>
                    <div class="info-item">
                        <small>Tanggal Mulai</small>
                        <strong><?= e(tanggal($warranty['tanggal_mulai'])) ?></strong>
                    </div>
                    <div class="info-item">
                        <small>Tanggal Berakhir</small>
                        <strong><?= e(tanggal($warranty['tanggal_berakhir'])) ?></strong>
                    </div>
                    <div class="info-item wide">
                        <small>Ketentuan Garansi</small>
                        <div class="description"><?= e($warranty['ketentuan'] ?: 'Tidak ada ketentuan tambahan.') ?></div>
                    </div>
                </div>
            <?php else: ?>
                <p class="empty">Garansi belum diterbitkan untuk booking ini.</p>
            <?php endif; ?>

            <a href="garansi.php" class="btn">Lihat Garansi</a>
        </section>

        <?php if (!empty($booking['catatan_admin'])): ?>
            <section class="card full">
                <div class="card-head">
                    <h2>Catatan Admin</h2>
                    <small>07 / ADMIN NOTE</small>
                </div>
                <div class="note"><?= e($booking['catatan_admin']) ?></div>
            </section>
        <?php endif; ?>

    </div>

    <a href="riwayat.php" class="btn">← Kembali ke Riwayat</a>

    <footer class="footer">
        SERBIM — YOUR DEVICE, OUR EXPERTISE.
    </footer>

</main>

</body>
</html>
