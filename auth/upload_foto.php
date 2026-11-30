
<?php
require_once "../koneksi.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hanya Admin yang boleh membuka halaman ini
if (empty($_SESSION['user_id']) || ($_SESSION['user_role'] ?? '') !== 'admin') {
    header("Location: login.php");
    exit;
}

$error = "";
$nama = $_SESSION['user_nama'] ?? "Admin";

$stmt = $pdo->prepare("
    SELECT foto_profil, id_card_completed
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");
$stmt->execute([$_SESSION['user_id']]);
$admin = $stmt->fetch();

if (!$admin) {
    session_destroy();
    header("Location: login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_FILES['foto']) ||
        $_FILES['foto']['error'] !== UPLOAD_ERR_OK
    ) {
        $error = "Pilih foto terlebih dahulu.";
    } elseif ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
        $error = "Ukuran foto maksimal 3 MB.";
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
        } else {

            $folder = __DIR__ . '/../uploads/profil/';

            if (!is_dir($folder)) {
                mkdir($folder, 0755, true);
            }

            $filename = 'admin_' . $_SESSION['user_id'] . '_' .
                bin2hex(random_bytes(8)) . '.' . $allowed[$mime];

            $destination = $folder . $filename;

            if (move_uploaded_file($tmp, $destination)) {

                $relativePath = 'uploads/profil/' . $filename;

                $update = $pdo->prepare("
                    UPDATE users
                    SET foto_profil = ?, id_card_completed = 1
                    WHERE id = ? AND role = 'admin'
                ");

                $update->execute([
                    $relativePath,
                    $_SESSION['user_id']
                ]);

                // Hapus foto lama jika sebelumnya ada
                if (!empty($admin['foto_profil'])) {
                    $oldPath = __DIR__ . '/../' . $admin['foto_profil'];

                    if (
                        is_file($oldPath) &&
                        realpath($oldPath) !== realpath($destination)
                    ) {
                        unlink($oldPath);
                    }
                }

                header("Location: ../admin/dashboard.php");
                exit;

            } else {
                $error = "Foto gagal disimpan. Periksa folder uploads.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Identity Setup | SERBIM</title>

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
            background:
                radial-gradient(circle at 50% 0%, rgba(229,255,69,.10), transparent 38%),
                var(--dark);
            color: var(--white);
            font-family: 'Inter', sans-serif;
            display: grid;
            place-items: center;
            padding: 24px;
        }

        .setup {
            width: 100%;
            max-width: 490px;
            padding: 35px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 25px;
            background: rgba(255,255,255,.055);
            backdrop-filter: blur(25px);
            box-shadow: 0 30px 100px rgba(0,0,0,.35);
        }

        .brand {
            color: var(--lime);
            font: 700 25px 'Space Grotesk', sans-serif;
            letter-spacing: 2px;
        }

        .eyebrow {
            color: var(--lime);
            font: 11px monospace;
            letter-spacing: 2px;
            margin-top: 38px;
        }

        h1 {
            font: 600 32px 'Space Grotesk', sans-serif;
            margin-top: 12px;
        }

        .description {
            color: #A5A6AA;
            font-size: 14px;
            line-height: 1.7;
            margin-top: 10px;
        }

        .preview {
            width: 145px;
            height: 145px;
            border-radius: 50%;
            border: 1px solid rgba(229,255,69,.5);
            margin: 28px auto;
            overflow: hidden;
            display: grid;
            place-items: center;
            background: rgba(255,255,255,.06);
            color: var(--grey);
            text-align: center;
        }

        .preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: none;
        }

        .preview span {
            font-size: 12px;
        }

        .upload-label {
            display: block;
            color: #B9BBC0;
            font-size: 12px;
            margin-bottom: 9px;
        }

        input[type="file"] {
            width: 100%;
            padding: 13px;
            color: #C9C9C9;
            background: rgba(255,255,255,.055);
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 12px;
        }

        button {
            width: 100%;
            padding: 15px;
            border: 0;
            border-radius: 12px;
            background: var(--lime);
            color: var(--dark);
            font-weight: 700;
            margin-top: 20px;
            cursor: pointer;
            transition: .25s;
        }

        button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(229,255,69,.18);
        }

        .error {
            padding: 12px;
            margin-top: 18px;
            border-radius: 10px;
            color: #FF9A9A;
            background: rgba(255,70,70,.10);
            font-size: 13px;
        }

        .note {
            text-align: center;
            color: #777B83;
            font-size: 11px;
            margin-top: 20px;
        }

        @media(max-width: 480px) {
            .setup {
                padding: 25px 20px;
            }

            h1 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

<main class="setup">

    <div class="brand">SERBIM.</div>

    <div class="eyebrow">IDENTITY INITIALIZATION / 01</div>

    <h1>Let's identify you.</h1>

    <p class="description">
        Sebelum memasuki ruang administrasi SERBIM,
        lengkapi foto identitas untuk membuat 3D Staff Nametag milikmu.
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

        <label class="upload-label" for="foto">
            PILIH FOTO IDENTITAS
        </label>

        <input
            type="file"
            name="foto"
            id="foto"
            accept="image/jpeg,image/png,image/webp"
            required
        >

        <button type="submit">
            GENERATE MY IDENTITY CARD →
        </button>

    </form>

    <p class="note">
        JPG / PNG / WEBP · MAXIMUM 3 MB
    </p>

</main>

<script>
const inputFoto = document.getElementById("foto");
const previewImage = document.getElementById("previewImage");
const previewText = document.getElementById("previewText");

inputFoto.addEventListener("change", function () {
    const file = this.files[0];

    if (!file) return;

    if (!["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
        alert("Pilih gambar JPG, PNG, atau WEBP.");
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
</script>

</body>
</html>
