<?php
require_once 'dbconnection.php';
function cekAktif($db, $tabel, $idcol, $id, $kolom, $aktif) {
    $r = $db->send_query("SELECT $kolom AS s FROM $tabel WHERE $idcol = " . (int) $id . " LIMIT 1");
    if (!$r->success || empty($r->rows)) { return null; }
    return (string) $r->rows[0]['s'] === (string) $aktif;
}

session_start();
if (!isset($_SESSION['username']) || !isset($_SESSION['idrole']) || ($_SESSION['idrole'] != 5 && $_SESSION['idrole'] != 1)) {
    header("Location: login.php");
    exit();
}

function render_table(string $title, array $headers, array $rows, ?string $editKey = null, string $editParam = 'edit'): void
{
    echo "<h2>" . htmlspecialchars($title) . "</h2>";

    if (empty($rows)) {
        echo "<p class='empty'>Belum ada data.</p>";
        return;
    }

    echo "<div class='table-wrap'><table>";
    echo "<tr>";
    foreach ($headers as $label) {
        echo "<th>" . htmlspecialchars($label) . "</th>";
    }
    if ($editKey !== null) {
        echo "<th>Aksi</th>";
    }
    echo "</tr>";

    foreach ($rows as $row) {
        echo "<tr>";
        foreach (array_keys($headers) as $key) {
            echo "<td>" . htmlspecialchars((string) ($row[$key] ?? "")) . "</td>";
        }
        if ($editKey !== null) {
           echo "<td><a class='aksi-ubah' href='?page=dashboard&" . $editParam . "=" . (int) ($row[$editKey] ?? 0) . "#form-" . $editParam . "'>Ubah</a></td>";
        }
        echo "</tr>";
    }
    echo "</table></div>";
}

