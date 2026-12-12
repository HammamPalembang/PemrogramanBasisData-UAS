<?php
require_once 'dbconnection.php';
function cekAktif($db, $tabel, $idcol, $id, $kolom, $aktif) {
    $r = $db->send_query("SELECT $kolom AS s FROM $tabel WHERE $idcol = " . (int) $id . " LIMIT 1");
    if (!$r->success || empty($r->rows)) { return null; }
    return (string) $r->rows[0]['s'] === (string) $aktif;
}

session_start();
if (!isset($_SESSION['username']) || !isset($_SESSION['idrole']) || !in_array((int) $_SESSION['idrole'], [1, 2], true)) {
    header("Location: login.php");
    exit();
}

function hash_password_user(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

function esc(string $s): string
{
    return addslashes($s);
}

function render_table(string $title, array $headers, array $rows, ?string $editKey = null, string $editParam = 'edit', string $bagian = 'gudang'): void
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
            echo "<td><a class='aksi-ubah' href='?page=dashboard&bagian=" . $bagian . "&" . $editParam . "=" . (int) ($row[$editKey] ?? 0) . "#form-" . $editParam . "'>Ubah</a></td>";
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

function render_auto_table(string $title, array $rows, ?string $editKey = null, string $editParam = 'edit', string $bagian = 'gudang'): void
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
            echo "<td><a class='aksi-ubah' href='?page=dashboard&bagian=" . $bagian . "&" . $editParam . "=" . (int) ($row[$editKey] ?? 0) . "#form-" . $editParam . "'>Ubah</a></td>";
        }
        echo "</tr>";
    }
    echo "</table></div>";
}

