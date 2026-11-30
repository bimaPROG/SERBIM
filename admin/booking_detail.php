
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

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

    return $labels[$status] ?? $status;
}

function formatTanggal($tanggal, $format = 'd F Y') {
    if (empty($tanggal)) {
        return '-';
    }

    $timestamp = strtotime($tanggal);

    return $timestamp ? date($format, $timestamp) : '-';
}

$id = (int)($_GET['id'] ?? 0);

if ($id < 1) {
    exit('ID booking tidak valid.');
}

if (empty($_SESSION['csrf_booking'])) {
    $_SESSION['csrf_booking'] = bin2hex(random_bytes(32));
}

$pesan = '';
$error = '';

/*
|--------------------------------------------------------------------------
| PROSES TINDAKAN ADMIN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_booking'], $token)
    ) {
        $error = 'Permintaan tidak valid. Muat ulang halaman.';
    } else {
        $aksi = $_POST['aksi'] ?? '';

        try {
            if ($aksi === 'terima' || $aksi === 'batalkan') {

                $statusBaru = $aksi === 'terima'
                    ? 'diterima'
                    : 'dibatalkan';

                $stmt = $pdo->prepare("
                    UPDATE bookings
                    SET status = ?
                    WHERE id = ?
                    AND status = 'menunggu_konfirmasi'
                ");

                $stmt->execute([$statusBaru, $id]);

                if ($stmt->rowCount() > 0) {
                    $pesan = $aksi === 'terima'
                        ? 'Booking berhasil diterima. Sekarang Admin dapat memilih teknisi.'
                        : 'Booking berhasil dibatalkan.';
                } else {
                    $error = 'Booking sudah diproses atau tidak ditemukan.';
                }

            } elseif ($aksi === 'tugaskan') {

                $teknisiId = (int)($_POST['teknisi_id'] ?? 0);

                if ($teknisiId < 1) {
                    $error = 'Silakan pilih teknisi terlebih dahulu.';
                } else {

                    // Pastikan teknisi benar-benar terdaftar dan aktif.
                    $cekTeknisi = $pdo->prepare("
                        SELECT t.id
                        FROM technicians t
                        INNER JOIN users u ON u.id = t.user_id
                        WHERE t.id = ?
                        AND u.role = 'teknisi'
                        AND u.status = 'aktif'
                        LIMIT 1
                    ");

                    $cekTeknisi->execute([$teknisiId]);

                    if (!$cekTeknisi->fetch()) {
                        $error = 'Teknisi tidak ditemukan atau sedang nonaktif.';
                    } else {

                        // Penugasan hanya diperbolehkan setelah booking diterima.
                        $update = $pdo->prepare("
                            UPDATE bookings
                            SET teknisi_id = ?
                            WHERE id = ?
                            AND status = 'diterima'
                        ");

                        $update->execute([$teknisiId, $id]);

                        // rowCount bisa 0 jika teknisi yang sama dipilih kembali.
                        $cekBooking = $pdo->prepare("
                            SELECT teknisi_id, status
                            FROM bookings
                            WHERE id = ?
                            LIMIT 1
                        ");

                        $cekBooking->execute([$id]);
                        $dataBooking = $cekBooking->fetch(PDO::FETCH_ASSOC);

                        if (
                            $dataBooking &&
                            $dataBooking['status'] === 'diterima' &&
                            (int)$dataBooking['teknisi_id'] === $teknisiId
                        ) {
                            $pesan = 'Teknisi berhasil ditugaskan ke booking ini.';
                        } else {
                            $error = 'Penugasan gagal. Pastikan booking masih berstatus Diterima.';
                        }
                    }
                }

            } else {
                $error = 'Tindakan tidak dikenali.';
            }

        } catch (PDOException $ex) {
            error_log('Admin booking detail: ' . $ex->getMessage());
            $error = 'Terjadi kesalahan database. Silakan coba kembali.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| AMBIL DATA BOOKING
|--------------------------------------------------------------------------
*/

