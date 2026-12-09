<?php
// Riwayat perubahan semua data di web (dari tabel log_perubahan). Tampilan mengikuti pesanan_daftar.php.
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/pesanan_helper.php';
require_once __DIR__ . '/includes/queries/laporan.php';          // lapParseTanggal()
require_once __DIR__ . '/includes/queries/log_perubahan.php';

date_default_timezone_set('Asia/Jakarta');

$tabel = trim($_GET['tabel'] ?? '');
if (!isset(logDaftarTabel()[$tabel])) {
    $tabel = '';
}
$aksi = trim($_GET['aksi'] ?? '');
if (!isset(logDaftarAksi()[$aksi])) {
    $aksi = '';
}

$awal  = lapParseTanggal($_GET['awal']  ?? null);
$akhir = lapParseTanggal($_GET['akhir'] ?? null);
$peringatan = '';
if ($awal && $akhir && $akhir < $awal) {
    $peringatan = 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai. Filter tanggal diabaikan.';
    $awal = $akhir = null;
}

// filter ID hanya berlaku kalau tabelnya dipilih
$idData = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$idData = ($idData !== false && $idData > 0 && $tabel !== '') ? $idData : null;

$perHalaman = 10;
$halaman    = max(1, (int) ($_GET['hal'] ?? 1));

$error = '';
$baris = [];
$total = 0;
try {
    $hasil = logCari($pdo, $tabel, $aksi, $awal ? $awal->format('Y-m-d') : null, $akhir ? $akhir->format('Y-m-d') : null,
                     $idData, $perHalaman, ($halaman - 1) * $perHalaman);
    $baris = $hasil['baris'];
    $total = $hasil['total'];
} catch (PDOException $e) {
    error_log('Baca riwayat perubahan gagal: ' . $e->getMessage());
    $error = 'Riwayat perubahan belum bisa ditampilkan. Pastikan view v_log_perubahan sudah dibuat.';
}

$totalHalaman = max(1, (int) ceil($total / $perHalaman));
if ($halaman > $totalHalaman) {      // halaman di luar batas: ulangi pada halaman terakhir
    $halaman = $totalHalaman;
    try {
        $hasil = logCari($pdo, $tabel, $aksi, $awal ? $awal->format('Y-m-d') : null, $akhir ? $akhir->format('Y-m-d') : null,
                         $idData, $perHalaman, ($halaman - 1) * $perHalaman);
        $baris = $hasil['baris'];
    } catch (PDOException $e) {
        $baris = [];
    }
}
$offset = ($halaman - 1) * $perHalaman;

// alamat tiap halaman, dengan semua filter tetap terbawa
$urlHalaman = function (int $h) use ($tabel, $aksi, $awal, $akhir, $idData): string {
    $param = [
        'tabel' => $tabel,
        'aksi'  => $aksi,
        'awal'  => $awal ? $awal->format('Y-m-d') : '',
        'akhir' => $akhir ? $akhir->format('Y-m-d') : '',
        'id'    => $idData !== null ? (string) $idData : '',
        'hal'   => $h,
    ];
    return 'riwayat_perubahan.php?' . http_build_query(array_filter($param, fn($v) => $v !== ''));
};

$nomor = [];
for ($i = 1; $i <= $totalHalaman; $i++) {
    if ($i === 1 || $i === $totalHalaman || abs($i - $halaman) <= 1) {
        $nomor[] = $i;
    } elseif (end($nomor) !== '…') {
        $nomor[] = '…';
    }
}

$pageTitle = 'Riwayat Perubahan';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Riwayat Perubahan Data</h1>
        <p class="page-description">Catatan semua penambahan, perubahan, dan penghapusan data di SIKAT.</p>
    </div>
    <div class="page-actions">
        <a class="button button-neutral" href="index.php">Kembali ke Dashboard</a>
    </div>
</section>

<?php if ($error !== ''): ?>
    <div class="form-message form-message--error"><?= psnE($error) ?></div>
<?php endif; ?>
<?php if ($peringatan !== ''): ?>
    <div class="form-message form-message--error"><?= psnE($peringatan) ?></div>
<?php endif; ?>