function render_master_table(string $title, array $rows, string $pk, string $pilih, array $idBolehHapus): void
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
    echo "<th>Aksi</th></tr>";

    foreach ($rows as $row) {
        $id = (int) ($row[$pk] ?? 0);

        echo "<tr>";
        foreach ($row as $val) {
            echo "<td>" . htmlspecialchars((string) $val) . "</td>";
        }

        echo "<td>";
        if ($id > 0) {
            echo "<a class='aksi-ubah' href='?page=master&master=" . urlencode($pilih) . "&edit=" . $id . "#form-ubah-master'>Ubah</a> ";

            if (in_array($id, $idBolehHapus, true)) {
                echo "<form method='post' action='?page=master&master=" . urlencode($pilih) . "' class='aksi-form'"
                    . " onsubmit=\"return confirm('Yakin hapus data ini? Tidak bisa dibatalkan.');\">"
                    . "<input type='hidden' name='aksi' value='hapus'>"
                    . "<input type='hidden' name='idhapus' value='" . $id . "'>"
                    . "<button type='submit' class='aksi-hapus'>Hapus</button>"
                    . "</form>";
            } else {
                echo "<span class='aksi-dipakai' title='Sudah dipakai di data lain'>Dipakai</span>";
            }
        } else {
            echo "-";
        }
        echo "</td>";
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

$hapusMap = [
    'satuan' => [
        'satuan', 'idsatuan', 't.nama_satuan',
        "NOT EXISTS (SELECT 1 FROM barang x WHERE x.idsatuan = t.idsatuan)",
    ],
    'role' => [
        'role', 'idrole', 't.nama_role',
        "NOT EXISTS (SELECT 1 FROM `user` x WHERE x.idrole = t.idrole)",
    ],
    'vendor' => [
        'vendor', 'idvendor', 't.nama_vendor',
        "NOT EXISTS (SELECT 1 FROM pengadaan x WHERE x.vendor_idvendor = t.idvendor)",
    ],
    'user' => [
        '`user`', 'iduser', 't.username',
        "NOT EXISTS (SELECT 1 FROM pengadaan x WHERE x.user_iduser = t.iduser)
         AND NOT EXISTS (SELECT 1 FROM penerimaan x WHERE x.iduser = t.iduser)
         AND NOT EXISTS (SELECT 1 FROM penjualan x WHERE x.iduser = t.iduser)
         AND NOT EXISTS (SELECT 1 FROM retur x WHERE x.iduser = t.iduser)
         AND NOT EXISTS (SELECT 1 FROM margin_penjualan x WHERE x.iduser = t.iduser)",
    ],
    'barang' => [
        'barang', 'idbarang', 't.nama',
        "NOT EXISTS (SELECT 1 FROM detail_pengadaan x WHERE x.idbarang = t.idbarang)
         AND NOT EXISTS (SELECT 1 FROM detail_penerimaan x WHERE x.barang_idbarang = t.idbarang)
         AND NOT EXISTS (SELECT 1 FROM detail_penjualan x WHERE x.idbarang = t.idbarang)
         AND NOT EXISTS (SELECT 1 FROM kartu_stok x WHERE x.idbarang = t.idbarang)",
    ],
    'margin_penjualan' => [
        'margin_penjualan', 'idmargin_penjualan', "CONCAT(t.persen, '%')",
        "NOT EXISTS (SELECT 1 FROM penjualan x WHERE x.idmargin_penjualan = t.idmargin_penjualan)",
    ],
];

$idroleLogin = (int) $_SESSION['idrole'];

$page = $_GET["page"] ?? "dashboard";
if (!in_array($page, ["dashboard", "master"], true)) {
    $page = "dashboard";
}

// Tab di dalam dashboard: gudang / kasir
$bagian = $_GET["bagian"] ?? "gudang";
if (!in_array($bagian, ["gudang", "kasir"], true)) {
    $bagian = "gudang";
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
$editPjId  = (int) ($_GET['edit_penjualan'] ?? 0);
$editPgRow = null;
$editPnRow = null;
$editPjRow = null;

$error = "";

// Data gudang
$pengadaan = [];
$detailPengadaan = [];
$penerimaan = [];
$detailPenerimaan = [];
$optPengadaan = [];
$optPenerimaan = [];
$optVendor = [];

// Data kasir
$penjualan = [];
$detailPenjualan = [];
$totalSemua = 0;
$optPenjualan = [];
$optMargin = [];

// Data bersama
$kartu = [];
$optBarang = [];
$masterRows = [];
$optSatuan = [];
$optRole = [];
$optHapus = [];
$idBolehHapus = [];
$editMasterId = (int) ($_GET['edit'] ?? 0);
$editMasterRow = null;

try {
    $db = new DBconnection();

    // ===== Handle form Table Master (khusus Super Admin / role 1) =====
    if ($page === "master" && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($idroleLogin !== 1) {
            http_response_code(403);
            exit("Akses ditolak.");
        }

        $pesan = "";
        $iduserMaster = (int) ($_SESSION['iduser'] ?? 0);
        if ($iduserMaster <= 0) {
            $uname = esc((string) ($_SESSION['username'] ?? ''));
            $ru = $db->send_query("SELECT iduser FROM `user` WHERE username = '$uname' LIMIT 1");
            if ($ru->success && !empty($ru->rows)) {
                $iduserMaster = (int) $ru->rows[0]['iduser'];
                $_SESSION['iduser'] = $iduserMaster;
            }
        }

        if (($_POST['aksi'] ?? '') === 'hapus') {
            $idHapus = (int) ($_POST['idhapus'] ?? 0);

            if ($idHapus <= 0 || !isset($hapusMap[$pilih])) {
                $pesan = "Gagal: data yang mau dihapus belum dipilih.";
            } else {
                [$tabel, $pk, $labelExpr, $kondisi] = $hapusMap[$pilih];
                if ($pilih === 'user') {
                    $kondisi .= " AND t.username <> '" . esc((string) ($_SESSION['username'] ?? '')) . "'";
                }

                $r = $db->send_query("DELETE t FROM $tabel t WHERE t.$pk = $idHapus AND $kondisi");

                if (!$r->success) {
                    $pesan = "Gagal hapus: " . $r->message;
                } else {
                    $rc = $db->send_query("SELECT COUNT(*) AS n FROM $tabel t WHERE t.$pk = $idHapus");
                    $masihAda = $rc->success && !empty($rc->rows) && (int) ($rc->rows[0]['n'] ?? 0) > 0;
                    $pesan = $masihAda
                        ? "Gagal: data ini sudah dipakai, jadi tidak bisa dihapus."
                        : "Data berhasil dihapus.";
                }
            }
        } elseif (($_POST['aksi'] ?? '') === 'ubah') {
            $idUbah = (int) ($_POST['idubah'] ?? 0);

            if ($idUbah <= 0) {
                $pesan = "Gagal: data yang mau diubah tidak valid.";
            } elseif ($pilih === 'satuan') {
                $nama = trim((string) ($_POST['nama_satuan'] ?? ''));
                $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
                if ($nama === "" || mb_strlen($nama) > 45) {
                    $pesan = "Gagal: nama satuan wajib diisi (maks 45 karakter).";
                } else {
                    $r = $db->send_query("UPDATE satuan SET nama_satuan = '" . esc($nama) . "', status = $status WHERE idsatuan = $idUbah");
                    $pesan = $r->success ? "Satuan berhasil diubah." : "Gagal ubah satuan: " . $r->message;
                }
            } elseif ($pilih === 'role') {
                $nama = trim((string) ($_POST['nama_role'] ?? ''));
                if ($nama === "" || mb_strlen($nama) > 100) {
                    $pesan = "Gagal: nama role wajib diisi (maks 100 karakter).";
                } else {
                    $r = $db->send_query("UPDATE role SET nama_role = '" . esc($nama) . "' WHERE idrole = $idUbah");
                    $pesan = $r->success ? "Role berhasil diubah." : "Gagal ubah role: " . $r->message;
                }
            } elseif ($pilih === 'vendor') {
                $nama = trim((string) ($_POST['nama_vendor'] ?? ''));
                $badan = strtoupper(substr(trim((string) ($_POST['badan_hukum'] ?? '')), 0, 1));
                $status = strtoupper(substr(trim((string) ($_POST['status'] ?? '')), 0, 1));
                if ($nama === "" || mb_strlen($nama) > 100) {
                    $pesan = "Gagal: nama vendor wajib diisi (maks 100 karakter).";
                } elseif ($badan === "" || !ctype_alpha($badan)) {
                    $pesan = "Gagal: badan hukum harus diisi 1 huruf.";
                } elseif ($status === "" || !ctype_alnum($status)) {
                    $pesan = "Gagal: status harus diisi 1 karakter.";
                } else {
                    $r = $db->send_query("UPDATE vendor SET nama_vendor = '" . esc($nama) . "', badan_hukum = '$badan', status = '$status' WHERE idvendor = $idUbah");
                    $pesan = $r->success ? "Vendor berhasil diubah." : "Gagal ubah vendor: " . $r->message;
                }
            } elseif ($pilih === 'user') {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                $idroleBaru = (int) ($_POST['idrole'] ?? 0);
                if ($username === "" || mb_strlen($username) > 45) {
                    $pesan = "Gagal: username wajib diisi (maks 45 karakter).";
                } elseif ($idroleBaru <= 0) {
                    $pesan = "Gagal: role belum dipilih.";
                } else {
                    $setPassword = "";
                    if ($password !== "") {
                        $hash = hash_password_user($password);
                        $setPassword = ", password = '" . esc($hash) . "'";
                    }
                    $r = $db->send_query("UPDATE `user` SET username = '" . esc($username) . "', idrole = $idroleBaru$setPassword WHERE iduser = $idUbah");
                    $pesan = $r->success ? "User berhasil diubah." : "Gagal ubah user: " . $r->message;
                }
            } elseif ($pilih === 'barang') {
                $jenis = strtoupper(substr(trim((string) ($_POST['jenis'] ?? '')), 0, 1));
                $nama = trim((string) ($_POST['nama'] ?? ''));
                $idsatuan = (int) ($_POST['idsatuan'] ?? 0);
                $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
                $harga = (int) ($_POST['harga'] ?? 0);
                if ($jenis === "" || !ctype_alnum($jenis)) {
                    $pesan = "Gagal: jenis harus diisi 1 karakter.";
                } elseif ($nama === "" || mb_strlen($nama) > 45) {
                    $pesan = "Gagal: nama barang wajib diisi (maks 45 karakter).";
                } elseif ($idsatuan <= 0) {
                    $pesan = "Gagal: satuan belum dipilih.";
                } elseif ($harga < 0) {
                    $pesan = "Gagal: harga tidak boleh negatif.";
                } else {
                    $r = $db->send_query("UPDATE barang SET jenis = '$jenis', nama = '" . esc($nama) . "', idsatuan = $idsatuan, status = $status, harga = $harga WHERE idbarang = $idUbah");
                    $pesan = $r->success ? "Barang berhasil diubah." : "Gagal ubah barang: " . $r->message;
                }
            } elseif ($pilih === 'margin_penjualan') {
                $persen = (float) str_replace(',', '.', (string) ($_POST['persen'] ?? '0'));
                $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
                if ($persen < 0) {
                    $pesan = "Gagal: persen tidak boleh negatif.";
                } else {
                    $r = $db->send_query("UPDATE margin_penjualan SET persen = $persen, status = $status, updated_at = NOW() WHERE idmargin_penjualan = $idUbah");
                    $pesan = $r->success ? "Margin penjualan berhasil diubah." : "Gagal ubah margin: " . $r->message;
                }
            }
        } elseif ($pilih === 'satuan') {
            $nama = trim((string) ($_POST['nama_satuan'] ?? ''));
            $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
            if ($nama === "" || mb_strlen($nama) > 45) {
                $pesan = "Gagal: nama satuan wajib diisi (maks 45 karakter).";
            } else {
                $r = $db->send_query("INSERT INTO satuan (nama_satuan, status) VALUES ('" . esc($nama) . "', $status)");
                $pesan = $r->success ? "Satuan berhasil ditambahkan." : "Gagal tambah satuan: " . $r->message;
            }
        } elseif ($pilih === 'role') {
            $nama = trim((string) ($_POST['nama_role'] ?? ''));
            if ($nama === "" || mb_strlen($nama) > 100) {
                $pesan = "Gagal: nama role wajib diisi (maks 100 karakter).";
            } else {
                $r = $db->send_query("INSERT INTO role (nama_role) VALUES ('" . esc($nama) . "')");
                $pesan = $r->success ? "Role berhasil ditambahkan." : "Gagal tambah role: " . $r->message;
            }
        } elseif ($pilih === 'vendor') {
            $nama = trim((string) ($_POST['nama_vendor'] ?? ''));
            $badan = strtoupper(substr(trim((string) ($_POST['badan_hukum'] ?? '')), 0, 1));
            $status = strtoupper(substr(trim((string) ($_POST['status'] ?? '')), 0, 1));
            if ($nama === "" || mb_strlen($nama) > 100) {
                $pesan = "Gagal: nama vendor wajib diisi (maks 100 karakter).";
            } elseif ($badan === "" || !ctype_alpha($badan)) {
                $pesan = "Gagal: badan hukum harus diisi 1 huruf.";
            } elseif ($status === "" || !ctype_alnum($status)) {
                $pesan = "Gagal: status harus diisi 1 karakter.";
            } else {
                $r = $db->send_query("INSERT INTO vendor (nama_vendor, badan_hukum, status) VALUES ('" . esc($nama) . "', '$badan', '$status')");
                $pesan = $r->success ? "Vendor berhasil ditambahkan." : "Gagal tambah vendor: " . $r->message;
            }
        } elseif ($pilih === 'user') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $idroleBaru = (int) ($_POST['idrole'] ?? 0);
            if ($username === "" || mb_strlen($username) > 45) {
                $pesan = "Gagal: username wajib diisi (maks 45 karakter).";
            } elseif ($password === "") {
                $pesan = "Gagal: password wajib diisi.";
            } elseif ($idroleBaru <= 0) {
                $pesan = "Gagal: role belum dipilih.";
            } else {
                $hash = hash_password_user($password);
                if (strlen($hash) > 100) {
                    $pesan = "Gagal: hasil hash password melebihi 100 karakter.";
                } else {
                    $r = $db->send_query("INSERT INTO `user` (username, password, idrole) VALUES ('" . esc($username) . "', '" . esc($hash) . "', $idroleBaru)");
                    $pesan = $r->success ? "User berhasil ditambahkan." : "Gagal tambah user: " . $r->message;
                }
            }
        } elseif ($pilih === 'barang') {
            $jenis = strtoupper(substr(trim((string) ($_POST['jenis'] ?? '')), 0, 1));
            $nama = trim((string) ($_POST['nama'] ?? ''));
            $idsatuan = (int) ($_POST['idsatuan'] ?? 0);
            $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
            $harga = (int) ($_POST['harga'] ?? 0);
            if ($jenis === "" || !ctype_alnum($jenis)) {
                $pesan = "Gagal: jenis harus diisi 1 karakter.";
            } elseif ($nama === "" || mb_strlen($nama) > 45) {
                $pesan = "Gagal: nama barang wajib diisi (maks 45 karakter).";
            } elseif ($idsatuan <= 0) {
                $pesan = "Gagal: satuan belum dipilih.";
            } elseif ($harga < 0) {
                $pesan = "Gagal: harga tidak boleh negatif.";
            } else {
                $r = $db->send_query("INSERT INTO barang (jenis, nama, idsatuan, status, harga) VALUES ('$jenis', '" . esc($nama) . "', $idsatuan, $status, $harga)");
                $pesan = $r->success ? "Barang berhasil ditambahkan." : "Gagal tambah barang: " . $r->message;
            }
        } elseif ($pilih === 'margin_penjualan') {
            $persen = (float) str_replace(',', '.', (string) ($_POST['persen'] ?? '0'));
            $status = (int) ($_POST['status'] ?? 1) === 1 ? 1 : 0;
            if ($iduserMaster <= 0) {
                $pesan = "Gagal: iduser tidak ditemukan untuk username '" . ($_SESSION['username'] ?? '') . "'.";
            } elseif ($persen < 0) {
                $pesan = "Gagal: persen tidak boleh negatif.";
            } else {
                $r = $db->send_query("INSERT INTO margin_penjualan (created_at, persen, status, iduser, updated_at) VALUES (NOW(), $persen, $status, $iduserMaster, NOW())");
                $pesan = $r->success ? "Margin penjualan berhasil ditambahkan." : "Gagal tambah margin: " . $r->message;
            }
        }

        $_SESSION['flash'] = $pesan;
        $db->close_connection();
        unset($db);
        header("Location: ?page=master&master=" . urlencode($pilih));
        exit();
    }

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

        // ----- GUDANG -----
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

        // ----- KASIR -----
        } elseif ($aksi === 'tambah_penjualan') {
            $idmargin = (int) ($_POST['idmargin_penjualan'] ?? 0);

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
        } elseif ($aksi === 'tambah_detail_penjualan') {
            $idpenjualan = (int) ($_POST['idpenjualan'] ?? 0);
            $idbarang    = (int) ($_POST['idbarang'] ?? 0);
            $jumlah      = (int) ($_POST['jumlah'] ?? 0);

            if ($idpenjualan <= 0 || $idbarang <= 0 || $jumlah <= 0) {
                $pesan = "Gagal: penjualan, barang, dan jumlah harus diisi (jumlah > 0).";
            } elseif (cekAktif($db, "barang", "idbarang", $idbarang, "status", 1) === false) {
                $pesan = "Gagal: barang tidak aktif (status 0), data tidak disimpan.";
            } else {
                $r = $db->send_query("CALL sp_tambah_detail_penjualan($idpenjualan, $idbarang, $jumlah)");
                $pesan = $r->success ? "Detail penjualan berhasil ditambahkan." : "Gagal tambah detail penjualan: " . $r->message;
            }
        } elseif ($aksi === 'ubah_detail_penjualan') {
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
                $pesan = $r->success ? "Detail penjualan berhasil diubah." : "Gagal ubah detail penjualan: " . $r->message;
            }
        }

        $_SESSION['flash'] = $pesan;
        $db->close_connection();
        unset($db);
        header("Location: ?page=dashboard&bagian=" . urlencode($bagian));
        exit();
    }

    if ($page === "dashboard") {
        // Kartu stok & daftar barang dipakai di kedua tab
        $r3  = $db->send_query("SELECT * FROM v_kartu_stok");
        $rob = $db->send_query("SELECT idbarang, nama FROM barang ORDER BY nama");

        if (!$r3->success) { $error .= "Kartu stok: " . $r3->message . " "; }
        $kartu     = $r3->rows;
        $optBarang = $rob->success ? $rob->rows : [];

        if ($bagian === "gudang") {
            $rpg = $db->send_query("SELECT * FROM v_pengadaan");
            $rdp = $db->send_query("SELECT * FROM v_detail_pengadaan");
            $r1  = $db->send_query("SELECT * FROM v_penerimaan");
            $r2  = $db->send_query("SELECT * FROM v_detail_penerimaan");

            // Data dropdown form
            $rop  = $db->send_query("SELECT idpengadaan, `timestamp` FROM pengadaan ORDER BY idpengadaan DESC LIMIT 50");
            $rov  = $db->send_query("SELECT * FROM vendor");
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

            $pengadaan        = $rpg->rows;
            $detailPengadaan  = $rdp->rows;
            $penerimaan       = $r1->rows;
            $detailPenerimaan = $r2->rows;

            $optPengadaan  = $rop->success ? $rop->rows : [];
            $optVendor     = $rov->success ? $rov->rows : [];
            $optPenerimaan = $ropn->success ? $ropn->rows : [];
        } else {
            $r1 = $db->send_query("SELECT * FROM v_penjualan");
            $r2 = $db->send_query("SELECT * FROM v_detail_penjualan");
            $rt = $db->send_query("SELECT fn_total_semua_penjualan() AS total");

            // Data dropdown form
            $rp = $db->send_query("SELECT idpenjualan, created_at FROM penjualan ORDER BY idpenjualan DESC LIMIT 50");
            $rm = $db->send_query("SELECT idmargin_penjualan, persen FROM margin_penjualan WHERE status = 1 ORDER BY idmargin_penjualan DESC");

            if ($editPjId > 0) {
                $re = $db->send_query("SELECT iddetail_penjualan, penjualan_idpenjualan, idbarang, jumlah
                                       FROM detail_penjualan
                                       WHERE iddetail_penjualan = $editPjId");
                if ($re->success && !empty($re->rows)) {
                    $editPjRow = $re->rows[0];
                } else {
                    $error .= "Detail penjualan #$editPjId tidak ditemukan. ";
                }
            }

            if (!$r1->success) { $error .= "Penjualan: " . $r1->message . " "; }
            if (!$r2->success) { $error .= "Detail penjualan: " . $r2->message . " "; }
            if (!$rt->success) { $error .= "Total penjualan: " . $rt->message . " "; }

            $penjualan       = $r1->rows;
            $detailPenjualan = $r2->rows;

            if ($rt->success && !empty($rt->rows)) {
                $totalSemua = $rt->rows[0]['total'] ?? 0;
            }
            $optPenjualan = $rp->success ? $rp->rows : [];
            $optMargin    = $rm->success ? $rm->rows : [];
        }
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

        if ($idroleLogin === 1 && $pilih === 'barang') {
            $rs = $db->send_query("SELECT idsatuan, nama_satuan FROM satuan ORDER BY nama_satuan");
            $optSatuan = $rs->success ? $rs->rows : [];
        } elseif ($idroleLogin === 1 && $pilih === 'user') {
            $rr = $db->send_query("SELECT idrole, nama_role FROM role ORDER BY idrole");
            $optRole = $rr->success ? $rr->rows : [];
        }

        if ($idroleLogin === 1 && isset($hapusMap[$pilih])) {
            [$tabel, $pk, $labelExpr, $kondisi] = $hapusMap[$pilih];
            if ($pilih === 'user') {
                $kondisi .= " AND t.username <> '" . esc((string) ($_SESSION['username'] ?? '')) . "'";
            }
            $rh = $db->send_query("SELECT t.$pk AS id, $labelExpr AS label FROM $tabel t WHERE $kondisi ORDER BY label");
            $optHapus = $rh->success ? $rh->rows : [];
            foreach ($optHapus as $h) {
                $idBolehHapus[] = (int) $h['id'];
            }

            if ($editMasterId > 0) {
                $re = $db->send_query("SELECT * FROM $tabel t WHERE t.$pk = $editMasterId");
                if ($re->success && !empty($re->rows)) {
                    $editMasterRow = $re->rows[0];
                } else {
                    $error .= "Data #$editMasterId tidak ditemukan. ";
                }
            }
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
    <title>Dashboard Admin Super - Walter Supply</title>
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
            <h1><?= $page === "dashboard" ? "Dashboard" : "Table Master" ?></h1>
            <p>Kelola seluruh data dan transaksi.</p>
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

        <div class="tabs">
            <a href="?page=dashboard&bagian=gudang" class="<?= $bagian === 'gudang' ? 'aktif' : '' ?>">Gudang</a>
            <a href="?page=dashboard&bagian=kasir" class="<?= $bagian === 'kasir' ? 'aktif' : '' ?>">Kasir</a>
        </div>

        <?php if ($bagian === "gudang"): ?>

            <?php
            // Kolom view v_pengadaan & v_detail_pengadaan belum diketahui,
            // jadi header diambil otomatis dari nama kolom view.
            render_master_detail("Pengadaan", $pengadaan, null, "idpengadaan", $detailPengadaan, null, "idpengadaan", "iddetail_pengadaan", "iddetail_pengadaan", "edit_pengadaan", "gudang");

            render_master_detail("Penerimaan", $penerimaan, [
                "idpenerimaan" => "ID",
                "created_at"   => "Tanggal",
                "username"     => "User",
                "idpengadaan"  => "ID Pengadaan",
                "status"       => "Status",
                "subtotal_nilai" => "Subtotal",
            ], "idpenerimaan", $detailPenerimaan, [
                "iddetail_penerimaan" => "ID Detail",
                "idpenerimaan"        => "ID Penerimaan",
                "nama_barang"         => "Barang",
                "jumlah_terima"       => "Jumlah Terima",
                "harga_satuan_terima" => "Harga Satuan",
                "sub_total_terima"    => "Subtotal",
            ], "idpenerimaan", "iddetail_penerimaan", "iddetail_penerimaan", "edit_penerimaan", "gudang");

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
                <form method="post" action="?page=dashboard&bagian=gudang" id="form-edit_pengadaan" class="ubah">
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
                    <p><a href="?page=dashboard&bagian=gudang">Batal</a></p>
                </form>
                <?php endif; ?>

                <?php if ($editPnRow !== null): ?>
                <form method="post" action="?page=dashboard&bagian=gudang" id="form-edit_penerimaan" class="ubah">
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
                    <p><a href="?page=dashboard&bagian=gudang">Batal</a></p>
                </form>
                <?php endif; ?>

                <form method="post" action="?page=dashboard&bagian=gudang">
                    <h3>Tambah Pengadaan</h3>
                    <input type="hidden" name="aksi" value="tambah_pengadaan">

                    <label for="g_idvendor">Vendor</label>
                    <select name="idvendor" id="g_idvendor" required>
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

                <form method="post" action="?page=dashboard&bagian=gudang">
                    <h3>Tambah Detail Pengadaan</h3>
                    <input type="hidden" name="aksi" value="tambah_detail_pengadaan">

                    <label for="g_idpengadaan">Pengadaan</label>
                    <select name="idpengadaan" id="g_idpengadaan" required>
                        <option value="">-- pilih ID pengadaan --</option>
                        <?php foreach ($optPengadaan as $p): ?>
                            <option value="<?= (int) $p['idpengadaan'] ?>">
                                #<?= (int) $p['idpengadaan'] ?> - <?= htmlspecialchars((string) $p['timestamp']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="g_idbarang">Barang</label>
                    <select name="idbarang" id="g_idbarang" required>
                        <option value="">-- pilih barang --</option>
                        <?php foreach ($optBarang as $b): ?>
                            <option value="<?= (int) $b['idbarang'] ?>">
                                <?= htmlspecialchars((string) $b['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="g_jumlah">Jumlah</label>
                    <input type="number" name="jumlah" id="g_jumlah" min="1" value="1" required>

                    <p><button type="submit">Tambah Detail</button></p>
                </form>

                <form method="post" action="?page=dashboard&bagian=gudang">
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
                    <input type="text" name="status" id="pn_status" maxlength="1" value="P" required>

                    <p><button type="submit">Buat Penerimaan</button></p>
                </form>

                <form method="post" action="?page=dashboard&bagian=gudang">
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

            <?php
            render_master_detail("Penjualan", $penjualan, [
                "idpenjualan"    => "ID",
                "created_at"     => "Tanggal",
                "username"       => "Kasir",
                "margin"         => "Margin (%)",
                "subtotal_nilai" => "Subtotal",
                "ppn"            => "PPN",
                "total_nilai"    => "Total",
            ], "idpenjualan", $detailPenjualan, [
                "iddetail_penjualan"    => "ID Detail",
                "penjualan_idpenjualan" => "ID Penjualan",
                "nama_barang"           => "Barang",
                "harga_satuan"          => "Harga Satuan",
                "jumlah"                => "Jumlah",
                "subtotal"              => "Subtotal",
            ], "penjualan_idpenjualan", "iddetail_penjualan", "iddetail_penjualan", "edit_penjualan", "kasir");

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
                <?php if ($editPjRow !== null): ?>
                <form method="post" action="?page=dashboard&bagian=kasir" id="form-edit_penjualan" class="ubah">
                    <h3>Ubah Detail Penjualan #<?= (int) $editPjRow['iddetail_penjualan'] ?></h3>
                    <input type="hidden" name="aksi" value="ubah_detail_penjualan">
                    <input type="hidden" name="iddetail_penjualan" value="<?= (int) $editPjRow['iddetail_penjualan'] ?>">

                    <label for="ej_idpenjualan">Penjualan</label>
                    <select name="idpenjualan" id="ej_idpenjualan" required>
                        <?php
                        $idPenjualanLama = (int) $editPjRow['penjualan_idpenjualan'];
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

                    <label for="ej_idbarang">Barang</label>
                    <select name="idbarang" id="ej_idbarang" required>
                        <?php foreach ($optBarang as $b): ?>
                            <option value="<?= (int) $b['idbarang'] ?>"
                                <?= (int) $b['idbarang'] === (int) $editPjRow['idbarang'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $b['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="ej_jumlah">Jumlah</label>
                    <input type="number" name="jumlah" id="ej_jumlah" min="1"
                           value="<?= (int) $editPjRow['jumlah'] ?>" required>

                    <p><button type="submit">Simpan Perubahan</button></p>
                    <p><a href="?page=dashboard&bagian=kasir">Batal</a></p>
                </form>
                <?php endif; ?>

                <form method="post" action="?page=dashboard&bagian=kasir">
                    <h3>Tambah Penjualan</h3>
                    <input type="hidden" name="aksi" value="tambah_penjualan">

                    <label for="k_idmargin_penjualan">Margin</label>
                    <select name="idmargin_penjualan" id="k_idmargin_penjualan" required>
                        <option value="">-- pilih margin --</option>
                        <?php foreach ($optMargin as $m): ?>
                            <option value="<?= (int) $m['idmargin_penjualan'] ?>">
                                <?= htmlspecialchars((string) $m['persen']) ?>%
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <p><button type="submit">Buat Penjualan</button></p>
                </form>

                <form method="post" action="?page=dashboard&bagian=kasir">
                    <h3>Tambah Detail Penjualan</h3>
                    <input type="hidden" name="aksi" value="tambah_detail_penjualan">

                    <label for="k_idpenjualan">Penjualan</label>
                    <select name="idpenjualan" id="k_idpenjualan" required>
                        <option value="">-- pilih ID penjualan --</option>
                        <?php foreach ($optPenjualan as $p): ?>
                            <option value="<?= (int) $p['idpenjualan'] ?>">
                                #<?= (int) $p['idpenjualan'] ?> - <?= htmlspecialchars((string) $p['created_at']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="k_idbarang">Barang</label>
                    <select name="idbarang" id="k_idbarang" required>
                        <option value="">-- pilih barang --</option>
                        <?php foreach ($optBarang as $b): ?>
                            <option value="<?= (int) $b['idbarang'] ?>">
                                <?= htmlspecialchars((string) $b['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <label for="k_jumlah">Jumlah</label>
                    <input type="number" name="jumlah" id="k_jumlah" min="1" value="1" required>

                    <p><button type="submit">Tambah Detail</button></p>
                </form>
            </div>

            <p class="total">
                Total semua penjualan (sebelum PPN):
                <strong>Rp <?= number_format((float) $totalSemua, 0, ',', '.') ?></strong>
            </p>

        <?php endif; ?>

    <?php else: ?>
        <div class="tabs">
            <?php foreach ($views as $key => [$label, $v]): ?>
                <a href="?page=master&master=<?= urlencode($key) ?>"
                   class="<?= $key === $pilih ? 'aktif' : '' ?>"><?= htmlspecialchars($label) ?></a>
            <?php endforeach; ?>
        </div>

        <?php if ($idroleLogin === 1): ?>
            <div class="forms">
                <?php if ($editMasterRow !== null): ?>
                <form method="post" action="?page=master&master=<?= urlencode($pilih) ?>" id="form-ubah-master" class="ubah">
                    <h3>Ubah <?= htmlspecialchars($judulMaster) ?> #<?= (int) $editMasterId ?></h3>
                    <input type="hidden" name="aksi" value="ubah">
                    <input type="hidden" name="idubah" value="<?= (int) $editMasterId ?>">

                    <?php if ($pilih === 'satuan'): ?>
                        <label for="e_nama_satuan">Nama Satuan</label>
                        <input type="text" name="nama_satuan" id="e_nama_satuan" maxlength="45" required
                               value="<?= htmlspecialchars((string) $editMasterRow['nama_satuan']) ?>">
                        <label for="e_status">Status</label>
                        <select name="status" id="e_status">
                            <option value="1" <?= (int) $editMasterRow['status'] === 1 ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= (int) $editMasterRow['status'] !== 1 ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    <?php elseif ($pilih === 'role'): ?>
                        <label for="e_nama_role">Nama Role</label>
                        <input type="text" name="nama_role" id="e_nama_role" maxlength="100" required
                               value="<?= htmlspecialchars((string) $editMasterRow['nama_role']) ?>">
                    <?php elseif ($pilih === 'vendor'): ?>
                        <label for="e_nama_vendor">Nama Vendor</label>
                        <input type="text" name="nama_vendor" id="e_nama_vendor" maxlength="100" required
                               value="<?= htmlspecialchars((string) $editMasterRow['nama_vendor']) ?>">
                        <label for="e_badan_hukum">Badan Hukum (1 huruf)</label>
                        <input type="text" name="badan_hukum" id="e_badan_hukum" maxlength="1" required
                               value="<?= htmlspecialchars((string) $editMasterRow['badan_hukum']) ?>">
                        <label for="e_status">Status (1 karakter)</label>
                        <input type="text" name="status" id="e_status" maxlength="1" required
                               value="<?= htmlspecialchars((string) $editMasterRow['status']) ?>">
                    <?php elseif ($pilih === 'user'): ?>
                        <label for="e_username">Username</label>
                        <input type="text" name="username" id="e_username" maxlength="45" required autocomplete="off"
                               value="<?= htmlspecialchars((string) $editMasterRow['username']) ?>">
                        <label for="e_password">Password (kosongkan jika tidak diganti)</label>
                        <input type="password" name="password" id="e_password" autocomplete="new-password">
                        <label for="e_idrole">Role</label>
                        <select name="idrole" id="e_idrole" required>
                            <?php foreach ($optRole as $ro): ?>
                                <option value="<?= (int) $ro['idrole'] ?>"
                                    <?= (int) $ro['idrole'] === (int) $editMasterRow['idrole'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $ro['nama_role']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($pilih === 'barang'): ?>
                        <label for="e_jenis">Jenis (1 karakter)</label>
                        <input type="text" name="jenis" id="e_jenis" maxlength="1" required
                               value="<?= htmlspecialchars((string) $editMasterRow['jenis']) ?>">
                        <label for="e_nama">Nama Barang</label>
                        <input type="text" name="nama" id="e_nama" maxlength="45" required
                               value="<?= htmlspecialchars((string) $editMasterRow['nama']) ?>">
                        <label for="e_idsatuan">Satuan</label>
                        <select name="idsatuan" id="e_idsatuan" required>
                            <?php foreach ($optSatuan as $sa): ?>
                                <option value="<?= (int) $sa['idsatuan'] ?>"
                                    <?= (int) $sa['idsatuan'] === (int) $editMasterRow['idsatuan'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars((string) $sa['nama_satuan']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <label for="e_harga">Harga</label>
                        <input type="number" name="harga" id="e_harga" min="0" required
                               value="<?= (int) $editMasterRow['harga'] ?>">
                        <label for="e_status">Status</label>
                        <select name="status" id="e_status">
                            <option value="1" <?= (int) $editMasterRow['status'] === 1 ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= (int) $editMasterRow['status'] !== 1 ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    <?php elseif ($pilih === 'margin_penjualan'): ?>
                        <label for="e_persen">Persen (%)</label>
                        <input type="number" name="persen" id="e_persen" min="0" step="0.01" required
                               value="<?= htmlspecialchars((string) $editMasterRow['persen']) ?>">
                        <label for="e_status">Status</label>
                        <select name="status" id="e_status">
                            <option value="1" <?= (int) $editMasterRow['status'] === 1 ? 'selected' : '' ?>>Aktif</option>
                            <option value="0" <?= (int) $editMasterRow['status'] !== 1 ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    <?php endif; ?>

                    <p><button type="submit">Simpan Perubahan</button></p>
                    <p><a href="?page=master&master=<?= urlencode($pilih) ?>">Batal</a></p>
                </form>
                <?php endif; ?>

                <form method="post" action="?page=master&master=<?= urlencode($pilih) ?>">
                    <h3>Tambah <?= htmlspecialchars($judulMaster) ?></h3>

                    <?php if ($pilih === 'satuan'): ?>
                        <label for="nama_satuan">Nama Satuan</label>
                        <input type="text" name="nama_satuan" id="nama_satuan" maxlength="45" required>
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    <?php elseif ($pilih === 'role'): ?>
                        <label for="nama_role">Nama Role</label>
                        <input type="text" name="nama_role" id="nama_role" maxlength="100" required>
                    <?php elseif ($pilih === 'vendor'): ?>
                        <label for="nama_vendor">Nama Vendor</label>
                        <input type="text" name="nama_vendor" id="nama_vendor" maxlength="100" required>
                        <label for="badan_hukum">Badan Hukum (1 huruf)</label>
                        <input type="text" name="badan_hukum" id="badan_hukum" maxlength="1" required style="text-transform:uppercase;">
                        <label for="status">Status (1 karakter)</label>
                        <input type="text" name="status" id="status" maxlength="1" value="A" required style="text-transform:uppercase;">
                    <?php elseif ($pilih === 'user'): ?>
                        <label for="username">Username</label>
                        <input type="text" name="username" id="username" maxlength="45" required autocomplete="off">
                        <label for="password">Password</label>
                        <input type="password" name="password" id="password" required autocomplete="new-password">
                        <label for="idrole">Role</label>
                        <select name="idrole" id="idrole" required>
                            <option value="">-- pilih role --</option>
                            <?php foreach ($optRole as $ro): ?>
                                <option value="<?= (int) $ro['idrole'] ?>"><?= htmlspecialchars((string) $ro['nama_role']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php elseif ($pilih === 'barang'): ?>
                        <label for="jenis">Jenis (1 karakter)</label>
                        <input type="text" name="jenis" id="jenis" maxlength="1" required style="text-transform:uppercase;">
                        <label for="nama">Nama Barang</label>
                        <input type="text" name="nama" id="nama" maxlength="45" required>
                        <label for="idsatuan">Satuan</label>
                        <select name="idsatuan" id="idsatuan" required>
                            <option value="">-- pilih satuan --</option>
                            <?php foreach ($optSatuan as $s): ?>
                                <option value="<?= (int) $s['idsatuan'] ?>"><?= htmlspecialchars((string) $s['nama_satuan']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label for="harga">Harga</label>
                        <input type="number" name="harga" id="harga" min="0" value="0" required>
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    <?php elseif ($pilih === 'margin_penjualan'): ?>
                        <label for="persen">Persen (%)</label>
                        <input type="number" name="persen" id="persen" min="0" step="0.01" value="0" required>
                        <label for="status">Status</label>
                        <select name="status" id="status">
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    <?php endif; ?>
                    <p><button type="submit">Simpan</button></p>
                </form>
            </div>
        <?php else: ?>
            <p>Anda hanya memiliki akses untuk melihat Table Master.</p>
        <?php endif; ?>

        <?php if ($error === ""): ?>
            <?php
            if ($idroleLogin === 1 && isset($hapusMap[$pilih])) {
                render_master_table($judulMaster, $masterRows, $hapusMap[$pilih][1], $pilih, $idBolehHapus);
            } else {
                render_auto_table($judulMaster, $masterRows);
            }
            ?>
        <?php endif; ?>
    <?php endif; ?>
    </main>
</body>
</html>