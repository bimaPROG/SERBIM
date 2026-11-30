
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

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

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $newStatus = $_POST['status'] ?? '';

    if ($customerId <= 0) {
        $error = 'Customer tidak valid.';
    } elseif (!in_array($newStatus, ['aktif', 'nonaktif'], true)) {
        $error = 'Status akun tidak valid.';
    } else {
        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE id = ? AND role = 'customer'
            LIMIT 1
        ");
        $check->execute([$customerId]);

        if (!$check->fetch()) {
            $error = 'Customer tidak ditemukan.';
        } else {
            $update = $pdo->prepare("
                UPDATE users
                SET status = ?
                WHERE id = ? AND role = 'customer'
            ");
            $update->execute([$newStatus, $customerId]);

            $success = 'Status akun customer berhasil diperbarui.';
        }
    }
}

$search = trim($_GET['q'] ?? '');
$filter = $_GET['status'] ?? '';

$where = ["role = 'customer'"];
$params = [];

if ($search !== '') {
    $where[] = "(nama LIKE ? OR email LIKE ? OR no_hp LIKE ?)";
    $keyword = "%$search%";
    array_push($params, $keyword, $keyword, $keyword);
}

if (in_array($filter, ['aktif', 'nonaktif'], true)) {
    $where[] = "status = ?";
    $params[] = $filter;
}

$whereSql = 'WHERE ' . implode(' AND ', $where);

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'aktif') AS aktif,
        SUM(status = 'nonaktif') AS nonaktif
    FROM users
    WHERE role = 'customer'
")->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT id, nama, email, no_hp, foto_profil, status, created_at
    FROM users
    $whereSql
    ORDER BY created_at DESC, id DESC
");
$stmt->execute($params);
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$adminName = $_SESSION['user_nama'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Manajemen Customer — SERBIM</title>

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
    --border: rgba(255,255,255,.12);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.09), transparent 35%),
        radial-gradient(ellipse at 90% 20%, rgba(120,140,255,.08), transparent 35%),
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
    top: 18px;
    z-index: 100;
    padding: 0 4%;
}

.navbar {
    max-width: 1350px;
    min-height: 68px;
    margin: auto;
    padding: 12px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(30,32,38,.76);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    box-shadow: 0 15px 50px rgba(0,0,0,.25);
}

.logo {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -1.5px;
    white-space: nowrap;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.nav-links a {
    color: #aaa;
    font-size: 11px;
    padding: 11px 12px;
    border-radius: 13px;
    transition: .25s;
    white-space: nowrap;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--white);
    background: rgba(255,255,255,.09);
}

.admin-profile {
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--grey);
    font-size: 11px;
    white-space: nowrap;
}

.admin-avatar {
    width: 35px;
    height: 35px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.container {
    max-width: 1350px;
    padding: 55px 4% 80px;
    margin: auto;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
    letter-spacing: 2px;
    margin-bottom: 15px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(35px, 5vw, 57px);
    letter-spacing: -2.5px;
    line-height: 1.05;
}

.subtitle {
    color: var(--grey);
    font-size: 13px;
    margin-top: 13px;
    line-height: 1.7;
}

.alert {
    margin-top: 25px;
    padding: 15px 18px;
    border-radius: 14px;
    font-size: 12px;
}

.success {
    color: #BDF7C8;
    background: rgba(70,220,120,.1);
    border: 1px solid rgba(70,220,120,.2);
}

.error {
    color: #FFB4B4;
    background: rgba(255,80,80,.1);
    border: 1px solid rgba(255,80,80,.2);
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin: 38px 0;
}

.stat-card {
    padding: 22px;
    border: 1px solid var(--border);
    border-radius: 21px;
    background: var(--glass);
    backdrop-filter: blur(18px);
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.35);
}

.stat-label {
    color: var(--grey);
    font-size: 11px;
}

.stat-value {
    display: block;
    margin-top: 14px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 29px;
    font-weight: 700;
}

.lime {
    color: var(--lime);
}

.toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin: 40px 0 20px;
}

.toolbar h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
}

.filters {
    display: flex;
    gap: 9px;
}

input, select {
    min-height: 43px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 12px;
    outline: none;
    background: rgba(255,255,255,.055);
    color: var(--white);
    font-family: 'Inter', sans-serif;
    font-size: 11px;
}

input {
    width: 250px;
}

select option {
    background: #202127;
}

input:focus, select:focus {
    border-color: var(--lime);
}

.search-btn {
    padding: 0 17px;
    border: 0;
    border-radius: 12px;
    background: var(--lime);
    color: #111;
    font-weight: 800;
    font-size: 11px;
    cursor: pointer;
}

.table-wrap {
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(255,255,255,.035);
    backdrop-filter: blur(18px);
}

table {
    width: 100%;
    min-width: 950px;
    border-collapse: collapse;
}

th {
    padding: 17px 18px;
    text-align: left;
    color: var(--grey);
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 1px;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 17px 18px;
    border-bottom: 1px solid rgba(255,255,255,.07);
    font-size: 11px;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: 0;
}

