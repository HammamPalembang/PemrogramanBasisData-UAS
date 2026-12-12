<?php
require_once 'dbconnection.php';
session_start();

$pesan = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST["username"] ?? "";
    $password = $_POST["password"] ?? "";
    try {
        $db = new DBconnection();
        $query = "SELECT username, password, idrole FROM user WHERE username = ?";
        $result = $db->send_query($query, [$username]);
        $user = $result->rows[0] ?? null;

        if ($result->success && $user !== null && password_verify($password, $user['password'])) {
            $_SESSION['username'] = $username;
            $_SESSION['idrole'] = $user['idrole'];
            $tujuan = [
                1 => "dashboard_adminsuper.php",
                2 => "dashboard_admin.php",
                3 => "dashboard_kasir.php",
                5 => "dashboard_gudang.php",
            ];
            if (isset($tujuan[(int) $user['idrole']])) {
                header("Location: " . $tujuan[(int) $user['idrole']]);
                exit();
            }
            $pesan = "Role tidak dikenali.";
        } else {
            $pesan = "Username atau password salah.";
        }
    } catch (DatabaseException $e) {
        $pesan = "Error: " . $e->getMessage();
    } finally {
        if (isset($db)) {
            $db->close_connection();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Inventori</title>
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
            <span class="brand"><span class="brand-mark" aria-hidden="true">IM</span>Walter Supply</span>
            <h1>Selamat datang</h1>
            <p class="subtitle">Masuk untuk melanjutkan ke dashboard Anda.</p>

            <?php if ($pesan !== ""): ?>
                <div class="alert alert-error" role="alert"><?= htmlspecialchars($pesan) ?></div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required autofocus>
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
                <input type="submit" value="Masuk">
            </form>
            <p class="auth-switch">Belum punya akun? <a href="register.php">Daftar di sini</a></p>
        </div>
    </main>
</body>
</html>
