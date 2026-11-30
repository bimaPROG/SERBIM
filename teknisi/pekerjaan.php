
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ========================================
// 1. CEK LOGIN TEKNISI
// ========================================

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'teknisi'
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

// ========================================
// 2. AMBIL DATA TEKNISI
// ========================================

$stmt = $pdo->prepare("
    SELECT
        t.id AS teknisi_id,
        t.spesialisasi,
        u.nama,
        u.email
    FROM technicians t
    INNER JOIN users u ON u.id = t.user_id
    WHERE t.user_id = ?
    LIMIT 1
");

$stmt->execute([$userId]);
$teknisi = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$teknisi) {
    die("Data teknisi tidak ditemukan. Hubungi administrator.");
}

$teknisiId = (int) $teknisi['teknisi_id'];

// ========================================
// 3. FILTER DAN PENCARIAN
// ========================================

$keyword = trim($_GET['q'] ?? '');
$filterStatus = $_GET['status'] ?? '';

$statusValid = [
    'diterima',
    'sedang_diperiksa',
    'menunggu_persetujuan_biaya',
    'sedang_diperbaiki',
    'selesai',
    'diambil_customer',
    'dibatalkan'
];

if (!in_array($filterStatus, $statusValid, true)) {
    $filterStatus = '';
}

// ========================================
// 4. STATISTIK PEKERJAAN
// ========================================

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'diterima') AS baru,
        SUM(status IN (
            'sedang_diperiksa',
            'menunggu_persetujuan_biaya',
            'sedang_diperbaiki'
        )) AS proses,
        SUM(status IN ('selesai', 'diambil_customer')) AS selesai
    FROM bookings
    WHERE teknisi_id = ?
");

