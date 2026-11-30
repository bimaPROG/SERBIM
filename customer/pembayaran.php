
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

$customerId = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$stmt = $pdo->prepare("
    SELECT
        p.id,
        p.kode_transaksi,
        p.total_biaya,
        p.metode_pembayaran,
        p.status,
        p.tanggal_pembayaran,
        p.created_at,
        b.kode_booking,
        b.tanggal_kunjungan,
        s.nama_layanan
    FROM payments p
    INNER JOIN bookings b ON b.id = p.booking_id
    LEFT JOIN services s ON s.id = b.service_id
    WHERE b.customer_id = ?
    ORDER BY p.created_at DESC, p.id DESC
");
$stmt->execute([$customerId]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalTransaksi = count($payments);
$totalLunas = 0;
$totalBelum = 0;
$totalNominal = 0;

foreach ($payments as $payment) {
    if ($payment['status'] === 'lunas') {
        $totalLunas++;
        $totalNominal += (float)$payment['total_biaya'];
    } else {
        $totalBelum++;
    }
}

$nama = $_SESSION['user_nama'] ?? 'Customer';
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">
<title>Pembayaran — SERBIM</title>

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
    padding: 0 5%;
}

.navbar {
    max-width: 1250px;
    margin: auto;
    min-height: 68px;
    padding: 12px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(30,32,38,.72);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    box-shadow: 0 15px 50px rgba(0,0,0,.25);
}

.logo {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: -1.5px;
}

.logo span {
    color: var(--lime);
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 7px;
}

.nav-links a {
    color: #aaa;
    font-size: 12px;
    padding: 11px 14px;
    border-radius: 13px;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--white);
    background: rgba(255,255,255,.09);
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
    color: var(--grey);
}

.profile-icon {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--lime);
    color: #111;
    font-weight: 800;
}

.container {
    max-width: 1250px;
    padding: 55px 5% 80px;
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
    font-size: clamp(35px, 5vw, 58px);
    letter-spacing: -2.5px;
    line-height: 1.05;
}

.subtitle {
    color: var(--grey);
    margin-top: 13px;
    font-size: 14px;
    line-height: 1.7;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin: 38px 0;
}

.stat-card {
    padding: 24px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: var(--glass);
    backdrop-filter: blur(18px);
    transition: .3s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.4);
}

.stat-label {
    color: var(--grey);
    font-size: 12px;
}

.stat-value {
    display: block;
    margin-top: 15px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 30px;
    font-weight: 700;
}

.stat-value.lime {
    color: var(--lime);
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 42px 0 18px;
    gap: 15px;
}

.section-heading h2 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 23px;
}

.count {
    color: var(--grey);
    font-size: 12px;
}

.payment-list {
    display: grid;
    gap: 14px;
}

.payment-card {
    padding: 23px;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(255,255,255,.045);
    backdrop-filter: blur(15px);
    transition: .25s;
}

.payment-card:hover {
    border-color: rgba(229,255,69,.3);
    transform: translateY(-2px);
}

.payment-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
}

.transaction-code {
    font-family: 'DM Mono', monospace;
    color: var(--lime);
    font-size: 12px;
}

.booking-code {
    margin-top: 8px;
    font-size: 13px;
    color: var(--grey);
}

.status {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .6px;
    padding: 8px 12px;
    border-radius: 30px;
    white-space: nowrap;
}

.status.lunas {
    color: #BDF7C8;
    background: rgba(70,220,120,.12);
    border: 1px solid rgba(70,220,120,.2);
}

.status.belum {
    color: #FFE08A;
    background: rgba(255,190,60,.12);
    border: 1px solid rgba(255,190,60,.2);
}

.payment-bottom {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 15px;
    margin-top: 25px;
    padding-top: 18px;
    border-top: 1px solid var(--border);
}

.service-name {
    font-size: 13px;
    font-weight: 600;
}

.payment-date {
    color: var(--grey);
    font-size: 11px;
    margin-top: 7px;
}

.amount-label {
    color: var(--grey);
    font-size: 10px;
    text-align: right;
}

.amount {
    color: var(--white);
    font-family: 'Space Grotesk', sans-serif;
    font-size: 22px;
    font-weight: 700;
    margin-top: 5px;
    text-align: right;
}

.empty {
    text-align: center;
    padding: 65px 20px;
    border: 1px dashed var(--border);
    border-radius: 24px;
    background: rgba(255,255,255,.025);
}

