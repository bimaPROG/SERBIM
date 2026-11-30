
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

function statusClass($status) {
    if (in_array($status, ['selesai', 'diambil_customer'], true)) {
        return 'success';
    }

    if ($status === 'dibatalkan') {
        return 'danger';
    }

    if ($status === 'menunggu_konfirmasi') {
        return 'warning';
    }

    return 'processing';
}

// ==========================================
// FILTER STATUS
// ==========================================

$allowedStatuses = [
    'menunggu_konfirmasi',
    'diterima',
    'sedang_diperiksa',
    'menunggu_persetujuan_biaya',
    'sedang_diperbaiki',
    'selesai',
    'diambil_customer',
    'dibatalkan'
];

$filter = $_GET['status'] ?? '';

if (!in_array($filter, $allowedStatuses, true)) {
    $filter = '';
}

// ==========================================
// DATA CUSTOMER DAN BOOKING
// ==========================================

try {
    $stmt = $pdo->prepare("
        SELECT id, nama, email, foto_profil
        FROM users
        WHERE id = ? AND role = 'customer'
        LIMIT 1
    ");

    $stmt->execute([$userId]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$customer) {
        session_destroy();
        header("Location: ../auth/login.php");
        exit;
    }

    $sql = "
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
            s.nama_layanan
        FROM bookings b
        LEFT JOIN services s ON s.id = b.service_id
        WHERE b.customer_id = :customer_id
    ";

    $params = [
        'customer_id' => $userId
    ];

    if ($filter !== '') {
        $sql .= " AND b.status = :status";
        $params['status'] = $filter;
    }

    $sql .= " ORDER BY b.created_at DESC, b.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM bookings
        WHERE customer_id = ?
    ");

    $stmt->execute([$userId]);
    $totalBooking = (int) $stmt->fetchColumn();

} catch (PDOException $exception) {
    error_log('SERBIM riwayat error: ' . $exception->getMessage());
    die('Terjadi kesalahan saat mengambil data riwayat servis.');
}

// ==========================================
// INFORMASI TAMPILAN
// ==========================================

$nama = $customer['nama'] ?? 'Customer';
$foto = $customer['foto_profil'] ?? '';
$inisial = strtoupper(substr($nama, 0, 1));

$fotoUrl = '';

if ($foto !== '') {
    $fotoUrl = '../' . ltrim($foto, '/');
}

$bookingBerhasil = ($_GET['booking'] ?? '') === 'berhasil';
?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Riwayat Servis — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

:root {
    --bg: #111318;
    --white: #F2F0EA;
    --muted: #85868C;
    --lime: #E5FF45;
    --border: rgba(255,255,255,.12);
    --surface: rgba(255,255,255,.055);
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
        radial-gradient(ellipse at 95% 30%, rgba(100,110,160,.09), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    text-decoration: none;
    color: inherit;
}

/* =====================================
   NAVBAR LIQUID GLASS
===================================== */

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

    background: rgba(30,32,39,.76);
    backdrop-filter: blur(28px);
    -webkit-backdrop-filter: blur(28px);

    box-shadow: 0 15px 50px rgba(0,0,0,.28);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;

    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -1px;
    white-space: nowrap;
}

.brand span {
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
    font-weight: 600;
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
    gap: 12px;
}

.profile-link {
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

.profile-name {
    max-width: 100px;
    overflow: hidden;
    font-size: 11px;
    text-overflow: ellipsis;
    white-space: nowrap;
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

.mobile-toggle {
    display: none;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface);
    color: white;
    cursor: pointer;
}

/* =====================================
   MAIN
===================================== */

.container {
    max-width: 1350px;
    margin: auto;
    padding: 55px 4% 75px;
}

.eyebrow {
    margin-bottom: 15px;
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    letter-spacing: 2px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(38px, 5vw, 59px);
    letter-spacing: -3px;
}

.heading-highlight {
    color: var(--lime);
}

.description {
    max-width: 570px;
    margin-top: 13px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.8;
}

.top-info {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    margin-bottom: 32px;
}

.total-box {
    min-width: 145px;
    padding: 19px 22px;

    border: 1px solid var(--border);
    border-radius: 18px;
    background: var(--surface);
    backdrop-filter: blur(15px);
}

.total-box span {
    color: var(--muted);
    font-size: 10px;
}

.total-box strong {
    display: block;
    margin-top: 7px;
    color: var(--lime);
    font-family: 'Space Grotesk', sans-serif;
    font-size: 30px;
}

/* =====================================
   SUCCESS MESSAGE
===================================== */

.success-message {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 23px;
    padding: 16px 18px;

    border: 1px solid rgba(100,230,140,.25);
    border-radius: 15px;
    background: rgba(70,220,120,.08);
    color: #B9F7CA;

    font-size: 12px;
}

.success-icon {
    width: 30px;
    height: 30px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: rgba(70,220,120,.14);
}

/* =====================================
   FILTER
===================================== */

.filter-bar {
    display: flex;
    align-items: center;
    gap: 9px;
    flex-wrap: wrap;

    margin-bottom: 20px;
    padding: 17px;

    border: 1px solid var(--border);
    border-radius: 18px;
    background: var(--surface);
}

.filter-label {
    margin-right: 8px;
    color: var(--muted);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
}

.filter-bar a {
    padding: 9px 13px;
    border: 1px solid var(--border);
    border-radius: 30px;

    color: #b9bac0;
    font-size: 10px;
    white-space: nowrap;
    transition: .2s;
}

.filter-bar a:hover,
.filter-bar a.active {
    color: var(--lime);
    border-color: rgba(229,255,69,.35);
    background: rgba(229,255,69,.08);
}

/* =====================================
   TABLE PANEL
===================================== */

.panel {
    overflow: hidden;

    border: 1px solid var(--border);
    border-radius: 23px;

    background: var(--surface);
    backdrop-filter: blur(18px);
}

.panel-header {
    padding: 24px 25px;
    border-bottom: 1px solid var(--border);
}

.panel-header h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.panel-header p {
    margin-top: 7px;
    color: var(--muted);
    font-size: 11px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    min-width: 780px;
    border-collapse: collapse;
}

th {
    padding: 17px 20px;
    border-bottom: 1px solid var(--border);

    color: var(--muted);
    font-family: 'DM Mono', monospace;
    font-size: 9px;
    font-weight: 400;
    letter-spacing: 1px;
    text-align: left;
}

td {
    padding: 19px 20px;
    border-bottom: 1px solid rgba(255,255,255,.06);
    font-size: 11px;
    vertical-align: middle;
}

tbody tr {
    transition: .2s;
}

tbody tr:hover {
    background: rgba(255,255,255,.035);
}

.code {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
}

.device-name {
    font-weight: 700;
}

.sub-text {
    margin-top: 6px;
    color: var(--muted);
    font-size: 9px;
}

.status {
    display: inline-block;
    max-width: 180px;
    padding: 8px 11px;
    border-radius: 30px;

    font-size: 9px;
    font-weight: 700;
    text-align: center;
}

.status.success {
    color: #aaffbf;
    background: rgba(70,220,120,.10);
}

.status.warning {
    color: #ffe08a;
    background: rgba(255,190,60,.11);
}

.status.processing {
    color: #a9d8ff;
    background: rgba(80,160,255,.11);
}

.status.danger {
    color: #ffaaaa;
    background: rgba(255,80,80,.11);
}

.detail-btn {
    display: inline-block;
    padding: 10px 13px;

    border: 1px solid rgba(229,255,69,.25);
    border-radius: 10px;

    color: var(--lime);
    font-size: 10px;
    font-weight: 700;
    transition: .2s;
}

.detail-btn:hover {
    background: rgba(229,255,69,.1);
}

/* =====================================
   EMPTY STATE
===================================== */

.empty {
    padding: 65px 20px;
    text-align: center;
}

.empty-icon {
    margin-bottom: 17px;
    color: var(--lime);
    font-size: 39px;
}

.empty h3 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.empty p {
    max-width: 390px;
    margin: 11px auto 22px;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.primary-btn {
    display: inline-block;
    padding: 14px 20px;
    border-radius: 13px;

    background: var(--lime);
    color: #111318;

    font-size: 11px;
    font-weight: 800;
    transition: .2s;
}

.primary-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 10px 25px rgba(229,255,69,.13);
}

/* =====================================
   FOOTER
===================================== */

footer {
    max-width: 1350px;
    margin: 0 auto;
    padding: 22px 4% 30px;

    display: flex;
    justify-content: space-between;
    gap: 15px;

    border-top: 1px solid var(--border);
    color: var(--muted);
    font: 9px 'DM Mono', monospace;
    letter-spacing: .5px;
}

/* =====================================
   RESPONSIVE
===================================== */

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

@media(max-width: 700px) {
    .nav-wrap {
        top: 7px;
        padding: 0 3%;
    }

    .navbar {
        gap: 10px;
        padding: 11px;
        border-radius: 18px;
    }

    .mobile-toggle {
        display: block;
        margin-left: auto;
    }

    .nav-links {
        display: none;
        flex-direction: column;
        align-items: stretch;
        order: 4;
        width: 100%;
        padding-top: 8px;
        border-top: 1px solid var(--border);
    }

    .nav-links.show {
        display: flex;
    }

    .nav-links a {
        width: 100%;
    }

    .nav-right {
        order: 3;
    }

    .profile-name {
        display: none;
    }

    .container {
        padding-top: 40px;
    }

    .top-info {
        align-items: flex-start;
        flex-direction: column;
    }

    .total-box {
        width: 100%;
    }

    footer {
        flex-direction: column;
    }
}

@media(max-width: 480px) {
    h1 {
        letter-spacing: -2px;
    }

    .filter-bar {
        gap: 7px;
    }

    .filter-label {
        width: 100%;
        margin-bottom: 5px;
    }

    .panel-header {
        padding: 20px;
    }
}

</style>
</head>

<body>

<!-- NAVBAR -->

<nav class="nav-wrap">

    <div class="navbar">

        <a href="dashboard.php" class="brand">
            SERB<span>BIM.</span>
        </a>

        <button
            type="button"
            class="mobile-toggle"
            id="menuToggle"
            aria-label="Buka menu"
            aria-expanded="false"
        >
            ☰
        </button>

        <div class="nav-links" id="navLinks">

            <a href="dashboard.php">Dashboard</a>

            <a href="booking.php">Booking</a>

            <a href="riwayat.php" class="active">Riwayat</a>

            <a href="garansi.php">Garansi</a>

            <a href="pembayaran.php">Pembayaran</a>

            <a href="profil.php">Profil</a>

        </div>

        <div class="nav-right">

            <a href="profil.php" class="profile-link">

                <div class="avatar">

                    <?php if ($fotoUrl): ?>

                        <img src="<?= e($fotoUrl) ?>" alt="Foto profil">

                    <?php else: ?>

                        <?= e($inisial) ?>

                    <?php endif; ?>

                </div>

                <span class="profile-name">
                    <?= e($nama) ?>
                </span>

            </a>

            <a
                href="../auth/logout.php"
                class="logout-btn"
                onclick="return confirm('Apakah kamu yakin ingin logout?')"
            >
                ↗ Logout
            </a>

        </div>

    </div>

</nav>

<main class="container">

    <!-- HEADER -->

    <section class="top-info">

        <div>

            <div class="eyebrow">
                SERBIM / CUSTOMER PORTAL / SERVICE HISTORY
            </div>

            <h1>
                Riwayat <span class="heading-highlight">Servis.</span>
            </h1>

            <p class="description">
                Pantau seluruh aktivitas booking dan perjalanan servis
                perangkatmu melalui satu halaman.
            </p>

        </div>

        <div class="total-box">

            <span>TOTAL BOOKING</span>

            <strong>
                <?= $totalBooking ?>
            </strong>

        </div>

    </section>

    <!-- BOOKING SUCCESS -->

    <?php if ($bookingBerhasil): ?>

        <div class="success-message">

            <div class="success-icon">✓</div>

            <div>
                <strong>Booking berhasil dikirim!</strong>
                <div style="margin-top:5px;color:#a8d9b6;">
                    Permintaan servis kamu sedang menunggu konfirmasi admin.
                </div>
            </div>

        </div>

    <?php endif; ?>

    <!-- FILTER -->

    <div class="filter-bar">

        <span class="filter-label">FILTER STATUS</span>

        <a
            href="riwayat.php"
            class="<?= $filter === '' ? 'active' : '' ?>"
        >
            Semua
        </a>

        <?php foreach ($allowedStatuses as $status): ?>

            <a
                href="riwayat.php?status=<?= e($status) ?>"
                class="<?= $filter === $status ? 'active' : '' ?>"
            >
                <?= e(statusLabel($status)) ?>
            </a>

        <?php endforeach; ?>

    </div>

    <!-- BOOKING TABLE -->

    <section class="panel">

        <div class="panel-header">

            <h2>Semua Aktivitas Servis</h2>

            <p>
                Daftar booking yang terdaftar pada akun customer kamu.
            </p>

        </div>

        <?php if (!empty($bookings)): ?>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>
                            <th>KODE BOOKING</th>
                            <th>PERANGKAT</th>
                            <th>LAYANAN</th>
                            <th>TANGGAL KUNJUNGAN</th>
                            <th>STATUS</th>
                            <th>AKSI</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($bookings as $booking): ?>

                            <tr>

                                <td>

                                    <div class="code">
                                        <?= e($booking['kode_booking']) ?>
                                    </div>

                                    <div class="sub-text">
                                        <?= e(date('d M Y', strtotime($booking['created_at']))) ?>
                                    </div>

                                </td>

                                <td>

                                    <div class="device-name">
                                        <?= e(trim(($booking['merek'] ?? '') . ' ' . ($booking['model'] ?? '')) ?: $booking['jenis_perangkat']) ?>
                                    </div>

                                    <div class="sub-text">
                                        <?= e($booking['jenis_perangkat']) ?>
                                    </div>

                                </td>

                                <td>
                                    <?= e($booking['nama_layanan'] ?: 'Layanan Servis') ?>
                                </td>

                                <td>

                                    <?= e(date('d M Y', strtotime($booking['tanggal_kunjungan']))) ?>

                                    <div class="sub-text">
                                        <?= e(substr((string)$booking['waktu_kunjungan'], 0, 5)) ?>
                                    </div>

                                </td>

                                <td>

                                    <span class="status <?= e(statusClass($booking['status'])) ?>">
                                        <?= e(statusLabel($booking['status'])) ?>
                                    </span>

                                </td>

                                <td>

                                    <a
                                        href="detail_booking.php?id=<?= (int)$booking['id'] ?>"
                                        class="detail-btn"
                                    >
                                        Detail →
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php else: ?>

            <div class="empty">

                <div class="empty-icon">⌁</div>

                <h3>
                    <?= $filter
                        ? 'Booking Tidak Ditemukan'
                        : 'Belum Ada Riwayat Servis' ?>
                </h3>

                <p>
                    <?= $filter
                        ? 'Belum ada booking dengan status yang kamu pilih.'
                        : 'Kamu belum memiliki booking servis. Buat booking pertamamu untuk memulai.' ?>
                </p>

                <?php if ($filter): ?>

                    <a href="riwayat.php" class="primary-btn">
                        LIHAT SEMUA BOOKING
                    </a>

                <?php else: ?>

                    <a href="booking.php" class="primary-btn">
                        + BUAT BOOKING
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<footer>

    <span>
        © <?= date('Y') ?> SERBIM — YOUR DEVICE, OUR EXPERTISE.
    </span>

    <span>
        CUSTOMER PORTAL / SERVICE HISTORY
    </span>

</footer>

<script>

const menuToggle = document.getElementById('menuToggle');
const navLinks = document.getElementById('navLinks');

menuToggle.addEventListener('click', function () {

    const isOpen = navLinks.classList.toggle('show');

    menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');

    menuToggle.textContent = isOpen ? '✕' : '☰';

});

</script>

</body>
</html>