function render_master_detail(
    string $title,
    array $parents,
    ?array $parentHeaders,
    string $parentKey,
    array $details,
    ?array $detailHeaders,
    string $fk,
    string $detailKey,
    ?string $editKey = null,
    string $editParam = 'edit',
    string $bagian = 'gudang',
    int $limit = 3
): void {
    echo "<h2>" . htmlspecialchars($title) . "</h2>";

    if (empty($parents)) {
        echo "<p class='empty'>Belum ada data.</p>";
        return;
    }

    // Kolom view bisa beda nama, jadi key dicek dulu & ada cadangannya.
    if (!array_key_exists($parentKey, $parents[0])) {
        $parentKey = (string) array_key_first($parents[0]);
    }
    if (!empty($details)) {
        $cols = array_keys($details[0]);
        if (!in_array($fk, $cols, true)) {
            foreach (['pengadaan_idpengadaan', 'penerimaan_idpenerimaan', 'penjualan_idpenjualan', $parentKey] as $cand) {
                if (in_array($cand, $cols, true)) { $fk = $cand; break; }
            }
        }
        if (!in_array($detailKey, $cols, true)) {
            $detailKey = (string) $cols[0];
        }
    }

    // Kelompokkan detail per induk, lalu urutkan dari yang terbaru.
    $grup = [];
    foreach ($details as $d) {
        $grup[(string) ($d[$fk] ?? '')][] = $d;
    }
    foreach ($grup as $k => $list) {
        usort($list, fn($a, $b) => ((int) ($b[$detailKey] ?? 0)) <=> ((int) ($a[$detailKey] ?? 0)));
        $grup[$k] = $list;
    }

    // Induk terbaru di atas.
    usort($parents, fn($a, $b) => ((int) ($b[$parentKey] ?? 0)) <=> ((int) ($a[$parentKey] ?? 0)));

    $pHeaders = $parentHeaders ?? array_combine(array_keys($parents[0]), array_keys($parents[0]));
    $dCols = $detailHeaders;
    if ($dCols === null && !empty($details)) {
        $dCols = array_combine(array_keys($details[0]), array_keys($details[0]));
    }
    $dCols = $dCols ?? [];
    unset($dCols[$fk]); // sudah jelas dari induknya

    echo "<div class='table-wrap'><table class='tabel-induk'><tr>";
    foreach ($pHeaders as $label) {
        echo "<th>" . htmlspecialchars((string) $label) . "</th>";
    }
    echo "<th>Detail</th></tr>";

    $span = max(1, count($pHeaders)) + 1;
    foreach ($parents as $p) {
        $pid = (string) ($p[$parentKey] ?? '');
        echo "<tr class='baris-induk'>";
        foreach (array_keys($pHeaders) as $key) {
            echo "<td>" . htmlspecialchars((string) ($p[$key] ?? "")) . "</td>";
        }

        $list  = $grup[$pid] ?? [];
        $total = count($list);

        // Tombol di samping baris: buka/tutup detail (awalnya tersembunyi).
        echo "<td><button type='button' class='btn-lebih' data-n='" . $total . "' aria-expanded='false'"
            . " onclick=\"var b=this,r=b.closest('tr').nextElementSibling,o=b.getAttribute('aria-expanded')==='true';"
            . "r.hidden=o;b.setAttribute('aria-expanded',o?'false':'true');"
            . "b.textContent=o?'Lihat detail ('+b.dataset.n+')':'Sembunyikan detail';\">"
            . "Lihat detail (" . $total . ")</button></td></tr>";

        echo "<tr class='baris-detail' hidden><td colspan='" . $span . "'><div class='detail-box'>";
        if ($total === 0) {
            echo "<p class='detail-kosong'>Belum ada detail.</p>";
        } else {
            echo "<table class='tabel-detail'><tr>";
            foreach ($dCols as $label) {
                echo "<th>" . htmlspecialchars((string) $label) . "</th>";
            }
            if ($editKey !== null) {
                echo "<th>Aksi</th>";
            }
            echo "</tr>";
            foreach ($list as $i => $d) {
                $extra = $i >= $limit ? " class='extra' hidden" : "";
                echo "<tr" . $extra . ">";
                foreach (array_keys($dCols) as $key) {
                    echo "<td>" . htmlspecialchars((string) ($d[$key] ?? "")) . "</td>";
                }
                if ($editKey !== null) {
                    echo "<td><a class='aksi-ubah' href='?page=dashboard&bagian=" . $bagian . "&" . $editParam . "=" . (int) ($d[$editKey] ?? 0) . "#form-" . $editParam . "'>Ubah</a></td>";
                }
                echo "</tr>";
            }
            echo "</table>";

            // Yang tampil dulu 3 detail terbaru; sisanya lewat tombol ini.
            if ($total > $limit) {
                $sisa = $total - $limit;
                echo "<button type='button' class='btn-lebih-bawah' data-sisa='" . $sisa . "' aria-expanded='false'"
                    . " onclick=\"var b=this,o=b.getAttribute('aria-expanded')==='true';"
                    . "b.parentNode.querySelectorAll('tr.extra').forEach(function(r){r.hidden=o;});"
                    . "b.setAttribute('aria-expanded',o?'false':'true');"
                    . "b.textContent=o?'Lihat lebih banyak ('+b.dataset.sisa+')':'Tampilkan lebih sedikit';\">"
                    . "Lihat lebih banyak (" . $sisa . ")</button>";
            }
        }
        echo "</div></td></tr>";
    }
    echo "</table></div>";
}

function render_auto_table(string $title, array $rows, ?string $editKey = null, string $editParam = 'edit'): void
{
    echo "<h2>" . htmlspecialchars($title) . "</h2>";

    if (empty($rows)) {
        echo "<p class='empty'>Belum ada data.</p>";
        return;
    }

    echo "<div class='table-wrap'><table><tr>";
    foreach (array_keys($rows[0]) as $col) {
        echo "<th>" . htmlspecialchars($col) . "</th>";
    }
    if ($editKey !== null) {
        echo "<th>Aksi</th>";
    }
    echo "</tr>";

    foreach ($rows as $row) {
        echo "<tr>";
        foreach ($row as $val) {
            echo "<td>" . htmlspecialchars((string) $val) . "</td>";
        }
        if ($editKey !== null) {
            echo "<td><a class='aksi-ubah' href='?page=dashboard&" . $editParam . "=" . (int) ($row[$editKey] ?? 0) . "#form-" . $editParam . "'>Ubah</a></td>";
        }
        echo "</tr>";
    }
    echo "</table></div>";
}

