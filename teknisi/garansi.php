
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
        exit('Data teknisi tidak ditemukan.');
    }

    $teknisiId = (int) $teknisi['id'];

    $keyword = trim($_GET['q'] ?? '');
    $filter = $_GET['status'] ?? 'semua';

    $allowedStatus = ['aktif', 'kedaluwarsa', 'dibatalkan'];

    $where = ["b.teknisi_id = ?"];
    $params = [$teknisiId];

    if ($filter !== 'semua' && in_array($filter, $allowedStatus, true)) {
        $where[] = "w.status = ?";
        $params[] = $filter;
    }

    if ($keyword !== '') {
        $where[] = "(
            w.kode_garansi LIKE ?
            OR u.nama LIKE ?
            OR b.kode_booking LIKE ?
        )";

        $search = "%{$keyword}%";
        array_push($params, $search, $search, $search);
    }

    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("
        SELECT
            w.id,
            w.booking_id,
            w.customer_id,
            w.kode_garansi,
            w.durasi_hari,
            w.tanggal_mulai,
            w.tanggal_berakhir,
            w.ketentuan,
            w.status,
            w.created_at,
            u.nama AS nama_customer,
            b.kode_booking,
            b.jenis_perangkat,
            b.merek,
            b.model
        FROM warranties w
        INNER JOIN bookings b ON b.id = w.booking_id
        LEFT JOIN users u ON u.id = w.customer_id
        WHERE {$whereSql}
        ORDER BY w.created_at DESC, w.id DESC
    ");

    $stmt->execute($params);
    $garansi = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Statistik garansi
    $stmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(w.status = 'aktif') AS aktif,
            SUM(w.status = 'kedaluwarsa') AS kedaluwarsa,
            SUM(w.status = 'dibatalkan') AS dibatalkan
        FROM warranties w
        INNER JOIN bookings b ON b.id = w.booking_id
        WHERE b.teknisi_id = ?
    ");

    $stmt->execute([$teknisiId]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $error) {
    exit('Kesalahan database: ' . e($error->getMessage()));
}

function statusClass($status) {
    return match ($status) {
        'aktif' => 'active',
        'kedaluwarsa' => 'expired',
        'dibatalkan' => 'cancelled',
        default => ''
    };
}

function tanggalIndonesia($tanggal) {
    if (!$tanggal) return '-';

    return date('d/m/Y', strtotime($tanggal));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Garansi Servis — SERBIM</title>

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
    min-width: 850px;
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
    vertical-align: middle;
}

.code {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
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

.status.active {
    color: #aaffbd;
    background: rgba(65,220,120,.12);
}

.status.expired {
    color: #ffd78b;
    background: rgba(255,180,50,.12);
}

.status.cancelled {
    color: #ff9b9b;
    background: rgba(255,70,70,.12);
}

.empty {
    padding: 55px 15px;
    text-align: center;
    color: var(--grey);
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
            <a href="riwayat.php">Riwayat</a>
            <a href="garansi.php" class="active">Garansi</a>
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

    <div class="eyebrow">Technician workspace / Warranty</div>

    <h1>Garansi Servis.</h1>

    <p class="subtitle">
        Pantau masa berlaku garansi dari pekerjaan servis yang pernah kamu tangani.
    </p>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">Total Garansi</div>
            <div class="stat-number lime">
                <?= (int)($stats['total'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Garansi Aktif</div>
            <div class="stat-number">
                <?= (int)($stats['aktif'] ?? 0) ?>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-label">Kedaluwarsa</div>
            <div class="stat-number">
                <?= (int)($stats['kedaluwarsa'] ?? 0) ?>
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
            <h2>Daftar Garansi</h2>
            <span class="count">
                <?= count($garansi) ?> data ditemukan
            </span>
        </div>

        <form method="GET" class="filters">

            <div class="search">
                <input
                    type="text"
                    name="q"
                    placeholder="Cari kode garansi, booking, atau pelanggan..."
                    value="<?= e($keyword) ?>"
                >
            </div>

            <select name="status">
                <option value="semua">Semua Status</option>
                <option value="aktif" <?= $filter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="kedaluwarsa" <?= $filter === 'kedaluwarsa' ? 'selected' : '' ?>>Kedaluwarsa</option>
                <option value="dibatalkan" <?= $filter === 'dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
            </select>

            <button class="btn" type="submit">Cari Garansi</button>

        </form>

        <div class="table-wrap">

            <?php if (count($garansi) > 0): ?>

                <table>
                    <thead>
                        <tr>
                            <th>Kode Garansi</th>
                            <th>Kode Booking</th>
                            <th>Pelanggan</th>
                            <th>Perangkat</th>
                            <th>Mulai</th>
                            <th>Berakhir</th>
                            <th>Durasi</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($garansi as $item): ?>
                        <tr>
                            <td>
                                <span class="code">
                                    <?= e($item['kode_garansi']) ?>
                                </span>
                            </td>

                            <td>
                                <?= e($item['kode_booking']) ?>
                            </td>

                            <td>
                                <?= e($item['nama_customer'] ?? 'Pelanggan') ?>
                            </td>

                            <td>
                                <?= e($item['jenis_perangkat']) ?>
                                <span class="muted">
                                    <?= e(trim(($item['merek'] ?? '') . ' ' . ($item['model'] ?? ''))) ?>
                                </span>
                            </td>

                            <td><?= e(tanggalIndonesia($item['tanggal_mulai'])) ?></td>

                            <td><?= e(tanggalIndonesia($item['tanggal_berakhir'])) ?></td>

                            <td><?= (int)$item['durasi_hari'] ?> hari</td>

                            <td>
                                <span class="status <?= e(statusClass($item['status'])) ?>">
                                    <?= e(ucfirst($item['status'])) ?>
                                </span>
                            </td>
                        </tr>

                        <?php if (!empty($item['ketentuan'])): ?>
                            <tr>
                                <td colspan="8">
                                    <span class="muted">
                                        Ketentuan: <?= e($item['ketentuan']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endif; ?>

                    <?php endforeach; ?>
                    </tbody>
                </table>

            <?php else: ?>

                <div class="empty">
                    <div style="font-size:35px;margin-bottom:15px;">◇</div>
                    <h3>Belum Ada Data Garansi</h3>
                    <p>
                        Garansi dari pekerjaan servis yang ditangani akan muncul di sini.
                    </p>
                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
