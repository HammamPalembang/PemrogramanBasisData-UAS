<?php
/**
 * Tampilan transaksi bersama (dipakai dashboard gudang, kasir, dan admin).
 *
 * - Transaksi (pengadaan / penerimaan / penjualan) tampil sebagai kartu,
 *   TERBARU DULU, sebanyak TRX_HEADER_STEP per halaman.
 * - Detail tiap transaksi bersarang di dalam kartunya. Yang tampil dulu hanya
 *   TRX_DETAIL_PREVIEW detail terbaru; sisanya lewat tombol "Lihat lebih banyak".
 * - Tombol "Lihat lebih banyak" di bawah daftar memuat transaksi yang lebih lama
 *   (lewat parameter ?n_<id>=..., jadi tanpa JavaScript pun tetap jalan).
 * - Kartu stok (log) memakai aturan yang sama, tanpa detail bersarang.
 */

// Ubah angka di bawah ini kalau mau menampilkan lebih banyak / lebih sedikit.
const TRX_HEADER_STEP    = 5;    // transaksi per halaman
const TRX_DETAIL_PREVIEW = 1;    // detail terbaru yang langsung tampil per transaksi
const TRX_LOG_STEP       = 15;   // baris kartu stok per halaman
const TRX_MAX_LIMIT      = 1000; // batas atas supaya URL tidak bisa minta data tanpa batas

function trx_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Jumlah baris yang boleh tampil untuk satu bagian, dibaca dari ?n_<id>=. */
function trx_limit(string $id, int $step): int
{
    $n = (int) ($_GET['n_' . $id] ?? 0);
    if ($n < $step) {
        return $step;
    }
    return min($n, TRX_MAX_LIMIT);
}

/**
 * Bangun URL dashboard. Parameter tampilan (page, bagian, n_*) ikut dibawa supaya
 * bagian lain tidak menciut saat satu bagian dibuka.
 */
function trx_url(array $fixed, array $override = [], string $anchor = ''): string
{
    $q = ['page' => 'dashboard'];
    foreach ($_GET as $k => $v) {
        $k = (string) $k;
        if (is_scalar($v) && ($k === 'bagian' || strpos($k, 'n_') === 0)) {
            $q[$k] = $v;
        }
    }
    foreach ($fixed as $k => $v) {
        $q[$k] = $v;
    }
    foreach ($override as $k => $v) {
        if ($v === null) {
            unset($q[$k]);
        } else {
            $q[$k] = $v;
        }
    }
    return '?' . http_build_query($q) . ($anchor !== '' ? '#' . $anchor : '');
}

/** Nama kolom pertama dari $candidates yang ada di $row. */
function trx_pick(array $row, array $candidates): ?string
{
    foreach ($candidates as $c) {
        if (array_key_exists($c, $row)) {
            return $c;
        }
    }
    return null;
}

/** Label kolom untuk tampilan otomatis (mis. v_pengadaan): nama ramah, bukan nama kolom mentah. */
function trx_label(string $col): string
{
    static $known = [
        'timestamp'          => 'Tanggal',
        'created_at'         => 'Tanggal',
        'username'           => 'User',
        'user_iduser'        => 'ID User',
        'vendor_idvendor'    => 'ID Vendor',
        'nama_vendor'        => 'Vendor',
        'subtotal_nilai'     => 'Subtotal',
        'total_nilai'        => 'Total',
        'ppn'                => 'PPN',
        'status'             => 'Status',
        'iddetail_pengadaan' => 'ID Detail',
        'nama_barang'        => 'Barang',
        'harga_satuan'       => 'Harga Satuan',
        'jumlah'             => 'Jumlah',
        'sub_total'          => 'Subtotal',
    ];
    if (isset($known[$col])) {
        return $known[$col];
    }
    // idvendor -> "ID Vendor", selain itu: underscore jadi spasi
    if (preg_match('/^id([a-z_]+)$/', $col, $m)) {
        return 'ID ' . ucwords(str_replace('_', ' ', $m[1]));
    }
    return ucwords(str_replace('_', ' ', $col));
}

