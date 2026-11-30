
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

$stmt = $pdo->prepare("
    SELECT nama, email, foto_profil, id_card_completed
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

if (!$admin) {
    die("Data Admin tidak ditemukan.");
}

if (
    empty($admin['foto_profil']) ||
    (int)$admin['id_card_completed'] !== 1
) {
    header("Location: ../auth/upload_foto.php");
    exit;
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function tanggalIndonesia($tanggal) {
    if (!$tanggal) return '-';

    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int)date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}

function statusBooking($status) {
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

    return $labels[$status] ?? ucfirst($status);
}

$nama = $admin['nama'];
$email = $admin['email'];
$foto = "../" . ltrim($admin['foto_profil'], '/');

$jam = (int)date('H');

if ($jam >= 5 && $jam < 11) {
    $sapaan = "Good morning";
} elseif ($jam >= 11 && $jam < 18) {
    $sapaan = "Good afternoon";
} else {
    $sapaan = "Good evening";
}

$hari = [
    'Sunday' => 'MINGGU',
    'Monday' => 'SENIN',
    'Tuesday' => 'SELASA',
    'Wednesday' => 'RABU',
    'Thursday' => 'KAMIS',
    'Friday' => 'JUMAT',
    'Saturday' => 'SABTU'
];

$hariIni = $hari[date('l')] ?? 'HARI INI';

try {
    $totalBooking = (int)$pdo->query("
        SELECT COUNT(*) FROM bookings
    ")->fetchColumn();

    $bookingMenunggu = (int)$pdo->query("
        SELECT COUNT(*) FROM bookings
        WHERE status = 'menunggu_konfirmasi'
    ")->fetchColumn();

    $totalSelesai = (int)$pdo->query("
        SELECT COUNT(*) FROM bookings
        WHERE status = 'selesai'
    ")->fetchColumn();

    $totalTeknisi = (int)$pdo->query("
        SELECT COUNT(*) FROM users
        WHERE role = 'teknisi' AND status = 'aktif'
    ")->fetchColumn();

    $stmt = $pdo->query("
        SELECT
            b.id,
            b.kode_booking,
            b.jenis_perangkat,
            b.merek,
            b.model,
            b.tanggal_kunjungan,
            b.waktu_kunjungan,
            b.status,
            b.created_at,
            u.nama AS nama_customer
        FROM bookings b
        LEFT JOIN users u ON u.id = b.customer_id
        ORDER BY b.created_at DESC, b.id DESC
        LIMIT 5
    ");

    $bookingTerbaru = $stmt->fetchAll();
    $databaseError = false;

} catch (PDOException $err) {
    $databaseError = true;
    $errorDatabase = $err->getMessage();

    $totalBooking = 0;
    $bookingMenunggu = 0;
    $totalSelesai = 0;
    $totalTeknisi = 0;
    $bookingTerbaru = [];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>SERBIM — Admin Workspace</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --dark: #111318;
    --dark-soft: #20232b;
    --lime: #E5FF45;
    --paper: #F2F0EA;
    --white: #FFFFFF;
    --grey: #85868C;
    --line: rgba(255,255,255,.55);

    --glass: rgba(255,255,255,.48);
    --glass-strong: rgba(255,255,255,.68);
    --glass-border: rgba(255,255,255,.72);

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
    scroll-padding-top: 120px;
}

body {
    min-height: 100vh;
    color: var(--dark);
    font-family: var(--body);

    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.18), transparent 32%),
        radial-gradient(ellipse at 90% 20%, rgba(160,184,255,.20), transparent 35%),
        linear-gradient(135deg, #f5f4ef, #e9e8e2 55%, #f5f4ef);

    background-attachment: fixed;
}

a {
    color: inherit;
    text-decoration: none;
}

button {
    font: inherit;
}

::selection {
    background: var(--lime);
    color: var(--dark);
}

/* NAVBAR LIQUID GLASS */

.nav-shell {
    position: sticky;
    top: 14px;
    z-index: 100;

    width: min(1440px, calc(100% - 48px));
    margin: 14px auto 0;
}

.navbar {
    min-height: 76px;
    padding: 12px 18px 12px 24px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;

    border: 1px solid var(--glass-border);
    border-radius: 24px;

    background: rgba(255,255,255,.48);
    backdrop-filter: blur(28px) saturate(180%);
    -webkit-backdrop-filter: blur(28px) saturate(180%);

    box-shadow:
        0 12px 40px rgba(30,35,45,.08),
        inset 0 1px 0 rgba(255,255,255,.9),
        inset 0 -1px 0 rgba(255,255,255,.25);
}

.brand {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-shrink: 0;
}

.brand-mark {
    width: 43px;
    height: 43px;

    display: grid;
    place-items: center;

    border-radius: 15px;
    background: var(--dark);
    color: var(--lime);

    font: 700 17px var(--display);
    letter-spacing: -1px;

    box-shadow: 0 5px 14px rgba(17,19,24,.15);
}

.brand-name {
    font: 700 22px var(--display);
    letter-spacing: -1.3px;
}

.brand-caption {
    margin-top: 3px;
    color: var(--grey);
    font: 8px var(--mono);
    letter-spacing: .8px;
}

.nav-links {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
}

.nav-links a {
    padding: 12px 15px;
    border-radius: 15px;

    color: #646873;
    font-size: 11px;
    font-weight: 600;

    transition: .25s ease;
}

.nav-links a:hover {
    background: rgba(255,255,255,.75);
    color: var(--dark);
}

.nav-links a.active {
    color: var(--dark);
    background: rgba(229,255,69,.68);
    box-shadow: inset 0 0 0 1px rgba(255,255,255,.5);
}

.nav-user {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.nav-user img {
    width: 39px;
    height: 39px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid rgba(255,255,255,.9);
    box-shadow: 0 2px 10px rgba(0,0,0,.1);
}

.nav-user-name {
    font-size: 11px;
    font-weight: 700;
    max-width: 105px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.nav-user-role {
    margin-top: 3px;
    color: var(--grey);
    font: 8px var(--mono);
}

.logout {
    padding: 11px 14px;
    border-radius: 14px;

    color: #777b83;
    background: rgba(255,255,255,.55);
    border: 1px solid rgba(255,255,255,.8);

    font-size: 10px;
    font-weight: 700;

    transition: .25s;
}

.logout:hover {
    color: white;
    background: var(--dark);
}

/* MAIN CONTENT */

.content {
    width: min(1320px, calc(100% - 64px));
    margin: 0 auto;
    padding: 58px 0 35px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 25px;
}

.eyebrow {
    color: #888c76;
    font: 10px var(--mono);
    letter-spacing: 2px;
}

.heading h1 {
    margin-top: 15px;
    font: 700 clamp(42px, 5vw, 70px)/1.02 var(--display);
    letter-spacing: -4px;
}

.heading h1 span {
    color: #999b91;
}

.heading-description {
    max-width: 480px;
    margin-top: 15px;

    color: #777b82;
    font-size: 12px;
    line-height: 1.9;
}

.system-status {
    flex-shrink: 0;
    padding: 12px 16px;

    border: 1px solid rgba(255,255,255,.8);
    border-radius: 30px;

    background: rgba(255,255,255,.48);
    backdrop-filter: blur(15px);

    font: 9px var(--mono);
    letter-spacing: .5px;
}

.status-dot {
    display: inline-block;
    width: 7px;
    height: 7px;
    margin-right: 8px;
    border-radius: 50%;
    background: #75a94b;
    box-shadow: 0 0 0 4px rgba(117,169,75,.12);
}

/* GLASS CARD */

.glass-card {
    border: 1px solid var(--glass-border);
    background: var(--glass);
    backdrop-filter: blur(22px) saturate(160%);
    -webkit-backdrop-filter: blur(22px) saturate(160%);

    box-shadow:
        0 12px 35px rgba(35,40,50,.055),
        inset 0 1px 0 rgba(255,255,255,.85);

    border-radius: 24px;
}

/* 3D IDENTITY CARD */

.identity-section {
    position: relative;
    overflow: hidden;

    margin-top: 35px;
    min-height: 440px;

    border: 1px solid rgba(255,255,255,.85);
    border-radius: 26px;

    background:
        radial-gradient(circle at 50% 25%, rgba(255,255,255,.96), transparent 55%),
        linear-gradient(135deg, rgba(255,255,255,.65), rgba(220,222,214,.58));

    box-shadow:
        0 18px 50px rgba(30,35,45,.07),
        inset 0 1px 0 white;
}

.identity-top {
    position: absolute;
    z-index: 2;
    top: 22px;
    left: 25px;
    right: 25px;

    display: flex;
    justify-content: space-between;
    pointer-events: none;
}

.identity-label,
.identity-hint {
    color: #85868c;
    font: 9px var(--mono);
    letter-spacing: 1.5px;
}

.lanyard-stage {
    position: relative;
    width: 100%;
    height: 440px;
    cursor: grab;
    touch-action: pan-y;
}

.lanyard-stage:active {
    cursor: grabbing;
}

#idCardCanvas {
    display: block;
    width: 100%;
    height: 100%;
    outline: none;
}

.identity-bottom {
    position: absolute;
    z-index: 2;
    bottom: 18px;
    left: 25px;
    right: 25px;

    display: flex;
    justify-content: space-between;

    color: #85868c;
    font: 8px var(--mono);
    letter-spacing: 1px;
    pointer-events: none;
}

/* SECTION */

.section-heading {
    margin: 44px 0 18px;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
}

.section-heading h2 {
    font: 600 22px var(--display);
    letter-spacing: -.8px;
}

.section-heading span {
    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: 1px;
}

/* STATISTICS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
}

.stat {
    position: relative;
    overflow: hidden;
    min-height: 155px;
    padding: 23px;

    transition: .3s ease;
}

.stat::after {
    content: "";
    position: absolute;
    width: 110px;
    height: 110px;
    right: -40px;
    bottom: -55px;
    border-radius: 50%;
    background: rgba(229,255,69,.16);
    filter: blur(2px);
}

.stat:hover {
    transform: translateY(-5px);
    background: var(--glass-strong);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.stat-label {
    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: .8px;
}

.stat-icon {
    width: 34px;
    height: 34px;

    display: grid;
    place-items: center;

    border-radius: 12px;
    background: rgba(255,255,255,.72);
    border: 1px solid white;

    color: #555c37;
    font-size: 15px;
}

.stat-value {
    margin-top: 17px;
    font: 700 38px var(--display);
    letter-spacing: -1.5px;
}

.stat-note {
    margin-top: 4px;
    color: #999b9e;
    font-size: 10px;
}

/* BOOKING TABLE */

.booking-panel {
    overflow: hidden;
}

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 720px;
    border-collapse: collapse;
}

thead {
    background: rgba(255,255,255,.28);
}

th {
    padding: 17px 19px;
    text-align: left;

    color: var(--grey);
    font: 9px var(--mono);
    letter-spacing: 1px;
    white-space: nowrap;
}

td {
    padding: 18px 19px;
    border-top: 1px solid rgba(255,255,255,.65);

    color: #555962;
    font-size: 11px;
}

.booking-code {
    color: var(--dark);
    font-weight: 700;
}

.customer-name {
    color: var(--dark);
    font-weight: 600;
}

.device-name {
    color: var(--dark);
    font-weight: 600;
}

.device-type {
    margin-top: 4px;
    color: var(--grey);
    font-size: 9px;
}

.booking-date {
    white-space: nowrap;
}

.status-badge {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 30px;
    font-size: 9px;
    font-weight: 600;
    white-space: nowrap;
}

.status-menunggu_konfirmasi {
    color: #97691d;
    background: rgba(255,241,213,.85);
}

.status-diterima,
.status-sedang_diperiksa {
    color: #376b9a;
    background: rgba(224,239,255,.85);
}

.status-menunggu_persetujuan_biaya {
    color: #8057a1;
    background: rgba(240,229,255,.85);
}

.status-sedang_diperbaiki {
    color: #277b69;
    background: rgba(220,244,235,.85);
}

.status-selesai,
.status-diambil_customer {
    color: #3d7540;
    background: rgba(226,242,223,.9);
}

.status-dibatalkan {
    color: #a13d3d;
    background: rgba(255,227,227,.9);
}

.empty-state {
    padding: 50px 20px;
    text-align: center;
}

.empty-state strong {
    display: block;
    font: 600 16px var(--display);
}

.empty-state p {
    margin-top: 8px;
    color: var(--grey);
    font-size: 11px;
}

.panel-footer {
    padding: 16px 19px;
    border-top: 1px solid rgba(255,255,255,.65);

    display: flex;
    justify-content: space-between;
    gap: 10px;

    color: var(--grey);
    font: 8px var(--mono);
    letter-spacing: .5px;
}

/* QUICK ACCESS */

.modules {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
}

.module {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;

    padding: 23px;
    transition: .3s ease;
}

.module:hover {
    transform: translateY(-4px);
    background: var(--glass-strong);
}

.module-info h3 {
    font: 600 15px var(--display);
}

.module-info p {
    margin-top: 6px;
    color: var(--grey);
    font-size: 10px;
}

.module-arrow {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;

    border-radius: 50%;
    background: rgba(229,255,69,.6);
    font-size: 17px;
}

/* FOOTER */

.footer {
    display: flex;
    justify-content: space-between;
    gap: 15px;

    margin-top: 45px;
    padding-top: 20px;
    border-top: 1px solid rgba(255,255,255,.65);

    color: #92949a;
    font: 8px var(--mono);
    letter-spacing: 1px;
}

/* ERROR */

.database-error {
    margin-bottom: 20px;
    padding: 16px;
    border-radius: 15px;

    background: rgba(255,225,225,.8);
    border: 1px solid rgba(220,150,150,.6);
    color: #9c3535;

    font-size: 12px;
    line-height: 1.7;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .navbar {
        flex-wrap: wrap;
    }

    .nav-links {
        order: 3;
        width: 100%;
        justify-content: flex-start;
        overflow-x: auto;
        padding-top: 5px;
    }

    .nav-links a {
        flex-shrink: 0;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .nav-shell {
        top: 7px;
        width: calc(100% - 20px);
        margin-top: 7px;
    }

    .navbar {
        padding: 12px;
        border-radius: 20px;
        gap: 10px;
    }

    .brand-mark {
        width: 37px;
        height: 37px;
        border-radius: 12px;
    }

    .brand-name {
        font-size: 19px;
    }

    .brand-caption {
        font-size: 7px;
    }

    .nav-user {
        margin-left: auto;
    }

    .nav-user img {
        width: 34px;
        height: 34px;
    }

    .nav-user-name {
        max-width: 75px;
    }

    .logout {
        padding: 9px 10px;
        font-size: 9px;
    }

    .nav-links {
        gap: 3px;
    }

    .nav-links a {
        padding: 10px 12px;
        font-size: 10px;
    }

    .content {
        width: calc(100% - 30px);
        padding-top: 40px;
    }

    .heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .heading h1 {
        font-size: 45px;
        letter-spacing: -2.5px;
    }

    .system-status {
        padding: 10px 13px;
    }

    .identity-section,
    .lanyard-stage {
        min-height: 390px;
        height: 390px;
    }

    .identity-hint {
        display: none;
    }

    .identity-bottom {
        font-size: 7px;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
        gap: 9px;
    }

    .stat {
        min-height: 135px;
        padding: 15px;
        border-radius: 19px;
    }

    .stat-label {
        font-size: 8px;
    }

    .stat-value {
        font-size: 31px;
    }

    .stat-note {
        font-size: 9px;
    }

    .modules {
        grid-template-columns: 1fr;
    }

    .section-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .footer {
        flex-direction: column;
    }
}

@media(max-width: 370px) {
    .nav-user-name,
    .nav-user-role {
        display: none;
    }

    .stats {
        grid-template-columns: 1fr;
    }
}

@media(prefers-reduced-motion: reduce) {
    *,
    *::before,
    *::after {
        scroll-behavior: auto !important;
        transition-duration: .01ms !important;
        animation-duration: .01ms !important;
    }
}

/* =====================================
   SERBIM — SMOOTH PAGE TRANSITIONS
===================================== */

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

/* Navbar */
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

/* Cards */
.stat,
.panel,
.module {
    transition:
        transform .4s cubic-bezier(.22, 1, .36, 1),
        box-shadow .4s ease,
        background .4s ease;
}

/* Links */
a {
    -webkit-tap-highlight-color: transparent;
}

/* Button interaction */
button:active,
.logout:active {
    transform: scale(.97);
}

/* Page transition overlay */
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

/* Accessibility */
@media (prefers-reduced-motion: reduce) {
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
<!-- TOP LIQUID GLASS NAVIGATION -->
<div class="nav-shell">
    <header class="navbar">

        <a href="dashboard.php" class="brand">
            <div class="brand-mark">S.</div>
            <div>
                <div class="brand-name">SERBIM.</div>
                <div class="brand-caption">YOUR DEVICE, OUR EXPERTISE.</div>
            </div>
        </a>

       <nav class="nav-links">
    <a href="dashboard.php" class="active">Overview</a>
    <a href="booking.php">Booking</a>
    <a href="teknisi.php">Technicians</a>
    <a href="perbaikan.php">Repairs</a>
    <a href="laporan.php">Reports</a>
</nav>

        <div class="nav-user">
            <img src="<?= e($foto) ?>" alt="Foto Admin">

            <div>
                <div class="nav-user-name"><?= e($nama) ?></div>
                <div class="nav-user-role">SYSTEM ADMIN</div>
            </div>

            <a href="../auth/logout.php" class="logout">Logout ↗</a>
        </div>

    </header>
</div>

<main class="content" id="top">

    <section class="heading">
        <div>
            <div class="eyebrow">
                <?= e($hariIni) ?> / ADMINISTRATION / 001
            </div>

            <h1>
                <?= e($sapaan) ?>,<br>
                <span><?= e($nama) ?>.</span>
            </h1>

            <p class="heading-description">
                Welcome to your SERBIM command center.
                Manage service bookings, monitor repairs,
                and keep your entire operation organized
                from one workspace.
            </p>
        </div>

        <div class="system-status">
            <span class="status-dot"></span>
            SYSTEM ONLINE
        </div>
    </section>

    <!-- 3D ADMIN ID CARD -->
    <section class="identity-section">

        <div class="identity-top">
            <span class="identity-label">01 / ADMIN IDENTITY</span>
            <span class="identity-hint">DRAG TO ROTATE — CLICK TO FLIP</span>
        </div>

        <div class="lanyard-stage" id="lanyardStage">
            <canvas
                id="idCardCanvas"
                data-photo="<?= e($foto) ?>"
                data-name="<?= e($nama) ?>"
                data-email="<?= e($email) ?>"
                aria-label="Kartu identitas 3D Admin SERBIM"
            ></canvas>
        </div>

        <div class="identity-bottom">
            <span>SERBIM AUTHORIZED PERSONNEL</span>
            <span>INTERACTIVE 3D OBJECT / 001</span>
        </div>

    </section>

    <!-- STATISTICS -->
    <div class="section-heading" id="statistics">
        <h2>System overview.</h2>
        <span>02 / LIVE MANAGEMENT DATA</span>
    </div>

    <?php if ($databaseError): ?>
        <div class="database-error">
            <strong>Database error:</strong><br>
            <?= e($errorDatabase) ?>
        </div>
    <?php endif; ?>

    <section class="stats">

        <article class="stat glass-card">
            <div class="stat-top">
                <div class="stat-label">TOTAL BOOKINGS</div>
                <div class="stat-icon">▤</div>
            </div>
            <div class="stat-value">
                <?= number_format($totalBooking, 0, ',', '.') ?>
            </div>
            <div class="stat-note">Seluruh booking pelanggan</div>
        </article>

        <article class="stat glass-card">
            <div class="stat-top">
                <div class="stat-label">ACTIVE TECHNICIANS</div>
                <div class="stat-icon">⚙</div>
            </div>
            <div class="stat-value">
                <?= number_format($totalTeknisi, 0, ',', '.') ?>
            </div>
            <div class="stat-note">Teknisi dengan status aktif</div>
        </article>

        <article class="stat glass-card">
            <div class="stat-top">
                <div class="stat-label">COMPLETED REPAIRS</div>
                <div class="stat-icon">✓</div>
            </div>
            <div class="stat-value">
                <?= number_format($totalSelesai, 0, ',', '.') ?>
            </div>
            <div class="stat-note">Booking berstatus selesai</div>
        </article>

        <article class="stat glass-card">
            <div class="stat-top">
                <div class="stat-label">PENDING BOOKINGS</div>
                <div class="stat-icon">◷</div>
            </div>
            <div class="stat-value">
                <?= number_format($bookingMenunggu, 0, ',', '.') ?>
            </div>
            <div class="stat-note">Menunggu konfirmasi Admin</div>
        </article>

    </section>

    <!-- RECENT BOOKINGS -->
    <div class="section-heading" id="recent-bookings">
        <h2>Recent bookings.</h2>
        <span>03 / LATEST CUSTOMER ACTIVITY</span>
    </div>

    <section class="booking-panel glass-card">

        <?php if (count($bookingTerbaru) > 0): ?>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>BOOKING CODE</th>
                            <th>CUSTOMER</th>
                            <th>DEVICE</th>
                            <th>VISIT DATE</th>
                            <th>STATUS</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($bookingTerbaru as $booking): ?>
                        <tr>
                            <td>
                                <span class="booking-code">
                                    <?= e($booking['kode_booking']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="customer-name">
                                    <?= e($booking['nama_customer'] ?? 'Customer tidak ditemukan') ?>
                                </span>
                            </td>

                            <td>
                                <div class="device-name">
                                    <?= e($booking['merek']) ?>
                                    <?= e($booking['model'] ?? '') ?>
                                </div>
                                <div class="device-type">
                                    <?= e($booking['jenis_perangkat']) ?>
                                </div>
                            </td>

                            <td class="booking-date">
                                <?= e(tanggalIndonesia($booking['tanggal_kunjungan'])) ?>
                                <br>
                                <span style="color:#999;font-size:9px;">
                                    <?= e(substr($booking['waktu_kunjungan'], 0, 5)) ?>
                                </span>
                            </td>

                            <td>
                                <span class="status-badge status-<?= e($booking['status']) ?>">
                                    <?= e(statusBooking($booking['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="empty-state">
                <strong>Belum ada booking.</strong>
                <p>Booking pelanggan yang masuk akan muncul di sini.</p>
            </div>

        <?php endif; ?>

        <div class="panel-footer">
            <span>SERBIM / BOOKING DATABASE</span>
            <span>SHOWING LATEST 5 RECORDS</span>
        </div>

    </section>

    <!-- MANAGEMENT MODULES -->
    <div class="section-heading">
        <h2>Management modules.</h2>
        <span>04 / QUICK ACCESS</span>
    </div>

<section class="modules">

    <a href="booking.php" class="module glass-card">
        <div class="module-info">
            <h3>Booking Management</h3>
            <p>Kelola permintaan servis pelanggan.</p>
        </div>
        <span class="module-arrow">↗</span>
    </a>

    <a href="teknisi.php" class="module glass-card">
        <div class="module-info">
            <h3>Technician Management</h3>
            <p>Kelola data dan status teknisi.</p>
        </div>
        <span class="module-arrow">↗</span>
    </a>

    <a href="perbaikan.php" class="module glass-card">
        <div class="module-info">
            <h3>Repair Management</h3>
            <p>Pantau dan kelola proses perbaikan.</p>
        </div>
        <span class="module-arrow">↗</span>
    </a>

    <a href="laporan.php" class="module glass-card">
        <div class="module-info">
            <h3>Financial Reports</h3>
            <p>Lihat laporan keuangan SERBIM.</p>
        </div>
        <span class="module-arrow">↗</span>
    </a>

</section>

    <footer class="footer">
        <span>© 2026 SERBIM SYSTEM</span>
        <span>YOUR DEVICE, OUR EXPERTISE.</span>
    </footer>

</main>

<!-- THREE.JS -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js"></script>

<!-- ADMIN 3D ID CARD -->
<script src="../assets/js/admin-id-card.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const overlay = document.getElementById('page-transition');
    if (!overlay) return;

    document.querySelectorAll('a[href]').forEach(link => {
        link.addEventListener('click', event => {
            const url = new URL(link.href, window.location.href);

            if (
                event.ctrlKey || event.metaKey ||
                event.shiftKey || event.altKey ||
                event.button !== 0 ||
                link.target !== '' && link.target !== '_self' ||
                link.hasAttribute('download') ||
                url.origin !== window.location.origin ||
                (url.pathname === window.location.pathname &&
                 url.search === window.location.search)
            ) return;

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
