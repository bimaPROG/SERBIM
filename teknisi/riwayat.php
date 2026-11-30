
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

function rupiah($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

$userId = (int) $_SESSION['user_id'];
$namaTeknisi = $_SESSION['user_nama'] ?? 'Teknisi';

try {
    // Ambil ID teknisi
    $stmt = $pdo->prepare("
        SELECT id
        FROM technicians
        WHERE user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $teknisi = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$teknisi) {
        exit('Data teknisi tidak ditemukan. Hubungi administrator.');
    }

    $teknisiId = (int) $teknisi['id'];

    // Pencarian riwayat
    $keyword = trim($_GET['q'] ?? '');
    $filter = $_GET['status'] ?? 'semua';

    $allowedStatus = [
        'selesai',
        'diambil_customer',
        'dibatalkan'
    ];

    $where = [
        "b.teknisi_id = ?",
        "b.status IN ('selesai', 'diambil_customer', 'dibatalkan')"
    ];

    $params = [$teknisiId];

    if ($filter !== 'semua' && in_array($filter, $allowedStatus, true)) {
        $where[] = "b.status = ?";
        $params[] = $filter;
    }

    if ($keyword !== '') {
        $where[] = "(
            b.kode_booking LIKE ?
            OR u.nama LIKE ?
            OR b.merek LIKE ?
            OR b.model LIKE ?
        )";

        $search = "%{$keyword}%";
        array_push($params, $search, $search, $search, $search);
    }

    $whereSql = implode(' AND ', $where);

    // Ambil riwayat pekerjaan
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
            s.nama_layanan
        FROM bookings b
        LEFT JOIN users u ON u.id = b.customer_id
        LEFT JOIN services s ON s.id = b.service_id
        WHERE {$whereSql}
        ORDER BY b.updated_at DESC, b.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $riwayat = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Statistik riwayat
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(status = 'selesai') AS selesai,
            SUM(status = 'diambil_customer') AS diambil,
            SUM(status = 'dibatalkan') AS dibatalkan
        FROM bookings
        WHERE teknisi_id = ?
          AND status IN ('selesai', 'diambil_customer', 'dibatalkan')
    ");
    $stmt->execute([$teknisiId]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    exit('Terjadi kesalahan database: ' . e($e->getMessage()));
}

function statusLabel($status) {
    $labels = [
        'selesai' => 'Selesai',
        'diambil_customer' => 'Sudah Diambil',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst($status);
}

function statusClass($status) {
    $classes = [
        'selesai' => 'success',
        'diambil_customer' => 'taken',
        'dibatalkan' => 'danger'
    ];

    return $classes[$status] ?? '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Riwayat Pekerjaan — SERBIM</title>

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
    --border: rgba(255,255,255,.11);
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
        radial-gradient(ellipse at 90% 30%, rgba(100,120,255,.08), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

.nav-wrap {
    position: sticky;
    top: 0;
    z-index: 100;
    padding: 18px 5%;
    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);
}

.navbar {
    max-width: 1250px;
    min-height: 68px;
    margin: auto;
    padding: 10px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    background: rgba(255,255,255,.075);
    border: 1px solid var(--border);
    border-radius: 24px;
    box-shadow: 0 12px 40px rgba(0,0,0,.2);
}

.logo {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -1px;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 7px;
    flex-wrap: wrap;
}

.nav-links a {
    padding: 11px 15px;
    color: #aaa;
    font-size: 12px;
    border-radius: 15px;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    background: rgba(229,255,69,.12);
    color: var(--lime);
}

.nav-user {
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 12px;
}

.avatar {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.container {
    max-width: 1250px;
    margin: auto;
    padding: 35px 5% 70px;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
    letter-spacing: 2px;
    text-transform: uppercase;
}

h1 {
    margin-top: 12px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(32px, 5vw, 52px);
    letter-spacing: -2px;
}

.subtitle {
    margin-top: 10px;
    color: var(--grey);
    font-size: 14px;
    line-height: 1.7;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin: 32px 0;
}

.stat-card {
    padding: 22px;
    background: var(--glass);
    border: 1px solid var(--border);
    border-radius: 22px;
    backdrop-filter: blur(20px);
    transition: .25s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.4);
}

.stat-label {
    color: var(--grey);
    font-size: 12px;
}

.stat-number {
    margin-top: 13px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 30px;
    font-weight: 700;
}

.stat-number.lime {
    color: var(--lime);
}

.panel {
    padding: 25px;
    background: var(--glass);
    border: 1px solid var(--border);
    border-radius: 25px;
    backdrop-filter: blur(20px);
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    margin-bottom: 22px;
}

.panel-header h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 21px;
}

.count {
    color: var(--grey);
    font-size: 12px;
}

.filters {
    display: flex;
    gap: 12px;
    margin-bottom: 22px;
}

.search {
    flex: 1;
    min-width: 0;
}

.search input,
.filters select {
    width: 100%;
    padding: 14px 16px;
    color: var(--white);
    background: rgba(255,255,255,.055);
    border: 1px solid var(--border);
    border-radius: 14px;
    outline: none;
    font: inherit;
    font-size: 12px;
}

.filters select {
    max-width: 210px;
}

.filters select option {
    background: #202127;
}

.search input:focus,
.filters select:focus {
    border-color: var(--lime);
}

.btn {
    padding: 14px 19px;
    border: 0;
    border-radius: 14px;
    background: var(--lime);
    color: #111;
    font-size: 12px;
    font-weight: 800;
    cursor: pointer;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
}

th {
    padding: 15px 12px;
    text-align: left;
    color: var(--grey);
    font-size: 10px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 1px;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 18px 12px;
    font-size: 12px;
    border-bottom: 1px solid rgba(255,255,255,.06);
}

.booking-code {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
}

.device {
    font-weight: 600;
}

.muted {
    display: block;
    margin-top: 5px;
    color: var(--grey);
    font-size: 10px;
}

.status {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status.success {
    color: #aaffbd;
    background: rgba(65,220,120,.12);
}

.status.taken {
    color: #9ed9ff;
    background: rgba(70,170,255,.12);
}

.status.danger {
    color: #ff9b9b;
    background: rgba(255,70,70,.12);
}

.detail-link {
    color: var(--lime);
    font-size: 11px;
    font-weight: 700;
}

.empty {
    padding: 55px 15px;
    text-align: center;
    color: var(--grey);
}

.empty-icon {
    margin-bottom: 15px;
    font-size: 35px;
}

.empty h3 {
    margin-bottom: 8px;
    color: var(--white);
    font-family: 'Space Grotesk', sans-serif;
}

@media(max-width: 850px) {
    .navbar {
        align-items: flex-start;
        flex-wrap: wrap;
    }

    .nav-links {
        order: 3;
        width: 100%;
        overflow-x: auto;
        flex-wrap: nowrap;
    }

    .nav-links a {
        white-space: nowrap;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    .nav-wrap {
        padding: 10px 3%;
    }

    .container {
        padding: 25px 4% 50px;
    }

    .stats {
        gap: 9px;
    }

    .stat-card {
        padding: 16px;
    }

    .stat-number {
        font-size: 25px;
    }

    .panel {
        padding: 17px;
    }

    .filters {
        flex-direction: column;
    }

    .filters select {
        max-width: none;
    }
}
</style>
</head>

<body>

<header class="nav-wrap">
    <nav class="navbar">
        <a href="dashboard.php" class="logo">SERBIM<span>.</span></a>

        <div class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="pekerjaan.php">Pekerjaan</a>
            <a href="riwayat.php" class="active">Riwayat</a>
        </div>

        <div class="nav-user">
            <div class="avatar">
                <?= e(strtoupper(substr($namaTeknisi, 0, 1))) ?>
            </div>
            <span><?= e($namaTeknisi) ?></span>
            <a href="../auth/logout.php" title="Keluar">↗</a>
        </div>
    </nav>
</header>

<main class="container">

    <div class="eyebrow">Technician workspace / History</div>

    <h1>Riwayat Pekerjaan.</h1>

    <p class="subtitle">
        Pantau kembali pekerjaan yang telah kamu tangani di SERBIM.
    </p>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">Total Riwayat</div>
            <div class="stat-number lime">
                <?= (int)($stats['total'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Pekerjaan Selesai</div>
            <div class="stat-number">
                <?= (int)($stats['selesai'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Sudah Diambil</div>
            <div class="stat-number">
                <?= (int)($stats['diambil'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Dibatalkan</div>
            <div class="stat-number">
                <?= (int)($stats['dibatalkan'] ?? 0) ?>
            </div>
        </div>

    </section>

    <section class="panel">

        <div class="panel-header">
            <h2>Riwayat Servis</h2>
            <span class="count">
                <?= count($riwayat) ?> data ditemukan
            </span>
        </div>

        <form method="GET" class="filters">

            <div class="search">
                <input
                    type="text"
                    name="q"
                    placeholder="Cari kode booking, pelanggan, atau perangkat..."
                    value="<?= e($keyword) ?>"
                >
            </div>

            <select name="status">
                <option value="semua">Semua Status</option>
                <option value="selesai" <?= $filter === 'selesai' ? 'selected' : '' ?>>
                    Selesai
                </option>
                <option value="diambil_customer" <?= $filter === 'diambil_customer' ? 'selected' : '' ?>>
                    Sudah Diambil
                </option>
                <option value="dibatalkan" <?= $filter === 'dibatalkan' ? 'selected' : '' ?>>
                    Dibatalkan
                </option>
            </select>

            <button class="btn" type="submit">Cari Riwayat</button>

        </form>

        <div class="table-wrap">

            <?php if (count($riwayat) > 0): ?>

                <table>
                    <thead>
                        <tr>
                            <th>Kode Booking</th>
                            <th>Pelanggan</th>
                            <th>Perangkat</th>
                            <th>Layanan</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th>Detail</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($riwayat as $item): ?>

                        <tr>
                            <td>
                                <span class="booking-code">
                                    <?= e($item['kode_booking']) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($item['nama_customer'] ?? 'Pelanggan') ?>
                            </td>

                            <td>
                                <span class="device">
                                    <?= e($item['jenis_perangkat']) ?>
                                </span>
                                <span class="muted">
                                    <?= e(trim(($item['merek'] ?? '') . ' ' . ($item['model'] ?? ''))) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($item['nama_layanan'] ?? '-') ?>
                            </td>

                            <td>
                                <?= !empty($item['tanggal_kunjungan'])
                                    ? date('d/m/Y', strtotime($item['tanggal_kunjungan']))
                                    : '-' ?>
                                <span class="muted">
                                    <?= e($item['waktu_kunjungan'] ?? '') ?>
                                </span>
                            </td>

                            <td>
                                <span class="status <?= e(statusClass($item['status'])) ?>">
                                    <?= e(statusLabel($item['status'])) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    class="detail-link"
                                    href="detail_pekerjaan.php?id=<?= (int)$item['id'] ?>"
                                >
                                    Lihat Detail →
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>

            <?php else: ?>

                <div class="empty">
                    <div class="empty-icon">◷</div>
                    <h3>Belum Ada Riwayat</h3>
                    <p>
                        Riwayat pekerjaan yang sudah selesai akan muncul di sini.
                    </p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
