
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

// ==========================================
// 2. HELPER
// ==========================================

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function inisial($nama)
{
    $parts = preg_split('/\s+/', trim((string) $nama));
    $hasil = '';

    foreach (array_slice($parts, 0, 2) as $part) {
        $hasil .= mb_substr($part, 0, 1);
    }

    return mb_strtoupper($hasil ?: 'T');
}

if (empty($_SESSION['csrf_teknisi'])) {
    $_SESSION['csrf_teknisi'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_teknisi'];

$pesan = $_SESSION['flash_teknisi'] ?? '';
unset($_SESSION['flash_teknisi']);

$error = '';
$openModal = false;
$formData = [];
$editData = null;

// ==========================================
// 3. PROSES POST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrf, $token)) {

        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
        $openModal = ($aksi === 'simpan');
        $formData = $_POST;

    } else {

        try {

            // ==================================
            // SIMPAN / TAMBAH / EDIT
            // ==================================

            if ($aksi === 'simpan') {

                $openModal = true;
                $formData = $_POST;

                $id = (int) ($_POST['id'] ?? 0);

                $nama = trim($_POST['nama'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $no_hp = trim($_POST['no_hp'] ?? '');
                $spesialisasi = trim($_POST['spesialisasi'] ?? '');
                $pengalaman = (int) ($_POST['pengalaman'] ?? 0);
                $foto = trim($_POST['foto'] ?? '');
                $deskripsi = trim($_POST['deskripsi'] ?? '');
                $password = $_POST['password'] ?? '';

                if ($nama === '' || $email === '' || $spesialisasi === '') {
                    throw new Exception('Nama, email, dan spesialisasi wajib diisi.');
                }

                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Exception('Format email tidak valid.');
                }

                if ($pengalaman < 0 || $pengalaman > 80) {
                    throw new Exception('Pengalaman harus antara 0 sampai 80 tahun.');
                }

                if ($id === 0 && strlen($password) < 8) {
                    throw new Exception('Password minimal 8 karakter.');
                }

                if ($id > 0 && $password !== '' && strlen($password) < 8) {
                    throw new Exception('Password baru minimal 8 karakter.');
                }

                $pdo->beginTransaction();

                // CEK EMAIL

                $cekEmail = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE email = ?
                    AND id != COALESCE(
                        (
                            SELECT user_id
                            FROM technicians
                            WHERE id = ?
                        ),
                        0
                    )
                    LIMIT 1
                ");

                $cekEmail->execute([$email, $id]);

                if ($cekEmail->fetch()) {
                    throw new Exception('Email sudah digunakan akun lain.');
                }

                // TAMBAH TEKNISI

                if ($id === 0) {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $stmtUser = $pdo->prepare("
                        INSERT INTO users
                        (
                            nama,
                            email,
                            no_hp,
                            password_hash,
                            role,
                            status
                        )
                        VALUES (?, ?, ?, ?, 'teknisi', 'aktif')
                    ");

                    $stmtUser->execute([
                        $nama,
                        $email,
                        $no_hp,
                        $passwordHash
                    ]);

                    $userId = (int) $pdo->lastInsertId();

                    $stmtTeknisi = $pdo->prepare("
                        INSERT INTO technicians
                        (
                            user_id,
                            foto,
                            spesialisasi,
                            pengalaman,
                            deskripsi
                        )
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    $stmtTeknisi->execute([
                        $userId,
                        $foto,
                        $spesialisasi,
                        $pengalaman,
                        $deskripsi
                    ]);

                    $pesanSukses = 'Teknisi berhasil ditambahkan.';

                } else {

                    // EDIT TEKNISI

                    $cekTeknisi = $pdo->prepare("
                        SELECT t.id, t.user_id
                        FROM technicians t
                        INNER JOIN users u ON u.id = t.user_id
                        WHERE t.id = ?
                        AND u.role = 'teknisi'
                        LIMIT 1
                    ");

                    $cekTeknisi->execute([$id]);
                    $dataTeknisi = $cekTeknisi->fetch(PDO::FETCH_ASSOC);

                    if (!$dataTeknisi) {
                        throw new Exception('Data teknisi tidak ditemukan.');
                    }

                    $userId = (int) $dataTeknisi['user_id'];

                    if ($password !== '') {

                        $passwordHash = password_hash(
                            $password,
                            PASSWORD_DEFAULT
                        );

                        $stmtUser = $pdo->prepare("
                            UPDATE users
                            SET
                                nama = ?,
                                email = ?,
                                no_hp = ?,
                                password_hash = ?
                            WHERE id = ?
                            AND role = 'teknisi'
                        ");

                        $stmtUser->execute([
                            $nama,
                            $email,
                            $no_hp,
                            $passwordHash,
                            $userId
                        ]);

                    } else {

                        $stmtUser = $pdo->prepare("
                            UPDATE users
                            SET
                                nama = ?,
                                email = ?,
                                no_hp = ?
                            WHERE id = ?
                            AND role = 'teknisi'
                        ");

                        $stmtUser->execute([
                            $nama,
                            $email,
                            $no_hp,
                            $userId
                        ]);
                    }

                    $stmtTeknisi = $pdo->prepare("
                        UPDATE technicians
                        SET
                            foto = ?,
                            spesialisasi = ?,
                            pengalaman = ?,
                            deskripsi = ?
                        WHERE id = ?
                    ");

                    $stmtTeknisi->execute([
                        $foto,
                        $spesialisasi,
                        $pengalaman,
                        $deskripsi,
                        $id
                    ]);

                    $pesanSukses = 'Data teknisi berhasil diperbarui.';
                }

                $pdo->commit();

                $_SESSION['flash_teknisi'] = $pesanSukses;

                header("Location: teknisi.php");
                exit;
            }

            // ==================================
            // AKTIF / NONAKTIF
            // ==================================

            elseif ($aksi === 'toggle') {

                $id = (int) ($_POST['id'] ?? 0);

                $stmt = $pdo->prepare("
                    SELECT u.id, u.status
                    FROM technicians t
                    INNER JOIN users u ON u.id = t.user_id
                    WHERE t.id = ?
                    AND u.role = 'teknisi'
                    LIMIT 1
                ");

                $stmt->execute([$id]);
                $teknisi = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$teknisi) {
                    throw new Exception('Teknisi tidak ditemukan.');
                }

                $statusBaru = $teknisi['status'] === 'aktif'
                    ? 'nonaktif'
                    : 'aktif';

                $update = $pdo->prepare("
                    UPDATE users
                    SET status = ?
                    WHERE id = ?
                    AND role = 'teknisi'
                ");

                $update->execute([
                    $statusBaru,
                    $teknisi['id']
                ]);

                $_SESSION['flash_teknisi'] =
                    $statusBaru === 'aktif'
                    ? 'Akun teknisi berhasil diaktifkan.'
                    : 'Akun teknisi berhasil dinonaktifkan.';

                header("Location: teknisi.php");
                exit;
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();

            if ($aksi === 'simpan') {
                $openModal = true;
                $formData = $_POST;
            }
        }
    }
}

// ==========================================
// 4. AMBIL DATA EDIT
// ==========================================

$editId = (int) ($_GET['edit'] ?? 0);

if ($editId > 0 && !$openModal) {

    try {

        $stmt = $pdo->prepare("
            SELECT
                t.id,
                t.foto,
                t.spesialisasi,
                t.pengalaman,
                t.deskripsi,
                u.nama,
                u.email,
                u.no_hp
            FROM technicians t
            INNER JOIN users u ON u.id = t.user_id
            WHERE t.id = ?
            AND u.role = 'teknisi'
            LIMIT 1
        ");

        $stmt->execute([$editId]);
        $editData = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($editData) {
            $openModal = true;
        } else {
            $error = 'Data teknisi tidak ditemukan.';
        }

    } catch (Throwable $e) {
        $error = 'Gagal mengambil data teknisi.';
    }
}

// ==========================================
// 5. NILAI FORM
// ==========================================

$formValue = function ($key, $default = '') use ($formData, $editData) {

    if (array_key_exists($key, $formData)) {
        return e($formData[$key]);
    }

    if (is_array($editData) && array_key_exists($key, $editData)) {
        return e($editData[$key]);
    }

    return e($default);
};

$currentId = (int) (
    $formData['id'] ??
    ($editData['id'] ?? 0)
);

// ==========================================
// 6. PENCARIAN
// ==========================================

$q = trim($_GET['q'] ?? '');

$searchSql = '';
$params = [];

if ($q !== '') {

    $searchSql = "
        AND (
            u.nama LIKE ?
            OR u.email LIKE ?
            OR t.spesialisasi LIKE ?
        )
    ";

    $keyword = '%' . $q . '%';

    $params = [
        $keyword,
        $keyword,
        $keyword
    ];
}

// ==========================================
// 7. STATISTIK DAN DAFTAR
// ==========================================

$totalTeknisi = 0;
$totalAktif = 0;
$totalNonaktif = 0;
$teknisiList = [];

try {

    $stats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN u.status = 'aktif' THEN 1 ELSE 0 END) AS aktif,
            SUM(CASE WHEN u.status != 'aktif' THEN 1 ELSE 0 END) AS nonaktif
        FROM technicians t
        INNER JOIN users u ON u.id = t.user_id
        WHERE u.role = 'teknisi'
    ")->fetch(PDO::FETCH_ASSOC);

    $totalTeknisi = (int) ($stats['total'] ?? 0);
    $totalAktif = (int) ($stats['aktif'] ?? 0);
    $totalNonaktif = (int) ($stats['nonaktif'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.foto,
            t.spesialisasi,
            t.pengalaman,
            t.deskripsi,
            u.nama,
            u.email,
            u.no_hp,
            u.status
        FROM technicians t
        INNER JOIN users u ON u.id = t.user_id
        WHERE u.role = 'teknisi'
        $searchSql
        ORDER BY t.id DESC
    ");

    $stmt->execute($params);
    $teknisiList = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $error = 'Gagal mengambil data teknisi. Periksa struktur tabel database.';
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manajemen Teknisi | SERBIM</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@400;500&family=Inter:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --obsidian: #17191E;
            --warm-white: #F8F8F5;
            --acid: #D9F33F;
            --steel: #85868C;
            --muted: #858993;
            --border: #E8E9EC;
            --surface: #FFFFFF;
            --surface-soft: #F5F6F8;
            --green: #25834D;
            --red: #D64A4A;
            --shadow: 0 12px 35px rgba(25,30,40,.055);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            padding: 30px 6%;
            background:
                radial-gradient(
                    circle at 12% 0%,
                    rgba(217,243,63,.13),
                    transparent 28%
                ),
                #F6F7F8;
            color: var(--obsidian);
            font-family: 'Inter', sans-serif;
        }

        button,
        input,
        textarea {
            font: inherit;
        }

        button,
        a {
            -webkit-tap-highlight-color: transparent;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        /* NAVBAR */

        .navbar {
            position: sticky;
            top: 18px;
            z-index: 50;
            max-width: 1250px;
            margin: 0 auto 55px;
            padding: 11px 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            border: 1px solid rgba(255,255,255,.9);
            border-radius: 20px;
            background: rgba(255,255,255,.78);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            box-shadow: 0 10px 35px rgba(30,35,45,.07);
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
            width: 35px;
            height: 35px;
            display: grid;
            place-items: center;
            color: var(--obsidian);
            background: var(--acid);
            border-radius: 11px;
            font-weight: 800;
        }

        .brand-name span {
            color: #899C20;
        }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .nav-links a {
            color: #777C86;
            font-size: 12px;
            font-weight: 600;
            padding: 11px 16px;
            border-radius: 12px;
            transition: .2s;
        }

        .nav-links a:hover {
            background: #F0F1F2;
            color: var(--obsidian);
        }

        .nav-links a.active {
            color: var(--obsidian);
            background: #EDF2D4;
        }

        .logout {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 10px 15px;
            color: #646974;
            font-size: 12px;
            font-weight: 600;
            transition: .2s;
        }

        .logout:hover {
            border-color: #E5B6B6;
            color: var(--red);
            background: #FFF8F8;
        }

        /* MAIN */

        .container {
            max-width: 1250px;
            margin: auto;
            animation: appear .5s ease;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .eyebrow {
            display: flex;
            align-items: center;
            gap: 9px;
            color: #899C20;
            font-family: 'DM Mono', monospace;
            font-size: 11px;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 14px;
        }

        .eyebrow::before {
            content: '';
            width: 24px;
            height: 1px;
            background: #A9BD32;
        }

        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            gap: 25px;
            margin-bottom: 34px;
        }

        .page-heading h1 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: clamp(30px, 5vw, 45px);
            line-height: 1.1;
            letter-spacing: -2px;
            color: #17191E;
        }

        .page-heading p {
            color: var(--muted);
            margin-top: 12px;
            font-size: 13px;
            line-height: 1.7;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 14px 19px;
            border: 1px solid #D5EC56;
            border-radius: 13px;
            background: var(--acid);
            color: var(--obsidian);
            font-size: 12px;
            font-weight: 800;
            cursor: pointer;
            transition: .2s;
            white-space: nowrap;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(160,185,40,.2);
        }

        /* ALERT */

        .alert {
            padding: 15px 18px;
            border-radius: 13px;
            margin-bottom: 22px;
            font-size: 13px;
            line-height: 1.6;
        }

        .alert.success {
            color: var(--green);
            border: 1px solid #CBE8D5;
            background: #F0FAF3;
        }

        .alert.error {
            color: var(--red);
            border: 1px solid #F0D1D1;
            background: #FFF5F5;
        }

        /* STATISTICS */

        .stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            margin-bottom: 27px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            padding: 23px;
            border: 1px solid #ECEDEF;
            border-radius: 19px;
            background: rgba(255,255,255,.9);
            box-shadow: var(--shadow);
            transition: .25s;
        }

        .stat-card:hover {
            transform: translateY(-3px);
            border-color: #DDE9A8;
        }

        .stat-label {
            color: #858993;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-number {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 34px;
            font-weight: 700;
            margin-top: 13px;
            color: #17191E;
        }

        .stat-number.lime {
            color: #829A13;
        }

        .stat-decoration {
            position: absolute;
            right: 20px;
            top: 18px;
            font-size: 25px;
            color: #A6ADBA;
            opacity: .35;
        }

        /* PANEL */

        .panel {
            overflow: hidden;
            border: 1px solid #E9EAED;
            border-radius: 20px;
            background: #FFFFFF;
            box-shadow: var(--shadow);
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            padding: 22px 24px;
            border-bottom: 1px solid #ECEDEF;
        }

        .panel-title {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 17px;
            font-weight: 700;
            color: #17191E;
        }

        .panel-subtitle {
            color: var(--muted);
            font-size: 11px;
            margin-top: 6px;
        }

        .search-form {
            display: flex;
            gap: 8px;
        }

        .search-input {
            width: 230px;
            padding: 11px 14px;
            color: var(--obsidian);
            border: 1px solid #E5E6E9;
            border-radius: 11px;
            background: #FAFAFA;
            outline: none;
            font-size: 12px;
        }

        .search-input:focus {
            border-color: #B6CC42;
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(217,243,63,.12);
        }

        .search-btn {
            padding: 0 15px;
            color: var(--obsidian);
            background: var(--acid);
            border: none;
            border-radius: 10px;
            font-size: 12px;
            font-weight: 700;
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
            padding: 16px 20px;
            color: #858993;
            font-family: 'DM Mono', monospace;
            font-size: 10px;
            font-weight: 400;
            letter-spacing: 1px;
            text-align: left;
            text-transform: uppercase;
            background: #FAFAFA;
        }

        td {
            padding: 17px 20px;
            border-top: 1px solid #F0F0F2;
            font-size: 12px;
            vertical-align: middle;
            color: #454A54;
        }

        tbody tr {
            transition: .2s;
        }

        tbody tr:hover {
            background: #FCFDF7;
        }

        .technician {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 200px;
        }

        .avatar {
            position: relative;
            width: 42px;
            height: 42px;
            flex-shrink: 0;
            display: grid;
            place-items: center;
            overflow: hidden;
            border-radius: 13px;
            background: #F0F4D9;
            color: #718516;
            font-family: 'Space Grotesk', sans-serif;
            font-size: 13px;
            font-weight: 700;
        }

        .avatar img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .tech-name {
            color: #20232A;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .tech-email {
            color: #9296A0;
            font-size: 10px;
        }

        .specialty {
            display: inline-block;
            padding: 7px 10px;
            color: #555B66;
            border: 1px solid #E9EAED;
            border-radius: 8px;
            background: #FAFAFA;
            font-size: 10px;
        }

        .experience {
            color: #555B66;
            white-space: nowrap;
        }

        .status {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 7px 10px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 700;
        }

        .status::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: currentColor;
        }

        .status.aktif {
            color: #25834D;
            background: #EAF7EF;
        }

        .status.nonaktif {
            color: #D64A4A;
            background: #FFF0F0;
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 7px;
        }

        .actions form {
            margin: 0;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 32px;
            padding: 8px 11px;
            border: 1px solid #E5E6E9;
            border-radius: 9px;
            background: #FFFFFF;
            color: #555B66;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
            transition: .2s;
            white-space: nowrap;
        }

        .btn-action:hover {
            border-color: #B8CE43;
            color: #718516;
            background: #FBFDEB;
        }

        .btn-action.deactivate:hover {
            border-color: #E8B9B9;
            color: var(--red);
            background: #FFF7F7;
        }

        .btn-action.activate:hover {
            border-color: #B9DFC5;
            color: var(--green);
            background: #F4FBF6;
        }

        .empty-state {
            padding: 55px 20px;
            text-align: center;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 15px;
            color: #A5A9B0;
        }

        .empty-state h3 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 17px;
            color: #252932;
        }

        .empty-state p {
            color: var(--muted);
            font-size: 12px;
            margin-top: 8px;
        }

        /* MODAL */

        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 100;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            background: rgba(25,29,36,.35);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }

        .modal-overlay.show {
            display: flex;
        }

        .modal {
            width: 100%;
            max-width: 650px;
            max-height: 90vh;
            overflow-y: auto;
            border: 1px solid rgba(255,255,255,.9);
            border-radius: 22px;
            background: rgba(255,255,255,.97);
            box-shadow: 0 25px 100px rgba(30,35,45,.2);
            animation: modalIn .25s ease;
        }

        @keyframes modalIn {
            from {
                opacity: 0;
                transform: translateY(15px) scale(.98);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 23px 25px;
            border-bottom: 1px solid #ECEDEF;
        }

        .modal-header h2 {
            font-family: 'Space Grotesk', sans-serif;
            font-size: 21px;
            color: #17191E;
        }

        .modal-header p {
            color: var(--muted);
            font-size: 11px;
            margin-top: 6px;
        }

        .close-btn {
            width: 34px;
            height: 34px;
            border: 1px solid #E7E8EA;
            border-radius: 10px;
            color: #555B66;
            background: #F8F8F8;
            font-size: 19px;
            cursor: pointer;
        }

        .close-btn:hover {
            background: #F0F1F2;
        }

        .modal-body {
            padding: 24px 25px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 9px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        .form-group label {
            color: #454A54;
            font-size: 11px;
            font-weight: 700;
        }

        .form-group label span {
            color: #8DA21D;
        }

        .form-control {
            width: 100%;
            padding: 12px 14px;
            color: #242832;
            border: 1px solid #E4E6E9;
            border-radius: 11px;
            outline: none;
            background: #FAFAFA;
            font-size: 12px;
            transition: .2s;
        }

        .form-control::placeholder {
            color: #A3A6AE;
        }

        .form-control:focus {
            border-color: #B6CC42;
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(217,243,63,.13);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
            line-height: 1.6;
        }

        .form-hint {
            color: #9296A0;
            font-size: 10px;
            line-height: 1.5;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 18px 25px;
            border-top: 1px solid #ECEDEF;
        }

        .btn-cancel {
            padding: 12px 17px;
            border: 1px solid #E4E6E9;
            border-radius: 11px;
            background: #FFFFFF;
            color: #555B66;
            font-size: 11px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-save {
            padding: 12px 20px;
            border: 1px solid #D5EC56;
            border-radius: 11px;
            background: var(--acid);
            color: var(--obsidian);
            font-size: 11px;
            font-weight: 800;
            cursor: pointer;
        }

        .footer-note {
            margin-top: 22px;
            color: #969AA3;
            font-family: 'DM Mono', monospace;
            font-size: 10px;
            text-align: center;
        }

        /* TRANSISI */

        .page-transition {
            position: fixed;
            inset: 0;
            z-index: 200;
            pointer-events: none;
            opacity: 0;
            background: #F6F7F8;
            transition: opacity .2s ease;
        }

        .page-transition.active {
            opacity: 1;
        }

        /* RESPONSIVE */

        @media (max-width: 800px) {
            body {
                padding: 18px 4%;
            }

            .navbar {
                flex-wrap: wrap;
                margin-bottom: 35px;
            }

            .nav-links {
                order: 3;
                width: 100%;
                overflow-x: auto;
            }

            .nav-links a {
                white-space: nowrap;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .stats {
                gap: 10px;
            }

            .stat-card {
                padding: 17px;
            }

            .stat-number {
                font-size: 27px;
            }

            .panel-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .search-form {
                width: 100%;
            }

            .search-input {
                width: 100%;
            }
        }

        @media (max-width: 520px) {
            .stats {
                grid-template-columns: 1fr;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .modal-body {
                padding: 19px;
            }

            .modal-header,
            .modal-footer {
                padding: 17px 19px;
            }

            .brand {
                font-size: 18px;
            }
        }
    </style>
</head>

<body>

<div class="page-transition" id="pageTransition"></div>

<!-- NAVBAR -->

<nav class="navbar">

    <a href="dashboard.php" class="brand">
        <span class="brand-mark">S</span>
        <span class="brand-name">SERBIM<span>.</span></span>
    </a>

    <div class="nav-links">
        <a href="dashboard.php">Overview</a>
        <a href="booking.php">Booking</a>
        <a href="teknisi.php" class="active">Technicians</a>
    </div>

    <a href="../auth/logout.php" class="logout">
        Logout ↗
    </a>

</nav>

<main class="container">

    <!-- HEADING -->

    <div class="page-heading">

        <div>
            <div class="eyebrow">Management System</div>

            <h1>
                Manajemen<br>
                Teknisi<span style="color:#A1B82B">.</span>
            </h1>

            <p>
                Kelola anggota teknisi, spesialisasi, dan status akun
                dalam satu tempat.
            </p>
        </div>

        <button
            type="button"
            class="btn-primary"
            id="btnTambahTeknisi"
        >
            <span style="font-size:17px">+</span>
            Tambah Teknisi
        </button>

    </div>

    <!-- ALERT -->

    <?php if ($pesan): ?>
        <div class="alert success">
            ✓ <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error">
            ⚠ <?= e($error) ?>
        </div>
    <?php endif; ?>

    <!-- STATISTIK -->

    <section class="stats">

        <div class="stat-card">
            <div class="stat-decoration">♙</div>
            <div class="stat-label">Total Teknisi</div>
            <div class="stat-number"><?= $totalTeknisi ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-decoration">●</div>
            <div class="stat-label">Teknisi Aktif</div>
            <div class="stat-number lime"><?= $totalAktif ?></div>
        </div>

        <div class="stat-card">
            <div class="stat-decoration">◌</div>
            <div class="stat-label">Teknisi Nonaktif</div>
            <div class="stat-number"><?= $totalNonaktif ?></div>
        </div>

    </section>

    <!-- DAFTAR TEKNISI -->

    <section class="panel">

        <div class="panel-header">

            <div>
                <div class="panel-title">Daftar Teknisi</div>

                <div class="panel-subtitle">
                    <?= count($teknisiList) ?> teknisi ditemukan
                </div>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="q"
                    class="search-input"
                    placeholder="Cari nama, email, spesialisasi..."
                    value="<?= e($q) ?>"
                >

                <button type="submit" class="search-btn">
                    Cari
                </button>

            </form>

        </div>

        <div class="table-wrap">

            <table>

                <thead>
                    <tr>
                        <th>Teknisi</th>
                        <th>Spesialisasi</th>
                        <th>Pengalaman</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($teknisiList) > 0): ?>

                    <?php foreach ($teknisiList as $t): ?>

                        <?php
                            $status = strtolower($t['status'] ?? 'nonaktif');

                            $statusClass = $status === 'aktif'
                                ? 'aktif'
                                : 'nonaktif';
                        ?>

                        <tr>

                            <td>

                                <div class="technician">

                                    <div class="avatar">

                                        <?= e(inisial($t['nama'])) ?>

                                        <?php if (!empty($t['foto'])): ?>
                                            <img
                                                src="<?= e($t['foto']) ?>"
                                                alt="Foto <?= e($t['nama']) ?>"
                                                onerror="this.remove()"
                                            >
                                        <?php endif; ?>

                                    </div>

                                    <div>
                                        <div class="tech-name">
                                            <?= e($t['nama']) ?>
                                        </div>

                                        <div class="tech-email">
                                            <?= e($t['email']) ?>
                                        </div>
                                    </div>

                                </div>

                            </td>

                            <td>
                                <span class="specialty">
                                    <?= e($t['spesialisasi']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="experience">
                                    <?= (int) $t['pengalaman'] ?> Tahun
                                </span>
                            </td>

                            <td>
                                <span class="status <?= e($statusClass) ?>">
                                    <?= e(ucfirst($status)) ?>
                                </span>
                            </td>

                            <td>

                                <div class="actions">

                                    <a
                                        href="teknisi.php?edit=<?= (int) $t['id'] ?>"
                                        class="btn-action"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Yakin ingin mengubah status teknisi ini?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($csrf) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="aksi"
                                            value="toggle"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $t['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn-action <?= $status === 'aktif' ? 'deactivate' : 'activate' ?>"
                                        >
                                            <?= $status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5">

                            <div class="empty-state">

                                <div class="empty-icon">⌕</div>

                                <h3>
                                    <?= $q !== '' ? 'Teknisi tidak ditemukan' : 'Belum ada teknisi' ?>
                                </h3>

                                <p>
                                    <?= $q !== ''
                                        ? 'Coba gunakan kata kunci pencarian yang berbeda.'
                                        : 'Tambahkan teknisi pertama untuk mulai mengelola tim.'
                                    ?>
                                </p>

                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <div class="footer-note">
        SERBIM MANAGEMENT SYSTEM · TECHNICIAN CONTROL
    </div>

</main>

<!-- MODAL TAMBAH / EDIT -->

<div
    class="modal-overlay <?= $openModal ? 'show' : '' ?>"
    id="technicianModal"
    onclick="overlayClose(event)"
>

    <div
        class="modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="modalTitle"
    >

        <form
            method="POST"
            action="teknisi.php<?= $q !== '' ? '?q=' . urlencode($q) : '' ?>"
            id="technicianForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($csrf) ?>"
            >

            <input
                type="hidden"
                name="aksi"
                value="simpan"
            >

            <input
                type="hidden"
                name="id"
                value="<?= $currentId ?>"
            >

            <div class="modal-header">

                <div>
                    <h2 id="modalTitle">
                        <?= $currentId > 0 ? 'Edit Teknisi' : 'Tambah Teknisi' ?>
                    </h2>

                    <p>
                        Lengkapi informasi teknisi di bawah ini.
                    </p>
                </div>

                <button
                    type="button"
                    class="close-btn"
                    onclick="closeModal()"
                    aria-label="Tutup modal"
                >
                    ×
                </button>

            </div>

            <div class="modal-body">

                <div class="form-grid">

                    <div class="form-group">

                        <label>Nama Lengkap <span>*</span></label>

                        <input
                            type="text"
                            name="nama"
                            class="form-control"
                            placeholder="Nama teknisi"
                            value="<?= $formValue('nama') ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Email <span>*</span></label>

                        <input
                            type="email"
                            name="email"
                            class="form-control"
                            placeholder="email@contoh.com"
                            value="<?= $formValue('email') ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Nomor HP</label>

                        <input
                            type="text"
                            name="no_hp"
                            class="form-control"
                            placeholder="08xxxxxxxxxx"
                            value="<?= $formValue('no_hp') ?>"
                        >

                    </div>

                    <div class="form-group">

                        <label>Spesialisasi <span>*</span></label>

                        <input
                            type="text"
                            name="spesialisasi"
                            class="form-control"
                            placeholder="Contoh: Hardware Laptop"
                            value="<?= $formValue('spesialisasi') ?>"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label>Pengalaman (Tahun)</label>

                        <input
                            type="number"
                            name="pengalaman"
                            class="form-control"
                            min="0"
                            max="80"
                            placeholder="0"
                            value="<?= $formValue('pengalaman', '0') ?>"
                        >

                    </div>

                    <div class="form-group">

                        <label>Path Foto</label>

                        <input
                            type="text"
                            name="foto"
                            class="form-control"
                            placeholder="uploads/teknisi/foto.jpg"
                            value="<?= $formValue('foto') ?>"
                        >

                        <div class="form-hint">
                            Masukkan lokasi foto jika sudah tersedia.
                        </div>

                    </div>

                    <div class="form-group full">

                        <label>
                            Password
                            <?= $currentId > 0 ? '(Opsional)' : '<span>*</span>' ?>
                        </label>

                        <input
                            type="password"
                            name="password"
                            id="passwordInput"
                            class="form-control"
                            placeholder="<?= $currentId > 0 ? 'Kosongkan jika tidak ingin mengganti password' : 'Minimal 8 karakter' ?>"
                            <?= $currentId === 0 ? 'required' : '' ?>
                            minlength="8"
                            autocomplete="new-password"
                        >

                        <?php if ($currentId > 0): ?>
                            <div class="form-hint">
                                Password lama tidak berubah jika kolom ini dikosongkan.
                            </div>
                        <?php endif; ?>

                    </div>

                    <div class="form-group full">

                        <label>Deskripsi Teknisi</label>

                        <textarea
                            name="deskripsi"
                            class="form-control"
                            placeholder="Ceritakan pengalaman atau keahlian teknisi..."
                        ><?= $formValue('deskripsi') ?></textarea>

                    </div>

                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn-cancel"
                    onclick="closeModal()"
                >
                    Batal
                </button>

                <button type="submit" class="btn-save" id="btnSimpan">
                    <?= $currentId > 0 ? 'Simpan Perubahan' : 'Tambah Teknisi' ?>
                </button>

            </div>

        </form>

    </div>

</div>

<script>
    // ======================================
    // MODAL
    // ======================================

    const modal = document.getElementById('technicianModal');
    const form = document.getElementById('technicianForm');

    const btnTambah = document.getElementById('btnTambahTeknisi');

    // BUKA MODAL TAMBAH

    btnTambah.addEventListener('click', function() {

        form.reset();

        form.querySelector('[name="id"]').value = '0';
        form.querySelector('[name="aksi"]').value = 'simpan';

        form.action = 'teknisi.php';

        document.getElementById('modalTitle').textContent = 'Tambah Teknisi';

        document.getElementById('btnSimpan').textContent = 'Tambah Teknisi';

        const password = document.getElementById('passwordInput');

        password.required = true;
        password.value = '';
        password.placeholder = 'Minimal 8 karakter';

        modal.classList.add('show');

    });

    // TUTUP MODAL

    function closeModal() {

        modal.classList.remove('show');

        const url = new URL(window.location.href);

        url.searchParams.delete('edit');

        window.history.replaceState(
            {},
            '',
            url.pathname + url.search + url.hash
        );
    }

    // KLIK AREA LUAR MODAL

    function overlayClose(event) {

        if (event.target === modal) {
            closeModal();
        }
    }

    // TOMBOL ESCAPE

    document.addEventListener('keydown', function(event) {

        if (
            event.key === 'Escape' &&
            modal.classList.contains('show')
        ) {
            closeModal();
        }

    });

    // ======================================
    // TRANSISI HALAMAN
    // ======================================

    document.addEventListener('DOMContentLoaded', function() {

        const transition = document.getElementById('pageTransition');

        document.querySelectorAll('a[href]').forEach(function(link) {

            link.addEventListener('click', function(event) {

                const url = new URL(link.href, window.location.href);

                if (
                    event.defaultPrevented ||
                    event.button !== 0 ||
                    event.ctrlKey ||
                    event.shiftKey ||
                    event.altKey ||
                    event.metaKey ||
                    link.target === '_blank' ||
                    link.hasAttribute('download') ||
                    url.origin !== window.location.origin
                ) {
                    return;
                }

                const sameDocument =
                    url.pathname === window.location.pathname &&
                    url.search === window.location.search &&
                    url.hash === window.location.hash;

                if (sameDocument) {
                    return;
                }

                transition.classList.add('active');

                event.preventDefault();

                setTimeout(function() {
                    window.location.href = url.href;
                }, 200);

            });

        });

    });
</script>

</body>
</html>
