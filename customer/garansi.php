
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

function tanggalIndonesia($tanggal) {
    if (!$tanggal) {
        return '-';
    }

    return date('d M Y', strtotime($tanggal));
}

function statusGaransi($status) {
    $labels = [
        'aktif' => 'Aktif',
        'kedaluwarsa' => 'Kedaluwarsa',
        'dibatalkan' => 'Dibatalkan'
    ];

    return $labels[$status] ?? ucfirst($status);
}

function classGaransi($status) {
    if ($status === 'aktif') {
        return 'success';
    }

    if ($status === 'kedaluwarsa') {
        return 'warning';
    }

    return 'danger';
}

try {
    // Profil pelanggan
    $stmt = $pdo->prepare("
        SELECT nama, foto_profil
        FROM users
        WHERE id = :id
        LIMIT 1
    ");

    $stmt->execute(['id' => $userId]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$customer) {
        header("Location: ../auth/login.php");
        exit;
    }

    // Ambil garansi milik pelanggan yang login
    $stmt = $pdo->prepare("
        SELECT
            w.id,
            w.booking_id,
            w.kode_garansi,
            w.durasi_hari,
            w.tanggal_mulai,
            w.tanggal_berakhir,
            w.ketentuan,
            w.status,
            w.created_at,
            b.kode_booking,
            b.jenis_perangkat,
            b.merek,
            b.model,
            s.nama_layanan
        FROM warranties w
        INNER JOIN bookings b
            ON b.id = w.booking_id
        LEFT JOIN services s
            ON s.id = b.service_id
        WHERE w.customer_id = :customer_id
        ORDER BY w.created_at DESC
    ");

    $stmt->execute(['customer_id' => $userId]);
    $warranties = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Statistik garansi
    $totalGaransi = count($warranties);
    $aktif = 0;
    $kedaluwarsa = 0;
    $dibatalkan = 0;

    foreach ($warranties as $item) {
        if ($item['status'] === 'aktif') {
            $aktif++;
        } elseif ($item['status'] === 'kedaluwarsa') {
            $kedaluwarsa++;
        } elseif ($item['status'] === 'dibatalkan') {
            $dibatalkan++;
        }
    }

} catch (PDOException $e) {
    die("Kesalahan database: " . e($e->getMessage()));
}

$nama = $customer['nama'] ?? 'Pelanggan';
$foto = $customer['foto_profil'] ?? '';
$inisial = strtoupper(substr($nama, 0, 1));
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
    --muted: #85868C;
    --lime: #E5FF45;
    --border: rgba(255,255,255,.11);
    --surface: rgba(255,255,255,.055);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    padding: 25px 5%;
    background:
        radial-gradient(ellipse at 10% 0%, rgba(229,255,69,.08), transparent 35%),
        radial-gradient(ellipse at 95% 30%, rgba(100,110,160,.10), transparent 35%),
        var(--bg);
    color: var(--white);
    font-family: 'Inter', sans-serif;
}

a {
    color: inherit;
    text-decoration: none;
}

/* NAVBAR */

.navbar {
    position: sticky;
    top: 18px;
    z-index: 100;
    max-width: 1450px;
    margin: 0 auto 45px;
    padding: 12px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    border: 1px solid rgba(255,255,255,.14);
    border-radius: 22px;
    background: rgba(30,32,39,.72);
    backdrop-filter: blur(25px);
    -webkit-backdrop-filter: blur(25px);
    box-shadow: 0 15px 45px rgba(0,0,0,.22);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 21px;
    font-weight: 700;
}

.brand-mark {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: var(--lime);
    color: #111318;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 7px;
}

.nav-links a {
    padding: 11px 15px;
    border-radius: 13px;
    color: #b5b5bb;
    font-size: 13px;
    font-weight: 600;
    transition: .25s;
}

.nav-links a:hover,
.nav-links a.active {
    color: var(--lime);
    background: rgba(229,255,69,.09);
}

.nav-profile {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 12px;
}

.avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    overflow: hidden;
    background: var(--lime);
    color: #111318;
    font-weight: 800;
}

.avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.mobile-toggle {
    display: none;
    padding: 9px 12px;
    border: 1px solid var(--border);
    border-radius: 12px;
    color: white;
    background: var(--surface);
    cursor: pointer;
}

/* MAIN */

.container {
    max-width: 1450px;
    margin: auto;
}

.eyebrow {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
    letter-spacing: 2px;
    margin-bottom: 12px;
}

h1 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: clamp(32px, 5vw, 49px);
    letter-spacing: -2px;
}

.description {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
    margin-top: 11px;
}

.hero {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 30px;
}

.hero-tag {
    padding: 14px 18px;
    border: 1px solid rgba(229,255,69,.20);
    border-radius: 15px;
    color: var(--lime);
    background: rgba(229,255,69,.06);
    font-family: 'DM Mono', monospace;
    font-size: 11px;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 17px;
    margin-bottom: 28px;
}

