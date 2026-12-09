<?php
// CREATE pesanan (tersimpan ke database). Tampilan mengikuti tambah_pesanan.php.
// Dengan ?dari=ID, pesanan dari keranjang pembeli dipakai sebagai template:
// Simpan memperbarui baris pesanan itu (bukan membuat pesanan baru).
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/pesanan_helper.php';
require_once __DIR__ . '/includes/queries/pesanan_tambah.php'; // tambahPesanan() yang sudah ada
require_once __DIR__ . '/includes/queries/pesanan_daftar.php'; // psnDaftarKeranjang()
require_once __DIR__ . '/includes/queries/pesanan_ubah.php';  // editPesanan()

date_default_timezone_set('Asia/Jakarta');
$hariIni = date('Y-m-d');

$pesanMap = [
    'ditolak'        => ['success', 'Pesanan dari keranjang sudah dihapus.'],
    'sudah_diproses' => ['error', 'Pesanan itu sudah diproses atau dihapus (mungkin oleh admin lain).'],
    'gagal'          => ['error', 'Pesanan gagal dihapus. Coba lagi.'],
];
$pesanInfo = $pesanMap[$_GET['pesan'] ?? ''] ?? null;

$pesanForm       = '';
$jumlahMin       = PSN_MIN_BOX_TAMBAH; // minimal box per menu
$daftarMenu      = [];
$daftarKeranjang = [];
$dari            = null;   // pesanan keranjang yang sedang dijadikan template
$idDari          = filter_input(INPUT_GET, 'dari', FILTER_VALIDATE_INT);
$data = [
    'nomor' => '', 'nama' => '', 'alamat' => '',
    'status_pesanan' => '', 'status_pembayaran' => '',
    'tanggal' => '', 'jam' => '', 'ongkir' => '0', 'jumlah_dp' => '',
    'catatan' => '', 'baris' => [],
];

try {
    $daftarKeranjang = psnDaftarKeranjang($pdo);
    $idTerpakai = [];

    if ($idDari) {
        $dari = psnKeranjangAmbil($pdo, $idDari);
        if (!$dari) {
            header('Location: pesanan_tambah.php?keranjang=1&pesan=sudah_diproses');
            exit;
        }
        $items = psnKeranjangItems($pdo, $idDari);
        $idTerpakai = array_map(function ($item) { return (int) $item['id_menu']; }, $items);

        // data keranjang jadi nilai awal form; status, DP, dan ongkir dilengkapi admin
        $data['nomor']   = (string) $dari['no_hp'];
        $data['nama']    = (string) $dari['nama_pembeli'];
        $data['alamat']  = (string) $dari['alamat_pengiriman'];
        $data['tanggal'] = (string) $dari['tanggal_pengiriman'];
        $data['jam']     = substr((string) $dari['jam_pengiriman'], 0, 5);
        $data['catatan'] = (string) ($dari['catatan'] ?? '');
        foreach ($items as $item) {
            $data['baris'][] = ['id' => (string) $item['id_menu'], 'jumlah' => (string) $item['jumlah']];
        }
    }

    $daftarMenu = psnMenuUntukForm($pdo, $idTerpakai);
} catch (PDOException $e) {
    $pesanForm = 'Data gagal dibaca. Detail: ' . $e->getMessage();
}

// batas tanggal kirim: pesanan baru = hari ini; template keranjang = tanggal pesanan dibuat (aturan chk_pesanan_tanggal)
$tanggalMin = $dari ? (string) $dari['tanggal_dipesan'] : $hariIni;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pesanForm === '') {
    if ($dari) {
        $_POST['nomor'] = $data['nomor'];   // nomor HP terkunci ke akun pembeli
    }
    $hasil = psnValidasiForm($_POST, $daftarMenu, $tanggalMin, $dari === null, PSN_MIN_BOX_TAMBAH);
    $data = $hasil['data'];
    $pesanForm = $hasil['error'];

    if ($pesanForm === '') {
        try {
            $idAdmin = adminId(); // admin yang sedang login
            $catatan = $data['catatan'] !== '' ? $data['catatan'] : null;

            if ($dari) {
                // konfirmasi pesanan keranjang: kunci barisnya, pastikan masih menunggu, lalu perbarui
                $pdo->beginTransaction();
                $cek = $pdo->prepare('SELECT status_pesanan FROM pesanan WHERE id_pesanan = :id FOR UPDATE');
                $cek->execute([':id' => $idDari]);
                if ($cek->fetchColumn() !== 'Belum Dikonfirmasi') {
                    $pdo->rollBack();
                    header('Location: pesanan_tambah.php?keranjang=1&pesan=sudah_diproses');
                    exit;
                }

                editPesanan(
                    $pdo, $idDari, $data['nama'], $hasil['id_menu'], $hasil['jumlah'],
                    $data['alamat'], $data['status_pesanan'], $data['status_pembayaran'],
                    $data['tanggal'], $data['jam'], $catatan, $hasil['dp_num'], $hasil['ongkir_num']
                );

                // pesanan dicatat atas nama admin yang mengonfirmasi
                $pdo->prepare('UPDATE pesanan SET id_admin = :admin WHERE id_pesanan = :id')
                    ->execute([':admin' => $idAdmin, ':id' => $idDari]);
                $pdo->commit();
            } else {
                // pesanan baru dari nol: pembeli (cari/buat dari no HP) dan pesanan disimpan atomik oleh prosedur database
                tambahPesananAdmin(
                    $pdo, $idAdmin, $data['nomor'], $data['nama'],
                    $hasil['id_menu'], $hasil['jumlah'], $data['alamat'],
                    $data['status_pesanan'], $data['status_pembayaran'],
                    $data['tanggal'], $data['jam'], $catatan,
                    $hasil['dp_num'], $hasil['ongkir_num']
                );
            }

            header('Location: pesanan_daftar.php?pesan=ditambah');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $pesanForm = 'Pesanan belum berhasil disimpan. Detail: ' . $e->getMessage();
        }
    }
}

