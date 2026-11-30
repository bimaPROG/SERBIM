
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

$adminId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $paymentId = (int)($_POST['payment_id'] ?? 0);
    $metode = $_POST['metode_pembayaran'] ?? '';
    $status = $_POST['status'] ?? '';
    $catatan = trim($_POST['catatan'] ?? '');

    $allowedMethods = ['tunai', 'transfer', 'qris', 'lainnya'];
    $allowedStatuses = ['belum_dibayar', 'lunas'];

    if ($paymentId <= 0) {
        $error = 'Transaksi tidak valid.';
    } elseif (!in_array($metode, $allowedMethods, true)) {
        $error = 'Metode pembayaran tidak valid.';
    } elseif (!in_array($status, $allowedStatuses, true)) {
        $error = 'Status pembayaran tidak valid.';
    } else {
        try {
            $check = $pdo->prepare("
                SELECT id, status
                FROM payments
                WHERE id = ?
                LIMIT 1
            ");
            $check->execute([$paymentId]);
            $payment = $check->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                $error = 'Transaksi tidak ditemukan.';
            } elseif (
                $payment['status'] === 'lunas' &&
                $status === 'belum_dibayar'
            ) {
                $error = 'Transaksi yang sudah lunas tidak dapat dikembalikan ke belum dibayar.';
            } else {
                $tanggalPembayaran = $status === 'lunas'
                    ? date('Y-m-d H:i:s')
                    : null;

                $update = $pdo->prepare("
                    UPDATE payments
                    SET
                        admin_id = ?,
                        metode_pembayaran = ?,
                        status = ?,
                        tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?),
                        catatan = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $adminId,
                    $metode,
                    $status,
                    $tanggalPembayaran,
                    $catatan !== '' ? $catatan : null,
                    $paymentId
                ]);

                $success = 'Data pembayaran berhasil diperbarui.';
            }
        } catch (PDOException $ex) {
            $error = 'Terjadi kesalahan saat memperbarui pembayaran.';
        }
    }
}

$search = trim($_GET['q'] ?? '');
$filter = $_GET['status'] ?? '';

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(
        p.kode_transaksi LIKE ?
        OR b.kode_booking LIKE ?
        OR u.nama LIKE ?
        OR u.email LIKE ?
    )";

    $keyword = "%$search%";
    array_push($params, $keyword, $keyword, $keyword, $keyword);
}

