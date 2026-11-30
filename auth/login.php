
<?php
require_once "../koneksi.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$tujuan = [
    'admin' => '../admin/dashboard.php',
    'teknisi' => '../teknisi/dashboard.php',
    'customer' => '../customer/dashboard.php'
];

$error = "";
$showUpload = false;
$admin = null;

// Token keamanan form
if (empty($_SESSION['serbim_token'])) {
    $_SESSION['serbim_token'] = bin2hex(random_bytes(32));
}

// ============================================
// CEK SESSION YANG SUDAH LOGIN
// ============================================

if (!empty($_SESSION['user_id'])) {

    if (($_SESSION['user_role'] ?? '') === 'admin') {

        $cek = $pdo->prepare("
            SELECT nama, email, foto_profil, id_card_completed
            FROM users
            WHERE id = ? AND role = 'admin'
            LIMIT 1
        ");

        $cek->execute([$_SESSION['user_id']]);
        $admin = $cek->fetch();

        if (!$admin) {
            session_unset();
            session_destroy();
            header("Location: login.php");
            exit;
        }

        if (
            empty($admin['foto_profil']) ||
            (int)$admin['id_card_completed'] !== 1
        ) {
            $showUpload = true;
        } else {
            header("Location: ../admin/dashboard.php");
            exit;
        }

    } else {

        $role = $_SESSION['user_role'];

        if (isset($tujuan[$role])) {
            header("Location: " . $tujuan[$role]);
            exit;
        }
    }
}

// ============================================
// PROSES LOGIN
// ============================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['login'])) {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {

        $error = "Email dan password wajib diisi.";

    } else {

        $stmt = $pdo->prepare("
            SELECT id, nama, email, password_hash, role, status
            FROM users
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (
            !$user ||
            !password_verify($password, $user['password_hash'])
        ) {

            $error = "Email atau password salah.";

        } elseif ($user['status'] !== 'aktif') {

            $error = "Akun sedang nonaktif. Hubungi Admin.";

        } else {

            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_nama'] = $user['nama'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role'] = $user['role'];

            if ($user['role'] === 'admin') {

                $cek = $pdo->prepare("
                    SELECT nama, email, foto_profil, id_card_completed
                    FROM users
                    WHERE id = ? AND role = 'admin'
                    LIMIT 1
                ");

                $cek->execute([$user['id']]);
                $admin = $cek->fetch();

                if (
                    !$admin ||
                    empty($admin['foto_profil']) ||
                    (int)$admin['id_card_completed'] !== 1
                ) {
                    $showUpload = true;
                } else {
                    header("Location: ../admin/dashboard.php");
                    exit;
                }

            } else {

                header("Location: " . $tujuan[$user['role']]);
                exit;
            }
        }
    }
}

// ============================================
// PROSES UPLOAD FOTO ADMIN
// ============================================

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST['upload_foto'])
) {

    if (
        empty($_SESSION['user_id']) ||
        ($_SESSION['user_role'] ?? '') !== 'admin'
    ) {
        header("Location: login.php");
        exit;
    }

    if (
        !isset($_POST['token']) ||
        !hash_equals($_SESSION['serbim_token'], $_POST['token'])
    ) {
        $error = "Sesi formulir tidak valid. Muat ulang halaman.";
        $showUpload = true;

    } elseif (
        !isset($_FILES['foto']) ||
        $_FILES['foto']['error'] !== UPLOAD_ERR_OK
    ) {

        $error = "Silakan pilih foto terlebih dahulu.";
        $showUpload = true;

    } elseif ($_FILES['foto']['size'] > 3 * 1024 * 1024) {

        $error = "Ukuran foto maksimal 3 MB.";
        $showUpload = true;

    } else {

        $tmp = $_FILES['foto']['tmp_name'];
        $info = @getimagesize($tmp);
        $mime = $info['mime'] ?? '';

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp'
        ];

        if (!$info || !isset($allowed[$mime])) {

            $error = "Format foto harus JPG, PNG, atau WEBP.";
            $showUpload = true;

        } else {

            $folder = __DIR__ . '/../uploads/profil/';

            if (!is_dir($folder)) {
                mkdir($folder, 0755, true);
            }

            $filename = 'admin_' .
                $_SESSION['user_id'] . '_' .
                bin2hex(random_bytes(8)) . '.' .
                $allowed[$mime];

            $destination = $folder . $filename;

            if (move_uploaded_file($tmp, $destination)) {

                $relativePath = 'uploads/profil/' . $filename;

                try {

                    $update = $pdo->prepare("
                        UPDATE users
                        SET foto_profil = ?,
                            id_card_completed = 1
                        WHERE id = ? AND role = 'admin'
                    ");

                    $update->execute([
                        $relativePath,
                        $_SESSION['user_id']
                    ]);

                    $_SESSION['serbim_token'] = bin2hex(random_bytes(32));

                    header("Location: ../admin/dashboard.php");
                    exit;

                } catch (PDOException $e) {

                    if (is_file($destination)) {
                        unlink($destination);
                    }

                    $error = "Gagal menyimpan foto ke database.";
                    $showUpload = true;
                }

            } else {

                $error = "Foto gagal diunggah. Periksa folder uploads/profil.";
                $showUpload = true;
            }
        }
    }
}