.stat-card {
    position: relative;
    overflow: hidden;
    padding: 23px;
    min-height: 135px;
    border: 1px solid var(--border);
    border-radius: 20px;
    background: var(--surface);
    transition: .25s;
}

.stat-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.25);
}

.stat-label {
    color: var(--muted);
    font-size: 11px;
    font-weight: 600;
}

.stat-number {
    margin-top: 17px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 34px;
    font-weight: 700;
}

.stat-icon {
    position: absolute;
    top: 20px;
    right: 20px;
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 12px;
    color: var(--lime);
}

/* WARRANTY CARD */

.section-heading {
    margin: 30px 0 17px;
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.warranty-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 19px;
}

.warranty-card {
    position: relative;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: rgba(255,255,255,.045);
    backdrop-filter: blur(18px);
    transition: .3s;
}

.warranty-card:hover {
    transform: translateY(-4px);
    border-color: rgba(229,255,69,.25);
}

.warranty-top {
    padding: 22px;
    border-bottom: 1px solid var(--border);
    background: linear-gradient(120deg, rgba(229,255,69,.08), transparent);
}

.warranty-top-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.warranty-label {
    color: var(--muted);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    letter-spacing: 1px;
}

.warranty-code {
    margin-top: 12px;
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 17px;
    font-weight: 500;
    overflow-wrap: anywhere;
}

.status {
    display: inline-block;
    padding: 7px 11px;
    border-radius: 30px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}

.status.success {
    color: #aaffbf;
    background: rgba(70,220,120,.10);
}

.status.warning {
    color: #ffe08a;
    background: rgba(255,190,60,.11);
}

.status.danger {
    color: #ffaaaa;
    background: rgba(255,80,80,.11);
}

.warranty-body {
    padding: 22px;
}

.device-name {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 19px;
    font-weight: 700;
}

.device-meta {
    color: var(--muted);
    font-size: 11px;
    margin-top: 7px;
}

.warranty-info {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
    margin-top: 23px;
}

.info-label {
    color: var(--muted);
    font-size: 10px;
    margin-bottom: 7px;
}

