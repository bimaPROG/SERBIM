
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

require_once __DIR__ . '/../koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ==========================================
// 1. AUTH
// ==========================================

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['user_role'] ?? '') !== 'teknisi'
) {
    header("Location: ../auth/login.php");
    exit;
}

$userId = (int) $_SESSION['user_id'];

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

// ==========================================
// 3. PROFIL TEKNISI
// ==========================================

$stmt = $pdo->prepare("
    SELECT
        t.id AS teknisi_id,
        t.foto,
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
    die('Profil teknisi tidak ditemukan.');
}

$teknisiId = (int) $teknisi['teknisi_id'];
$namaTeknisi = $teknisi['nama'];

// ==========================================
// 4. BOOKING YANG DIPILIH
// ==========================================

$bookingId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bookingId) {
    header("Location: pekerjaan.php");
    exit;
}

$stmtBooking = $pdo->prepare("
    SELECT
        b.*,
        u.nama AS nama_customer,
        u.email AS email_customer,
        u.no_hp AS hp_customer,
        s.nama_layanan

    FROM bookings b

    INNER JOIN users u
        ON u.id = b.customer_id

    LEFT JOIN services s
        ON s.id = b.service_id

    WHERE b.id = ?
      AND b.teknisi_id = ?

    LIMIT 1
");

$stmtBooking->execute([$bookingId, $teknisiId]);
$booking = $stmtBooking->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    http_response_code(404);
    die('Booking tidak ditemukan atau bukan penugasanmu.');
}

// ==========================================
// 5. CSRF TOKEN
// ==========================================