$mode        = $dari ? 'ubah' : 'tambah';   // 'ubah' hanya mengunci kolom nomor HP di form
$formAction  = $dari ? 'pesanan_tambah.php?dari=' . (int) $idDari : 'pesanan_tambah.php';
$labelSimpan = $dari ? 'Simpan & Konfirmasi Pesanan' : 'Simpan Pesanan';
$urlBatal    = 'pesanan_daftar.php';
$bukaPanel   = isset($_GET['keranjang']);

$pageTitle = 'Tambah Pesanan';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Tambah Pesanan</h1>
        <p class="page-description"><?= $dari ? 'Konfirmasi pesanan dari keranjang: lengkapi data, lalu simpan.' : 'Isi data pesanan, lalu simpan ke database.' ?></p>
    </div>
    <div class="page-actions">
        <a class="button button-neutral" href="pesanan_daftar.php" onclick="return confirm('Yakin ingin keluar? Isian pesanan ini tidak akan disimpan.');">Kembali</a>
        <button class="button button-add-item" type="button" id="btn-keranjang"
                aria-controls="panel-keranjang" aria-expanded="<?= $bukaPanel ? 'true' : 'false' ?>">
            Pesanan dari Keranjang (<?= count($daftarKeranjang) ?>)
        </button>
    </div>
</section>

<?php if ($pesanInfo): ?>
    <div class="form-message form-message--<?= psnE($pesanInfo[0]) ?>"><?= psnE($pesanInfo[1]) ?></div>
<?php endif; ?>

<section class="dash-card" id="panel-keranjang" <?= $bukaPanel ? '' : 'hidden' ?> style="margin-bottom: 8px;">
    <h2>Pesanan Menunggu Konfirmasi</h2>
    <br>

    <?php if (empty($daftarKeranjang)): ?>
        <p class="empty-state">Tidak ada pesanan yang menunggu konfirmasi.</p>
    <?php endif; ?>

    <div class="keranjang-grid">
    <?php foreach ($daftarKeranjang as $baris): ?>
        <?php
        $kodeK   = psnKode((int) $baris['id_pesanan']);
        $aktif   = $dari && (int) $dari['id_pesanan'] === (int) $baris['id_pesanan'];
        $menuK   = array_values(array_filter(array_map('trim', explode(', ', (string) $baris['ringkasan_menu']))));
        $sisaK   = max(0, count($menuK) - 3);
        $pesanTolak = 'Hapus pesanan ' . $kodeK . ' atas nama ' . $baris['nama_pembeli']
                    . '? Tidak bisa dikembalikan. Pastikan pembeli sudah dikabari lewat WhatsApp.';
        ?>
        <article class="kc<?= $aktif ? ' is-aktif' : '' ?>">
            <div class="kc__head">
                <div class="kc__who">
                  
                    <div>
                        <strong><?= psnE($baris['nama_pembeli']) ?></strong>
                        <small><?= psnE($baris['no_hp']) ?></small>
                    </div>
                </div>
                <div class="kc__right">
                    <strong><?= psnE($kodeK) ?></strong>
                    <small>Kirim: <?= psnE(psnTanggalHari($baris['tanggal_pengiriman'], 'pendek')) ?></small>
                </div>
            </div>

            <div class="kc__sec">
                <small class="kc__label">Ringkasan Menu</small>
                <ul class="kc__menu">
                    <?php foreach (array_slice($menuK, 0, 3) as $itemMenu): ?>
                        <li><?= psnE($itemMenu) ?></li>
                    <?php endforeach; ?>
                    <?php if ($sisaK > 0): ?>
                        <li class="kc__sisa">+<?= (int) $sisaK ?> menu lainnya</li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="kc__sec kc__total">
                <small class="kc__label">Total Harga</small>
                <strong><?= psnRupiah($baris['total_harga']) ?></strong>
            </div>

            <div class="kc__aksi">
                <a class="dash-btn dash-btn--ok kc__proses" href="pesanan_tambah.php?dari=<?= (int) $baris['id_pesanan'] ?>">Proses</a>
                <form method="post" action="pesanan_keranjang_tolak.php"
                      onsubmit="return confirm(<?= psnE(json_encode($pesanTolak, JSON_UNESCAPED_UNICODE)) ?>);">
                    <input type="hidden" name="id_pesanan" value="<?= (int) $baris['id_pesanan'] ?>">
                    <button class="kc__tolak" type="submit">Tolak</button>
                </form>
            </div>
        </article>
    <?php endforeach; ?>
    </div>
</section>

<?php if ($dari): ?>
    <div class="form-message form-message--success">
        Mengisi dari pesanan <strong><?= psnE(psnKode((int) $idDari)) ?></strong>. Isi bisa diubah bebas. Lengkapi status pesanan, pembayaran, dan ongkir, lalu simpan.
        <strong>Cocokkan dulu dengan chat WhatsApp pembeli (tanggal, jumlah, alamat) sebelum menyimpan.</strong>
        <a href="pesanan_tambah.php">Batalkan template</a>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/pesanan_form.php'; ?>
<script>
// tombol "Pesanan dari Keranjang": buka/tutup panel
(function () {
    var tombol = document.getElementById('btn-keranjang');
    var panel  = document.getElementById('panel-keranjang');
    if (!tombol || !panel) return;
    tombol.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        tombol.setAttribute('aria-expanded', String(!panel.hidden));
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>