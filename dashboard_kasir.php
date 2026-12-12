<?php
require_once 'dbconnection.php';
function cekAktif($db, $tabel, $idcol, $id, $kolom, $aktif) {
    $r = $db->send_query("SELECT $kolom AS s FROM $tabel WHERE $idcol = " . (int) $id . " LIMIT 1");
    if (!$r->success || empty($r->rows)) { return null; }
    return (string) $r->rows[0]['s'] === (string) $aktif;
}

session_start();
if (!isset($_SESSION['username']) || !isset($_SESSION['idrole']) || ($_SESSION['idrole'] != 3 && $_SESSION['idrole'] != 1)) {
    header("Location: login.php");
    exit();
}

function render_table(string $title, array $headers, array $rows, ?string $editKey = null): void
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
            echo "<td><a class='aksi-ubah' href='?page=dashboard&edit=" . (int) ($row[$editKey] ?? 0) . "#form-ubah'>Ubah</a></td>";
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

    $grup = [];
    foreach ($details as $d) {
        $grup[(string) ($d[$fk] ?? '')][] = $d;
    }
    foreach ($grup as $k => $list) {
        usort($list, fn($a, $b) => ((int) ($b[$detailKey] ?? 0)) <=> ((int) ($a[$detailKey] ?? 0)));
        $grup[$k] = $list;
    }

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

