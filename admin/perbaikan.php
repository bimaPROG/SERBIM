
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// 1. AUTH ADMIN
// ==========================================

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'admin'
) {
    header("Location: ../auth/login.php");
    exit;
}

// ==========================================
// 2. HELPER
// ==========================================

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function statusLabel($status) {
    $labels = [
        'diterima' => 'Diterima',
        'sedang_diperiksa' => 'Sedang Diperiksa',
        'menunggu_persetujuan_biaya' => 'Menunggu Persetujuan Biaya',
        'sedang_diperbaiki' => 'Sedang Diperbaiki',
        'selesai' => 'Selesai',
        'diambil_customer' => 'Sudah Diambil'
    ];

    return $labels[$status] ?? $status;
}

function tanggal($value) {
    if (!$value) return '-';
    return date('d/m/Y', strtotime($value));
}

// ==========================================
// 3. IDENTITAS ADMIN
// ==========================================

$stmtAdmin = $pdo->prepare("
    SELECT nama, email, foto_profil
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");

$stmtAdmin->execute([$_SESSION['user_id']]);
$admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    die("Data Admin tidak ditemukan.");
}

$namaAdmin = $admin['nama'];
$emailAdmin = $admin['email'];

$fotoAdmin = !empty($admin['foto_profil'])
    ? '../' . ltrim($admin['foto_profil'], '/')
    : '';

// ==========================================
// 4. CSRF TOKEN
// ==========================================