$views = [
    "barang"           => ["Barang",           "v_barang"],
    "margin_penjualan" => ["Margin Penjualan", "v_margin_penjualan"],
    "role"             => ["Role",             "v_role"],
    "satuan"           => ["Satuan",           "v_satuan"],
    "user"             => ["User",             "v_user"],
    "vendor"           => ["Vendor",           "v_vendor"],
];

$page = $_GET["page"] ?? "dashboard";
if (!in_array($page, ["dashboard", "master"], true)) {
    $page = "dashboard";
}

$pilih = $_GET["master"] ?? "barang";
if (!isset($views[$pilih])) {
    $pilih = "barang";
}
[$judulMaster, $namaView] = $views[$pilih];

// Pesan hasil submit form (flash, supaya refresh tidak submit ulang)
$flash = $_SESSION['flash'] ?? "";
unset($_SESSION['flash']);

$editPgId  = (int) ($_GET['edit_pengadaan'] ?? 0);
$editPnId  = (int) ($_GET['edit_penerimaan'] ?? 0);
$editPgRow = null;
$editPnRow = null;

$error = "";
$pengadaan = [];
$detailPengadaan = [];
$penerimaan = [];
$detail = [];
$kartu = [];
$masterRows = [];
$optPengadaan = [];
$optPenerimaan = [];
$optVendor = [];
$optBarang = [];