if (empty($_SESSION['csrf_pemeriksaan'])) {
    $_SESSION['csrf_pemeriksaan'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_pemeriksaan'];

$success = '';
$error = '';

// ==========================================
// 6. AMBIL DATA PEMERIKSAAN
// ==========================================

$stmtInspection = $pdo->prepare("
    SELECT *
    FROM inspections
    WHERE booking_id = ?
      AND technician_id = ?
    ORDER BY id DESC
    LIMIT 1
");

$stmtInspection->execute([$bookingId, $teknisiId]);
$inspection = $stmtInspection->fetch(PDO::FETCH_ASSOC);

// ==========================================
// 7. PROSES FORM
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } elseif (!in_array($action, ['draft', 'submit_admin'], true)) {
        $error = 'Aksi tidak valid.';
    } elseif (in_array($booking['status'], [
        'selesai',
        'diambil_customer',
        'dibatalkan',
        'menunggu_persetujuan_biaya',
        'sedang_diperbaiki'
    ], true)) {
        $error = 'Pemeriksaan tidak dapat diubah pada status booking saat ini.';
    } else {

        $kondisiAwal = trim($_POST['kondisi_awal'] ?? '');
        $hasilPemeriksaan = trim($_POST['hasil_pemeriksaan'] ?? '');
        $penyebabKerusakan = trim($_POST['penyebab_kerusakan'] ?? '');
        $rekomendasi = trim($_POST['rekomendasi_perbaikan'] ?? '');

        $biayaJasaRaw = $_POST['biaya_jasa'] ?? '';
        $biayaSparepartRaw = $_POST['biaya_sparepart'] ?? '';
        $biayaPemeriksaanRaw = $_POST['biaya_pemeriksaan'] ?? '';

        $catatanBiaya = trim($_POST['catatan_biaya'] ?? '');

        $biayaJasa = filter_var($biayaJasaRaw, FILTER_VALIDATE_INT);
        $biayaSparepart = filter_var($biayaSparepartRaw, FILTER_VALIDATE_INT);
        $biayaPemeriksaan = filter_var($biayaPemeriksaanRaw, FILTER_VALIDATE_INT);

        if (
            $kondisiAwal === '' ||
            $hasilPemeriksaan === '' ||
            $penyebabKerusakan === '' ||
            $rekomendasi === ''
        ) {
            $error = 'Lengkapi seluruh informasi pemeriksaan terlebih dahulu.';
        } elseif (
            $biayaJasa === false ||
            $biayaSparepart === false ||
            $biayaPemeriksaan === false ||
            $biayaJasa < 0 ||
            $biayaSparepart < 0 ||
            $biayaPemeriksaan < 0
        ) {
            $error = 'Nominal biaya harus berupa angka nol atau lebih.';
        } else {

            $totalBiaya = $biayaJasa + $biayaSparepart + $biayaPemeriksaan;

            if ($totalBiaya < 0 || $totalBiaya > 999999999999) {
                $error = 'Total biaya berada di luar batas yang diperbolehkan.';
            } elseif ($action === 'submit_admin' && $totalBiaya <= 0) {
                $error = 'Total biaya harus lebih dari nol untuk mengajukan estimasi.';
            } else {

                try {
                    $pdo->beginTransaction();

                    // Ambil ulang booking dan kunci baris
                    $stmtLock = $pdo->prepare("
                        SELECT id, status
                        FROM bookings
                        WHERE id = ?
                          AND teknisi_id = ?
                        FOR UPDATE
                    ");

                    $stmtLock->execute([$bookingId, $teknisiId]);
                    $lockedBooking = $stmtLock->fetch(PDO::FETCH_ASSOC);

                    if (!$lockedBooking) {
                        throw new Exception('Booking tidak ditemukan.');
                    }

                    if (in_array($lockedBooking['status'], [
                        'selesai',
                        'diambil_customer',
                        'dibatalkan',
                        'menunggu_persetujuan_biaya',
                        'sedang_diperbaiki'
                    ], true)) {
                        throw new Exception('Status booking sudah berubah. Muat ulang halaman.');
                    }

                    $inspectionStatus = (
                        $action === 'submit_admin'
                    ) ? 'menunggu_persetujuan_admin' : 'draft';

                    // Periksa pemeriksaan yang sudah ada
                    $stmtExisting = $pdo->prepare("
                        SELECT id, status
                        FROM inspections
                        WHERE booking_id = ?
                          AND technician_id = ?
                        ORDER BY id DESC
                        LIMIT 1
                        FOR UPDATE
                    ");

                    $stmtExisting->execute([$bookingId, $teknisiId]);
                    $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC);

                    if ($existing) {

                        if (in_array($existing['status'], ['disetujui', 'ditolak'], true)) {
                            throw new Exception('Pemeriksaan ini sudah diproses admin dan tidak dapat diubah.');
                        }

                        $inspectionId = (int) $existing['id'];

                        $stmtSave = $pdo->prepare("
                            UPDATE inspections
                            SET
                                kondisi_awal = ?,
                                hasil_pemeriksaan = ?,
                                penyebab_kerusakan = ?,
                                rekomendasi_perbaikan = ?,
                                biaya_jasa = ?,
                                biaya_sparepart = ?,
                                biaya_pemeriksaan = ?,
                                status = ?,
                                updated_at = NOW()
                            WHERE id = ?
                              AND booking_id = ?
                              AND technician_id = ?
                        ");

                        $stmtSave->execute([
                            $kondisiAwal,
                            $hasilPemeriksaan,
                            $penyebabKerusakan,
                            $rekomendasi,
                            $biayaJasa,
                            $biayaSparepart,
                            $biayaPemeriksaan,
                            $inspectionStatus,
                            $inspectionId,
                            $bookingId,
                            $teknisiId
                        ]);

                    } else {

                        $stmtSave = $pdo->prepare("
                            INSERT INTO inspections (
                                booking_id,
                                technician_id,
                                kondisi_awal,
                                hasil_pemeriksaan,
                                penyebab_kerusakan,
                                rekomendasi_perbaikan,
                                biaya_jasa,
                                biaya_sparepart,
                                biaya_pemeriksaan,
                                status,
                                created_at,
                                updated_at
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                        ");

                        $stmtSave->execute([
                            $bookingId,
                            $teknisiId,
                            $kondisiAwal,
                            $hasilPemeriksaan,
                            $penyebabKerusakan,
                            $rekomendasi,
                            $biayaJasa,
                            $biayaSparepart,
                            $biayaPemeriksaan,
                            $inspectionStatus
                        ]);

                        $inspectionId = (int) $pdo->lastInsertId();
                    }

                    // Jika dikirim ke admin, buat/update estimasi biaya
                    if ($action === 'submit_admin') {

                        $stmtEstimate = $pdo->prepare("
                            SELECT id
                            FROM price_estimates
                            WHERE booking_id = ?
                              AND inspection_id = ?
                              AND technician_id = ?
                              AND status = 'menunggu_persetujuan_admin'
                            ORDER BY id DESC
                            LIMIT 1
                            FOR UPDATE
                        ");

                        $stmtEstimate->execute([
                            $bookingId,
                            $inspectionId,
                            $teknisiId
                        ]);

                        $existingEstimate = $stmtEstimate->fetch(PDO::FETCH_ASSOC);

                        if ($existingEstimate) {

                            $stmtUpdateEstimate = $pdo->prepare("
                                UPDATE price_estimates
                                SET
                                    biaya_jasa = ?,
                                    biaya_sparepart = ?,
                                    biaya_pemeriksaan = ?,
                                    total_biaya = ?,
                                    catatan = ?,
                                    updated_at = NOW()
                                WHERE id = ?
                            ");

                            $stmtUpdateEstimate->execute([
                                $biayaJasa,
                                $biayaSparepart,
                                $biayaPemeriksaan,
                                $totalBiaya,
                                $catatanBiaya,
                                $existingEstimate['id']
                            ]);

                        } else {

                            $stmtInsertEstimate = $pdo->prepare("
                                INSERT INTO price_estimates (
                                    booking_id,
                                    inspection_id,
                                    technician_id,
                                    admin_id,
                                    biaya_jasa,
                                    biaya_sparepart,
                                    biaya_pemeriksaan,
                                    total_biaya,
                                    catatan,
                                    status,
                                    created_at,
                                    updated_at
                                ) VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, 'menunggu_persetujuan_admin', NOW(), NOW())
                            ");

                            $stmtInsertEstimate->execute([
                                $bookingId,
                                $inspectionId,
                                $teknisiId,
                                $biayaJasa,
                                $biayaSparepart,
                                $biayaPemeriksaan,
                                $totalBiaya,
                                $catatanBiaya
                            ]);
                        }

                        // Perbarui status booking
                        $stmtUpdateBooking = $pdo->prepare("
                            UPDATE bookings
                            SET status = 'menunggu_persetujuan_biaya',
                                updated_at = NOW()
                            WHERE id = ?
                              AND teknisi_id = ?
                        ");

                        $stmtUpdateBooking->execute([
                            $bookingId,
                            $teknisiId
                        ]);
                    } else {

                        // Booking mulai diperiksa ketika draft pertama disimpan
                        $stmtUpdateBooking = $pdo->prepare("
                            UPDATE bookings
                            SET status = 'sedang_diperiksa',
                                updated_at = NOW()
                            WHERE id = ?
                              AND teknisi_id = ?
                              AND status IN ('diterima', 'sedang_diperiksa')
                        ");

                        $stmtUpdateBooking->execute([
                            $bookingId,
                            $teknisiId
                        ]);
                    }

                    $pdo->commit();

                    if ($action === 'submit_admin') {
                        $success = 'Pemeriksaan dan estimasi biaya berhasil dikirim ke admin.';
                    } else {
                        $success = 'Pemeriksaan berhasil disimpan sebagai draft.';
                    }

                    // Muat ulang data booking dan pemeriksaan
                    $stmtBooking->execute([$bookingId, $teknisiId]);
                    $booking = $stmtBooking->fetch(PDO::FETCH_ASSOC);

                    $stmtInspection->execute([$bookingId, $teknisiId]);
                    $inspection = $stmtInspection->fetch(PDO::FETCH_ASSOC);

                } catch (Throwable $exception) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $error = $exception->getMessage();
                }
            }
        }
    }
}

// ==========================================
// 8. NILAI FORM
// ==========================================

$form = [
    'kondisi_awal' => $inspection['kondisi_awal'] ?? '',
    'hasil_pemeriksaan' => $inspection['hasil_pemeriksaan'] ?? '',
    'penyebab_kerusakan' => $inspection['penyebab_kerusakan'] ?? '',
    'rekomendasi_perbaikan' => $inspection['rekomendasi_perbaikan'] ?? '',
    'biaya_jasa' => $inspection['biaya_jasa'] ?? 0,
    'biaya_sparepart' => $inspection['biaya_sparepart'] ?? 0,
    'biaya_pemeriksaan' => $inspection['biaya_pemeriksaan'] ?? 0
];

$inspectionStatus = $inspection['status'] ?? 'belum_ada';

$locked = in_array($inspectionStatus, [
    'menunggu_persetujuan_admin',
    'disetujui',
    'ditolak'
], true);

$canEdit = !in_array($booking['status'], [
    'selesai',
    'diambil_customer',
    'dibatalkan',
    'menunggu_persetujuan_biaya',
    'sedang_diperbaiki'
], true) && !$locked;

$totalForm = (float) $form['biaya_jasa']
    + (float) $form['biaya_sparepart']
    + (float) $form['biaya_pemeriksaan'];

$fotoTeknisi = $teknisi['foto'] ?? '';
$inisial = strtoupper(substr($namaTeknisi, 0, 1));

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111318">

    <title>Inspection — SERBIM</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --dark: #111318;
            --paper: #F2F0EA;
            --lime: #E5FF45;
            --grey: #85868C;
            --muted: #777A82;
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
                radial-gradient(circle at 8% 0%, rgba(229,255,69,.13), transparent 28%),
                var(--paper);
            color: var(--dark);
            font-family: var(--body);
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        button, input, textarea {
            font: inherit;
        }

        .navbar-wrap {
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
            font-family: var(--heading);
            font-size: 20px;
            font-weight: 700;
        }

        .brand-name {
            font-family: var(--heading);
            font-size: 19px;
            font-weight: 700;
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
            padding: 12px 16px;
            color: #777A82;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 700;
            transition: .25s;
            white-space: nowrap;
        }

        .nav-link:hover,
        .nav-link.active {
            background: var(--dark);
            color: var(--lime);
        }

        .nav-profile {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: var(--lime);
            display: grid;
            place-items: center;
            overflow: hidden;
            font-weight: 800;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile-name {
            font-size: 11px;
            font-weight: 700;
        }

        .profile-role {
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

        .main {
            max-width: 1370px;
            margin: auto;
            padding: 35px 4% 30px;
        }

        .breadcrumb {
            font-family: var(--mono);
            color: var(--muted);
            font-size: 10px;
            letter-spacing: 1px;
            margin-bottom: 12px;
        }

        .heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 20px;
            margin-bottom: 25px;
        }

        .heading h1 {
            font-family: var(--heading);
            font-size: clamp(27px, 4vw, 39px);
            letter-spacing: -1.5px;
        }

        .heading h1 span {
            color: #9EAF16;
        }

        .heading p {
            margin-top: 8px;
            font-size: 12px;
            color: var(--muted);
            line-height: 1.7;
        }

        .booking-tag {
            padding: 11px 14px;
            border-radius: 30px;
            background: rgba(229,255,69,.4);
            font-family: var(--mono);
            font-size: 10px;
            white-space: nowrap;
        }

        .glass-card {
            background: var(--glass);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,.85);
            border-radius: 21px;
            box-shadow: 0 9px 30px rgba(17,19,24,.035);
            padding: 24px;
            margin-bottom: 20px;
        }

        .section-heading {
            margin-bottom: 19px;
        }

        .section-heading h2 {
            font-family: var(--heading);
            font-size: 18px;
        }

        .section-heading p {
            color: var(--muted);
            font-size: 10px;
            margin-top: 6px;
            line-height: 1.7;
        }

        .booking-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
        }

        .info-item label {
            display: block;
            color: var(--muted);
            font-family: var(--mono);
            font-size: 9px;
            letter-spacing: .8px;
            margin-bottom: 8px;
        }

        .info-item strong {
            display: block;
            font-size: 12px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .info-item small {
            display: block;
            color: var(--muted);
            font-size: 10px;
            margin-top: 4px;
        }

        .status-pill {
            display: inline-block;
            background: rgba(229,255,69,.5);
            border-radius: 30px;
            padding: 8px 12px;
            font-size: 10px;
            font-weight: 700;
        }

        .alert {
            padding: 15px 17px;
            border-radius: 13px;
            margin-bottom: 18px;
            font-size: 11px;
            line-height: 1.7;
        }

        .alert.success {
            background: #E0F5E6;
            color: #22683A;
            border: 1px solid #C4E9CE;
        }

        .alert.error {
            background: #FFE7E7;
            color: #A52F2F;
            border: 1px solid #F5CACA;
        }

        .alert.info {
            background: #E8F0FF;
            color: #345A94;
            border: 1px solid #D4E1FA;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .field {
            margin-bottom: 19px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        .field label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .field label span {
            color: #B44B4B;
        }

        .field textarea,
        .field input {
            width: 100%;
            border: 1px solid var(--border);
            outline: none;
            background: rgba(255,255,255,.82);
            border-radius: 12px;
            padding: 14px;
            font-size: 11px;
            color: var(--dark);
            transition: .2s;
        }

        .field textarea {
            min-height: 110px;
            resize: vertical;
            line-height: 1.7;
        }

        .field textarea:focus,
        .field input:focus {
            border-color: #B5C82A;
            box-shadow: 0 0 0 3px rgba(229,255,69,.18);
        }

        .field textarea:disabled,
        .field input:disabled {
            opacity: .7;
            cursor: not-allowed;
            background: #ECEBE6;
        }

        .field small {
            display: block;
            color: var(--muted);
            font-size: 9px;
            margin-top: 7px;
        }

        .cost-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
        }

        .cost-box {
            background: rgba(255,255,255,.65);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 16px;
        }

        .cost-box label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            margin-bottom: 11px;
        }

        .cost-box input {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            border: 1px solid var(--border);
            outline: none;
            font-size: 12px;
            background: white;
        }

        .cost-box input:focus {
            border-color: #B5C82A;
        }

        .total-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-top: 18px;
            padding: 19px;
            background: var(--dark);
            color: white;
            border-radius: 15px;
        }

        .total-box span {
            font-size: 10px;
            color: #BFC1C7;
        }

        .total-box strong {
            font-family: var(--heading);
            font-size: 23px;
            color: var(--lime);
        }

        .cost-note {
            margin-top: 16px;
        }

        .cost-note label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            margin-bottom: 9px;
        }

        .cost-note textarea {
            width: 100%;
            min-height: 85px;
            resize: vertical;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 13px;
            outline: none;
            font-size: 11px;
        }

        .actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 23px;
        }

        .back-button {
            padding: 13px 17px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 11px;
            font-size: 10px;
            font-weight: 700;
        }

        .action-right {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            border: none;
            padding: 14px 18px;
            border-radius: 11px;
            cursor: pointer;
            font-size: 10px;
            font-weight: 800;
            transition: .2s;
        }

        .btn-draft {
            background: #E7E8E9;
            color: var(--dark);
        }

        .btn-submit {
            background: var(--dark);
            color: var(--lime);
        }

        .btn:hover {
            transform: translateY(-2px);
            opacity: .9;
        }

        .locked-note {
            margin-top: 15px;
            font-size: 10px;
            color: var(--muted);
            line-height: 1.7;
        }

        .footer {
            text-align: center;
            padding: 25px 10px;
            font-family: var(--mono);
            color: var(--muted);
            font-size: 9px;
            letter-spacing: 1px;
        }

        @media(max-width: 900px) {
            .booking-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .cost-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 760px) {
            .navbar-wrap {
                top: 5px;
                padding: 10px 3%;
            }

            .navbar {
                flex-wrap: wrap;
                gap: 12px;
                padding: 12px;
                border-radius: 17px;
            }

            .nav-links {
                order: 3;
                width: 100%;
                overflow-x: auto;
                border-top: 1px solid var(--border);
                padding-top: 8px;
            }

            .nav-link {
                padding: 10px 12px;
            }

            .profile-name,
            .profile-role {
                display: none;
            }

            .main {
                padding: 25px 4% 20px;
            }

            .heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .form-grid {
                grid-template-columns: 1fr;
                gap: 0;
            }

            .field.full {
                grid-column: auto;
            }

            .booking-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media(max-width: 480px) {
            .brand-name {
                font-size: 16px;
            }

            .glass-card {
                padding: 17px 14px;
            }

            .booking-grid {
                grid-template-columns: 1fr;
            }

            .total-box {
                align-items: flex-start;
                flex-direction: column;
            }

            .actions {
                align-items: stretch;
                flex-direction: column;
            }

            .action-right {
                flex-direction: column;
            }

            .action-right .btn {
                width: 100%;
            }

            .back-button {
                text-align: center;
            }
        }
    </style>
</head>

<body>

    <!-- TOP NAVBAR -->

    <div class="navbar-wrap">
        <header class="navbar">

            <a href="dashboard.php" class="brand">
                <div class="brand-symbol">S.</div>
                <div class="brand-name">SERBIM<span>.</span></div>
            </a>

            <nav class="nav-links">
                <a href="dashboard.php" class="nav-link">Overview</a>
                <a href="pekerjaan.php" class="nav-link">Pekerjaan</a>
                <a href="pemeriksaan.php" class="nav-link active">Pemeriksaan</a>
            </nav>

            <div class="nav-profile">

                <div class="avatar">
                    <?php if ($fotoTeknisi): ?>
                        <img src="../<?= e(ltrim($fotoTeknisi, '/')) ?>" alt="Foto teknisi">
                    <?php else: ?>
                        <?= e($inisial) ?>
                    <?php endif; ?>
                </div>

                <div>
                    <div class="profile-name"><?= e($namaTeknisi) ?></div>
                    <span class="profile-role">TECHNICIAN</span>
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
            SERBIM / TECHNICIAN / INSPECTION
        </div>

        <section class="heading">
            <div>
                <h1>Device <span>Inspection.</span></h1>
                <p>
                    Lakukan pemeriksaan perangkat dan buat estimasi biaya
                    sebelum pekerjaan dilanjutkan.
                </p>
            </div>

            <div class="booking-tag">
                <?= e($booking['kode_booking']) ?>
            </div>
        </section>


        <?php if ($success): ?>
            <div class="alert success">
                ✓ <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error">
                ! <?= e($error) ?>
            </div>
        <?php endif; ?>


        <?php if ($inspectionStatus === 'menunggu_persetujuan_admin'): ?>
            <div class="alert info">
                Pemeriksaan sudah dikirim ke admin dan sedang menunggu persetujuan.
                Formulir dikunci sementara agar data pengajuan tidak berubah.
            </div>
        <?php elseif ($inspectionStatus === 'disetujui'): ?>
            <div class="alert success">
                Pemeriksaan telah disetujui admin.
            </div>
        <?php elseif ($inspectionStatus === 'ditolak'): ?>
            <div class="alert error">
                Pengajuan pemeriksaan sebelumnya ditolak admin. Hubungi admin
                untuk tindak lanjut.
            </div>
        <?php endif; ?>


        <!-- BOOKING INFORMATION -->

        <section class="glass-card">

            <div class="section-heading">
                <h2>Booking Information.</h2>
                <p>Informasi pelanggan dan perangkat yang akan diperiksa.</p>
            </div>

            <div class="booking-grid">

                <div class="info-item">
                    <label>KODE BOOKING</label>
                    <strong><?= e($booking['kode_booking']) ?></strong>
                </div>

                <div class="info-item">
                    <label>NAMA PELANGGAN</label>
                    <strong><?= e($booking['nama_customer']) ?></strong>
                    <small><?= e($booking['email_customer'] ?? '-') ?></small>
                </div>

                <div class="info-item">
                    <label>NOMOR TELEPON</label>
                    <strong><?= e($booking['hp_customer'] ?? '-') ?></strong>
                </div>

                <div class="info-item">
                    <label>JENIS PERANGKAT</label>
                    <strong><?= e($booking['jenis_perangkat']) ?></strong>
                </div>

                <div class="info-item">
                    <label>MEREK DAN MODEL</label>
                    <strong>
                        <?= e(trim(($booking['merek'] ?? '') . ' ' . ($booking['model'] ?? ''))) ?: '-' ?>
                    </strong>
                </div>

                <div class="info-item">
                    <label>LAYANAN</label>
                    <strong><?= e($booking['nama_layanan'] ?? '-') ?></strong>
                </div>

                <div class="info-item">
                    <label>JADWAL KUNJUNGAN</label>
                    <strong>
                        <?= !empty($booking['tanggal_kunjungan'])
                            ? e(date('d M Y', strtotime($booking['tanggal_kunjungan'])))
                            : '-' ?>
                    </strong>
                    <small>
                        <?= !empty($booking['waktu_kunjungan'])
                            ? e(substr((string) $booking['waktu_kunjungan'], 0, 5))
                            : '-' ?>
                    </small>
                </div>

                <div class="info-item">
                    <label>STATUS BOOKING</label>
                    <strong>
                        <span class="status-pill">
                            <?= e(statusLabel($booking['status'])) ?>
                        </span>
                    </strong>
                </div>

                <div class="info-item">
                    <label>STATUS PEMERIKSAAN</label>
                    <strong><?= e(ucfirst(str_replace('_', ' ', $inspectionStatus))) ?></strong>
                </div>

                <div class="info-item" style="grid-column:1/-1">
                    <label>KELUHAN PELANGGAN</label>
                    <strong><?= nl2br(e($booking['deskripsi_kerusakan'] ?? '-')) ?></strong>
                </div>

            </div>

        </section>


        <!-- INSPECTION FORM -->

        <form method="POST" id="inspectionForm">

            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <!-- INSPECTION DETAILS -->

            <section class="glass-card">

                <div class="section-heading">
                    <h2>Technical Inspection.</h2>
                    <p>
                        Catat hasil pemeriksaan berdasarkan kondisi perangkat
                        yang benar-benar ditemukan.
                    </p>
                </div>

                <div class="form-grid">

                    <div class="field full">
                        <label>Kondisi Awal Perangkat <span>*</span></label>
                        <textarea
                            name="kondisi_awal"
                            placeholder="Contoh: Perangkat menyala, tetapi layar berkedip..."
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        ><?= e($form['kondisi_awal']) ?></textarea>
                    </div>

                    <div class="field full">
                        <label>Hasil Pemeriksaan <span>*</span></label>
                        <textarea
                            name="hasil_pemeriksaan"
                            placeholder="Tuliskan hasil pengecekan teknis..."
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        ><?= e($form['hasil_pemeriksaan']) ?></textarea>
                    </div>

                    <div class="field">
                        <label>Penyebab Kerusakan <span>*</span></label>
                        <textarea
                            name="penyebab_kerusakan"
                            placeholder="Tuliskan penyebab kerusakan..."
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        ><?= e($form['penyebab_kerusakan']) ?></textarea>
                    </div>

                    <div class="field">
                        <label>Rekomendasi Perbaikan <span>*</span></label>
                        <textarea
                            name="rekomendasi_perbaikan"
                            placeholder="Tuliskan tindakan perbaikan yang disarankan..."
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        ><?= e($form['rekomendasi_perbaikan']) ?></textarea>
                    </div>

                </div>

            </section>


            <!-- COST ESTIMATE -->

            <section class="glass-card">

                <div class="section-heading">
                    <h2>Repair Cost Estimation.</h2>
                    <p>
                        Masukkan perkiraan biaya jasa, sparepart, dan pemeriksaan.
                        Estimasi ini akan diperiksa admin sebelum diteruskan kepada pelanggan.
                    </p>
                </div>

                <div class="cost-grid">

                    <div class="cost-box">
                        <label>Biaya Jasa (Rp)</label>
                        <input
                            type="number"
                            name="biaya_jasa"
                            id="biayaJasa"
                            min="0"
                            step="1"
                            value="<?= e($form['biaya_jasa']) ?>"
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        >
                    </div>

                    <div class="cost-box">
                        <label>Biaya Sparepart (Rp)</label>
                        <input
                            type="number"
                            name="biaya_sparepart"
                            id="biayaSparepart"
                            min="0"
                            step="1"
                            value="<?= e($form['biaya_sparepart']) ?>"
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        >
                    </div>

                    <div class="cost-box">
                        <label>Biaya Pemeriksaan (Rp)</label>
                        <input
                            type="number"
                            name="biaya_pemeriksaan"
                            id="biayaPemeriksaan"
                            min="0"
                            step="1"
                            value="<?= e($form['biaya_pemeriksaan']) ?>"
                            required
                            <?= !$canEdit ? 'disabled' : '' ?>
                        >
                    </div>

                </div>

                <div class="total-box">
                    <span>TOTAL ESTIMASI BIAYA</span>

                    <strong id="totalBiaya">
                        <?= rupiah($totalForm) ?>
                    </strong>
                </div>

                <div class="cost-note">
                    <label>Catatan Biaya untuk Admin</label>
                    <textarea
                        name="catatan_biaya"
                        placeholder="Contoh: Sparepart perlu dipesan terlebih dahulu..."
                        <?= !$canEdit ? 'disabled' : '' ?>
                    ></textarea>
                </div>

            </section>


            <!-- ACTIONS -->

            <div class="actions">

                <a href="pekerjaan.php" class="back-button">
                    ← KEMBALI KE PEKERJAAN
                </a>

                <?php if ($canEdit): ?>

                    <div class="action-right">

                        <button
                            type="submit"
                            name="action"
                            value="draft"
                            class="btn btn-draft"
                        >
                            SIMPAN DRAFT
                        </button>

                        <button
                            type="submit"
                            name="action"
                            value="submit_admin"
                            class="btn btn-submit"
                            onclick="return confirm('Kirim hasil pemeriksaan dan estimasi biaya ke admin?')"
                        >
                            KIRIM KE ADMIN ↗
                        </button>

                    </div>

                <?php endif; ?>

            </div>

            <?php if (!$canEdit): ?>
                <p class="locked-note">
                    Formulir tidak dapat diedit karena status pemeriksaan atau
                    booking sudah masuk tahap berikutnya.
                </p>
            <?php endif; ?>

        </form>


        <footer class="footer">
            SERBIM TECHNICIAN WORKSPACE © 2026
        </footer>

    </main>


    <script>
        const biayaInputs = [
            document.getElementById('biayaJasa'),
            document.getElementById('biayaSparepart'),
            document.getElementById('biayaPemeriksaan')
        ];

        const totalElement = document.getElementById('totalBiaya');

        function hitungTotal() {
            let total = 0;

            biayaInputs.forEach(input => {
                total += Math.max(0, Number(input.value) || 0);
            });

            totalElement.textContent = new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                maximumFractionDigits: 0
            }).format(total);
        }

        biayaInputs.forEach(input => {
            if (input) {
                input.addEventListener('input', hitungTotal);
            }
        });

        hitungTotal();
    </script>

</body>
</html>