<section class="catalog-toolbar" style="grid-template-columns: 1fr;">
    <form method="get" action="riwayat_perubahan.php" class="catalog-search">
        <div class="filter-tanggal">
            <label class="tgl-field">
                <span>Dari</span>
                <input type="date" name="awal" value="<?= $awal ? psnE($awal->format('Y-m-d')) : '' ?>"
                       onchange="this.form.requestSubmit()">
            </label>
            <span class="tgl-sep" aria-hidden="true">→</span>
            <label class="tgl-field">
                <span>Sampai</span>
                <input type="date" name="akhir" value="<?= $akhir ? psnE($akhir->format('Y-m-d')) : '' ?>"
                       <?= $awal ? 'min="' . psnE($awal->format('Y-m-d')) . '"' : '' ?>
                       onchange="this.form.requestSubmit()">
            </label>
        </div>

        <select class="simple-select" name="tabel" aria-label="Tabel" onchange="this.form.requestSubmit()">
            <option value="">Semua data</option>
            <?php foreach (logDaftarTabel() as $kunci => $nama): ?>
                <option value="<?= psnE($kunci) ?>" <?= $tabel === $kunci ? 'selected' : '' ?>><?= psnE($nama) ?></option>
            <?php endforeach; ?>
        </select>

        <select class="simple-select" name="aksi" aria-label="Jenis perubahan" onchange="this.form.requestSubmit()">
            <option value="">Semua aksi</option>
            <?php foreach (logDaftarAksi() as $kunci => $nama): ?>
                <option value="<?= psnE($kunci) ?>" <?= $aksi === $kunci ? 'selected' : '' ?>><?= psnE($nama) ?></option>
            <?php endforeach; ?>
        </select>

        <!-- <input type="number" name="id" min="1" placeholder="ID data" aria-label="ID data"
               value="<?= $idData !== null ? (int) $idData : '' ?>"
               <?= $tabel === '' ? 'disabled title="Pilih jenis data dulu"' : '' ?>>

        <button class="button button-primary" type="submit">Cari</button> -->
    </form>
</section>

<section class="dash-card dash-orders">
    <div class="dash-orders__head">
        <div>
            <h2>Semua Perubahan (<?= (int) $total ?>)</h2>
            <p class="dash-sub">Diurutkan dari yang terbaru</p>
        </div>
    </div>

    <?php if (empty($baris) && $error === ''): ?>
        <p class="empty-state">Belum ada riwayat perubahan yang cocok.</p>
    <?php elseif (!empty($baris)): ?>
        <div class="dash-table-wrap dash-table-wrap--penuh">
            <table class="dash-table">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Data</th>
                        <th>Aksi</th>
                        <th>Perubahan</th>
                        <th>Oleh</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($baris as $b): ?>
                        <?php
                        $namaTabel = logDaftarTabel()[$b['nama_tabel']] ?? $b['nama_tabel'];
                        $ref       = $b['nama_tabel'] === 'pesanan' ? psnKode((int) $b['id_ref']) : '#' . $b['id_ref'];
                        $ringkasan = (string) ($b['ringkasan'] ?? '');
                        $kelasAksi = ['INSERT' => 'dash-chip--tambah', 'UPDATE' => 'dash-chip--ubah', 'DELETE' => 'dash-chip--hapus'][$b['aksi']] ?? '';
                        ?>
                        <tr>
                            <td><?= psnE(date('d/m/Y H:i', strtotime($b['waktu']))) ?></td>
                            <td><?= psnE($namaTabel) ?> <?= psnE($ref) ?></td>
                            <td><span class="dash-chip <?= $kelasAksi ?>"><?= psnE(logDaftarAksi()[$b['aksi']] ?? $b['aksi']) ?></span></td>
                            <td class="kolom-ringkasan" title="<?= psnE($ringkasan) ?>"><?= psnE(mb_strimwidth($ringkasan, 0, 200, '…')) ?></td>
                            <td><?= psnE($b['nama_admin'] ?? '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalHalaman > 1): ?>
            <nav class="dash-pagination" aria-label="Halaman riwayat">
                <?php if ($halaman > 1): ?>
                    <a class="dash-page" href="<?= psnE($urlHalaman($halaman - 1)) ?>" aria-label="Halaman sebelumnya">‹</a>
                <?php endif; ?>
                <?php foreach ($nomor as $n): ?>
                    <?php if ($n === '…'): ?>
                        <span class="dash-page dash-page--gap">…</span>
                    <?php else: ?>
                        <a class="dash-page<?= $n === $halaman ? ' is-active' : '' ?>"
                           href="<?= psnE($urlHalaman($n)) ?>"
                           <?= $n === $halaman ? 'aria-current="page"' : '' ?>><?= $n ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if ($halaman < $totalHalaman): ?>
                    <a class="dash-page" href="<?= psnE($urlHalaman($halaman + 1)) ?>" aria-label="Halaman berikutnya">›</a>
                <?php endif; ?>
            </nav>
            <p class="dash-sub" style="text-align:center;">
                Menampilkan <?= $offset + 1 ?>–<?= $offset + count($baris) ?> dari <?= (int) $total ?> perubahan
            </p>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>