/** Kolom angka (rata kanan). */
function trx_is_num(string $col): bool
{
    return (bool) preg_match('/(jumlah|harga|subtotal|sub_total|total|ppn|margin|stock|masuk|keluar|nilai)/i', $col);
}

/** Kolom uang (diberi pemisah ribuan). */
function trx_is_money(string $col): bool
{
    return (bool) preg_match('/(harga|subtotal|sub_total|total|ppn|nilai)/i', $col)
        && !preg_match('/(jumlah|margin|stock|masuk|keluar)/i', $col);
}

/** Nilai sel siap cetak: uang diformat 1.234.567, selain itu apa adanya. */
function trx_fmt(string $col, $value): string
{
    if (trx_is_money($col) && is_numeric($value)) {
        return number_format((float) $value, 0, ',', '.');
    }
    return trx_h($value);
}

/** Urutkan terbaru dulu berdasarkan kolom id. Tanpa kolom id: balik urutan asli. */
function trx_sort_desc(array $rows, ?string $idKey): array
{
    if ($idKey === null) {
        return array_reverse($rows);
    }
    usort($rows, function ($a, $b) use ($idKey) {
        return ((int) ($b[$idKey] ?? 0)) <=> ((int) ($a[$idKey] ?? 0));
    });
    return $rows;
}

/** Cetak script kecil (sekali per halaman) untuk tombol buka/tutup detail. */
function trx_assets(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    echo <<<'HTML'
<script>
(function () {
  // Penanda JS aktif: detail tambahan baru disembunyikan kalau JS jalan.
  document.documentElement.classList.add('js');
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-trx-toggle]');
    if (!btn) { return; }
    var card = btn.closest('.trx-card');
    var open = card.classList.toggle('terbuka');
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.textContent = open ? btn.getAttribute('data-less') : btn.getAttribute('data-more');
  });
})();
</script>

HTML;
}

/** Tombol "Lihat lebih banyak" / "Lihat lebih sedikit" di bawah daftar. */
function trx_pager(string $id, array $fixed, int $total, int $limit, int $step, string $nextAnchor, string $unit): void
{
    $sisa = $total - $limit;
    if ($sisa <= 0 && $limit <= $step) {
        return;
    }

    echo "<nav class='trx-pager' aria-label='Navigasi daftar " . trx_h($unit) . "'>";
    if ($sisa > 0) {
        $url = trx_url($fixed, ['n_' . $id => $limit + $step], $nextAnchor);
        echo "<a class='trx-more' href='" . trx_h($url) . "'>Lihat lebih banyak <span>(" . min($step, $sisa) . " lagi)</span></a>";
    }
    if ($limit > $step) {
        $url = trx_url($fixed, ['n_' . $id => null], 'sec-' . $id);
        echo "<a class='trx-less' href='" . trx_h($url) . "'>Lihat lebih sedikit</a>";
    }
    echo "</nav>";
}

/**
 * Transaksi + detail bersarang.
 *
 * $c:
 *  id, title, noun            nama bagian (id dipakai untuk anchor dan ?n_<id>)
 *  headers                    baris transaksi (dari view)
 *  header_key                 kandidat nama kolom id transaksi
 *  header_fields              [kolom => label] untuk info transaksi, null = otomatis
 *  details                    baris detail (dari view)
 *  detail_parent              kandidat nama kolom id transaksi di baris detail
 *  detail_key                 kolom id detail (untuk urutan dan tombol Ubah)
 *  detail_fields              [kolom => label] kolom detail, null = otomatis
 *  edit                       ['param' => ..., 'anchor' => ...] atau null
 *  query                      parameter URL tetap, mis. ['bagian' => 'gudang']
 */