function render_auto_table(string $title, array $rows): void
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
    echo "</tr>";

    foreach ($rows as $row) {
        echo "<tr>";
        foreach ($row as $val) {
            echo "<td>" . htmlspecialchars((string) $val) . "</td>";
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

// Detail penjualan yang lagi diedit (diisi dari ?edit=ID)
$editId  = (int) ($_GET['edit'] ?? 0);
$editRow = null;

$error = "";
$penjualan = [];
$detail = [];
$kartu = [];
$masterRows = [];
$totalSemua = 0;
$optPenjualan = [];
$optMargin = [];
$optBarang = [];

try {
    $db = new DBconnection();

    // ===== Handle form POST (hanya di dashboard) =====
    if ($page === "dashboard" && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $aksi = $_POST['aksi'] ?? '';
        $pesan = "";

        if ($aksi === 'tambah_penjualan') {
            $iduser   = (int) ($_SESSION['iduser'] ?? 0);
            $idmargin = (int) ($_POST['idmargin_penjualan'] ?? 0);

            // Kalau session belum nyimpen iduser, cari dari username
            if ($iduser <= 0) {
                $uname = addslashes((string) ($_SESSION['username'] ?? ''));
                $ru = $db->send_query("SELECT iduser FROM `user` WHERE username = '$uname' LIMIT 1");
                if ($ru->success && !empty($ru->rows)) {
                    $iduser = (int) $ru->rows[0]['iduser'];
                    $_SESSION['iduser'] = $iduser;
                }
            }

            if ($iduser <= 0) {
                $pesan = "Gagal: iduser tidak ditemukan untuk username '" . ($_SESSION['username'] ?? '') . "'.";
            } elseif ($idmargin <= 0) {
                $pesan = "Gagal: margin belum dipilih (atau tidak ada margin dengan status aktif).";
            } elseif (cekAktif($db, "margin_penjualan", "idmargin_penjualan", $idmargin, "status", 1) === false) {
                $pesan = "Gagal: margin penjualan tidak aktif, penjualan tidak dibuat.";
            } else {
                // Subtotal/PPN/total dihitung otomatis oleh trigger dari detail penjualan.
                $r = $db->send_query("CALL sp_tambah_penjualan($iduser, $idmargin)");
                $pesan = $r->success ? "Penjualan berhasil dibuat." : "Gagal tambah penjualan: " . $r->message;
            }
        } elseif ($aksi === 'tambah_detail') {
            $idpenjualan = (int) ($_POST['idpenjualan'] ?? 0);
            $idbarang    = (int) ($_POST['idbarang'] ?? 0);
            $jumlah      = (int) ($_POST['jumlah'] ?? 0);

            if ($idpenjualan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: penjualan, barang, dan jumlah harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_tambah_detail_penjualan($idpenjualan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail penjualan berhasil ditambahkan." : "Gagal tambah detail: " . $r->message;
            }
        } elseif ($aksi === 'ubah_detail') {
            $iddetail    = (int) ($_POST['iddetail_penjualan'] ?? 0);
            $idpenjualan = (int) ($_POST['idpenjualan'] ?? 0);
            $idbarang    = (int) ($_POST['idbarang'] ?? 0);
            $jumlah      = (int) ($_POST['jumlah'] ?? 0);

            if ($iddetail <= 0 || $idpenjualan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: semua field harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_ubah_detail_penjualan($iddetail, $idpenjualan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail penjualan berhasil diubah." : "Gagal ubah detail: " . $r->message;
            }
        }

        $_SESSION['flash'] = $pesan;
        $db->close_connection();
        unset($db);
        header("Location: ?page=dashboard");
        exit();
    }

    if ($page === "dashboard") {
        $r1 = $db->send_query("SELECT * FROM v_penjualan");
        $r2 = $db->send_query("SELECT * FROM v_detail_penjualan");
        $r3 = $db->send_query("SELECT * FROM v_kartu_stok");
        $rt = $db->send_query("SELECT fn_total_semua_penjualan() AS total");

        // Data dropdown form
        $rp = $db->send_query("SELECT idpenjualan, created_at FROM penjualan ORDER BY idpenjualan DESC LIMIT 50");
        $rm = $db->send_query("SELECT idmargin_penjualan, persen FROM margin_penjualan WHERE status = 1 ORDER BY idmargin_penjualan DESC");
        $rb = $db->send_query("SELECT idbarang, nama FROM barang ORDER BY nama");

        // Tarik data lama sebelum diubah, buat ngisi form edit
        if ($editId > 0) {
            $re = $db->send_query("SELECT iddetail_penjualan, penjualan_idpenjualan, idbarang, jumlah
                                   FROM detail_penjualan
                                   WHERE iddetail_penjualan = $editId");
            if ($re->success && !empty($re->rows)) {
                $editRow = $re->rows[0];
            } else {
                $error .= "Detail penjualan #$editId tidak ditemukan. ";
            }
        }

        if (!$r1->success) { $error .= "Penjualan: " . $r1->message . " "; }
        if (!$r2->success) { $error .= "Detail penjualan: " . $r2->message . " "; }
        if (!$r3->success) { $error .= "Kartu stok: " . $r3->message . " "; }
        if (!$rt->success) { $error .= "Total penjualan: " . $rt->message . " "; }

        $penjualan = $r1->rows;
        $detail    = $r2->rows;
        $kartu     = $r3->rows;

        if ($rt->success && !empty($rt->rows)) {
            $totalSemua = $rt->rows[0]['total'] ?? 0;
        }
        $optPenjualan = $rp->success ? $rp->rows : [];
        $optMargin    = $rm->success ? $rm->rows : [];
        $optBarang    = $rb->success ? $rb->rows : [];
    } else {
        $sql = "SELECT * FROM `$namaView`";

        if ($pilih === "barang") {
            // Harga jual = harga barang + margin dengan id 1
            $sql = "SELECT v.*,
                           m.persen AS margin,
                           fn_cari_harga(v.idbarang, 1) AS harga_jual
                    FROM v_barang v
                    LEFT JOIN margin_penjualan m ON m.idmargin_penjualan = 1";
        }

        $rm = $db->send_query($sql);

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
    <title>Dashboard Kasir - Walter Supply</title>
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
            <h1><?= $page === "dashboard" ? "Dashboard Kasir" : "Table Master" ?></h1>
            <p>Kelola penjualan dan kartu stok.</p>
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
        render_master_detail("Penjualan", $penjualan, [
            "idpenjualan"    => "ID",
            "created_at"     => "Tanggal",
            "username"       => "Kasir",
            "margin"         => "Margin (%)",
            "subtotal_nilai" => "Subtotal",
            "ppn"            => "PPN",
            "total_nilai"    => "Total",
        ], "idpenjualan", $detail, [
            "iddetail_penjualan"    => "ID Detail",
            "penjualan_idpenjualan" => "ID Penjualan",
            "nama_barang"           => "Barang",
            "harga_satuan"          => "Harga Satuan",
            "jumlah"                => "Jumlah",
            "subtotal"              => "Subtotal",
        ], "penjualan_idpenjualan", "iddetail_penjualan", "iddetail_penjualan");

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
            <?php if ($editRow !== null): ?>
            <form method="post" action="?page=dashboard" id="form-ubah" class="ubah">
                <h3>Ubah Detail Penjualan #<?= (int) $editRow['iddetail_penjualan'] ?></h3>
                <input type="hidden" name="aksi" value="ubah_detail">
                <input type="hidden" name="iddetail_penjualan" value="<?= (int) $editRow['iddetail_penjualan'] ?>">

                <label for="edit_idpenjualan">Penjualan</label>
                <select name="idpenjualan" id="edit_idpenjualan" required>
                    <?php
                    $idPenjualanLama = (int) $editRow['penjualan_idpenjualan'];
                    $adaDiList = false;
                    foreach ($optPenjualan as $p) {
                        if ((int) $p['idpenjualan'] === $idPenjualanLama) { $adaDiList = true; }
                    }
                    if (!$adaDiList): ?>
                        <option value="<?= $idPenjualanLama ?>" selected>#<?= $idPenjualanLama ?></option>
                    <?php endif; ?>
                    <?php foreach ($optPenjualan as $p): ?>
                        <option value="<?= (int) $p['idpenjualan'] ?>"
                            <?= (int) $p['idpenjualan'] === $idPenjualanLama ? 'selected' : '' ?>>
                            #<?= (int) $p['idpenjualan'] ?> - <?= htmlspecialchars((string) $p['created_at']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="edit_idbarang">Barang</label>
                <select name="idbarang" id="edit_idbarang" required>
                    <?php foreach ($optBarang as $b): ?>
                        <option value="<?= (int) $b['idbarang'] ?>"
                            <?= (int) $b['idbarang'] === (int) $editRow['idbarang'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars((string) $b['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="edit_jumlah">Jumlah</label>
                <input type="number" name="jumlah" id="edit_jumlah" min="1"
                       value="<?= (int) $editRow['jumlah'] ?>" required>

                <p><button type="submit">Simpan Perubahan</button></p>
                <p><a href="?page=dashboard">Batal</a></p>
            </form>
            <?php endif; ?>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Penjualan</h3>
                <input type="hidden" name="aksi" value="tambah_penjualan">

                <label for="idmargin_penjualan">Margin</label>
                <select name="idmargin_penjualan" id="idmargin_penjualan" required>
                    <option value="">-- pilih margin --</option>
                    <?php foreach ($optMargin as $m): ?>
                        <option value="<?= (int) $m['idmargin_penjualan'] ?>">
                            <?= htmlspecialchars((string) $m['persen']) ?>%
                        </option>
                    <?php endforeach; ?>
                </select>

                <p><button type="submit">Buat Penjualan</button></p>
            </form>

            <form method="post" action="?page=dashboard">
                <h3>Tambah Detail Penjualan</h3>
                <input type="hidden" name="aksi" value="tambah_detail">

                <label for="idpenjualan">Penjualan</label>
                <select name="idpenjualan" id="idpenjualan" required>
                    <option value="">-- pilih ID penjualan --</option>
                    <?php foreach ($optPenjualan as $p): ?>
                        <option value="<?= (int) $p['idpenjualan'] ?>">
                            #<?= (int) $p['idpenjualan'] ?> - <?= htmlspecialchars((string) $p['created_at']) ?>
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
        </div>

        <p class="total">
            Total semua penjualan (sebelum PPN):
            <strong>Rp <?= number_format((float) $totalSemua, 0, ',', '.') ?></strong>
        </p>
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