<?php
// READ daftar pesanan milik pembeli yang login + DELETE (batalkan) pesanan.
// Tampilan kartu mengikuti cek-pesanan.php, tapi datanya dari database.
session_start();
ob_start();

$halaman = 'cek-pesanan';
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['id_pembeli'])) {
    header('Location: login.php?status=wajib&next=pesanan-saya.php');
    exit;
}

require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/queries/pesanan.php';
require_once __DIR__ . '/includes/pesanan_helper.php';

$idPembeli = (int) $_SESSION['id_pembeli'];

$pesanMap = [
    'dibuat'     => ['success', 'Pesanan berhasil dibuat. Admin akan segera mengonfirmasi pesananmu.'],
    'diubah'     => ['success', 'Perubahan pesanan berhasil disimpan.'],
    'dihapus'    => ['success', 'Pesanan berhasil dibatalkan.'],
    'tidak_bisa' => ['danger', 'Pesanan tidak bisa diubah atau dibatalkan karena sudah dikonfirmasi admin atau tidak ditemukan.'],
    'gagal'      => ['danger', 'Terjadi kesalahan. Coba lagi nanti.'],
];
$statusUrl = $_GET['status'] ?? '';
$pesan = $pesanMap[$statusUrl] ?? null;

$error = '';
try {
    $daftarPesanan = pbDaftarPesanan($pdo, $idPembeli);
} catch (PDOException $e) {
    error_log('Baca pesanan gagal: ' . $e->getMessage());
    $daftarPesanan = [];
    $error = 'Pesananmu belum bisa ditampilkan. Coba lagi nanti.';
}

$langkahStatus = ['Dikonfirmasi', 'Diproses', 'Dikirim', 'Selesai'];

include 'includes/header.php';
?>