if (empty($_SESSION['csrf_perbaikan'])) {
    $_SESSION['csrf_perbaikan'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_perbaikan'];

// ==========================================
// 5. STATUS PERBAIKAN
// ==========================================

$statusOptions = [
    'diterima',
    'sedang_diperiksa',
    'menunggu_persetujuan_biaya',
    'sedang_diperbaiki',
    'selesai',
    'diambil_customer'
];

$pesan = '';
$error = '';

// ==========================================
// 6. PROSES UPDATE PERBAIKAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals($csrfToken, $_POST['csrf_token'])
        ) {
            throw new Exception("Token keamanan tidak valid. Muat ulang halaman.");
        }

        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $teknisiId = isset($_POST['teknisi_id']) && $_POST['teknisi_id'] !== ''
            ? (int)$_POST['teknisi_id']
            : null;

        $statusBaru = trim($_POST['status'] ?? '');

        if ($bookingId <= 0) {
            throw new Exception("ID booking tidak valid.");
        }

        if (!in_array($statusBaru, $statusOptions, true)) {
            throw new Exception("Status perbaikan tidak valid.");
        }

        // Pastikan booking memang sudah diterima
        $stmtBooking = $pdo->prepare("
            SELECT id
            FROM bookings
            WHERE id = ?
            AND status NOT IN (
                'menunggu_konfirmasi',
                'dibatalkan'
            )
            LIMIT 1
        ");

        $stmtBooking->execute([$bookingId]);

        if (!$stmtBooking->fetch()) {
            throw new Exception("Booking tidak ditemukan atau belum diterima.");
        }

        // Validasi teknisi
        if ($teknisiId !== null) {

            $stmtTeknisi = $pdo->prepare("
                SELECT t.id
                FROM technicians t
                INNER JOIN users u ON u.id = t.user_id
                WHERE t.id = ?
                AND u.role = 'teknisi'
                AND u.status = 'aktif'
                LIMIT 1
            ");

            $stmtTeknisi->execute([$teknisiId]);

            if (!$stmtTeknisi->fetch()) {
                throw new Exception("Teknisi tidak ditemukan atau sedang nonaktif.");
            }
        }

        // Simpan perubahan
        $stmtUpdate = $pdo->prepare("
            UPDATE bookings
            SET
                teknisi_id = ?,
                status = ?
            WHERE id = ?
            AND status NOT IN (
                'menunggu_konfirmasi',
                'dibatalkan'
            )
        ");

        $stmtUpdate->execute([
            $teknisiId,
            $statusBaru,
            $bookingId
        ]);

        if ($stmtUpdate->rowCount() >= 0) {
            $_SESSION['flash_perbaikan'] =
                "Data perbaikan berhasil diperbarui.";
        }

        header("Location: perbaikan.php");
        exit;

    } catch (Exception $ex) {
        $error = $ex->getMessage();
    } catch (PDOException $ex) {
        $error = "Gagal menyimpan perubahan database: " . $ex->getMessage();
    }
}

// ==========================================
// 7. FLASH MESSAGE
// ==========================================

if (!empty($_SESSION['flash_perbaikan'])) {
    $pesan = $_SESSION['flash_perbaikan'];
    unset($_SESSION['flash_perbaikan']);
}

// ==========================================
// 8. AMBIL DATA TEKNISI AKTIF
// ==========================================

$teknisiList = [];

try {

    $stmtTeknisiList = $pdo->query("
        SELECT
            t.id,
            u.nama,
            t.spesialisasi
        FROM technicians t
        INNER JOIN users u ON u.id = t.user_id
        WHERE
            u.role = 'teknisi'
            AND u.status = 'aktif'
        ORDER BY u.nama ASC
    ");

    $teknisiList = $stmtTeknisiList->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    $error = "Gagal mengambil data teknisi: " . $ex->getMessage();
}

// ==========================================
// 9. PENCARIAN DAN FILTER
// ==========================================

$keyword = trim($_GET['q'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

$where = [
    "b.status NOT IN ('menunggu_konfirmasi', 'dibatalkan')"
];

$params = [];

if ($keyword !== '') {

    $where[] = "(
        b.kode_booking LIKE ?
        OR u.nama LIKE ?
        OR b.merek LIKE ?
        OR b.model LIKE ?
    )";

    $search = "%{$keyword}%";

    $params = array_fill(0, 4, $search);
}

if (in_array($statusFilter, $statusOptions, true)) {
    $where[] = "b.status = ?";
    $params[] = $statusFilter;
}

$whereSQL = "WHERE " . implode(" AND ", $where);

// ==========================================
// 10. STATISTIK
// ==========================================

$total = 0;
$belumDitugaskan = 0;
$sedangDikerjakan = 0;
$selesai = 0;

try {

    $total = (int)$pdo->query("
        SELECT COUNT(*)
        FROM bookings
        WHERE status NOT IN (
            'menunggu_konfirmasi',
            'dibatalkan'
        )
    ")->fetchColumn();

    $belumDitugaskan = (int)$pdo->query("
        SELECT COUNT(*)
        FROM bookings
        WHERE
            status NOT IN (
                'menunggu_konfirmasi',
                'dibatalkan'
            )
            AND teknisi_id IS NULL
    ")->fetchColumn();

    $sedangDikerjakan = (int)$pdo->query("
        SELECT COUNT(*)
        FROM bookings
        WHERE status IN (
            'diterima',
            'sedang_diperiksa',
            'menunggu_persetujuan_biaya',
            'sedang_diperbaiki'
        )
    ")->fetchColumn();

    $selesai = (int)$pdo->query("
        SELECT COUNT(*)
        FROM bookings
        WHERE status IN (
            'selesai',
            'diambil_customer'
        )
    ")->fetchColumn();

} catch (PDOException $ex) {
    $error = "Gagal mengambil statistik: " . $ex->getMessage();
}

// ==========================================
// 11. AMBIL DATA PERBAIKAN
// ==========================================

$bookings = [];

try {

    $sql = "
        SELECT
            b.id,
            b.kode_booking,
            b.jenis_perangkat,
            b.merek,
            b.model,
            b.deskripsi_kerusakan,
            b.tanggal_kunjungan,
            b.status,
            b.teknisi_id,
            b.created_at,

            u.nama AS nama_customer,
            u.email AS email_customer,
            u.no_hp AS hp_customer,

            techUser.nama AS nama_teknisi,
            t.spesialisasi AS spesialisasi_teknisi

        FROM bookings b

        LEFT JOIN users u
            ON u.id = b.customer_id

        LEFT JOIN technicians t
            ON t.id = b.teknisi_id

        LEFT JOIN users techUser
            ON techUser.id = t.user_id

        $whereSQL

        ORDER BY
            b.updated_at DESC,
            b.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {
    $error = "Gagal mengambil data perbaikan: " . $ex->getMessage();
}

?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Repair Management — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

:root {
    --dark: #111318;
    --paper: #F2F0EA;
    --lime: #E5FF45;
    --grey: #85868C;
    --line: rgba(17,19,24,.10);
    --glass: rgba(255,255,255,.68);
    --display: 'Space Grotesk', sans-serif;
    --body: 'Inter', sans-serif;
    --mono: 'DM Mono', monospace;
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
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.13), transparent 35%),
        var(--paper);
    color: var(--dark);
    font-family: var(--body);
}

a {
    color: inherit;
    text-decoration: none;
}

button, input, select {
    font: inherit;
}

/* NAVBAR */

.navbar-wrap {
    position: sticky;
    top: 0;
    z-index: 100;
    padding: 15px 30px;
}

.navbar {
    max-width: 1550px;
    min-height: 70px;
    margin: auto;
    padding: 0 19px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;

    background: rgba(255,255,255,.66);
    backdrop-filter: blur(24px) saturate(180%);
    -webkit-backdrop-filter: blur(24px) saturate(180%);

    border: 1px solid rgba(255,255,255,.85);
    border-radius: 20px;

    box-shadow:
        0 8px 35px rgba(30,35,20,.07),
        inset 0 1px 0 rgba(255,255,255,.9);
}

.brand {
    flex-shrink: 0;
}

.logo {
    font: 700 27px var(--display);
    letter-spacing: -1.7px;
}

.logo span {
    color: #9baa27;
}

.brand-caption {
    margin-top: 2px;
    font: 8px var(--mono);
    letter-spacing: 1px;
    color: var(--grey);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.nav-links a {
    padding: 11px 15px;
    border-radius: 12px;
    color: #73767d;
    font-size: 11px;
    font-weight: 600;
    transition: .25s ease;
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
    flex-shrink: 0;
}

.admin-info {
    display: flex;
    align-items: center;
    gap: 9px;
}

.admin-avatar,
.avatar-fallback {
    width: 36px;
    height: 36px;
    border-radius: 50%;
}

.admin-avatar {
    object-fit: cover;
    background: #deded4;
    border: 2px solid white;
}

.avatar-fallback {
    display: grid;
    place-items: center;
    background: var(--dark);
    color: var(--lime);
    font-weight: 700;
}

.admin-name {
    font-size: 11px;
    font-weight: 700;
}

.admin-role {
    margin-top: 3px;
    font: 8px var(--mono);
    color: var(--grey);
}

.logout {
    padding: 10px 14px;
    border: 1px solid var(--line);
    border-radius: 12px;
    font-size: 10px;
    font-weight: 600;
    transition: .2s;
}

.logout:hover {
    background: var(--dark);
    color: var(--lime);
}

/* MAIN */

.container {
    width: min(1450px, calc(100% - 60px));
    margin: 0 auto;
    padding: 42px 0 60px;
}

.heading {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 32px;
}

.eyebrow {
    font: 10px var(--mono);
    letter-spacing: 2px;
    color: #92949a;
}

.heading h1 {
    margin-top: 13px;
    font: 700 clamp(37px, 5vw, 59px)/1.05 var(--display);
    letter-spacing: -3px;
}

.heading h1 span {
    color: #a1a394;
}

.description {
    max-width: 520px;
    margin-top: 12px;
    color: #777b82;
    font-size: 12px;
    line-height: 1.8;
}

.date-chip {
    padding: 12px 16px;
    border: 1px solid var(--line);
    border-radius: 30px;
    color: #777b82;
    font: 9px var(--mono);
    white-space: nowrap;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 27px;
}

.stat {
    min-height: 145px;
    padding: 22px;
    background: var(--glass);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    border: 1px solid rgba(255,255,255,.9);
    border-radius: 18px;
    box-shadow: 0 7px 25px rgba(30,35,20,.035);
    transition: .25s ease;
}

.stat:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 30px rgba(30,35,20,.08);
}

.stat-label {
    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: 1px;
}

.stat-number {
    margin-top: 16px;
    font: 700 37px var(--display);
    letter-spacing: -1px;
}

.stat:first-child .stat-number {
    color: #8b982c;
}

.stat-note {
    margin-top: 4px;
    color: #999ba0;
    font-size: 10px;
}

/* PANEL */

.panel {
    overflow: hidden;
    background: var(--glass);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
    border: 1px solid rgba(255,255,255,.9);
    border-radius: 20px;
    box-shadow: 0 8px 30px rgba(30,35,20,.045);
}

.panel-header {
    padding: 23px 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
    border-bottom: 1px solid var(--line);
}

.panel-title h2 {
    font: 600 19px var(--display);
    letter-spacing: -.5px;
}

.panel-title p {
    margin-top: 5px;
    color: var(--grey);
    font-size: 10px;
}

.filters {
    display: flex;
    align-items: center;
    gap: 8px;
}

.filters input,
.filters select {
    min-height: 41px;
    padding: 0 13px;
    background: rgba(255,255,255,.8);
    color: var(--dark);
    border: 1px solid var(--line);
    border-radius: 11px;
    outline: none;
    font-size: 10px;
}

.filters input {
    width: 220px;
}

.filters input:focus,
.filters select:focus {
    border-color: #a7b83a;
    box-shadow: 0 0 0 3px rgba(229,255,69,.2);
}

.search-button {
    min-height: 41px;
    padding: 0 18px;
    border: 0;
    border-radius: 11px;
    background: var(--dark);
    color: var(--lime);
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.search-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(17,19,24,.15);
}

.reset-link {
    color: var(--grey);
    font-size: 10px;
    padding: 10px 5px;
}

/* TABLE */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 1250px;
    border-collapse: collapse;
}

thead {
    background: rgba(17,19,24,.035);
}

th {
    padding: 16px 17px;
    text-align: left;
    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: 1px;
    white-space: nowrap;
}

td {
    padding: 17px;
    border-top: 1px solid rgba(17,19,24,.065);
    font-size: 11px;
    vertical-align: middle;
}

tbody tr {
    transition: background .2s;
}

tbody tr:hover {
    background: rgba(255,255,255,.65);
}

.booking-code {
    color: #7f8b25;
    font: 11px var(--mono);
    font-weight: 500;
}

.customer-name {
    font-weight: 700;
    color: var(--dark);
    margin-bottom: 5px;
}

.muted {
    color: var(--grey);
    font-size: 10px;
    line-height: 1.6;
}

.device-name {
    font-weight: 600;
    color: var(--dark);
}

.device-type {
    margin-top: 4px;
    color: var(--grey);
    font-size: 9px;
}

.problem {
    max-width: 190px;
    color: #777b82;
    line-height: 1.6;
    overflow-wrap: anywhere;
}

.status {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 30px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
    background: #e9e9e6;
    color: #62646a;
}

.status.diterima,
.status.sedang_diperiksa {
    color: #376b9a;
    background: #e0efff;
}

.status.menunggu_persetujuan_biaya {
    color: #8057a1;
    background: #f0e5ff;
}

.status.sedang_diperbaiki {
    color: #277b69;
    background: #dcf4eb;
}

.status.selesai,
.status.diambil_customer {
    color: #3d7540;
    background: #e2f2df;
}

/* FORM ACTION */

.action-form {
    display: flex;
    flex-direction: column;
    gap: 8px;
    min-width: 190px;
}

.action-form select {
    width: 100%;
    min-height: 36px;
    padding: 0 10px;
    border: 1px solid var(--line);
    border-radius: 9px;
    background: rgba(255,255,255,.85);
    color: var(--dark);
    font-size: 10px;
    outline: none;
}

.action-form select:focus {
    border-color: #a7b83a;
    box-shadow: 0 0 0 3px rgba(229,255,69,.2);
}

.save-button {
    min-height: 36px;
    width: 100%;
    border: 0;
    border-radius: 9px;
    background: var(--dark);
    color: var(--lime);
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.save-button:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 12px rgba(17,19,24,.13);
}

.no-technician {
    color: #a16e26;
    font-size: 9px;
    font-weight: 600;
}

.alert {
    margin: 20px 25px 0;
    padding: 14px 17px;
    border-radius: 12px;
    font-size: 11px;
    line-height: 1.6;
}

.alert.success {
    background: #e2f2df;
    color: #3d7540;
}

.alert.error {
    background: #ffe7e7;
    color: #9c3535;
    overflow-wrap: anywhere;
}

.empty {
    padding: 65px 20px;
    text-align: center;
    color: var(--grey);
    font-size: 12px;
}

.panel-footer {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 15px 22px;
    border-top: 1px solid var(--line);
    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: .5px;
}

.footer {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    margin-top: 35px;
    padding-top: 18px;
    border-top: 1px solid var(--line);
    color: #92949a;
    font: 9px var(--mono);
    letter-spacing: 1px;
}

:focus-visible {
    outline: 3px solid rgba(150,165,45,.65);
    outline-offset: 3px;
}

/* TRANSITION */

body {
    animation: pageEnter .55s cubic-bezier(.22, 1, .36, 1) both;
}

@keyframes pageEnter {
    from {
        opacity: 0;
        transform: translateY(9px);
        filter: blur(3px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
        filter: blur(0);
    }
}

.navbar,
.nav-links a,
.logout {
    transition:
        background .35s ease,
        color .35s ease,
        border-color .35s ease,
        box-shadow .35s ease,
        transform .35s cubic-bezier(.22, 1, .36, 1);
}

#page-transition {
    position: fixed;
    inset: 0;
    z-index: 9999;
    pointer-events: none;
    background: var(--paper);
    opacity: 0;
    transition: opacity .3s ease;
}

#page-transition.active {
    opacity: 1;
}

/* RESPONSIVE */

@media(max-width: 1050px) {
    .navbar-wrap {
        padding: 12px 18px;
    }

    .navbar {
        gap: 10px;
    }

    .nav-links a {
        padding: 10px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .container {
        width: calc(100% - 40px);
    }
}

@media(max-width: 720px) {
    .navbar-wrap {
        padding: 10px;
    }

    .navbar {
        padding: 13px;
        flex-wrap: wrap;
        border-radius: 16px;
    }

    .brand-caption,
    .admin-info,
    .logout {
        display: none;
    }

    .nav-links {
        order: 3;
        width: 100%;
        overflow-x: auto;
        padding-top: 9px;
        border-top: 1px solid var(--line);
    }

    .nav-links a {
        flex-shrink: 0;
        white-space: nowrap;
    }

    .container {
        width: calc(100% - 28px);
        padding-top: 28px;
    }

    .heading {
        align-items: flex-start;
        flex-direction: column;
        margin-bottom: 24px;
    }

    .heading h1 {
        font-size: 42px;
        letter-spacing: -2px;
    }

    .stats {
        gap: 9px;
    }

    .stat {
        min-height: 120px;
        padding: 16px;
        border-radius: 14px;
    }

    .stat-number {
        font-size: 30px;
    }

    .panel-header {
        align-items: flex-start;
        flex-direction: column;
        padding: 19px;
    }

    .filters {
        width: 100%;
        flex-direction: column;
        align-items: stretch;
    }

    .filters input,
    .filters select,
    .search-button {
        width: 100%;
    }

    .panel-footer,
    .footer {
        font-size: 8px;
    }
}

@media(prefers-reduced-motion: reduce) {
    body {
        animation: none;
    }

    *, *::before, *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}

</style>
</head>

<body>

<div id="page-transition"></div>

<!-- NAVBAR -->

<div class="navbar-wrap">

    <header class="navbar">

        <a href="dashboard.php" class="brand">
            <div class="logo">SERBIM<span>.</span></div>
            <div class="brand-caption">YOUR DEVICE, OUR EXPERTISE.</div>
        </a>

        <nav class="nav-links">
            <a href="dashboard.php">Overview</a>
            <a href="booking.php">Booking</a>
            <a href="teknisi.php">Technicians</a>
            <a href="perbaikan.php" class="active">Repairs</a>
            <a href="laporan.php">Reports</a>
        </nav>

        <div class="nav-right">

            <div class="admin-info">

                <?php if ($fotoAdmin): ?>

                    <img
                        class="admin-avatar"
                        src="<?= e($fotoAdmin) ?>"
                        alt="Foto Admin"
                    >

                <?php else: ?>

                    <div class="avatar-fallback">
                        <?= e(strtoupper(substr($namaAdmin, 0, 1))) ?>
                    </div>

                <?php endif; ?>

                <div>
                    <div class="admin-name"><?= e($namaAdmin) ?></div>
                    <div class="admin-role">ADMINISTRATOR</div>
                </div>

            </div>

            <a href="../auth/logout.php" class="logout">Logout ↗</a>

        </div>

    </header>

</div>

<!-- MAIN -->

<main class="container">

    <section class="heading">

        <div>

            <div class="eyebrow">
                SERBIM WORKSPACE / REPAIR MANAGEMENT
            </div>

            <h1>Repairs<span>.</span></h1>

            <p class="description">
                Kelola proses perbaikan perangkat pelanggan.
                Tentukan teknisi yang bertanggung jawab dan pantau
                perkembangan setiap pekerjaan servis.
            </p>

        </div>

        <div class="date-chip">
            <?= strtoupper(date('l, d F Y')) ?>
        </div>

    </section>

    <!-- STATISTICS -->

    <section class="stats">

        <div class="stat">
            <div class="stat-label">TOTAL PERBAIKAN</div>
            <div class="stat-number"><?= $total ?></div>
            <div class="stat-note">Booking yang sudah diterima</div>
        </div>

        <div class="stat">
            <div class="stat-label">BELUM DITUGASKAN</div>
            <div class="stat-number"><?= $belumDitugaskan ?></div>
            <div class="stat-note">Menunggu penentuan teknisi</div>
        </div>

        <div class="stat">
            <div class="stat-label">SEDANG DIPROSES</div>
            <div class="stat-number"><?= $sedangDikerjakan ?></div>
            <div class="stat-note">Dalam tahap pengerjaan</div>
        </div>

        <div class="stat">
            <div class="stat-label">SELESAI</div>
            <div class="stat-number"><?= $selesai ?></div>
            <div class="stat-note">Servis selesai atau diambil</div>
        </div>

    </section>

    <!-- REPAIR TABLE -->

    <section class="panel">

        <div class="panel-header">

            <div class="panel-title">
                <h2>Daftar Pekerjaan Perbaikan</h2>
                <p>Atur teknisi dan status pengerjaan setiap booking.</p>
            </div>

            <form method="GET" class="filters">

                <input
                    type="search"
                    name="q"
                    placeholder="Cari kode / customer..."
                    value="<?= e($keyword) ?>"
                >

                <select name="status">

                    <option value="">Semua Status</option>

                    <?php foreach ($statusOptions as $option): ?>

                        <option
                            value="<?= e($option) ?>"
                            <?= $statusFilter === $option ? 'selected' : '' ?>
                        >
                            <?= e(statusLabel($option)) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit" class="search-button">
                    Cari
                </button>

                <?php if ($keyword !== '' || $statusFilter !== ''): ?>
                    <a href="perbaikan.php" class="reset-link">
                        Reset
                    </a>
                <?php endif; ?>

            </form>

        </div>

        <?php if ($pesan): ?>

            <div class="alert success">
                <?= e($pesan) ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="alert error">
                <?= e($error) ?>
            </div>

        <?php endif; ?>

        <?php if (empty($bookings)): ?>

            <div class="empty">
                Belum ada pekerjaan perbaikan yang ditemukan.
            </div>

        <?php else: ?>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>KODE BOOKING</th>
                            <th>CUSTOMER</th>
                            <th>PERANGKAT</th>
                            <th>KELUHAN</th>
                            <th>TEKNISI</th>
                            <th>STATUS</th>
                            <th>KELOLA PERBAIKAN</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php foreach ($bookings as $booking): ?>

                        <tr>

                            <td>
                                <div class="booking-code">
                                    <?= e($booking['kode_booking']) ?>
                                </div>

                                <div class="muted">
                                    <?= tanggal($booking['created_at']) ?>
                                </div>
                            </td>

                            <td>

                                <div class="customer-name">
                                    <?= e($booking['nama_customer'] ?? 'Customer') ?>
                                </div>

                                <div class="muted">
                                    <?= e($booking['email_customer'] ?? '-') ?>
                                </div>

                                <div class="muted">
                                    <?= e($booking['hp_customer'] ?? '-') ?>
                                </div>

                            </td>

                            <td>

                                <div class="device-name">
                                    <?= e($booking['jenis_perangkat']) ?>
                                </div>

                                <div class="device-type">
                                    <?= e($booking['merek']) ?>
                                    <?= e($booking['model'] ?? '') ?>
                                </div>

                            </td>

                            <td>
                                <div class="problem">
                                    <?= e($booking['deskripsi_kerusakan']) ?>
                                </div>
                            </td>

                            <td>

                                <?php if (!empty($booking['nama_teknisi'])): ?>

                                    <div class="customer-name">
                                        <?= e($booking['nama_teknisi']) ?>
                                    </div>

                                    <div class="muted">
                                        <?= e($booking['spesialisasi_teknisi'] ?? '-') ?>
                                    </div>

                                <?php else: ?>

                                    <span class="no-technician">
                                        Belum ditugaskan
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <span class="status <?= e($booking['status']) ?>">
                                    <?= e(statusLabel($booking['status'])) ?>
                                </span>

                            </td>

                            <td>

                                <form method="POST" class="action-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= e($csrfToken) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="booking_id"
                                        value="<?= (int)$booking['id'] ?>"
                                    >

                                    <select name="teknisi_id">

                                        <option value="">
                                            -- Pilih Teknisi --
                                        </option>

                                        <?php foreach ($teknisiList as $teknisi): ?>

                                            <option
                                                value="<?= (int)$teknisi['id'] ?>"
                                                <?= (int)$booking['teknisi_id'] === (int)$teknisi['id'] ? 'selected' : '' ?>
                                            >
                                                <?= e($teknisi['nama']) ?>
                                                - <?= e($teknisi['spesialisasi']) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <select name="status">

                                        <?php foreach ($statusOptions as $option): ?>

                                            <option
                                                value="<?= e($option) ?>"
                                                <?= $booking['status'] === $option ? 'selected' : '' ?>
                                            >
                                                <?= e(statusLabel($option)) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="submit"
                                        class="save-button"
                                    >
                                        Simpan Perubahan
                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <div class="panel-footer">

            <span>SERBIM / REPAIR DATABASE</span>

            <span>
                <?= count($bookings) ?> DATA DITAMPILKAN
            </span>

        </div>

    </section>

    <footer class="footer">

        <span>© 2026 SERBIM SYSTEM</span>

        <span>YOUR DEVICE, OUR EXPERTISE.</span>

    </footer>

</main>

<script>

document.addEventListener('DOMContentLoaded', () => {

    const overlay = document.getElementById('page-transition');

    if (!overlay) return;

    document.querySelectorAll('a[href]').forEach(link => {

        link.addEventListener('click', event => {

            const url = new URL(link.href, window.location.href);

            if (
                event.ctrlKey ||
                event.metaKey ||
                event.shiftKey ||
                event.altKey ||
                event.button !== 0 ||
                (link.target !== '' && link.target !== '_self') ||
                link.hasAttribute('download') ||
                url.origin !== window.location.origin ||
                (
                    url.pathname === window.location.pathname &&
                    url.search === window.location.search
                )
            ) {
                return;
            }

            event.preventDefault();

            overlay.classList.add('active');

            setTimeout(() => {
                window.location.href = link.href;
            }, 250);

        });

    });

});

</script>

</body>
</html>