try {
    $stmt = $pdo->prepare("
        SELECT
            b.*,
            u.nama AS nama_customer,
            u.email AS email_customer,
            u.no_hp AS hp_customer,

            tu.nama AS nama_teknisi,
            t.spesialisasi AS spesialisasi_teknisi

        FROM bookings b

        LEFT JOIN users u
            ON u.id = b.customer_id

        LEFT JOIN technicians t
            ON t.id = b.teknisi_id

        LEFT JOIN users tu
            ON tu.id = t.user_id

        WHERE b.id = ?
        LIMIT 1
    ");

    $stmt->execute([$id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        exit('Data booking tidak ditemukan.');
    }

    // Ambil daftar teknisi aktif.
    $stmtTeknisi = $pdo->query("
        SELECT
            t.id,
            t.spesialisasi,
            t.pengalaman,
            u.nama

        FROM technicians t

        INNER JOIN users u
            ON u.id = t.user_id

        WHERE u.role = 'teknisi'
        AND u.status = 'aktif'

        ORDER BY u.nama ASC
    ");

    $daftarTeknisi = $stmtTeknisi->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    error_log('Admin booking detail query: ' . $ex->getMessage());
    exit('Gagal mengambil data booking.');
}

$status = $booking['status'];

$statusClass = 'pending';

if (in_array($status, [
    'diterima',
    'sedang_diperiksa',
    'menunggu_persetujuan_biaya'
], true)) {
    $statusClass = 'process';
} elseif ($status === 'sedang_diperbaiki') {
    $statusClass = 'repair';
} elseif (in_array($status, [
    'selesai',
    'diambil_customer'
], true)) {
    $statusClass = 'success';
} elseif ($status === 'dibatalkan') {
    $statusClass = 'cancelled';
}

$teknisiSudahDitugaskan = !empty($booking['teknisi_id']);
$bolehTugaskan = $status === 'diterima';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Detail Booking — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --dark: #111318;
    --paper: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --ink: #191B20;
    --muted: #777A80;
    --line: rgba(17,19,24,.09);
    --glass: rgba(255,255,255,.68);
    --shadow: 0 18px 55px rgba(35,37,43,.07);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.12), transparent 35%),
        radial-gradient(ellipse at 90% 20%, rgba(255,255,255,.9), transparent 35%),
        var(--paper);
    color: var(--ink);
    font-family: 'Inter', sans-serif;
    animation: pageEnter .5s ease both;
}

@keyframes pageEnter {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}

a {
    color: inherit;
    text-decoration: none;
}

button, select {
    font: inherit;
}

/* NAVBAR */

.nav-wrap {
    position: sticky;
    top: 12px;
    z-index: 100;
    padding: 12px 24px;
}

.navbar {
    width: min(100%, 1250px);
    min-height: 68px;
    margin: auto;
    padding: 10px 20px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;

    background: rgba(255,255,255,.67);
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 22px;

    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);

    box-shadow: 0 10px 35px rgba(30,32,38,.07);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font: 700 19px 'Space Grotesk', sans-serif;
}