<div class="container mt-5 mb-5 halaman-pesanan">
    <div class="col-md-8 mx-auto">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 tidak-dicetak">
            <div>
                <h2 class="fw-bold mb-1 isi-red">Pesanan Saya</h2>
                <p class="text-muted mb-0">Nomor HP: <?= pbE($_SESSION['no_hp'] ?? '') ?></p>
            </div>
            <a href="index.php" class="btn bg-red text-white">+ Pesan Lagi</a>
        </div>

        <?php if ($pesan) : ?>
            <div class="alert alert-<?= pbE($pesan[0]) ?> tidak-dicetak"><?= pbE($pesan[1]) ?></div>
        <?php endif; ?>
        <?php if ($error !== '') : ?>
            <div class="alert alert-danger tidak-dicetak"><?= pbE($error) ?></div>
        <?php endif; ?>

        <?php if (empty($daftarPesanan) && $error === '') : ?>
            <div class="card p-5 text-center tidak-dicetak">
                <h5>Kamu belum punya pesanan.</h5>
                <div><a href="index.php" class="btn btn-success mt-3">Pilih Menu</a></div>
            </div>
        <?php endif; ?>

        <?php foreach ($daftarPesanan as $pesanan) : ?>
            <?php
            $id          = (int) $pesanan['id_pesanan'];
            $statusNow   = (string) $pesanan['status_pesanan'];
            $posisi      = array_search($statusNow, $langkahStatus, true); // false = belum dikonfirmasi
            $posisi      = $posisi === false ? -1 : (int) $posisi;
            $ongkir      = (float) $pesanan['biaya_ongkir'];
            $dp          = (float) $pesanan['jumlah_dp'];
            $total       = (float) $pesanan['total_harga'];
            $idCollapse  = 'rincian-' . $id;
            ?>
            <div class="card bg-white text-black border-0 rounded-4 shadow-sm p-3 p-sm-4 mb-3 kartu-pesanan" id="pesanan-<?= $id ?>">
                <div class="row g-2 align-items-start">
                    <div class="col-6">
                        <h5 class="fw-bold font-24 mb-1"><i class="bi bi-cart3 me-1" aria-hidden="true"></i><?= pbE(pbKode($id)) ?></h5>
                        <p class="font-18 mb-0">Dikirim <?= pbE(pbTanggalIndo($pesanan['tanggal_pengiriman'])) ?></p>
                    </div>
                    <div class="col-6 d-flex flex-wrap justify-content-end gap-1">
                        <?php if (in_array($pesanan['status_pembayaran'], ['DP', 'Lunas'], true)) : ?>
                            <span class="badge border border-dark rounded-pill text-black fw-normal"><?= pbE($pesanan['status_pembayaran']) ?></span>
                        <?php endif; ?>
                        <span class="badge border border-dark rounded-pill text-black fw-normal"><?= pbE($statusNow) ?></span>
                    </div>
                </div>
                <div class="row g-2 align-items-center mt-3">
                    <div class="col-6 font-18">
                        <div>Total Belanja</div>
                        <strong><?= pbRupiah($total) ?></strong>
                    </div>
                    <div class="col-6 text-end tidak-dicetak">
                        <button type="button" class="btn bg-red text-white font-18 toggle-rincian"
                                data-bs-toggle="collapse" data-bs-target="#<?= $idCollapse ?>"
                                aria-expanded="false" aria-controls="<?= $idCollapse ?>">
                            <i class="bi bi-chevron-down d-inline-block me-1" aria-hidden="true"></i>Lihat Semua
                        </button>
                    </div>
                </div>

                <div id="<?= $idCollapse ?>" class="collapse">
                    <ol class="langkah-pesanan font-18 list-unstyled d-flex flex-wrap align-items-center gap-2 border-top border-bottom mt-3 mb-3 py-3">
                        <?php foreach ($langkahStatus as $i => $langkah) : ?>
                            <li class="d-flex align-items-center gap-2<?= $i < count($langkahStatus) - 1 ? ' flex-fill' : '' ?><?= $i === $posisi ? ' fw-bold' : '' ?>"<?= $i === $posisi ? ' aria-current="step"' : '' ?>><?= pbE($langkah) ?></li>
                        <?php endforeach; ?>
                    </ol>

                    <h6 class="font-18 fw-bold mb-2">Rincian Belanja</h6>
                    <div class="font-18">
                        <?php foreach ($pesanan['items'] as $item) : ?>
                            <div class="d-flex align-items-baseline gap-2 mb-1">
                                <span class="text-break fw-light"><?= pbE($item['nama_menu']) ?></span>
                                <span class="text-nowrap">x<?= (int) $item['jumlah'] ?></span>
                                <span class="ms-auto text-end text-nowrap fw-light"><?= pbRupiah($item['subtotal']) ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($ongkir > 0) : ?>
                            <div class="d-flex justify-content-between gap-2 mb-1">
                                <span>Ongkir</span><span><?= pbRupiah($ongkir) ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between gap-2 fw-bold border-top pt-2 mt-3">
                            <span>Total</span><span><?= pbRupiah($total) ?></span>
                        </div>
                    </div>

                    <div class="font-18 text-muted text-break mt-3">
                        <p class="mb-1"><strong>Atas nama:</strong> <?= pbE($pesanan['nama_pembeli']) ?></p>
                        <p class="mb-1"><strong>Alamat:</strong> <?= pbE($pesanan['alamat_pengiriman']) ?></p>
                        <p class="mb-1"><strong>Jam kirim:</strong> <?= pbE(substr((string) $pesanan['jam_pengiriman'], 0, 5)) ?> WIB</p>
                        <?php if (trim((string) ($pesanan['catatan'] ?? '')) !== '') : ?>
                            <p class="mb-1"><strong>Catatan:</strong> <?= pbE($pesanan['catatan']) ?></p>
                        <?php endif; ?>

                        <?php if ($pesanan['status_pembayaran'] === 'DP') : ?>
                            <div class="row">
                                <div class="col-6 text-start">Pembayaran</div>
                                <div class="col-6 text-end">
                                    <?= pbE($pesanan['status_pembayaran']) ?><?= $pesanan['status_pembayaran'] === 'DP' ? ' (' . pbRupiah($dp) . ')' : '' ?>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                    <div class="d-grid gap-2 mt-3 tidak-dicetak">
                        <button class="btn bg-red text-white font-17 btn-cetak-nota" type="button">Cetak Nota</button>
                        <small class="text-muted text-center" style="font-size: 12px;">
  Pesanan yang sudah dikonfirmasi tidak bisa diubah atau dibatalkan dari sini. Bila perlu perubahan hubungi Admin: 089639178884
