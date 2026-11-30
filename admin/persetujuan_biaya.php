
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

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

$adminId = (int) $_SESSION['user_id'];

// ==========================================
// 2. HELPER
// ==========================================

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiah($value) {
    return 'Rp ' . number_format((float) $value, 0, ',', '.');
}

function statusLabel($status) {
    $labels = [
        'menunggu_persetujuan_admin' => 'Menunggu Review',
        'disetujui_admin' => 'Disetujui Admin',
        'ditolak' => 'Perlu Revisi',
        'draft' => 'Draft'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

// ==========================================
// 3. CSRF
// ==========================================

if (empty($_SESSION['csrf_persetujuan'])) {
    $_SESSION['csrf_persetujuan'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_persetujuan'];

$success = '';
$error = '';

// ==========================================
// 4. PROSES PERSETUJUAN / PENOLAKAN
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $estimateId = filter_input(INPUT_POST, 'estimate_id', FILTER_VALIDATE_INT);
    $action = $_POST['action'] ?? '';
    $catatanAdmin = trim($_POST['catatan_admin'] ?? '');

    if (!hash_equals($csrf, $token)) {
        $error = 'Sesi tidak valid. Silakan muat ulang halaman.';
    } elseif (!$estimateId || !in_array($action, ['approve', 'reject'], true)) {
        $error = 'Permintaan tidak valid.';
    } elseif ($action === 'reject' && $catatanAdmin === '') {
        $error = 'Catatan revisi wajib diisi ketika menolak pengajuan.';
    } else {

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT
                    pe.id,
                    pe.booking_id,
                    pe.inspection_id,
                    pe.status
                FROM price_estimates pe
                WHERE pe.id = ?
                FOR UPDATE
            ");

            $stmt->execute([$estimateId]);
            $estimate = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$estimate) {
                throw new Exception('Pengajuan estimasi tidak ditemukan.');
            }

            if ($estimate['status'] !== 'menunggu_persetujuan_admin') {
                throw new Exception('Pengajuan ini sudah pernah diproses.');
            }

            $bookingId = (int) $estimate['booking_id'];
            $inspectionId = (int) $estimate['inspection_id'];

            // Pastikan pemeriksaan terkait masih ada
            $stmtCheck = $pdo->prepare("
                SELECT id
                FROM inspections
                WHERE id = ?
                  AND booking_id = ?
                FOR UPDATE
            ");

            $stmtCheck->execute([$inspectionId, $bookingId]);

            if (!$stmtCheck->fetch()) {
                throw new Exception('Data pemeriksaan tidak ditemukan.');
            }

            if ($action === 'approve') {

                // Admin menyetujui estimasi.
                // Booking tetap menunggu persetujuan pelanggan.
                $stmtEstimate = $pdo->prepare("
                    UPDATE price_estimates
                    SET
                        status = 'disetujui_admin',
                        admin_id = ?,
                        catatan = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmtEstimate->execute([
                    $adminId,
                    $catatanAdmin,
                    $estimateId
                ]);

                $stmtInspection = $pdo->prepare("
                    UPDATE inspections
                    SET
                        status = 'disetujui',
                        updated_at = NOW()
                    WHERE id = ?
                      AND booking_id = ?
                ");

                $stmtInspection->execute([
                    $inspectionId,
                    $bookingId
                ]);

                $success = 'Estimasi biaya berhasil disetujui. Booking tetap menunggu persetujuan pelanggan.';

            } else {

                // Penolakan dikembalikan menjadi draft
                // agar teknisi dapat memperbaiki pemeriksaan.
                $stmtEstimate = $pdo->prepare("
                    UPDATE price_estimates
                    SET
                        status = 'ditolak',
                        admin_id = ?,
                        catatan = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmtEstimate->execute([
                    $adminId,
                    $catatanAdmin,
                    $estimateId
                ]);

                $stmtInspection = $pdo->prepare("
                    UPDATE inspections
                    SET
                        status = 'draft',
                        updated_at = NOW()
                    WHERE id = ?
                      AND booking_id = ?
                ");

                $stmtInspection->execute([
                    $inspectionId,
                    $bookingId
                ]);

                $stmtBooking = $pdo->prepare("
                    UPDATE bookings
                    SET
                        status = 'sedang_diperiksa',
                        updated_at = NOW()
                    WHERE id = ?
                ");

                $stmtBooking->execute([$bookingId]);

                $success = 'Pengajuan ditolak dan dikembalikan kepada teknisi untuk revisi.';
            }

            $pdo->commit();

        } catch (Throwable $exception) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $exception->getMessage();
        }
    }
}

// ==========================================
// 5. STATISTIK
// ==========================================

$stmtStats = $pdo->query("
    SELECT
        COUNT(*) AS total,

        SUM(CASE
            WHEN status = 'menunggu_persetujuan_admin'
            THEN 1 ELSE 0
        END) AS pending,

        SUM(CASE
            WHEN status = 'disetujui_admin'
            THEN 1 ELSE 0
        END) AS approved,

        SUM(CASE
            WHEN status = 'ditolak'
            THEN 1 ELSE 0
        END) AS rejected

    FROM price_estimates
");

$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

// ==========================================
// 6. DATA PENGAJUAN
// ==========================================

$stmtList = $pdo->query("
    SELECT
        pe.id AS estimate_id,
        pe.booking_id,
        pe.inspection_id,
        pe.biaya_jasa,
        pe.biaya_sparepart,
        pe.biaya_pemeriksaan,
        pe.total_biaya,
        pe.catatan,
        pe.status AS estimate_status,
        pe.created_at,

        b.kode_booking,
        b.jenis_perangkat,
        b.merek,
        b.model,
        b.deskripsi_kerusakan,
        b.status AS booking_status,

        customer.nama AS nama_customer,

        technician_user.nama AS nama_teknisi,

        i.kondisi_awal,
        i.hasil_pemeriksaan,
        i.penyebab_kerusakan,
        i.rekomendasi_perbaikan

    FROM price_estimates pe

    INNER JOIN bookings b
        ON b.id = pe.booking_id

    INNER JOIN users customer
        ON customer.id = b.customer_id

    INNER JOIN technicians t
        ON t.id = pe.technician_id

    INNER JOIN users technician_user
        ON technician_user.id = t.user_id

    INNER JOIN inspections i
        ON i.id = pe.inspection_id

    ORDER BY
        CASE
            WHEN pe.status = 'menunggu_persetujuan_admin' THEN 0
            ELSE 1
        END,
        pe.created_at DESC
");

$estimates = $stmtList->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// 7. DETAIL PENGAJUAN
// ==========================================

$selectedId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$selected = null;

if ($selectedId) {
    foreach ($estimates as $item) {
        if ((int) $item['estimate_id'] === $selectedId) {
            $selected = $item;
            break;
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="theme-color" content="#111318">

<title>Persetujuan Biaya — SERBIM</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
:root {
    --dark: #111318;
    --paper: #F2F0EA;
    --lime: #E5FF45;
    --muted: #85868C;
    --glass: rgba(255,255,255,.68);
    --border: rgba(17,19,24,.09);
    --heading: 'Space Grotesk', sans-serif;
    --body: 'Inter', sans-serif;
    --mono: 'DM Mono', monospace;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    background:
        radial-gradient(circle at 10% 0%, rgba(229,255,69,.13), transparent 28%),
        var(--paper);
    color: var(--dark);
    font-family: var(--body);
}

a {
    text-decoration: none;
    color: inherit;
}

button, textarea {
    font: inherit;
}

/* TOP LIQUID GLASS NAVBAR */

.nav-wrap {
    position: sticky;
    top: 15px;
    z-index: 100;
    padding: 15px 4%;
}

.navbar {
    max-width: 1450px;
    margin: auto;
    min-height: 70px;
    padding: 10px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    background: rgba(255,255,255,.68);
    backdrop-filter: blur(24px);
    -webkit-backdrop-filter: blur(24px);
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 22px;
    box-shadow: 0 12px 35px rgba(17,19,24,.07);
}

.brand {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
}

.brand-symbol {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    background: var(--dark);
    color: var(--lime);
    border-radius: 12px;
    font: 700 20px var(--heading);
}

.brand-name {
    font: 700 19px var(--heading);
    letter-spacing: 1px;
}

.brand-name span {
    color: #A4B900;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 5px;
}

.nav-link {
    padding: 12px 14px;
    color: #777A82;
    border-radius: 12px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
    transition: .2s;
}

.nav-link:hover,
.nav-link.active {
    background: var(--dark);
    color: var(--lime);
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 10px;
}

.admin-avatar {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--lime);
    font-weight: 800;
}

.admin-name {
    font-size: 11px;
    font-weight: 700;
}

.admin-role {
    display: block;
    font-size: 9px;
    color: var(--muted);
    margin-top: 4px;
}

.logout {
    width: 37px;
    height: 37px;
    display: grid;
    place-items: center;
    border-radius: 11px;
    background: rgba(255,100,100,.09);
    color: #C54D4D;
}

/* MAIN */

.main {
    max-width: 1370px;
    margin: auto;
    padding: 35px 4% 30px;
}

.breadcrumb {
    color: var(--muted);
    font: 10px var(--mono);
    letter-spacing: 1px;
    margin-bottom: 12px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 20px;
    margin-bottom: 27px;
}

.heading h1 {
    font: 700 clamp(27px, 4vw, 39px) var(--heading);
    letter-spacing: -1.5px;
}

.heading h1 span {
    color: #9EAF16;
}

.heading p {
    color: var(--muted);
    font-size: 12px;
    line-height: 1.7;
    margin-top: 8px;
}

.heading-tag {
    padding: 11px 14px;
    border-radius: 30px;
    background: rgba(229,255,69,.4);
    font: 10px var(--mono);
    white-space: nowrap;
}

/* ALERT */

.alert {
    padding: 14px 17px;
    border-radius: 13px;
    margin-bottom: 18px;
    font-size: 11px;
    line-height: 1.7;
}

.alert.success {
    background: #E0F5E6;
    color: #22683A;
}

.alert.error {
    background: #FFE7E7;
    color: #A52F2F;
}

/* STATS */

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 23px;
}

.stat-card {
    padding: 20px;
    background: var(--glass);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 19px;
    box-shadow: 0 9px 30px rgba(17,19,24,.035);
}

.stat-label {
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
}

.stat-number {
    font: 700 30px var(--heading);
    margin-top: 17px;
}

.stat-note {
    color: var(--muted);
    font-size: 10px;
    margin-top: 5px;
}

/* GLASS CARD */

.glass-card {
    padding: 23px;
    margin-bottom: 20px;
    background: var(--glass);
    backdrop-filter: blur(20px);
    border: 1px solid rgba(255,255,255,.85);
    border-radius: 20px;
    box-shadow: 0 9px 30px rgba(17,19,24,.035);
}

.section-title {
    font: 700 18px var(--heading);
}

.section-subtitle {
    margin-top: 6px;
    color: var(--muted);
    font-size: 10px;
    line-height: 1.7;
}

/* TABLE */

.table-wrap {
    overflow-x: auto;
    margin-top: 20px;
}

table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
}

th {
    padding: 14px 12px;
    text-align: left;
    color: var(--muted);
    font: 9px var(--mono);
    letter-spacing: 1px;
    border-bottom: 1px solid var(--border);
}

td {
    padding: 16px 12px;
    font-size: 11px;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
}

tr:last-child td {
    border-bottom: none;
}

.code {
    font: 10px var(--mono);
    font-weight: 500;
}

.customer {
    font-weight: 700;
    margin-bottom: 5px;
}

.sub {
    color: var(--muted);
    font-size: 10px;
}

.money {
    font-weight: 800;
    white-space: nowrap;
}

.status {
    display: inline-block;
    padding: 7px 9px;
    border-radius: 8px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}

.status.pending {
    background: #FFF0CC;
    color: #956500;
}

.status.approved {
    background: #DDF5E4;
    color: #267342;
}

.status.rejected {
    background: #FFE2E2;
    color: #B43C3C;
}

.detail-link {
    display: inline-block;
    padding: 9px 12px;
    background: var(--dark);
    color: var(--lime);
    border-radius: 9px;
    font-size: 9px;
    font-weight: 800;
}

/* DETAIL */

.detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 17px;
    margin-top: 22px;
}

.detail-item {
    padding: 14px;
    background: rgba(255,255,255,.65);
    border: 1px solid var(--border);
    border-radius: 13px;
}

.detail-item.full {
    grid-column: 1 / -1;
}

.detail-item label {
    display: block;
    color: var(--muted);
    font: 9px var(--mono);
    letter-spacing: .7px;
    margin-bottom: 9px;
}

.detail-item p {
    font-size: 11px;
    line-height: 1.8;
    overflow-wrap: anywhere;
}

.cost-list {
    margin-top: 20px;
    padding: 18px;
    background: var(--dark);
    color: white;
    border-radius: 15px;
}

.cost-row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 9px 0;
    color: #D2D3D6;
    font-size: 11px;
}

.cost-total {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding-top: 15px;
    margin-top: 8px;
    border-top: 1px solid rgba(255,255,255,.2);
    font-weight: 800;
}

.cost-total strong {
    color: var(--lime);
    font: 700 22px var(--heading);
}

.review-form {
    margin-top: 20px;
}

.review-form label {
    display: block;
    font-size: 11px;
    font-weight: 700;
    margin-bottom: 9px;
}

.review-form textarea {
    width: 100%;
    min-height: 95px;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 12px;
    outline: none;
    background: rgba(255,255,255,.85);
    resize: vertical;
    font-size: 11px;
}

.review-form textarea:focus {
    border-color: #B5C82A;
    box-shadow: 0 0 0 3px rgba(229,255,69,.18);
}

.review-actions {
    display: flex;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 15px;
}

.btn {
    padding: 13px 18px;
    border: none;
    border-radius: 11px;
    cursor: pointer;
    font-size: 10px;
    font-weight: 800;
}

.btn-approve {
    background: var(--dark);
    color: var(--lime);
}

.btn-reject {
    background: #FFE2E2;
    color: #A52F2F;
}

.back-link {
    display: inline-block;
    margin-top: 16px;
    color: var(--muted);
    font-size: 10px;
    font-weight: 700;
}

.empty {
    padding: 45px 15px;
    text-align: center;
    color: var(--muted);
    font-size: 11px;
    line-height: 1.8;
}

.footer {
    text-align: center;
    padding: 25px 10px;
    color: var(--muted);
    font: 9px var(--mono);
    letter-spacing: 1px;
}

@media(max-width: 1050px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .navbar {
        flex-wrap: wrap;
    }
}

@media(max-width: 760px) {
    .nav-wrap {
        top: 5px;
        padding: 10px 3%;
    }

    .navbar {
        gap: 12px;
        padding: 12px;
    }

    .nav-links {
        order: 3;
        width: 100%;
        overflow-x: auto;
        border-top: 1px solid var(--border);
        padding-top: 8px;
    }

    .admin-name,
    .admin-role {
        display: none;
    }

    .main {
        padding: 25px 4% 20px;
    }

    .heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .detail-grid {
        grid-template-columns: 1fr;
    }

    .detail-item.full {
        grid-column: auto;
    }
}

@media(max-width: 480px) {
    .stats {
        gap: 10px;
    }

    .stat-card {
        padding: 15px;
    }

    .stat-number {
        font-size: 25px;
    }

    .glass-card {
        padding: 17px 14px;
    }

    .review-actions {
        flex-direction: column;
    }

    .review-actions .btn {
        width: 100%;
    }
}
</style>
</head>

<body>

<!-- NAVBAR -->

<div class="nav-wrap">
    <header class="navbar">

        <a href="dashboard.php" class="brand">
            <div class="brand-symbol">S.</div>
            <div class="brand-name">SERBIM<span>.</span></div>
        </a>

        <nav class="nav-links">
            <a href="dashboard.php" class="nav-link">Overview</a>
            <a href="booking.php" class="nav-link">Booking</a>
            <a href="teknisi.php" class="nav-link">Technicians</a>
            <a href="perbaikan.php" class="nav-link">Repairs</a>
            <a href="persetujuan_biaya.php" class="nav-link active">Approval</a>
            <a href="laporan.php" class="nav-link">Reports</a>
        </nav>

        <div class="nav-right">
            <div class="admin-avatar">A</div>
            <div>
                <div class="admin-name">Administrator</div>
                <span class="admin-role">ADMIN ACCESS</span>
            </div>
            <a href="../auth/logout.php"
               class="logout"
               onclick="return confirm('Yakin ingin logout?')"
               title="Logout">↗</a>
        </div>

    </header>
</div>


<main class="main">

    <div class="breadcrumb">
        SERBIM / ADMIN / COST APPROVAL
    </div>

    <section class="heading">
        <div>
            <h1>Cost <span>Approval.</span></h1>
            <p>
                Periksa hasil pemeriksaan teknisi dan estimasi biaya
                sebelum diteruskan ke pelanggan.
            </p>
        </div>

        <div class="heading-tag">ADMIN WORKSPACE</div>
    </section>


    <?php if ($success): ?>
        <div class="alert success">✓ <?= e($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">! <?= e($error) ?></div>
    <?php endif; ?>


    <!-- STATISTICS -->

    <section class="stats">

        <article class="stat-card">
            <div class="stat-label">TOTAL PENGAJUAN</div>
            <div class="stat-number"><?= (int)($stats['total'] ?? 0) ?></div>
            <div class="stat-note">Seluruh estimasi biaya</div>
        </article>

        <article class="stat-card">
            <div class="stat-label">MENUNGGU REVIEW</div>
            <div class="stat-number"><?= (int)($stats['pending'] ?? 0) ?></div>
            <div class="stat-note">Perlu tindakan admin</div>
        </article>

        <article class="stat-card">
            <div class="stat-label">DISETUJUI</div>
            <div class="stat-number"><?= (int)($stats['approved'] ?? 0) ?></div>
            <div class="stat-note">Disetujui administrator</div>
        </article>

        <article class="stat-card">
            <div class="stat-label">PERLU REVISI</div>
            <div class="stat-number"><?= (int)($stats['rejected'] ?? 0) ?></div>
            <div class="stat-note">Dikembalikan ke teknisi</div>
        </article>

    </section>


    <?php if ($selected): ?>

        <!-- DETAIL PENGAJUAN -->

        <section class="glass-card">

            <h2 class="section-title">Review Inspection.</h2>
            <p class="section-subtitle">
                Periksa informasi berikut sebelum mengambil keputusan.
            </p>

            <div class="detail-grid">

                <div class="detail-item">
                    <label>KODE BOOKING</label>
                    <p><?= e($selected['kode_booking']) ?></p>
                </div>

                <div class="detail-item">
                    <label>PELANGGAN</label>
                    <p><?= e($selected['nama_customer']) ?></p>
                </div>

                <div class="detail-item">
                    <label>TEKNISI</label>
                    <p><?= e($selected['nama_teknisi']) ?></p>
                </div>

                <div class="detail-item">
                    <label>PERANGKAT</label>
                    <p>
                        <?= e($selected['jenis_perangkat']) ?>
                        — <?= e(trim(($selected['merek'] ?? '') . ' ' . ($selected['model'] ?? ''))) ?>
                    </p>
                </div>

                <div class="detail-item full">
                    <label>KELUHAN PELANGGAN</label>
                    <p><?= nl2br(e($selected['deskripsi_kerusakan'] ?? '-')) ?></p>
                </div>

                <div class="detail-item full">
                    <label>KONDISI AWAL</label>
                    <p><?= nl2br(e($selected['kondisi_awal'])) ?></p>
                </div>

                <div class="detail-item full">
                    <label>HASIL PEMERIKSAAN</label>
                    <p><?= nl2br(e($selected['hasil_pemeriksaan'])) ?></p>
                </div>

                <div class="detail-item">
                    <label>PENYEBAB KERUSAKAN</label>
                    <p><?= nl2br(e($selected['penyebab_kerusakan'])) ?></p>
                </div>

                <div class="detail-item">
                    <label>REKOMENDASI PERBAIKAN</label>
                    <p><?= nl2br(e($selected['rekomendasi_perbaikan'])) ?></p>
                </div>

            </div>


            <div class="cost-list">

                <div class="cost-row">
                    <span>Biaya Jasa</span>
                    <strong><?= rupiah($selected['biaya_jasa']) ?></strong>
                </div>

                <div class="cost-row">
                    <span>Biaya Sparepart</span>
                    <strong><?= rupiah($selected['biaya_sparepart']) ?></strong>
                </div>

                <div class="cost-row">
                    <span>Biaya Pemeriksaan</span>
                    <strong><?= rupiah($selected['biaya_pemeriksaan']) ?></strong>
                </div>

                <div class="cost-total">
                    <span>TOTAL ESTIMASI</span>
                    <strong><?= rupiah($selected['total_biaya']) ?></strong>
                </div>

            </div>


            <?php if ($selected['estimate_status'] === 'menunggu_persetujuan_admin'): ?>

                <form method="POST" class="review-form">

                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="estimate_id" value="<?= (int)$selected['estimate_id'] ?>">

                    <label>Catatan Administrator</label>

                    <textarea
                        name="catatan_admin"
                        placeholder="Tambahkan catatan persetujuan atau alasan revisi..."
                    ></textarea>

                    <div class="review-actions">

                        <button
                            type="submit"
                            name="action"
                            value="reject"
                            class="btn btn-reject"
                            onclick="return confirm('Tolak pengajuan ini dan kembalikan kepada teknisi untuk revisi?')"
                        >
                            TOLAK / MINTA REVISI
                        </button>

                        <button
                            type="submit"
                            name="action"
                            value="approve"
                            class="btn btn-approve"
                            onclick="return confirm('Setujui estimasi biaya ini?')"
                        >
                            SETUJUI ESTIMASI ↗
                        </button>

                    </div>

                </form>

            <?php else: ?>

                <div class="alert success" style="margin-top:20px">
                    Status pengajuan: <?= e(statusLabel($selected['estimate_status'])) ?>
                </div>

                <p class="section-subtitle">
                    Pengajuan ini sudah diproses dan tidak dapat diproses kembali.
                </p>

            <?php endif; ?>

            <a href="persetujuan_biaya.php" class="back-link">
                ← KEMBALI KE DAFTAR PENGAJUAN
            </a>

        </section>

    <?php endif; ?>


    <!-- LIST PENGAJUAN -->

    <section class="glass-card">

        <h2 class="section-title">Submitted Estimates.</h2>
        <p class="section-subtitle">
            Daftar seluruh estimasi biaya yang dikirim oleh teknisi.
        </p>

        <?php if ($estimates): ?>

            <div class="table-wrap">

                <table>
                    <thead>
                        <tr>
                            <th>BOOKING</th>
                            <th>PELANGGAN</th>
                            <th>TEKNISI</th>
                            <th>TOTAL ESTIMASI</th>
                            <th>STATUS</th>
                            <th>AKSI</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($estimates as $item): ?>

                        <?php
                            $statusClass = 'pending';

                            if ($item['estimate_status'] === 'disetujui_admin') {
                                $statusClass = 'approved';
                            } elseif ($item['estimate_status'] === 'ditolak') {
                                $statusClass = 'rejected';
                            }
                        ?>

                        <tr>

                            <td>
                                <div class="code">
                                    <?= e($item['kode_booking']) ?>
                                </div>
                            </td>

                            <td>
                                <div class="customer">
                                    <?= e($item['nama_customer']) ?>
                                </div>
                            </td>

                            <td><?= e($item['nama_teknisi']) ?></td>

                            <td class="money">
                                <?= rupiah($item['total_biaya']) ?>
                            </td>

                            <td>
                                <span class="status <?= $statusClass ?>">
                                    <?= e(statusLabel($item['estimate_status'])) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    href="persetujuan_biaya.php?id=<?= (int)$item['estimate_id'] ?>"
                                    class="detail-link"
                                >
                                    REVIEW ↗
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

        <?php else: ?>

            <div class="empty">
                Belum ada pengajuan estimasi biaya dari teknisi.
            </div>

        <?php endif; ?>

    </section>


    <footer class="footer">
        SERBIM ADMIN WORKSPACE © 2026
    </footer>

</main>

</body>
</html>