if (in_array($filter, ['belum_dibayar', 'lunas'], true)) {
    $where[] = "p.status = ?";
    $params[] = $filter;
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stats = $pdo->query("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'belum_dibayar') AS belum,
        SUM(status = 'lunas') AS lunas,
        SUM(CASE WHEN status = 'lunas' THEN total_biaya ELSE 0 END) AS pendapatan
    FROM payments
")->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT
        p.*,
        b.kode_booking,
        b.customer_id,
        u.nama AS nama_customer,
        u.email,
        s.nama_layanan
    FROM payments p
    INNER JOIN bookings b ON b.id = p.booking_id
    INNER JOIN users u ON u.id = b.customer_id
    LEFT JOIN services s ON s.id = b.service_id
    $whereSql
    ORDER BY p.created_at DESC, p.id DESC
");

$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$adminName = $_SESSION['user_nama'] ?? 'Administrator';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">
<title>Manajemen Pembayaran — SERBIM</title>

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
    grid-template-columns: repeat(4, 1fr);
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
    font-size: 27px;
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
    width: 230px;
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
    min-width: 1050px;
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
    padding: 18px;
    border-bottom: 1px solid rgba(255,255,255,.07);
    font-size: 11px;
    vertical-align: middle;
}

tbody tr:last-child td {
    border-bottom: 0;
}

.code {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
}

.sub {
    color: var(--grey);
    font-size: 10px;
    margin-top: 6px;
}

.amount {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 15px;
    font-weight: 700;
    white-space: nowrap;
}

.badge {
    display: inline-block;
    padding: 7px 10px;
    border-radius: 30px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.badge.paid {
    color: #BDF7C8;
    background: rgba(70,220,120,.12);
}

.badge.unpaid {
    color: #FFE08A;
    background: rgba(255,190,60,.12);
}

.edit-btn {
    padding: 9px 12px;
    border: 1px solid rgba(229,255,69,.3);
    border-radius: 10px;
    color: var(--lime);
    background: rgba(229,255,69,.07);
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
}

.empty {
    padding: 60px 20px;
    text-align: center;
    color: var(--grey);
}

.modal {
    position: fixed;
    inset: 0;
    z-index: 200;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(0,0,0,.72);
    backdrop-filter: blur(10px);
}

.modal.show {
    display: flex;
}

.modal-box {
    width: 100%;
    max-width: 480px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 27px;
    border: 1px solid var(--border);
    border-radius: 23px;
    background: #1b1d23;
    box-shadow: 0 25px 80px rgba(0,0,0,.5);
}

.modal-box h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 24px;
    margin-bottom: 8px;
}

.modal-box p {
    color: var(--grey);
    font-size: 11px;
    margin-bottom: 23px;
}

.form-group {
    margin-bottom: 17px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    color: #ccc;
    font-size: 11px;
}

.form-group input,
.form-group select {
    width: 100%;
}

.form-group textarea {
    width: 100%;
    min-height: 85px;
    padding: 12px;
    border: 1px solid var(--border);
    border-radius: 12px;
    outline: none;
    background: rgba(0,0,0,.2);
    color: var(--white);
    font: 12px 'Inter', sans-serif;
    resize: vertical;
}

.modal-actions {
    display: flex;
    gap: 10px;
    margin-top: 23px;
}

.modal-actions button {
    flex: 1;
    min-height: 45px;
    border: 0;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 800;
    cursor: pointer;
}

.save-btn {
    background: var(--lime);
    color: #111;
}

.cancel-btn {
    background: rgba(255,255,255,.1);
    color: var(--white);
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

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 650px) {
    .stats {
        grid-template-columns: 1fr 1fr;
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
            <a href="pembayaran.php" class="active">Pembayaran</a>
        </div>

        <div class="admin-profile">
            <div class="admin-avatar">
                <?= e(strtoupper(substr($adminName, 0, 1))) ?>
            </div>
            <span><?= e($adminName) ?></span>
        </div>
    </div>
</nav>

<main class="container">

    <div class="eyebrow">ADMINISTRATION / FINANCE</div>
    <h1>Payment<br>Management.</h1>
    <p class="subtitle">
        Kelola transaksi dan pantau pembayaran seluruh customer SERBIM.
    </p>

    <?php if ($success): ?>
        <div class="alert success"><?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">TOTAL TRANSAKSI</div>
            <span class="stat-value"><?= (int)$stats['total'] ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">BELUM DIBAYAR</div>
            <span class="stat-value"><?= (int)$stats['belum'] ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">TRANSAKSI LUNAS</div>
            <span class="stat-value lime"><?= (int)$stats['lunas'] ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">TOTAL PENDAPATAN LUNAS</div>
            <span class="stat-value lime">
                Rp <?= number_format((float)$stats['pendapatan'], 0, ',', '.') ?>
            </span>
        </div>

    </section>

    <div class="toolbar">
        <h2>Daftar Transaksi</h2>

        <form class="filters" method="GET">
            <input
                type="text"
                name="q"
                placeholder="Cari transaksi/customer..."
                value="<?= e($search) ?>"
            >

            <select name="status">
                <option value="">Semua Status</option>
                <option value="belum_dibayar" <?= $filter === 'belum_dibayar' ? 'selected' : '' ?>>
                    Belum Dibayar
                </option>
                <option value="lunas" <?= $filter === 'lunas' ? 'selected' : '' ?>>
                    Lunas
                </option>
            </select>

            <button class="search-btn" type="submit">CARI</button>
        </form>
    </div>

    <div class="table-wrap">
        <?php if (empty($payments)): ?>

            <div class="empty">
                Belum ada transaksi yang ditemukan.
            </div>

        <?php else: ?>

            <table>
                <thead>
                    <tr>
                        <th>KODE TRANSAKSI</th>
                        <th>CUSTOMER</th>
                        <th>LAYANAN</th>
                        <th>TOTAL BIAYA</th>
                        <th>METODE</th>
                        <th>STATUS</th>
                        <th>TANGGAL</th>
                        <th>AKSI</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td>
                            <div class="code"><?= e($p['kode_transaksi']) ?></div>
                            <div class="sub"><?= e($p['kode_booking']) ?></div>
                        </td>

                        <td>
                            <strong><?= e($p['nama_customer']) ?></strong>
                            <div class="sub"><?= e($p['email']) ?></div>
                        </td>

                        <td><?= e($p['nama_layanan'] ?: 'Layanan Servis') ?></td>

                        <td>
                            <div class="amount">
                                Rp <?= number_format((float)$p['total_biaya'], 0, ',', '.') ?>
                            </div>
                        </td>

                        <td>
                            <?= e($p['metode_pembayaran']
                                ? strtoupper($p['metode_pembayaran'])
                                : '-') ?>
                        </td>

                        <td>
                            <?php if ($p['status'] === 'lunas'): ?>
                                <span class="badge paid">LUNAS</span>
                            <?php else: ?>
                                <span class="badge unpaid">BELUM DIBAYAR</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= $p['tanggal_pembayaran']
                                ? e(date('d/m/Y', strtotime($p['tanggal_pembayaran'])))
                                : e(date('d/m/Y', strtotime($p['created_at']))) ?>
                        </td>

                        <td>
                            <button
                                type="button"
                                class="edit-btn"
                                onclick="openModal(
                                    <?= (int)$p['id'] ?>,
                                    '<?= e($p['kode_transaksi']) ?>',
                                    '<?= e($p['metode_pembayaran']) ?>',
                                    '<?= e($p['status']) ?>',
                                    <?= json_encode($p['catatan'] ?? '', JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>
                                )"
                            >
                                KELOLA
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

        <?php endif; ?>
    </div>

</main>

<div class="modal" id="paymentModal">
    <div class="modal-box">

        <h2>Kelola Pembayaran</h2>
        <p id="transactionLabel">Transaksi</p>

        <form method="POST">
            <input type="hidden" name="payment_id" id="paymentId">

            <div class="form-group">
                <label>Metode Pembayaran</label>
                <select name="metode_pembayaran" id="paymentMethod" required>
                    <option value="tunai">Tunai</option>
                    <option value="transfer">Transfer</option>
                    <option value="qris">QRIS</option>
                    <option value="lainnya">Lainnya</option>
                </select>
            </div>

            <div class="form-group">
                <label>Status Pembayaran</label>
                <select name="status" id="paymentStatus" required>
                    <option value="belum_dibayar">Belum Dibayar</option>
                    <option value="lunas">Lunas</option>
                </select>
            </div>

            <div class="form-group">
                <label>Catatan Transaksi</label>
                <textarea name="catatan" id="paymentNote" placeholder="Tambahkan catatan jika diperlukan..."></textarea>
            </div>

            <div class="modal-actions">
                <button type="button" class="cancel-btn" onclick="closeModal()">
                    BATAL
                </button>

                <button type="submit" class="save-btn">
                    SIMPAN PERUBAHAN
                </button>
            </div>
        </form>

    </div>
</div>

<script>
const modal = document.getElementById('paymentModal');

function openModal(id, code, method, status, note) {
    document.getElementById('paymentId').value = id;
    document.getElementById('transactionLabel').textContent = code;

    document.getElementById('paymentMethod').value = method || 'tunai';
    document.getElementById('paymentStatus').value = status;
    document.getElementById('paymentNote').value = note || '';

    const statusSelect = document.getElementById('paymentStatus');

    if (status === 'lunas') {
        statusSelect.disabled = true;
    } else {
        statusSelect.disabled = false;
    }

    modal.classList.add('show');
}

function closeModal() {
    modal.classList.remove('show');
}

modal.addEventListener('click', function(event) {
    if (event.target === modal) {
        closeModal();
    }
});

document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal();
    }
});
</script>

</body>
</html>