</small>
                    </div>
                </div>

                <div class="nota-cetak">
                    <div class="nota-kop">
                        <h2>CATERING NASI KOTAK MALANG BY TYA</h2>
                        <p>Jalan Bandara Juanda III cc 23, Malang 65139 | WA: 0896-3917-8884</p>
                    </div>
                    <h3 class="nota-judul">NOTA PESANAN</h3>

                    <table class="nota-info">
                        <tr><th scope="row">Kode Pesanan</th><td>:</td><td><?= pbE(pbKode($id)) ?></td></tr>
                        <tr><th scope="row">Atas Nama</th><td>:</td><td><?= pbE($pesanan['nama_pembeli']) ?></td></tr>
                        <tr><th scope="row">Tanggal Pengiriman</th><td>:</td><td><?= pbE(pbTanggalIndo($pesanan['tanggal_pengiriman'])) ?></td></tr>
                        <tr><th scope="row">Jam Pengiriman</th><td>:</td><td><?= pbE(substr((string) $pesanan['jam_pengiriman'], 0, 5)) ?> WIB</td></tr>
                        <tr><th scope="row">Alamat</th><td>:</td><td><?= pbE($pesanan['alamat_pengiriman']) ?></td></tr>
                        <?php if (trim((string) ($pesanan['catatan'] ?? '')) !== '') : ?>
                            <tr><th scope="row">Catatan</th><td>:</td><td><?= pbE($pesanan['catatan']) ?></td></tr>
                        <?php endif; ?>
                        <tr><th scope="row">Status Pesanan</th><td>:</td><td><?= pbE($statusNow) ?></td></tr>
                        <?php if (in_array($pesanan['status_pembayaran'], ['DP', 'Lunas'], true)) : ?>
                            <tr><th scope="row">Pembayaran</th><td>:</td><td><?= pbE($pesanan['status_pembayaran']) ?><?= $pesanan['status_pembayaran'] === 'DP' ? ' (' . pbRupiah($dp) . ')' : '' ?></td></tr>
                        <?php endif; ?>
                    </table>

                    <table class="nota-tabel">
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Menu</th>
                                <th scope="col">Jumlah</th>
                                <th scope="col">Harga Satuan</th>
                                <th scope="col">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $nomorNota = 0; ?>
                            <?php foreach ($pesanan['items'] as $item) : ?>
                                <?php $jumlahNota = (int) $item['jumlah']; ?>
                                <tr>
                                    <td><?= ++$nomorNota ?></td>
                                    <td><?= pbE($item['nama_menu']) ?></td>
                                    <td><?= $jumlahNota ?></td>
                                    <td><?= $jumlahNota !== 0 ? pbRupiah($item['subtotal'] / $jumlahNota) : '—' ?></td>
                                    <td><?= pbRupiah($item['subtotal']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <?php if ($ongkir > 0) : ?>
                                <tr><th scope="row" colspan="4">Ongkir</th><td><?= pbRupiah($ongkir) ?></td></tr>
                            <?php endif; ?>
                            <tr class="nota-total"><th scope="row" colspan="4">TOTAL KESELURUHAN</th><td><?= pbRupiah($total) ?></td></tr>
                        </tfoot>
                    </table>
                    <p class="nota-waktu">Dicetak pada <?= date('d/m/Y H:i') ?> WIB melalui sistem SIKAT.</p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // cetak nota: hanya kartu pesanan yang dipilih yang dicetak
    document.querySelectorAll('.btn-cetak-nota').forEach(function (tombol) {
        tombol.addEventListener('click', function () {
            document.querySelectorAll('.kartu-pesanan').forEach(function (kartu) {
                kartu.classList.remove('sedang-dicetak');
            });
            tombol.closest('.kartu-pesanan').classList.add('sedang-dicetak');
            window.print();
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>