.brand-mark {
    width: 35px;
    height: 35px;
    border-radius: 12px;
    background: var(--dark);
    color: var(--lime);
    display: grid;
    place-items: center;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.nav-links a {
    padding: 11px 14px;
    border-radius: 12px;
    color: #73757B;
    font-size: 11px;
    font-weight: 600;
    transition: .25s;
}

.nav-links a:hover {
    background: rgba(17,19,24,.05);
    color: var(--dark);
}

.nav-links a.active {
    background: var(--dark);
    color: var(--lime);
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.admin-label {
    color: var(--muted);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 1px;
}

.logout {
    padding: 10px 14px;
    border: 1px solid var(--line);
    border-radius: 12px;
    font-size: 10px;
    font-weight: 700;
    transition: .2s;
}

.logout:hover {
    background: var(--dark);
    color: var(--lime);
}

/* MAIN */

.container {
    width: min(100% - 48px, 1120px);
    margin: auto;
    padding: 40px 0 80px;
}

.breadcrumb {
    display: flex;
    gap: 10px;
    margin-bottom: 30px;
    color: var(--muted);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 1px;
}

.breadcrumb a:hover {
    color: var(--dark);
}

.hero {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 25px;
    margin-bottom: 30px;
}

.eyebrow {
    color: #777A80;
    font: 10px 'DM Mono', monospace;
    letter-spacing: 2px;
    margin-bottom: 14px;
}

h1 {
    font: 600 clamp(35px, 5vw, 55px) 'Space Grotesk', sans-serif;
    letter-spacing: -2.8px;
}

h1 span {
    color: #A3A4A0;
}

.subtitle {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
    margin-top: 12px;
}

.booking-code {
    display: inline-flex;
    align-items: center;
    gap: 9px;
    padding: 13px 17px;
    border: 1px solid var(--line);
    background: rgba(255,255,255,.55);
    border-radius: 14px;
    font: 11px 'DM Mono', monospace;
    overflow-wrap: anywhere;
}

.code-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #B5CC36;
}

/* MESSAGES */

.message {
    padding: 15px 18px;
    border-radius: 14px;
    margin-bottom: 20px;
    font-size: 12px;
    line-height: 1.7;
}

.success-message {
    background: rgba(100,190,120,.13);
    color: #26733C;
}

.error-message {
    background: rgba(220,80,80,.09);
    color: #B13C3C;
}

/* STATUS */

.status-banner {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    padding: 23px 26px;
    margin-bottom: 22px;
    border-radius: 22px;
    border: 1px solid rgba(255,255,255,.85);
    background: rgba(255,255,255,.65);
    backdrop-filter: blur(20px);
    box-shadow: var(--shadow);
}

.status-caption {
    color: var(--muted);
    font: 10px 'DM Mono', monospace;
    letter-spacing: 1.5px;
    margin-bottom: 8px;
}

.status-name {
    font: 600 20px 'Space Grotesk', sans-serif;
}

.status {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    border-radius: 30px;
    padding: 10px 15px;
    font-size: 11px;
    font-weight: 700;
}

.status::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: currentColor;
}