$stmt->execute([$teknisiId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// ========================================
// 5. AMBIL DAFTAR PEKERJAAN
// ========================================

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
        u.nama AS nama_customer,
        u.no_hp,
        s.nama_layanan
    FROM bookings b
    INNER JOIN users u ON u.id = b.customer_id
    LEFT JOIN services s ON s.id = b.service_id
    WHERE b.teknisi_id = ?
";

$params = [$teknisiId];

if ($keyword !== '') {
    $sql .= "
        AND (
            b.kode_booking LIKE ?
            OR u.nama LIKE ?
            OR b.merek LIKE ?
            OR b.model LIKE ?
        )
    ";

    $search = "%{$keyword}%";

    array_push(
        $params,
        $search,
        $search,
        $search,
        $search
    );
}

if ($filterStatus !== '') {
    $sql .= " AND b.status = ?";
    $params[] = $filterStatus;
}

$sql .= "
    ORDER BY
        CASE
            WHEN b.status = 'diterima' THEN 1
            WHEN b.status = 'sedang_diperiksa' THEN 2
            WHEN b.status = 'menunggu_persetujuan_biaya' THEN 3
            WHEN b.status = 'sedang_diperbaiki' THEN 4
            ELSE 5
        END,
        b.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$pekerjaan = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Pekerjaan Teknisi — SERBIM</title>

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
        radial-gradient(ellipse at 15% 0%, rgba(229,255,69,.09), transparent 35%),
        radial-gradient(ellipse at 90% 30%, rgba(110,130,180,.10), transparent 35%),
        var(--obsidian);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

/* TOP NAVIGATION */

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
    font-weight: 800;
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

.nav-right {
    display: flex;
    align-items: center;
    gap: 12px;
}

.user-name {
    font-size: 12px;
    color: rgba(255,255,255,.75);
}

.logout {
    padding: 11px 15px;
    border-radius: 13px;
    background: rgba(255,100,100,.10);
    border: 1px solid rgba(255,100,100,.15);
    font-size: 11px;
    color: #ffaaaa;
    transition: .2s;
}

.logout:hover {
    background: rgba(255,100,100,.2);
}

/* MAIN */

.container {
    width: 90%;
    max-width: 1300px;
    margin: 30px auto 70px;
}

.page-heading {
    display: flex;
    justify-content: space-between;
    align-items: end;
    gap: 20px;
    margin-bottom: 30px;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    letter-spacing: 2px;
    margin-bottom: 12px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(30px, 5vw, 48px);
    letter-spacing: -2px;
}

.subtitle {
    color: var(--grey);
    font-size: 13px;
    margin-top: 9px;
    line-height: 1.7;
}

.date-label {
    color: var(--grey);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 28px;
}

.stat-card {
    padding: 22px;
    border-radius: 22px;
    background: var(--glass);
    border: 1px solid var(--border);
    backdrop-filter: blur(20px);
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.3);
}

.stat-label {
    font-size: 11px;
    color: var(--grey);
}

.stat-number {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 34px;
    font-weight: 700;
    margin-top: 13px;
}

/* CONTENT */

.panel {
    padding: 25px;
    border-radius: 25px;
    background: rgba(255,255,255,.045);
    border: 1px solid var(--border);
    backdrop-filter: blur(24px);
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 22px;
}

.panel-heading h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.result-count {
    color: var(--grey);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
}

/* FILTER */

.filter-form {
    display: grid;
    grid-template-columns: 1fr 230px auto;
    gap: 10px;
    margin-bottom: 22px;
}

.filter-form input,
.filter-form select {
    width: 100%;
    padding: 14px 16px;
    border-radius: 14px;
    border: 1px solid var(--border);
    background: rgba(255,255,255,.055);
    color: white;
    outline: none;
    font-family: inherit;
    font-size: 12px;
}

.filter-form input:focus,
.filter-form select:focus {
    border-color: var(--lime);
}

.filter-form select option {
    background: var(--obsidian);
}

.filter-form button {
    border: none;
    padding: 0 22px;
    border-radius: 14px;
    background: var(--lime);
    color: var(--obsidian);
    font-weight: 800;
    cursor: pointer;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

th {
    text-align: left;
    color: var(--grey);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    font-weight: 400;
    padding: 15px 12px;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 18px 12px;
    font-size: 12px;
    border-bottom: 1px solid rgba(255,255,255,.055);
    vertical-align: middle;
}

tbody tr:hover {
    background: rgba(255,255,255,.035);
}

.booking-code {
    font-family: 'DM Mono', monospace;
    color: var(--lime);
    font-size: 11px;
}

.device-name {
    font-weight: 600;
}

.muted {
    color: var(--grey);
    font-size: 11px;
    margin-top: 5px;
}

.status {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 9px;
    font-weight: 700;
    background: rgba(255,255,255,.09);
    color: white;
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

.detail-btn {
    display: inline-block;
    padding: 10px 13px;
    border-radius: 12px;
    background: rgba(255,255,255,.09);
    border: 1px solid var(--border);
    font-size: 10px;
    transition: .2s;
}

.detail-btn:hover {
    background: var(--lime);
    color: var(--obsidian);
}

.empty {
    padding: 65px 20px;
    text-align: center;
    color: var(--grey);
}

.empty strong {
    display: block;
    color: white;
    margin-bottom: 10px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 18px;
}

/* RESPONSIVE */

@media(max-width: 900px) {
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
}

@media(max-width: 600px) {
    .nav-wrap {
        padding: 10px 4%;
    }

    .container {
        width: 92%;
        margin-top: 25px;
    }

    .page-heading {
        align-items: start;
        flex-direction: column;
    }

    .filter-form {
        grid-template-columns: 1fr;
    }

    .filter-form button {
        padding: 14px;
    }

    .panel {
        padding: 17px;
    }

    .user-name {
        display: none;
    }
}
</style>
</head>

<body>

<!-- TOP NAVBAR -->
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

        <div class="nav-right">
            <span class="user-name">
                <?= e($teknisi['nama']) ?>
            </span>

            <a href="../auth/logout.php" class="logout">
                Logout ↗
            </a>
        </div>

    </nav>
</div>

<main class="container">

    <section class="page-heading">
        <div>
            <div class="eyebrow">TECHNICIAN WORKSPACE / 02</div>
            <h1>Daftar Pekerjaan.</h1>
            <p class="subtitle">
                Kelola dan pantau semua pekerjaan servis yang ditugaskan kepada Anda.
            </p>
        </div>

        <div class="date-label">
            <?= date('d M Y') ?>
        </div>
    </section>

    <!-- STATISTIK -->
    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">TOTAL PEKERJAAN</div>
            <div class="stat-number">
                <?= (int)($stats['total'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">PEKERJAAN BARU</div>
            <div class="stat-number">
                <?= (int)($stats['baru'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">SEDANG DIPROSES</div>
            <div class="stat-number">
                <?= (int)($stats['proses'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">SELESAI</div>
            <div class="stat-number">
                <?= (int)($stats['selesai'] ?? 0) ?>
            </div>
        </div>

    </section>

    <!-- DAFTAR PEKERJAAN -->
    <section class="panel">

        <div class="panel-heading">
            <h2>Semua Pekerjaan</h2>

            <span class="result-count">
                <?= count($pekerjaan) ?> DATA DITEMUKAN
            </span>
        </div>

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="q"
                placeholder="Cari kode booking, customer, merek..."
                value="<?= e($keyword) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>

                <?php foreach ($statusValid as $status): ?>
                    <option
                        value="<?= e($status) ?>"
                        <?= $filterStatus === $status ? 'selected' : '' ?>
                    >
                        <?= e(statusLabel($status)) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit">Cari Pekerjaan ↗</button>

        </form>

        <?php if (count($pekerjaan) > 0): ?>

            <div class="table-wrap">
                <table>

                    <thead>
                        <tr>
                            <th>KODE BOOKING</th>
                            <th>PELANGGAN</th>
                            <th>PERANGKAT</th>
                            <th>JADWAL</th>
                            <th>STATUS</th>
                            <th>AKSI</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($pekerjaan as $item): ?>

                        <tr>

                            <td>
                                <div class="booking-code">
                                    <?= e($item['kode_booking']) ?>
                                </div>

                                <div class="muted">
                                    <?= e($item['nama_layanan'] ?: 'Layanan servis') ?>
                                </div>
                            </td>

                            <td>
                                <strong><?= e($item['nama_customer']) ?></strong>

                                <div class="muted">
                                    <?= e($item['no_hp']) ?>
                                </div>
                            </td>

                            <td>
                                <div class="device-name">
                                    <?= e($item['jenis_perangkat']) ?>
                                </div>

                                <div class="muted">
                                    <?= e(trim(($item['merek'] ?? '') . ' ' . ($item['model'] ?? ''))) ?>
                                </div>
                            </td>

                            <td>
                                <?= e(date('d M Y', strtotime($item['tanggal_kunjungan']))) ?>

                                <div class="muted">
                                    <?= e(substr((string)$item['waktu_kunjungan'], 0, 5)) ?>
                                </div>
                            </td>

                            <td>
                                <span class="status <?= e($item['status']) ?>">
                                    <?= e(statusLabel($item['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    href="detail_pekerjaan.php?id=<?= (int)$item['id'] ?>"
                                    class="detail-btn"
                                >
                                    Detail ↗
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="empty">
                <strong>Belum Ada Pekerjaan</strong>
                Belum ada booking yang ditugaskan kepada akun teknisi ini,
                atau tidak ada hasil yang cocok dengan pencarian.
            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>