function trx_render(array $c): void
{
    trx_assets();

    $id      = (string) $c['id'];
    $fixed   = $c['query'] ?? [];
    $edit    = $c['edit'] ?? null;
    $headers = $c['headers'];
    $details = $c['details'];

    echo "<section class='trx-section' id='sec-" . trx_h($id) . "'>";

    if (empty($headers)) {
        echo "<h2>" . trx_h($c['title']) . "</h2><p class='empty'>Belum ada data.</p></section>";
        return;
    }

    // Kolom id transaksi (cadangan: kolom pertama view)
    $hk = trx_pick($headers[0], $c['header_key']);
    if ($hk === null) {
        $keys = array_keys($headers[0]);
        $hk   = (string) $keys[0];
    }

    $rows  = trx_sort_desc($headers, $hk);
    $total = count($rows);
    $step  = TRX_HEADER_STEP;
    $limit = trx_limit($id, $step);
    $shown = array_slice($rows, 0, $limit);

    // Kelompokkan detail per transaksi
    $dk = (string) $c['detail_key'];
    $dp = null;
    if (!empty($details)) {
        $dp = trx_pick($details[0], $c['detail_parent']);
        if ($dp === null) {
            // cadangan: kolom yang namanya memuat nama kolom id transaksi
            foreach (array_keys($details[0]) as $col) {
                if ($col !== $dk && strpos((string) $col, $hk) !== false) {
                    $dp = (string) $col;
                    break;
                }
            }
        }
    }
    $byParent = [];
    if ($dp !== null) {
        foreach ($details as $d) {
            $byParent[(string) $d[$dp]][] = $d;
        }
    }

    // Kolom yang ditampilkan
    $hf = $c['header_fields'] ?? null;
    if ($hf === null) {
        $hf = [];
        foreach (array_keys($headers[0]) as $col) {
            if ($col !== $hk) {
                $hf[$col] = trx_label((string) $col);
            }
        }
    }
    $df = $c['detail_fields'] ?? null;
    if ($df === null) {
        $df = [];
        if (!empty($details)) {
            foreach (array_keys($details[0]) as $col) {
                if ($col !== $dp) {
                    $df[$col] = trx_label((string) $col);
                }
            }
        }
    }

    echo "<h2>" . trx_h($c['title'])
        . " <span class='trx-summary'>Menampilkan " . count($shown) . " dari " . $total . " transaksi, terbaru dulu</span></h2>";

    if (!empty($details) && $dp === null) {
        echo "<div class='alert alert-error' role='alert'>Kolom penghubung detail ke transaksi tidak ditemukan di view, jadi detail tidak bisa dikelompokkan.</div>";
    }

    foreach ($shown as $h) {
        $hid   = (string) ($h[$hk] ?? '');
        $items = trx_sort_desc($byParent[$hid] ?? [], $dk);
        $n     = count($items);
        $extra = max(0, $n - TRX_DETAIL_PREVIEW);

        echo "<article class='trx-card' id='trx-" . trx_h($id) . "-" . trx_h($hid) . "'>";

        echo "<header class='trx-head'>";
        echo "<div class='trx-title'><span class='trx-no'>#" . trx_h($hid) . "</span>"
            . "<span class='trx-kind'>" . trx_h($c['noun']) . "</span></div>";
        echo "<dl class='trx-meta' style='--cols:" . count($hf) . "'>";
        foreach ($hf as $col => $label) {
            $val = trx_fmt((string) $col, $h[$col] ?? '');
            if (trx_is_money((string) $col) && is_numeric($h[$col] ?? null)) {
                $val = 'Rp ' . $val;
            }
            echo "<div><dt>" . trx_h($label) . "</dt><dd>" . $val . "</dd></div>";
        }
        echo "</dl>";
        echo "<span class='trx-badge'>" . $n . " item</span>";
        echo "</header>";

        if ($n === 0) {
            echo "<p class='trx-empty'>Belum ada detail untuk transaksi ini.</p>";
        } else {
            // Lebar kolom tetap supaya antar kartu sejajar: kolom pertama (ID) sempit,
            // kolom Aksi sempit, sisanya berbagi rata.
            echo "<div class='table-wrap'><table class='trx-table'><colgroup>";
            $first = true;
            foreach ($df as $label) {
                echo $first ? "<col style='width:112px'>" : "<col>";
                $first = false;
            }
            if ($edit !== null) {
                echo "<col style='width:120px'>";
            }
            echo "</colgroup><thead><tr>";
            foreach ($df as $col => $label) {
                echo "<th" . (trx_is_num((string) $col) ? " class='num'" : "") . ">" . trx_h($label) . "</th>";
            }
            if ($edit !== null) {
                echo "<th class='aksi'>Aksi</th>";
            }
            echo "</tr></thead><tbody>";

            foreach ($items as $i => $d) {
                $cls = $i >= TRX_DETAIL_PREVIEW ? " class='trx-extra'" : "";
                echo "<tr" . $cls . ">";
                foreach (array_keys($df) as $col) {
                    echo "<td" . (trx_is_num((string) $col) ? " class='num'" : "") . ">" . trx_fmt((string) $col, $d[$col] ?? '') . "</td>";
                }
                if ($edit !== null) {
                    $href = trx_url($fixed, [$edit['param'] => (int) ($d[$dk] ?? 0)], $edit['anchor']);
                    echo "<td class='aksi'><a class='aksi-ubah' href='" . trx_h($href) . "'>Ubah</a></td>";
                }
                echo "</tr>";
            }
            echo "</tbody></table></div>";

            if ($extra > 0) {
                $more = "Lihat lebih banyak (" . $extra . " item)";
                $less = "Lihat lebih sedikit";
                echo "<button type='button' class='trx-toggle' data-trx-toggle aria-expanded='false'"
                    . " data-more='" . trx_h($more) . "' data-less='" . trx_h($less) . "'>"
                    . trx_h($more) . "</button>";
            }
        }

        echo "</article>";
    }

    $nextAnchor = isset($rows[$limit]) ? 'trx-' . $id . '-' . (string) ($rows[$limit][$hk] ?? '') : 'sec-' . $id;
    trx_pager($id, $fixed, $total, $limit, $step, $nextAnchor, 'transaksi ' . $c['title']);

    echo "</section>";
}