// ============================================
// AMBIL DATA ADMIN UNTUK HALAMAN UPLOAD
// ============================================

if ($showUpload && !$admin && !empty($_SESSION['user_id'])) {

    $stmt = $pdo->prepare("
        SELECT nama, email, foto_profil
        FROM users
        WHERE id = ? AND role = 'admin'
        LIMIT 1
    ");

    $stmt->execute([$_SESSION['user_id']]);
    $admin = $stmt->fetch();
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= $showUpload ? 'Identity Setup' : 'Login' ?> | SERBIM</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --dark: #111318;
            --white: #F2F0EA;
            --lime: #E5FF45;
            --grey: #85868C;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;

            color: var(--white);
            font-family: 'Inter', sans-serif;

            background:
                radial-gradient(
                    circle at 50% 0%,
                    rgba(229,255,69,.12),
                    transparent 40%
                ),
                #111318;
        }

        .container {
            width: 100%;
            max-width: 460px;
            padding: 36px;

            border: 1px solid rgba(255,255,255,.13);
            border-radius: 25px;

            background: rgba(255,255,255,.055);
            backdrop-filter: blur(25px);

            box-shadow: 0 30px 100px rgba(0,0,0,.35);

            animation: appear .7s ease both;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .brand {
            color: var(--lime);
            font: 700 26px 'Space Grotesk', sans-serif;
            letter-spacing: 2px;
        }

        .eyebrow {
            margin-top: 38px;
            color: var(--lime);
            font: 11px monospace;
            letter-spacing: 2px;
        }

        h1 {
            margin-top: 12px;
            font: 600 32px 'Space Grotesk', sans-serif;
        }

        .description {
            margin-top: 10px;
            color: #A5A6AA;
            font-size: 13px;
            line-height: 1.7;
        }

        .form-group {
            margin-top: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            color: #B9BBC0;
            font-size: 12px;
        }

        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 15px;

            border: 1px solid rgba(255,255,255,.13);
            border-radius: 12px;

            outline: none;
            background: rgba(255,255,255,.055);
            color: white;
            font: 14px 'Inter', sans-serif;

            transition: .25s;
        }

        input:focus {
            border-color: var(--lime);
            box-shadow: 0 0 0 3px rgba(229,255,69,.08);
        }

        input[type="file"] {
            width: 100%;
            padding: 13px;

            color: #C9C9C9;
            background: rgba(255,255,255,.055);

            border: 1px solid rgba(255,255,255,.13);
            border-radius: 12px;
        }

        .preview {
            width: 155px;
            height: 155px;
            margin: 28px auto;

            overflow: hidden;
            border-radius: 50%;
            border: 2px solid rgba(229,255,69,.65);

            display: grid;
            place-items: center;

            background: rgba(255,255,255,.06);
            color: var(--grey);

            box-shadow: 0 0 35px rgba(229,255,69,.08);
        }

        .preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: none;
        }

        .preview span {
            font-size: 12px;
            text-align: center;
            line-height: 1.6;
        }

        button {
            width: 100%;
            padding: 15px;
            margin-top: 22px;

            border: none;
            border-radius: 12px;

            background: var(--lime);
            color: var(--dark);

            font-size: 13px;
            font-weight: 700;
            letter-spacing: .5px;

            cursor: pointer;
            transition: .25s;
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(229,255,69,.18);
        }

        .error {
            margin-top: 20px;
            padding: 13px;

            border-radius: 10px;
            background: rgba(255,70,70,.10);
            color: #FF9A9A;

            font-size: 13px;
            line-height: 1.5;
        }

        .bottom {
            margin-top: 23px;
            text-align: center;
            color: #85868C;
            font-size: 12px;
            line-height: 1.8;
        }

        .bottom a {
            color: var(--lime);
            text-decoration: none;
        }

        .note {
            margin-top: 18px;
            text-align: center;
            color: #777B83;
            font-size: 10px;
            letter-spacing: 1px;
        }

        @media(max-width: 480px) {
            .container {
                padding: 27px 22px;
            }

            h1 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

<main class="container">

    <div class="brand">SERBIM.</div>

    <?php if ($showUpload): ?>

        <!-- =================================
             ADMIN PHOTO SETUP
        ================================== -->

        <div class="eyebrow">IDENTITY INITIALIZATION / 01</div>

        <h1>Let's identify you.</h1>

        <p class="description">
            Halo <?= htmlspecialchars($admin['nama'] ?? $_SESSION['user_nama'] ?? 'Admin') ?>.
            Sebelum memasuki dashboard, unggah foto identitas
            untuk membuat 3D Staff Nametag SERBIM milikmu.
        </p>

        <?php if ($error): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="preview">
            <img id="previewImage" alt="Preview foto Admin">
            <span id="previewText">PHOTO<br>PREVIEW</span>
        </div>

        <form method="POST" enctype="multipart/form-data">

            <input
                type="hidden"
                name="token"
                value="<?= htmlspecialchars($_SESSION['serbim_token']) ?>"
            >

            <div class="form-group">
                <label for="foto">PILIH FOTO IDENTITAS</label>

                <input
                    type="file"
                    name="foto"
                    id="foto"
                    accept="image/jpeg,image/png,image/webp"
                    required
                >
            </div>

            <button type="submit" name="upload_foto">
                SIMPAN FOTO & MASUK DASHBOARD →
            </button>

        </form>

        <div class="note">
            JPG / PNG / WEBP · MAXIMUM 3 MB
        </div>

    <?php else: ?>

        <!-- =================================
             LOGIN FORM
        ================================== -->

        <div class="eyebrow">WELCOME BACK / SERBIM ACCESS</div>

        <h1>Sign in.</h1>

        <p class="description">
            Masuk ke akun SERBIM untuk mengakses ruang kerja.
        </p>

        <?php if (isset($_GET['registered'])): ?>
            <div style="color:#E5FF45;font-size:13px;margin-top:15px;">
                Registrasi berhasil. Silakan login.
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <div class="form-group">
                <label>EMAIL ADDRESS</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Masukkan email"
                    required
                >
            </div>

            <div class="form-group">
                <label>PASSWORD</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Masukkan password"
                    required
                >
            </div>

            <button type="submit" name="login">
                LOGIN TO SERBIM →
            </button>

        </form>

        <div class="bottom">
            Belum punya akun?
            <a href="register.php">Daftar sekarang</a>
            <br>
            <a href="../index.php">Kembali ke beranda</a>
        </div>

    <?php endif; ?>

</main>

<script>
const inputFoto = document.getElementById("foto");

if (inputFoto) {

    const previewImage = document.getElementById("previewImage");
    const previewText = document.getElementById("previewText");

    inputFoto.addEventListener("change", function () {

        const file = this.files[0];

        if (!file) return;

        const allowed = [
            "image/jpeg",
            "image/png",
            "image/webp"
        ];

        if (!allowed.includes(file.type)) {
            alert("Format foto harus JPG, PNG, atau WEBP.");
            this.value = "";
            return;
        }

        if (file.size > 3 * 1024 * 1024) {
            alert("Ukuran foto maksimal 3 MB.");
            this.value = "";
            return;
        }

        const reader = new FileReader();

        reader.onload = function (event) {
            previewImage.src = event.target.result;
            previewImage.style.display = "block";
            previewText.style.display = "none";
        };

        reader.readAsDataURL(file);
    });
}
</script>

</body>
</html>