try {
    $db = new DBconnection();

    // ===== Handle form POST (hanya di dashboard) =====
    if ($page === "dashboard" && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $aksi = $_POST['aksi'] ?? '';
        $pesan = "";

        // Kalau session belum nyimpen iduser, cari dari username
        $iduser = (int) ($_SESSION['iduser'] ?? 0);
        if ($iduser <= 0) {
            $uname = addslashes((string) ($_SESSION['username'] ?? ''));
            $ru = $db->send_query("SELECT iduser FROM `user` WHERE username = '$uname' LIMIT 1");
            if ($ru->success && !empty($ru->rows)) {
                $iduser = (int) $ru->rows[0]['iduser'];
                $_SESSION['iduser'] = $iduser;
            }
        }

        if ($aksi === 'tambah_pengadaan') {
            $idvendor = (int) ($_POST['idvendor'] ?? 0);

            if ($iduser <= 0) {
                $pesan = "Gagal: iduser tidak ditemukan untuk username '" . ($_SESSION['username'] ?? '') . "'.";
            } elseif ($idvendor <= 0) {
                $pesan = "Gagal: vendor belum dipilih.";
            } elseif (cekAktif($db, "vendor", "idvendor", $idvendor, "status", "A") === false) {
                $pesan = "Gagal: vendor tidak aktif (status N), pengadaan tidak dibuat.";
            } else {
                // Subtotal/PPN/total diisi otomatis oleh trigger dari detail pengadaan,
                // dan status awal 'P' ditetapkan di dalam SP.
                $r = $db->send_query("CALL sp_tambah_pengadaan($iduser, $idvendor)");
                $pesan = $r->success ? "Pengadaan berhasil dibuat." : "Gagal tambah pengadaan: " . $r->message;
            }
        } elseif ($aksi === 'tambah_detail_pengadaan') {
            $idpengadaan = (int) ($_POST['idpengadaan'] ?? 0);
            $idbarang    = (int) ($_POST['idbarang'] ?? 0);
            $jumlah      = (int) ($_POST['jumlah'] ?? 0);

            if ($idpengadaan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: pengadaan, barang, dan jumlah harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_tambah_detail_pengadaan($idpengadaan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail pengadaan berhasil ditambahkan." : "Gagal tambah detail pengadaan: " . $r->message;
            }
        } elseif ($aksi === 'ubah_detail_pengadaan') {
            $iddetail    = (int) ($_POST['iddetail_pengadaan'] ?? 0);
            $idpengadaan = (int) ($_POST['idpengadaan'] ?? 0);
            $idbarang    = (int) ($_POST['idbarang'] ?? 0);
            $jumlah      = (int) ($_POST['jumlah'] ?? 0);

            if ($iddetail <= 0 || $idpengadaan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: semua field harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_ubah_detail_pengadaan($iddetail, $idpengadaan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail pengadaan berhasil diubah." : "Gagal ubah detail pengadaan: " . $r->message;
            }
        } elseif ($aksi === 'tambah_penerimaan') {
            $idpengadaan = (int) ($_POST['idpengadaan'] ?? 0);
            $status      = strtoupper(substr(trim((string) ($_POST['status'] ?? '')), 0, 1));

            if ($iduser <= 0) {
                $pesan = "Gagal: iduser tidak ditemukan untuk username '" . ($_SESSION['username'] ?? '') . "'.";
            } elseif ($idpengadaan <= 0) {
                $pesan = "Gagal: pengadaan belum dipilih.";
            } elseif ($status === "" || !ctype_alpha($status)) {
                $pesan = "Gagal: status harus diisi 1 huruf.";
            } else {
                $r = $db->send_query("CALL sp_tambah_penerimaan($idpengadaan, $iduser, '$status')");
                $pesan = $r->success ? "Penerimaan berhasil dibuat." : "Gagal tambah penerimaan: " . $r->message;
            }
        } elseif ($aksi === 'tambah_detail_penerimaan') {
            $idpenerimaan = (int) ($_POST['idpenerimaan'] ?? 0);
            $idbarang     = (int) ($_POST['idbarang'] ?? 0);
            $jumlah       = (int) ($_POST['jumlah'] ?? 0);

            if ($idpenerimaan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: penerimaan, barang, dan jumlah harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_tambah_detail_penerimaan($idpenerimaan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail penerimaan berhasil ditambahkan." : "Gagal tambah detail penerimaan: " . $r->message;
            }
        } elseif ($aksi === 'ubah_detail_penerimaan') {
            $iddetail     = (int) ($_POST['iddetail_penerimaan'] ?? 0);
            $idpenerimaan = (int) ($_POST['idpenerimaan'] ?? 0);
            $idbarang     = (int) ($_POST['idbarang'] ?? 0);
            $jumlah       = (int) ($_POST['jumlah'] ?? 0);

            if ($iddetail <= 0 || $idpenerimaan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: semua field harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_ubah_detail_penerimaan($iddetail, $idpenerimaan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail penerimaan berhasil diubah." : "Gagal ubah detail penerimaan: " . $r->message;
            }
        }

        $_SESSION['flash'] = $pesan;
        $db->close_connection();
        unset($db);
        header("Location: ?page=dashboard");
        exit();
    }

    if ($page === "dashboard") {
        $rpg = $db->send_query("SELECT * FROM v_pengadaan");
        $rdp = $db->send_query("SELECT * FROM v_detail_pengadaan");

        $r1 = $db->send_query("SELECT * FROM v_penerimaan");
        $r2 = $db->send_query("SELECT * FROM v_detail_penerimaan");
        $r3 = $db->send_query("SELECT * FROM v_kartu_stok");

        // Data dropdown form
        $rop = $db->send_query("SELECT idpengadaan, `timestamp` FROM pengadaan ORDER BY idpengadaan DESC LIMIT 50");
        $rov = $db->send_query("SELECT * FROM vendor");
        $rob = $db->send_query("SELECT idbarang, nama FROM barang ORDER BY nama");
        $ropn = $db->send_query("SELECT idpenerimaan, created_at FROM penerimaan ORDER BY idpenerimaan DESC LIMIT 50");

        if ($editPgId > 0) {
            $re = $db->send_query("SELECT iddetail_pengadaan, idpengadaan, idbarang, jumlah
                                   FROM detail_pengadaan
                                   WHERE iddetail_pengadaan = $editPgId");
            if ($re->success && !empty($re->rows)) {
                $editPgRow = $re->rows[0];
            } else {
                $error .= "Detail pengadaan #$editPgId tidak ditemukan. ";
            }
        }

        if ($editPnId > 0) {
            $re = $db->send_query("SELECT iddetail_penerimaan, idpenerimaan, barang_idbarang, jumlah_terima
                                   FROM detail_penerimaan
                                   WHERE iddetail_penerimaan = $editPnId");
            if ($re->success && !empty($re->rows)) {
                $editPnRow = $re->rows[0];
            } else {
                $error .= "Detail penerimaan #$editPnId tidak ditemukan. ";
            }
        }

        if (!$rpg->success) { $error .= "Pengadaan: " . $rpg->message . " "; }
        if (!$rdp->success) { $error .= "Detail pengadaan: " . $rdp->message . " "; }
        if (!$r1->success)  { $error .= "Penerimaan: " . $r1->message . " "; }
        if (!$r2->success)  { $error .= "Detail penerimaan: " . $r2->message . " "; }
        if (!$r3->success)  { $error .= "Kartu stok: " . $r3->message . " "; }

        $pengadaan       = $rpg->rows;
        $detailPengadaan = $rdp->rows;
        $penerimaan      = $r1->rows;
        $detail          = $r2->rows;
        $kartu           = $r3->rows;

        $optPengadaan = $rop->success ? $rop->rows : [];
        $optVendor    = $rov->success ? $rov->rows : [];
        $optBarang    = $rob->success ? $rob->rows : [];
        $optPenerimaan = $ropn->success ? $ropn->rows : [];
    } else {
        $rm = $db->send_query("SELECT * FROM `$namaView`");

        if ($rm->success) {
            $masterRows = $rm->rows;
        } else {
            $error = $rm->message;
        }
    }
} catch (DatabaseException $e) {
    $error = $e->getMessage();
} finally {
    if (isset($db)) {
        $db->close_connection();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard Gudang - Walter Supply</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <nav class="navbar" aria-label="Navigasi utama"><div class="navbar-inner">
        <span class="brand"><span class="brand-mark" aria-hidden="true">IM</span>Walter Supply</span>
        <a href="?page=dashboard" class="<?= $page === 'dashboard' ? 'aktif' : '' ?>">Dashboard</a>
        <a href="?page=master" class="<?= $page === 'master' ? 'aktif' : '' ?>">Table Master</a>
        <a href="logout.php" class="logout">Logout</a>
    </div></nav>
    <main class="page">
    <header class="page-header">
        <div>
            <h1><?= $page === "dashboard" ? "Dashboard Gudang" : "Table Master" ?></h1>
            <p>Kelola pengadaan dan penerimaan barang.</p>
        </div>
        <?php $namaUser = (string) ($_SESSION['username'] ?? 'Guest'); ?>
        <span class="user-chip"><span class="avatar" aria-hidden="true"><?= htmlspecialchars(mb_substr($namaUser, 0, 1)) ?></span><?= htmlspecialchars($namaUser) ?></span>
    </header>

    <?php if ($flash !== ""): ?>
        <div class="alert alert-success" role="status"><?= htmlspecialchars($flash) ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert alert-error" role="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($page === "dashboard"): ?>
        <?php
        // Kolom view v_pengadaan & v_detail_pengadaan belum diketahui,
        // jadi header diambil otomatis dari nama kolom view.
        render_master_detail("Pengadaan", $pengadaan, null, "idpengadaan", $detailPengadaan, null, "idpengadaan", "iddetail_pengadaan", "iddetail_pengadaan", "edit_pengadaan");

        render_master_detail("Penerimaan", $penerimaan, [
            "idpenerimaan" => "ID",
            "created_at"   => "Tanggal",
            "username"     => "User",
            "idpengadaan"  => "ID Pengadaan",
            "status"       => "Status",
            "subtotal_nilai" => "Subtotal",
        ], "idpenerimaan", $detail, [
            "iddetail_penerimaan" => "ID Detail",
            "idpenerimaan"        => "ID Penerimaan",
            "nama_barang"         => "Barang",
            "jumlah_terima"       => "Jumlah Terima",
            "harga_satuan_terima" => "Harga Satuan",
            "sub_total_terima"    => "Subtotal",
        ], "idpenerimaan", "iddetail_penerimaan", "iddetail_penerimaan", "edit_penerimaan");

        render_table("Kartu Stok", [
            "idkartu_stok"    => "ID",
            "created_at"      => "Tanggal",
            "nama_barang"     => "Barang",
            "jenis_transaksi" => "Jenis",
            "masuk"           => "Masuk",
            "keluar"          => "Keluar",
            "stock"           => "Stock",
            "idtransaksi"     => "ID Transaksi",
        ], $kartu);
        ?>

        <div class="forms">
            <?php if ($editPgRow !== null): ?>
            <form method="post" action="?page=dashboard" id="form-edit_pengadaan" class="ubah">
                <h3>Ubah Detail Pengadaan #<?= (int) $editPgRow['iddetail_pengadaan'] ?></h3>
                <input type="hidden" name="aksi" value="ubah_detail_pengadaan">
                <input type="hidden" name="iddetail_pengadaan" value="<?= (int) $editPgRow['iddetail_pengadaan'] ?>">

                <label for="ep_idpengadaan">Pengadaan</label>
                <select name="idpengadaan" id="ep_idpengadaan" required>
                    <?php
                    $idPengadaanLama = (int) $editPgRow['idpengadaan'];
                    $adaDiList = false;
                    foreach ($optPengadaan as $p) {
                        if ((int) $p['idpengadaan'] === $idPengadaanLama) { $adaDiList = true; }
                    }
                    if (!$adaDiList): ?>
                        <option value="<?= $idPengadaanLama ?>" selected>#<?= $idPengadaanLama ?></option>
                    <?php endif; ?>
                    <?php foreach ($optPengadaan as $p): ?>
                        <option value="<?= (int) $p['idpengadaan'] ?>"
                            <?= (int) $p['idpengadaan'] === $idPengadaanLama ? 'selected' : '' ?>>
                            #<?= (int) $p['idpengadaan'] ?> - <?= htmlspecialchars((string) $p['timestamp']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="ep_idbarang">Barang</label>
                <select name="idbarang" id="ep_idbarang" required>
                    <?php foreach ($optBarang as $b): ?>
                        <option value="<?= (int) $b['idbarang'] ?>"
                            <?= (int) $b['idbarang'] === (int) $editPgRow['idbarang'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $b['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="ep_jumlah">Jumlah</label>
                <input type="number" name="jumlah" id="ep_jumlah" min="1"
                       value="<?= (int) $editPgRow['jumlah'] ?>" required>

                <p><button type="submit">Simpan Perubahan</button></p>
                <p><a href="?page=dashboard">Batal</a></p>
            </form>
            <?php endif; ?>

            <?php if ($editPnRow !== null): ?>
            <form method="post" action="?page=dashboard" id="form-edit_penerimaan" class="ubah">
                <h3>Ubah Detail Penerimaan #<?= (int) $editPnRow['iddetail_penerimaan'] ?></h3>
                <input type="hidden" name="aksi" value="ubah_detail_penerimaan">
                <input type="hidden" name="iddetail_penerimaan" value="<?= (int) $editPnRow['iddetail_penerimaan'] ?>">

                <label for="en_idpenerimaan">Penerimaan</label>
                <select name="idpenerimaan" id="en_idpenerimaan" required>
                    <?php
                    $idPenerimaanLama = (int) $editPnRow['idpenerimaan'];
                    $adaDiList = false;
                    foreach ($optPenerimaan as $pn) {
                        if ((int) $pn['idpenerimaan'] === $idPenerimaanLama) { $adaDiList = true; }
                    }
                    if (!$adaDiList): ?>
                        <option value="<?= $idPenerimaanLama ?>" selected>#<?= $idPenerimaanLama ?></option>
                    <?php endif; ?>
                    <?php foreach ($optPenerimaan as $pn): ?>
                        <option value="<?= (int) $pn['idpenerimaan'] ?>"
                            <?= (int) $pn['idpenerimaan'] === $idPenerimaanLama ? 'selected' : '' ?>>
                            #<?= (int) $pn['idpenerimaan'] ?> - <?= htmlspecialchars((string) $pn['created_at']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="en_idbarang">Barang</label>
                <select name="idbarang" id="en_idbarang" required>
                    <?php foreach ($optBarang as $b): ?>
                        <option value="<?= (int) $b['idbarang'] ?>"
                            <?= (int) $b['idbarang'] === (int) $editPnRow['barang_idbarang'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $b['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="en_jumlah">Jumlah Terima</label>
                <input type="number" name="jumlah" id="en_jumlah" min="1"
                       value="<?= (int) $editPnRow['jumlah_terima'] ?>" required>

                <p><button type="submit">Simpan Perubahan</button></p>
                <p><a href="?page=dashboard">Batal</a></p>
            </form>
            <?php endif; ?>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Pengadaan</h3>
                <input type="hidden" name="aksi" value="tambah_pengadaan">

                <label for="idvendor">Vendor</label>
                <select name="idvendor" id="idvendor" required>
                    <option value="">-- pilih vendor --</option>
                    <?php foreach ($optVendor as $v): ?>
                        <?php
                        $namaVendor = $v['nama_vendor'] ?? $v['nama'] ?? ('Vendor #' . $v['idvendor']);
                        ?>
                        <option value="<?= (int) $v['idvendor'] ?>">
                            <?= htmlspecialchars((string) $namaVendor) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <p><button type="submit">Buat Pengadaan</button></p>
            </form>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Detail Pengadaan</h3>
                <input type="hidden" name="aksi" value="tambah_detail_pengadaan">

                <label for="idpengadaan">Pengadaan</label>
                <select name="idpengadaan" id="idpengadaan" required>
                    <option value="">-- pilih ID pengadaan --</option>
                    <?php foreach ($optPengadaan as $p): ?>
                        <option value="<?= (int) $p['idpengadaan'] ?>">
                            #<?= (int) $p['idpengadaan'] ?> - <?= htmlspecialchars((string) $p['timestamp']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="idbarang">Barang</label>
                <select name="idbarang" id="idbarang" required>
                    <option value="">-- pilih barang --</option>
                    <?php foreach ($optBarang as $b): ?>
                        <option value="<?= (int) $b['idbarang'] ?>">
                            <?= htmlspecialchars((string) $b['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="jumlah">Jumlah</label>
                <input type="number" name="jumlah" id="jumlah" min="1" value="1" required>

                <p><button type="submit">Tambah Detail</button></p>
            </form>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Penerimaan</h3>
                <input type="hidden" name="aksi" value="tambah_penerimaan">

                <label for="pn_idpengadaan">Pengadaan</label>
                <select name="idpengadaan" id="pn_idpengadaan" required>
                    <option value="">-- pilih ID pengadaan --</option>
                    <?php foreach ($optPengadaan as $p): ?>
                        <option value="<?= (int) $p['idpengadaan'] ?>">
                            #<?= (int) $p['idpengadaan'] ?> - <?= htmlspecialchars((string) $p['timestamp']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="pn_status">Status (1 huruf)</label>
                <input type="text" name="status" id="pn_status" maxlength="1" value="P" required
                       style="width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #bbb;border-radius:5px;font-size:1em;text-transform:uppercase;">

                <p><button type="submit">Buat Penerimaan</button></p>
            </form>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Detail Penerimaan</h3>
                <input type="hidden" name="aksi" value="tambah_detail_penerimaan">

                <label for="pn_idpenerimaan">Penerimaan</label>
                <select name="idpenerimaan" id="pn_idpenerimaan" required>
                    <option value="">-- pilih ID penerimaan --</option>
                    <?php foreach ($optPenerimaan as $pn): ?>
                        <option value="<?= (int) $pn['idpenerimaan'] ?>">
                            #<?= (int) $pn['idpenerimaan'] ?> - <?= htmlspecialchars((string) $pn['created_at']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="pn_idbarang">Barang</label>
                <select name="idbarang" id="pn_idbarang" required>
                    <option value="">-- pilih barang --</option>
                    <?php foreach ($optBarang as $b): ?>
                        <option value="<?= (int) $b['idbarang'] ?>">
                            <?= htmlspecialchars((string) $b['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="pn_jumlah">Jumlah Terima</label>
                <input type="number" name="jumlah" id="pn_jumlah" min="1" value="1" required>

                <p><button type="submit">Tambah Detail</button></p>
            </form>
        </div>
    <?php else: ?>
        <div class="tabs">
            <?php foreach ($views as $key => [$label, $v]): ?>
                <a href="?page=master&master=<?= urlencode($key) ?>"
                   class="<?= $key === $pilih ? 'aktif' : '' ?>"><?= htmlspecialchars($label) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if ($error === ""): ?>
            <?php render_auto_table($judulMaster, $masterRows); ?>
        <?php endif; ?>
    <?php endif; ?>
    </main>
</body>
</html>