.info-value {
    font-size: 12px;
    font-weight: 600;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

.warranty-terms {
    margin-top: 21px;
    padding: 15px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: rgba(255,255,255,.025);
}

.warranty-terms h4 {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
    font-size: 10px;
    letter-spacing: 1px;
    margin-bottom: 9px;
}

.warranty-terms p {
    color: #b8b9bf;
    font-size: 11px;
    line-height: 1.8;
    white-space: pre-line;
}

.booking-code {
    margin-top: 17px;
    padding-top: 14px;
    border-top: 1px solid rgba(255,255,255,.07);
    display: flex;
    justify-content: space-between;
    gap: 10px;
    font-size: 10px;
}

.booking-code span:first-child {
    color: var(--muted);
}

.booking-code strong {
    color: var(--lime);
    font-family: 'DM Mono', monospace;
}

/* EMPTY */

.empty {
    padding: 65px 20px;
    text-align: center;
    border: 1px solid var(--border);
    border-radius: 22px;
    background: var(--surface);
}

.empty-icon {
    font-size: 40px;
    margin-bottom: 17px;
}

.empty h3 {
    font-family: 'Space Grotesk', sans-serif;
    font-size: 20px;
}

.empty p {
    max-width: 400px;
    margin: 10px auto 20px;
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
}

.primary-btn {
    display: inline-block;
    padding: 13px 19px;
    border-radius: 12px;
    background: var(--lime);
    color: #111318;
    font-size: 12px;
    font-weight: 800;
}

footer {
    max-width: 1450px;
    margin: 42px auto 10px;
    padding-top: 20px;
    border-top: 1px solid var(--border);
    color: var(--muted);
    font-size: 11px;
    display: flex;
    justify-content: space-between;
    gap: 15px;
}

@media(max-width: 850px) {
    .warranty-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 700px) {
    body {
        padding: 15px 4%;
    }

    .navbar {
        top: 10px;
        flex-wrap: wrap;
        margin-bottom: 30px;
    }

    .mobile-toggle {
        display: block;
    }

    .nav-links {
        display: none;
        width: 100%;
        flex-direction: column;
        align-items: stretch;
        order: 3;
    }

    .nav-links.show {
        display: flex;
    }

    .nav-links a {
        width: 100%;
    }

    .nav-profile {
        margin-left: auto;
    }

    .hero {
        align-items: flex-start;
        flex-direction: column;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    footer {
        flex-direction: column;
    }
}
</style>
</head>

<body>

<nav class="navbar">

    <a href="dashboard.php" class="brand">
        <span class="brand-mark">S</span>
        SERBIM<span style="color:var(--lime)">.</span>
    </a>

    <button class="mobile-toggle" id="menuToggle" type="button">☰</button>

    <div class="nav-links" id="navLinks">
        <a href="dashboard.php">Dashboard</a>
        <a href="booking.php">Buat Booking</a>
        <a href="riwayat.php">Riwayat Servis</a>
        <a href="garansi.php" class="active">Garansi</a>
    </div>

    <div class="nav-profile">
        <div class="avatar">
            <?php if (!empty($foto)): ?>
                <img src="../uploads/profil/<?= e(basename($foto)) ?>" alt="Foto profil">
            <?php else: ?>
                <?= e($inisial) ?>
            <?php endif; ?>
        </div>
        <?= e($nama) ?>
    </div>

</nav>

<main class="container">

    <section class="hero">

        <div>
            <div class="eyebrow">CUSTOMER PORTAL / WARRANTY CENTER</div>

            <h1>
                Garansi <span style="color:var(--lime)">Servis.</span>
            </h1>

            <p class="description">
                Semua informasi perlindungan dan masa garansi perangkat
                yang telah diservis di SERBIM.
            </p>
        </div>

        <div class="hero-tag">
            SERBIM / WARRANTY SYSTEM
        </div>

    </section>

    <!-- STATISTIK -->

    <section class="stats">

        <div class="stat-card">
            <div class="stat-label">TOTAL GARANSI</div>
            <div class="stat-number"><?= $totalGaransi ?></div>
            <div class="stat-icon">▤</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">GARANSI AKTIF</div>
            <div class="stat-number"><?= $aktif ?></div>
            <div class="stat-icon">✓</div>
        </div>

        <div class="stat-card">
            <div class="stat-label">KEDALUWARSA / DIBATALKAN</div>
            <div class="stat-number"><?= $kedaluwarsa + $dibatalkan ?></div>
            <div class="stat-icon">◷</div>
        </div>

    </section>

    <h2 class="section-heading">Daftar Garansi Saya</h2>

    <?php if (count($warranties) > 0): ?>

        <section class="warranty-grid">

            <?php foreach ($warranties as $warranty): ?>

                <article class="warranty-card">

                    <div class="warranty-top">

                        <div class="warranty-top-row">
                            <span class="warranty-label">
                                WARRANTY CERTIFICATE
                            </span>

                            <span class="status <?= e(classGaransi($warranty['status'])) ?>">
                                <?= e(statusGaransi($warranty['status'])) ?>
                            </span>
                        </div>

                        <div class="warranty-code">
                            <?= e($warranty['kode_garansi']) ?>
                        </div>

                    </div>

                    <div class="warranty-body">

                        <div class="device-name">
                            <?= e(trim(($warranty['merek'] ?? '') . ' ' . ($warranty['model'] ?? '')) ?: $warranty['jenis_perangkat']) ?>
                        </div>

                        <div class="device-meta">
                            <?= e($warranty['jenis_perangkat']) ?>
                            ·
                            <?= e($warranty['nama_layanan'] ?? 'Layanan servis') ?>
                        </div>

                        <div class="warranty-info">

                            <div>
                                <div class="info-label">TANGGAL MULAI</div>
                                <div class="info-value">
                                    <?= e(tanggalIndonesia($warranty['tanggal_mulai'])) ?>
                                </div>
                            </div>

                            <div>
                                <div class="info-label">TANGGAL BERAKHIR</div>
                                <div class="info-value">
                                    <?= e(tanggalIndonesia($warranty['tanggal_berakhir'])) ?>
                                </div>
                            </div>

                            <div>
                                <div class="info-label">DURASI GARANSI</div>
                                <div class="info-value">
                                    <?= (int)$warranty['durasi_hari'] ?> Hari
                                </div>
                            </div>

                            <div>
                                <div class="info-label">DIBUAT PADA</div>
                                <div class="info-value">
                                    <?= e(tanggalIndonesia($warranty['created_at'])) ?>
                                </div>
                            </div>

                        </div>

                        <div class="warranty-terms">
                            <h4>KETENTUAN GARANSI</h4>

                            <p><?= e($warranty['ketentuan'] ?: 'Tidak ada ketentuan tambahan yang dicantumkan.') ?></p>
                        </div>

                        <div class="booking-code">
                            <span>KODE BOOKING</span>
                            <strong><?= e($warranty['kode_booking']) ?></strong>
                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </section>

    <?php else: ?>

        <section class="empty">

            <div class="empty-icon">⌁</div>

            <h3>Belum Ada Garansi</h3>

            <p>
                Saat ini belum ada garansi servis yang diterbitkan
                untuk akunmu. Garansi akan muncul setelah proses
                servis dan penerbitannya dilakukan.
            </p>

            <a href="riwayat.php" class="primary-btn">
                Lihat Riwayat Servis
            </a>

        </section>

    <?php endif; ?>

</main>

<footer>
    <span>© <?= date('Y') ?> SERBIM — Your Device, Our Expertise.</span>
    <span>Customer Portal / Warranty Center</span>
</footer>

<script>
document.getElementById('menuToggle').addEventListener('click', function () {
    document.getElementById('navLinks').classList.toggle('show');
});
</script>

</body>
</html>