.empty-icon {
    font-size: 38px;
    margin-bottom: 18px;
}

.empty h3 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 22px;
}

.empty p {
    color: var(--grey);
    font-size: 13px;
    margin-top: 10px;
    line-height: 1.7;
}

.empty a {
    display: inline-block;
    margin-top: 22px;
    padding: 12px 18px;
    color: #111;
    background: var(--lime);
    border-radius: 12px;
    font-size: 12px;
    font-weight: 800;
}

@media(max-width: 750px) {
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

    .profile span {
        display: none;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .container {
        padding-top: 40px;
    }

    .payment-card {
        padding: 18px;
    }

    .payment-bottom {
        align-items: flex-start;
        flex-direction: column;
    }

    .amount,
    .amount-label {
        text-align: left;
    }
}
</style>
</head>

<body>

<nav class="nav-wrap">
    <div class="navbar">
        <a href="dashboard.php" class="logo">SERB<span>BIM</span></a>

        <div class="nav-links">
            <a href="dashboard.php">Dashboard</a>
            <a href="booking.php">Booking</a>
            <a href="riwayat.php">Riwayat</a>
            <a href="garansi.php">Garansi</a>
            <a href="pembayaran.php" class="active">Pembayaran</a>
        </div>

        <div class="profile">
            <div class="profile-icon">
                <?= strtoupper(substr($nama, 0, 1)) ?>
            </div>
            <span><?= e($nama) ?></span>
        </div>
    </div>
</nav>

<main class="container">

    <div class="eyebrow">CUSTOMER / FINANCIAL</div>
    <h1>Riwayat<br>Pembayaran.</h1>
    <p class="subtitle">
        Pantau transaksi servis perangkatmu dalam satu tempat.
    </p>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-label">Total Transaksi</div>
            <span class="stat-value"><?= $totalTransaksi ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">Belum Dibayar</div>
            <span class="stat-value"><?= $totalBelum ?></span>
        </div>

        <div class="stat-card">
            <div class="stat-label">Total Pembayaran Lunas</div>
            <span class="stat-value lime">
                Rp <?= number_format($totalNominal, 0, ',', '.') ?>
            </span>
        </div>
    </section>

    <div class="section-heading">
        <h2>Semua Transaksi</h2>
        <span class="count"><?= $totalTransaksi ?> transaksi</span>
    </div>

    <?php if (empty($payments)): ?>

        <div class="empty">
            <div class="empty-icon">⌁</div>
            <h3>Belum Ada Transaksi</h3>
            <p>
                Transaksi pembayaran akan muncul di sini setelah
                admin membuat tagihan untuk booking servis kamu.
            </p>
            <a href="riwayat.php">Lihat Riwayat Booking</a>
        </div>

    <?php else: ?>

        <div class="payment-list">

            <?php foreach ($payments as $payment): ?>

                <article class="payment-card">

                    <div class="payment-top">
                        <div>
                            <div class="transaction-code">
                                <?= e($payment['kode_transaksi']) ?>
                            </div>

                            <div class="booking-code">
                                Booking: <?= e($payment['kode_booking']) ?>
                            </div>
                        </div>

                        <?php if ($payment['status'] === 'lunas'): ?>
                            <span class="status lunas">LUNAS</span>
                        <?php else: ?>
                            <span class="status belum">BELUM DIBAYAR</span>
                        <?php endif; ?>
                    </div>

                    <div class="payment-bottom">
                        <div>
                            <div class="service-name">
                                <?= e($payment['nama_layanan'] ?: 'Layanan Servis') ?>
                            </div>

                            <div class="payment-date">
                                <?= $payment['tanggal_pembayaran']
                                    ? 'Dibayar: ' . e(date('d M Y, H:i', strtotime($payment['tanggal_pembayaran'])))
                                    : 'Dibuat: ' . e(date('d M Y', strtotime($payment['created_at']))) ?>
                            </div>

                            <div class="payment-date">
                                Metode:
                                <?= e($payment['metode_pembayaran']
                                    ? strtoupper($payment['metode_pembayaran'])
                                    : 'Belum ditentukan') ?>
                            </div>
                        </div>

                        <div>
                            <div class="amount-label">TOTAL TAGIHAN</div>
                            <div class="amount">
                                Rp <?= number_format((float)$payment['total_biaya'], 0, ',', '.') ?>
                            </div>
                        </div>
                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

</body>
</html>