/**
 * Daftar datar terbaru-dulu (kartu stok).
 *
 * $c: id, title, rows, id_key, fields [kolom => label], query
 */
function trx_render_log(array $c): void
{
    $id    = (string) $c['id'];
    $fixed = $c['query'] ?? [];
    $rows  = $c['rows'];

    echo "<section class='trx-section' id='sec-" . trx_h($id) . "'>";

    if (empty($rows)) {
        echo "<h2>" . trx_h($c['title']) . "</h2><p class='empty'>Belum ada data.</p></section>";
        return;
    }

    $idKey = (string) $c['id_key'];
    $rows  = trx_sort_desc($rows, array_key_exists($idKey, $rows[0]) ? $idKey : null);
    $total = count($rows);
    $step  = TRX_LOG_STEP;
    $limit = trx_limit($id, $step);
    $shown = array_slice($rows, 0, $limit);

    echo "<h2>" . trx_h($c['title'])
        . " <span class='trx-summary'>Menampilkan " . count($shown) . " dari " . $total . " baris, terbaru dulu</span></h2>";

    echo "<div class='table-wrap'><table><thead><tr>";
    foreach ($c['fields'] as $col => $label) {
        echo "<th" . (trx_is_num((string) $col) ? " class='num'" : "") . ">" . trx_h($label) . "</th>";
    }
    echo "</tr></thead><tbody>";
    foreach ($shown as $r) {
        echo "<tr id='log-" . trx_h($id) . "-" . trx_h($r[$idKey] ?? '') . "'>";
        foreach (array_keys($c['fields']) as $col) {
            echo "<td" . (trx_is_num((string) $col) ? " class='num'" : "") . ">" . trx_fmt((string) $col, $r[$col] ?? '') . "</td>";
        }
        echo "</tr>";
    }
    echo "</tbody></table></div>";

    $nextAnchor = isset($rows[$limit]) ? 'log-' . $id . '-' . (string) ($rows[$limit][$idKey] ?? '') : 'sec-' . $id;
    trx_pager($id, $fixed, $total, $limit, $step, $nextAnchor, $c['title']);

    echo "</section>";
}