.status.pending { background: #fff1d5; color: #9A701B; }
.status.process { background: #e0efff; color: #356BB0; }
.status.repair { background: #f0e5ff; color: #8050B2; }
.status.success { background: #e2f2df; color: #27834C; }
.status.cancelled { background: #ffe3e3; color: #B34242; }

/* PANELS */

.content-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.panel {
    padding: 25px;
    border-radius: 21px;
    background: var(--glass);
    border: 1px solid rgba(255,255,255,.9);
    backdrop-filter: blur(22px);
    box-shadow: var(--shadow);
    transition: .3s;
}

.panel:hover {
    transform: translateY(-2px);
}

.panel.full-width {
    grid-column: 1 / -1;
}

.panel-heading {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 24px;
}

.panel-icon {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: var(--dark);
    color: var(--lime);
    font: 11px 'DM Mono', monospace;
}

.panel-heading h2 {
    font: 600 17px 'Space Grotesk', sans-serif;
}

.panel-heading p {
    color: var(--muted);
    font-size: 10px;
    margin-top: 4px;
}

.details {
    display: grid;
    grid-template-columns: repeat(2, minmax(0,1fr));
    gap: 23px 18px;
}

.field.full {
    grid-column: 1 / -1;
}

.field-label {
    color: #92949A;
    font: 9px 'DM Mono', monospace;
    letter-spacing: 1.2px;
    margin-bottom: 8px;
}

.field-value {
    font-size: 13px;
    font-weight: 600;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.description {
    padding: 17px;
    border-radius: 14px;
    background: rgba(17,19,24,.035);
    color: #55575E;
    font-size: 13px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

/* TECHNICIAN ASSIGNMENT */

.assignment-description {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
    margin: -8px 0 20px;
}

.assignment-form {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.assignment-form select {
    flex: 1;
    min-width: 240px;
    min-height: 48px;
    padding: 0 14px;
    border: 1px solid var(--line);
    border-radius: 13px;
    background: rgba(255,255,255,.85);
    color: var(--dark);
    outline: none;
    font-size: 12px;
}

.assignment-form select:focus {
    border-color: #a7b83a;
    box-shadow: 0 0 0 3px rgba(229,255,69,.2);
}

.button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 47px;
    padding: 0 19px;
    border: 0;
    border-radius: 13px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: .25s;
}

.button:hover {
    transform: translateY(-2px);
}

.button:active {
    transform: scale(.97);
}

.primary {
    background: var(--dark);
    color: var(--lime);
}

.danger {
    background: rgba(210,75,75,.09);
    border: 1px solid rgba(210,75,75,.18);
    color: #B74747;
}

.secondary {
    background: rgba(17,19,24,.06);
    color: var(--dark);
}

.assigned-box {
    padding: 18px;
    background: rgba(229,255,69,.13);
    border: 1px solid rgba(160,180,40,.2);
    border-radius: 15px;
}

.assigned-name {
    font: 600 17px 'Space Grotesk', sans-serif;
}

.assigned-specialty {
    margin-top: 6px;
    color: var(--muted);
    font-size: 11px;
}

.note {
    margin-top: 17px;
    color: #92949A;
    font-size: 11px;
    line-height: 1.8;
}

.empty-technician {
    padding: 16px;
    background: rgba(210,75,75,.07);
    color: #9c4949;
    border-radius: 13px;
    font-size: 12px;
    line-height: 1.7;
}

/* ACTIONS */

.action-panel {
    margin-top: 19px;
}

.action-description {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
    margin-bottom: 20px;
}

.actions {
    display: flex;
    gap: 11px;
    flex-wrap: wrap;
}

.processed-note {
    padding: 17px;
    background: rgba(17,19,24,.035);
    border-radius: 14px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

/* RESPONSIVE */

@media(max-width: 800px) {
    .nav-wrap { padding: 10px 14px; }
    .navbar { flex-wrap: wrap; }
    .nav-links { order: 3; width: 100%; overflow-x: auto; }
    .nav-links a { white-space: nowrap; }
    .admin-label { display: none; }
    .container { width: calc(100% - 32px); padding-top: 30px; }
}

@media(max-width: 600px) {
    .navbar { border-radius: 17px; }
    .nav-links { border-top: 1px solid var(--line); padding-top: 7px; }
    .nav-links a { padding: 9px; font-size: 10px; }
    .hero { align-items: flex-start; flex-direction: column; }
    h1 { font-size: 39px; }
    .status-banner { align-items: flex-start; flex-direction: column; }
    .content-grid { grid-template-columns: 1fr; }
    .panel, .panel.full-width { grid-column: auto; padding: 20px; }
    .details { grid-template-columns: 1fr; gap: 18px; }
    .field.full { grid-column: auto; }
    .assignment-form { align-items: stretch; flex-direction: column; }
    .assignment-form select, .assignment-form button { width: 100%; }
    .actions { flex-direction: column; }
    .actions .button { width: 100%; }
}

@media(prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
    }
}
</style>
</head>

<body>

<div class="nav-wrap">
    <nav class="navbar">

        <a href="dashboard.php" class="brand">
            <span class="brand-mark">S.</span>
            SERBIM.
        </a>

        <div class="nav-links">
            <a href="dashboard.php">Overview</a>
            <a href="booking.php" class="active">Booking</a>
            <a href="teknisi.php">Technicians</a>
            <a href="perbaikan.php">Repairs</a>
        </div>

        <div class="nav-right">
            <span class="admin-label">ADMIN PANEL</span>
            <a href="../auth/logout.php" class="logout">Logout ↗</a>
        </div>

    </nav>
</div>

<main class="container">

    <div class="breadcrumb">
        <a href="dashboard.php">DASHBOARD</a>
        <span>/</span>
        <a href="booking.php">BOOKING</a>
        <span>/</span>
        <span>DETAIL</span>
    </div>

    <header class="hero">
        <div>
            <div class="eyebrow">BOOKING MANAGEMENT / DETAIL</div>
            <h1>Booking <span>Details.</span></h1>
            <p class="subtitle">
                Tinjau informasi customer, perangkat, dan penugasan teknisi.
            </p>
        </div>

        <div class="booking-code">
            <span class="code-dot"></span>
            <?= e($booking['kode_booking']) ?>
        </div>
    </header>

    <?php if ($pesan): ?>
        <div class="message success-message">
            ✓ &nbsp; <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="message error-message">
            ! &nbsp; <?= e($error) ?>
        </div>
    <?php endif; ?>

    <section class="status-banner">
        <div>
            <div class="status-caption">CURRENT BOOKING STATUS</div>
            <div class="status-name">Status Permintaan Servis</div>
        </div>

        <span class="status <?= e($statusClass) ?>">
            <?= e(statusLabel($status)) ?>
        </span>
    </section>

    <div class="content-grid">

        <section class="panel">
            <div class="panel-heading">
                <div class="panel-icon">01</div>
                <div>
                    <h2>Informasi Customer</h2>
                    <p>Identitas pemilik perangkat</p>
                </div>
            </div>

            <div class="details">
                <div class="field">
                    <div class="field-label">NAMA CUSTOMER</div>
                    <div class="field-value"><?= e($booking['nama_customer'] ?? '-') ?></div>
                </div>

                <div class="field">
                    <div class="field-label">EMAIL</div>
                    <div class="field-value"><?= e($booking['email_customer'] ?? '-') ?></div>
                </div>

                <div class="field">
                    <div class="field-label">NOMOR TELEPON</div>
                    <div class="field-value"><?= e($booking['hp_customer'] ?? '-') ?></div>
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div class="panel-icon">02</div>
                <div>
                    <h2>Informasi Perangkat</h2>
                    <p>Perangkat yang akan diperiksa</p>
                </div>
            </div>

            <div class="details">
                <div class="field">
                    <div class="field-label">JENIS PERANGKAT</div>
                    <div class="field-value"><?= e($booking['jenis_perangkat']) ?></div>
                </div>

                <div class="field">
                    <div class="field-label">MEREK</div>
                    <div class="field-value"><?= e($booking['merek']) ?></div>
                </div>

                <div class="field">
                    <div class="field-label">MODEL</div>
                    <div class="field-value"><?= e($booking['model'] ?: '-') ?></div>
                </div>
            </div>
        </section>

        <section class="panel full-width">
            <div class="panel-heading">
                <div class="panel-icon">03</div>
                <div>
                    <h2>Deskripsi Kerusakan</h2>
                    <p>Keluhan yang disampaikan customer</p>
                </div>
            </div>

            <div class="description">
                <?= nl2br(e($booking['deskripsi_kerusakan'] ?? '-')) ?>
            </div>
        </section>

        <section class="panel full-width">
            <div class="panel-heading">
                <div class="panel-icon">04</div>
                <div>
                    <h2>Jadwal Kunjungan</h2>
                    <p>Informasi waktu kedatangan customer</p>
                </div>
            </div>

            <div class="details">
                <div class="field">
                    <div class="field-label">TANGGAL KUNJUNGAN</div>
                    <div class="field-value">
                        <?= e(formatTanggal($booking['tanggal_kunjungan'] ?? null)) ?>
                    </div>
                </div>

                <div class="field">
                    <div class="field-label">WAKTU KUNJUNGAN</div>
                    <div class="field-value">
                        <?= e(formatTanggal($booking['waktu_kunjungan'] ?? null, 'H:i')) ?> WIB
                    </div>
                </div>

                <div class="field">
                    <div class="field-label">BOOKING DIBUAT</div>
                    <div class="field-value">
                        <?= e(formatTanggal($booking['created_at'] ?? null, 'd/m/Y H:i')) ?>
                    </div>
                </div>
            </div>
        </section>

    </div>

    <!-- PENUGASAN TEKNISI -->

    <section class="panel action-panel">

        <div class="panel-heading">
            <div class="panel-icon">05</div>
            <div>
                <h2>Penugasan Teknisi</h2>
                <p>Atur teknisi yang bertanggung jawab atas servis ini</p>
            </div>
        </div>

        <?php if ($teknisiSudahDitugaskan): ?>

            <div class="assigned-box">
                <div class="field-label">TEKNISI YANG DITUGASKAN</div>

                <div class="assigned-name">
                    <?= e($booking['nama_teknisi'] ?? 'Teknisi tidak ditemukan') ?>
                </div>

                <div class="assigned-specialty">
                    Spesialisasi:
                    <?= e($booking['spesialisasi_teknisi'] ?? '-') ?>
                </div>
            </div>

        <?php else: ?>

            <p class="assignment-description">
                Belum ada teknisi yang ditugaskan untuk booking ini.
            </p>

        <?php endif; ?>

        <?php if ($bolehTugaskan): ?>

            <?php if (count($daftarTeknisi) > 0): ?>

                <form method="POST" class="assignment-form"
                      onsubmit="return confirm('Simpan penugasan teknisi untuk booking ini?')">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($_SESSION['csrf_booking']) ?>">

                    <input type="hidden" name="aksi" value="tugaskan">

                    <select name="teknisi_id" required>
                        <option value="">Pilih teknisi aktif</option>

                        <?php foreach ($daftarTeknisi as $teknisi): ?>
                            <option
                                value="<?= (int)$teknisi['id'] ?>"
                                <?= (int)$booking['teknisi_id'] === (int)$teknisi['id'] ? 'selected' : '' ?>
                            >
                                <?= e($teknisi['nama']) ?>
                                — <?= e($teknisi['spesialisasi']) ?>
                                (<?= (int)$teknisi['pengalaman'] ?> tahun pengalaman)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit" class="button primary">
                        Simpan Penugasan ↗
                    </button>

                </form>

                <p class="note">
                    Kamu dapat mengganti teknisi selama booking masih berstatus
                    Diterima. Setelah teknisi mulai melakukan pemeriksaan,
                    penugasan dari halaman ini akan dikunci.
                </p>

            <?php else: ?>

                <div class="empty-technician">
                    Belum ada teknisi aktif yang tersedia. Aktifkan atau tambahkan
                    akun teknisi terlebih dahulu melalui menu Technicians.
                </div>

            <?php endif; ?>

        <?php elseif ($status === 'menunggu_konfirmasi'): ?>

            <p class="note">
                Terima booking terlebih dahulu sebelum memilih teknisi.
            </p>

        <?php else: ?>

            <div class="processed-note">
                Penugasan teknisi tidak dapat diubah karena booking sudah
                memasuki tahap pemeriksaan atau tahap berikutnya.
            </div>

        <?php endif; ?>

    </section>

    <!-- TINDAKAN ADMIN -->

    <section class="panel action-panel">

        <div class="panel-heading">
            <div class="panel-icon">06</div>
            <div>
                <h2>Tindakan Admin</h2>
                <p>Kelola keputusan permintaan servis</p>
            </div>
        </div>

        <?php if ($status === 'menunggu_konfirmasi'): ?>

            <p class="action-description">
                Periksa informasi customer dan perangkat sebelum menerima
                atau membatalkan booking.
            </p>

            <div class="actions">

                <form method="POST"
                      onsubmit="return confirm('Yakin ingin menerima booking ini?')">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($_SESSION['csrf_booking']) ?>">

                    <input type="hidden" name="aksi" value="terima">

                    <button type="submit" class="button primary">
                        ✓ Terima Booking
                    </button>

                </form>

                <form method="POST"
                      onsubmit="return confirm('Yakin ingin membatalkan booking ini?')">

                    <input type="hidden" name="csrf_token"
                           value="<?= e($_SESSION['csrf_booking']) ?>">

                    <input type="hidden" name="aksi" value="batalkan">

                    <button type="submit" class="button danger">
                        × Batalkan Booking
                    </button>

                </form>

            </div>

        <?php else: ?>

            <div class="processed-note">
                Booking ini sudah diproses.
                <br><br>
                Status saat ini:
                <strong><?= e(statusLabel($status)) ?></strong>
            </div>

        <?php endif; ?>

        <p class="note">
            SERBIM / BOOKING MANAGEMENT
        </p>

    </section>

</main>

</body>
</html>
