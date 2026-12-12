<?php
require_once 'dbconnection.php';

$pesan = "";
$sukses = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (empty($_POST["username"]) || empty($_POST["password"]) || empty($_POST["idrole"])) {
        $pesan = "Semua kolom wajib diisi.";
    } else {
        $username = $_POST["username"];
        $password = password_hash($_POST["password"], PASSWORD_BCRYPT);
        $idrole = $_POST["idrole"];
        try {
            $db = new DBconnection();
            $query = "INSERT INTO user (username, password, idrole) VALUES (?, ?, ?)";
            $result = $db->send_query($query, [$username, $password, $idrole]);

            if ($result->success) {
                $sukses = true;
                $pesan = "Registrasi berhasil! Silakan masuk dengan akun Anda.";
            } else {
                $pesan = "Error: " . $result->message;
            }
        } catch (DatabaseException $e) {
            $pesan = "Error: " . $e->getMessage();
        } finally {
            if (isset($db)) {
                $db->close_connection();
            }
        }
    }
}
$roleDipilih = $_POST["idrole"] ?? "";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar - Walter Supply</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-body">
    <aside class="auth-aside">
        <span class="brand"><span class="brand-mark" aria-hidden="true">IM</span>Walter Supply</span>
        <div>
            <h2>Pengadaan, Gudang, dan Kasir </h2>
            <p>Pantau stok barang, catat penerimaan dari vendor, dan kelola penjualan harian </p>
        </div>
        <div class="auth-stats">
            <div><strong>Gudang</strong><span>Pengadaan &amp; penerimaan</span></div>
            <div><strong>Kasir</strong><span>Penjualan &amp; margin</span></div>
            <div><strong>Stok</strong><span>Kartu stok real-time</span></div>
        </div>
    </aside>
    <main class="auth-main">
        <div class="auth-card">
            <span class="brand"><span class="brand-mark" aria-hidden="true">IM</span>Inventori</span>
            <h1>Buat akun</h1>
            <p class="subtitle">Daftarkan akun baru untuk mengakses dashboard.</p>

            <?php if ($pesan !== ""): ?>
                <div class="alert <?= $sukses ? 'alert-success' : 'alert-error' ?>" role="<?= $sukses ? 'status' : 'alert' ?>"><?= htmlspecialchars($pesan) ?></div>
            <?php endif; ?>

            <form method="POST" action="register.php">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required>
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
                <label for="idrole">Role</label>
                <select id="idrole" name="idrole" required>
                    <option value="">-- Pilih role --</option>
                    <option value="1" <?= $roleDipilih === "1" ? "selected" : "" ?>>Admin Super</option>
                    <option value="2" <?= $roleDipilih === "2" ? "selected" : "" ?>>Admin</option>
                    <option value="3" <?= $roleDipilih === "3" ? "selected" : "" ?>>Kasir</option>
                    <option value="5" <?= $roleDipilih === "5" ? "selected" : "" ?>>Gudang</option>
                </select>
                <input type="submit" value="Daftar">
            </form>
            <p class="auth-switch">Sudah punya akun? <a href="login.php">Masuk di sini</a></p>
        </div>
    </main>
</body>
</html>