.customer-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.customer-avatar {
    width: 39px;
    height: 39px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    overflow: hidden;
    border-radius: 13px;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.customer-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sub {
    color: var(--grey);
    font-size: 10px;
    margin-top: 6px;
}

.badge {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 30px;
    font-size: 9px;
    font-weight: 700;
}

.badge.active {
    color: #BDF7C8;
    background: rgba(70,220,120,.12);
}

.badge.inactive {
    color: #FFB4B4;
    background: rgba(255,80,80,.12);
}

.action-form {
    display: inline;
}

.action-btn {
    padding: 9px 12px;
    border: 1px solid rgba(229,255,69,.3);
    border-radius: 10px;
    color: var(--lime);
    background: rgba(229,255,69,.07);
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.action-btn.disable {
    color: #FFB4B4;
    border-color: rgba(255,80,80,.3);
    background: rgba(255,80,80,.07);
}

.empty {
    padding: 60px 20px;
    text-align: center;
    color: var(--grey);
}

@media(max-width: 1000px) {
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
    .stats {
        grid-template-columns: 1fr;
    }

    .toolbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .filters {
        width: 100%;
        flex-wrap: wrap;
    }

    input {
        flex: 1;
        min-width: 130px;
    }

    .admin-profile span {
        display: none;
    }
}
</style>
</head>

<body>

<nav class="nav-wrap">
    <div class="navbar">
        <a href="dashboard.php" class="logo">SERB<span>BIM</span></a>

        <div class="nav-links">
            <a href="dashboard.php">Overview</a>
            <a href="booking.php">Booking</a>
            <a href="teknisi.php">Technicians</a>
            <a href="perbaikan.php">Perbaikan</a>
            <a href="persetujuan_biaya.php">Persetujuan</a>
            <a href="pembayaran.php">Pembayaran</a>
            <a href="customer.php" class="active">Customer</a>
        </div>

        <div class="admin-profile">
            <div class="admin-avatar">
                <?= e(strtoupper(substr($_SESSION['user_nama'] ?? 'A', 0, 1))) ?>
            </div>
            <span><?= e($_SESSION['user_nama'] ?? 'Administrator') ?></span>
        </div>
    </div>
</nav>

<main class="container">

    <div class="eyebrow">ADMINISTRATION / CUSTOMERS</div>
    <h1>Customer<br>Management.</h1>
    <p class="subtitle">
        Kelola data akun dan pantau seluruh customer SERBIM.
    </p>

    <?php if ($success): ?>
        <div class="alert success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-label">TOTAL CUSTOMER</div>
            <span class="stat-value"><?= (int)$stats['total'] ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">AKUN AKTIF</div>
            <span class="stat-value lime"><?= (int)$stats['aktif'] ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">AKUN NONAKTIF</div>
            <span class="stat-value"><?= (int)$stats['nonaktif'] ?></span>
        </div>
    </section>

    <div class="toolbar">
        <h2>Daftar Customer</h2>

        <form class="filters" method="GET">
            <input
                type="text"
                name="q"
                placeholder="Cari nama, email, nomor HP..."
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>
                <option value="aktif" <?= $filter === 'aktif' ? 'selected' : '' ?>>
                    Aktif
                </option>
                <option value="nonaktif" <?= $filter === 'nonaktif' ? 'selected' : '' ?>>
                    Nonaktif
                </option>
            </select>

            <button type="submit" class="search-btn">CARI</button>
        </form>
    </div>

    <div class="table-wrap">

        <?php if (empty($customers)): ?>

            <div class="empty">
                Belum ada customer yang ditemukan.
            </div>

        <?php else: ?>

            <table>
                <thead>
                    <tr>
                        <th>CUSTOMER</th>
                        <th>EMAIL</th>
                        <th>NOMOR HP</th>
                        <th>TANGGAL DAFTAR</th>
                        <th>STATUS</th>
                        <th>AKSI</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach ($customers as $customer): ?>
                    <tr>
                        <td>
                            <div class="customer-info">
                                <div class="customer-avatar">
                                    <?php
                                    $foto = $customer['foto_profil'] ?? '';
                                    $fotoUrl = '';

                                    if ($foto !== '') {
                                        $fotoUrl = '../' . ltrim($foto, '/');
                                    }
                                    ?>

                                    <?php if ($fotoUrl): ?>
                                        <img src="<?= e($fotoUrl) ?>" alt="Foto customer">
                                    <?php else: ?>
                                        <?= e(strtoupper(substr($customer['nama'], 0, 1))) ?>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <strong><?= e($customer['nama']) ?></strong>
                                    <div class="sub">ID #<?= (int)$customer['id'] ?></div>
                                </div>
                            </div>
                        </td>

                        <td><?= e($customer['email']) ?></td>

                        <td><?= e($customer['no_hp'] ?: '-') ?></td>

                        <td>
                            <?= e(date('d M Y', strtotime($customer['created_at']))) ?>
                        </td>

                        <td>
                            <?php if ($customer['status'] === 'aktif'): ?>
                                <span class="badge active">AKTIF</span>
                            <?php else: ?>
                                <span class="badge inactive">NONAKTIF</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <form
                                method="POST"
                                class="action-form"
                                onsubmit="return confirm('Yakin ingin mengubah status akun customer ini?')"
                            >
                                <input
                                    type="hidden"
                                    name="customer_id"
                                    value="<?= (int)$customer['id'] ?>"
                                >

                                <?php if ($customer['status'] === 'aktif'): ?>
                                    <input type="hidden" name="status" value="nonaktif">
                                    <button type="submit" class="action-btn disable">
                                        NONAKTIFKAN
                                    </button>
                                <?php else: ?>
                                    <input type="hidden" name="status" value="aktif">
                                    <button type="submit" class="action-btn">
                                        AKTIFKAN
                                    </button>
                                <?php endif; ?>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>

    </div>

</main>

</body>
</html>
