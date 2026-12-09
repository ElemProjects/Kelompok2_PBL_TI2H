<?php
require __DIR__ . '/includes/koneksi.php';
require __DIR__ . '/includes/queries/katalog.php';
require __DIR__ . '/includes/queries/edit_menu.php';
require_once __DIR__ . '/includes/gambar_upload.php';

$idMenu = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$idMenu || $idMenu < 1) {
    header('Location: katalog.php');
    exit;
}

$error = '';
$kategoriList = [];
$menu = null;
$idKategori = 0;

try {
    $menu = ambilMenuById($pdo, $idMenu);
    if (!$menu) {
        header('Location: katalog.php');
        exit;
    }
    $kategoriList = ambilKategori($pdo);
    $idKategori = ambilIdKategoriMenu($pdo, $idMenu);
} catch (PDOException $e) {
    $error = 'Data menu gagal dibaca. Detail: ' . $e->getMessage();
}

$nama = trim($_POST['nama_menu'] ?? ($menu['nama_menu'] ?? ''));
$deskripsi = trim($_POST['deskripsi'] ?? ($menu['deskripsi'] ?? ''));
$harga = trim($_POST['harga_menu'] ?? (string) ($menu['harga_menu'] ?? ''));
$idKategoriForm = (int) ($_POST['id_kategori'] ?? $idKategori);
$namaKategoriForm = trim($_POST['nama_kategori'] ?? '');
$gambarAwalDb = (string) ($menu['gambar_url'] ?? '');

// Gambar hanya bisa diganti lewat upload. Kalau tidak ada file dipilih, gambar sekarang dipertahankan apa adanya.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '' && $menu) {
    $adaUpload = isset($_FILES['gambar_upload'])
        && ($_FILES['gambar_upload']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if (uploadMelebihiBatasServer()) {
        $error = 'Ukuran gambar terlalu besar. Maksimal 2 MB.';
    } elseif ($nama === '' || !is_numeric($harga) || (float) $harga <= 0) {
        $error = 'Isi nama dan harga yang valid terlebih dahulu.';
    } elseif ($namaKategoriForm !== '') {
        $error = 'Pilih kategori dari daftar atau tambahkan kategori baru.';
    } elseif ($idKategoriForm !== 0 && !in_array($idKategoriForm, array_map('intval', array_column($kategoriList, 'id_kategori')), true)) {
        $error = 'Kategori tidak valid.';
    } else {
        $fileBaru = null;
        $gambarSimpan = $gambarAwalDb;

        if ($adaUpload) {
            $hasilUpload = simpanGambarMenuUpload($_FILES['gambar_upload']);
            if ($hasilUpload['error'] !== '') {
                $error = $hasilUpload['error'];
            } else {
                $fileBaru = $hasilUpload['path'];
                $gambarSimpan = $fileBaru;
            }
        }

        if ($error === '') {
            try {
                editMenu(
                    $pdo,
                    $idMenu,
                    $idKategoriForm > 0 ? [$idKategoriForm] : [],
                    $nama,
                    (float) $harga,
                    $deskripsi !== '' ? $deskripsi : null,
                    $gambarSimpan
                );

                // gambar hasil upload yang lama sudah diganti: hapus filenya (gambar bawaan tidak pernah dihapus)
                if ($fileBaru !== null) {
                    hapusGambarUpload($gambarAwalDb);
                }

                header('Location: katalog.php?pesan=diedit');
                exit;
            } catch (Throwable $e) {
                hapusGambarUpload($fileBaru);
                $error = 'Perubahan menu gagal disimpan. Detail: ' . $e->getMessage();
            }
        }
    }
}

$pageTitle = 'Edit Menu';
$activeNav = 'katalog';
require __DIR__ . '/includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Katalog Menu</h1>
        <p class="page-description">Ubah informasi menu yang sudah ada.</p>
    </div>
    <a class="button button-neutral" href="katalog.php" onclick="return confirm('Batal mengedit menu? Perubahan yang belum disimpan akan hilang.');">Kembali ke Katalog</a>
</section>

<section class="menu-form-panel">
    <div class="menu-form-heading"><h2>Edit Menu</h2></div>

    <?php if ($error !== ''): ?>
        <div class="form-message form-message--error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($menu): ?>
        <form method="post" action="edit_menu.php?id=<?= (int) $idMenu ?>" class="menu-form" enctype="multipart/form-data">
            <label><span>Nama menu <span style="color: #b42318" aria-hidden="true">*</span></span>
                <input type="text" name="nama_menu" maxlength="100" value="<?= htmlspecialchars($nama) ?>" required>
            </label>
            <label><span>Harga (Rp) <span style="color: #b42318" aria-hidden="true">*</span></span>
                <input type="number" name="harga_menu" min="1000" step="1000" value="<?= htmlspecialchars($harga) ?>" required>
            </label>
            <div class="menu-form-details">
                <label>Deskripsi
                    <textarea name="deskripsi" maxlength="255" rows="3"><?= htmlspecialchars($deskripsi) ?></textarea>
                </label>
                <label>Gambar menu
                    <input type="file" name="gambar_upload" id="gambar-upload" accept="image/jpeg,image/png,image/webp">
                    <small>Pilih file untuk mengganti gambar (JPG, PNG, atau WebP, maksimal 2 MB). Kosongkan kalau gambar tidak diganti.</small>
                    <img id="gambar-preview" src="<?= htmlspecialchars(gambarMenuLokal($menu['gambar_url'] ?? null, $menu['nama_menu'])) ?>" alt="Gambar menu saat ini"
                         style="max-width:220px; max-height:160px; margin-top:6px; border-radius:8px; object-fit:cover;">
                </label>
            </div>
            <div class="kategori-controls">
                <label for="kategori-select">Kategori <span class="optional-label">(opsional)</span></label>
                <div class="select-with-action">
                    <select name="id_kategori" id="kategori-select">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($kategoriList as $kategori): ?>
                            <option value="<?= (int) $kategori['id_kategori'] ?>" <?= $idKategoriForm === (int) $kategori['id_kategori'] ? 'selected' : '' ?>><?= htmlspecialchars($kategori['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button button-delete" id="btn-hapus-kategori" title="Hapus kategori ini secara permanen" aria-label="Hapus kategori yang dipilih" hidden>✕</button>
                </div>
                <label for="input-kategori">Tambah kategori</label>
                <div class="select-with-action">
                    <input type="text" name="nama_kategori" id="input-kategori" maxlength="50" autocomplete="off" placeholder="Nama kategori baru" value="<?= htmlspecialchars($namaKategoriForm) ?>">
                    <button type="button" class="button button-neutral" id="btn-simpan-kategori">+ Kategori</button>
                </div>
                <span class="modal-error" id="error-kategori" role="alert" hidden></span>
            </div>
            <div class="menu-form-actions">
                <button class="button button-primary" type="submit">Simpan Perubahan</button>
                <a class="button button-neutral" href="katalog.php" onclick="return confirm('Batal mengedit menu? Perubahan yang belum disimpan akan hilang.');">Batal</a>
            </div>
        </form>
    <?php else: ?>
        <p>Menu tidak ditemukan.</p>
        <a class="button button-neutral" href="katalog.php">Kembali ke Katalog</a>
    <?php endif; ?>
</section>
<script>
// Pilih atau tambah kategori tanpa menghilangkan isian menu.
(function () {
    var input = document.getElementById('input-kategori');
    var select = document.getElementById('kategori-select');
    var errorBox = document.getElementById('error-kategori');
    var tambah = document.getElementById('btn-simpan-kategori');
    var hapus = document.getElementById('btn-hapus-kategori');
    if (!input || !select) return;
    var form = input.form;
    var pending = false;

    function sinkron() {
        hapus.hidden = !select.value;
        input.setCustomValidity(input.value.trim() ? 'Tambahkan kategori baru atau kosongkan input.' : '');
    }
    function tampilError(pesan) { errorBox.textContent = pesan; errorBox.hidden = false; }
    input.addEventListener('input', function () { errorBox.hidden = true; sinkron(); });
    select.addEventListener('change', sinkron);
    form.addEventListener('submit', function (event) {
        if (pending) {
            event.preventDefault();
            tampilError('Tunggu proses kategori selesai sebelum menyimpan menu.');
        }
    });
    tambah.addEventListener('click', function () {
        var nama = input.value.trim();
        if (!nama) { tampilError('Nama kategori wajib diisi.'); input.focus(); return; }
        var data = new FormData();
        data.append('nama_kategori', nama);
        pending = true;
        tambah.disabled = true;
        hapus.disabled = true;
        tambah.textContent = 'Menyimpan...';
        errorBox.hidden = true;
        fetch('kategori_tambah.php', { method: 'POST', body: data })
            .then(function (res) { return res.json().catch(function () { return null; }); })
            .then(function (hasil) {
                if (!hasil) { tampilError('Gagal menyimpan. Coba muat ulang halaman dan login kembali.'); return; }
                if (!hasil.ok) { tampilError(hasil.error || 'Kategori belum berhasil disimpan.'); return; }
                var opsi = document.createElement('option');
                opsi.value = String(hasil.id);
                opsi.textContent = hasil.nama;
                select.appendChild(opsi);
                if (input.value.trim() === nama) { input.value = ''; select.value = opsi.value; }
                sinkron();
            })
            .catch(function () { tampilError('Koneksi bermasalah. Coba lagi.'); })
            .then(function () { pending = false; tambah.disabled = false; hapus.disabled = false; tambah.textContent = '+ Kategori'; });
    });
    hapus.addEventListener('click', function () {
        sinkron();
        var id = select.value;
        var nama = select.options[select.selectedIndex].text;
        if (!id || !confirm('Hapus kategori "' + nama + '" secara permanen?\n\nMenu yang memakai kategori ini tidak ikut terhapus, tapi menjadi tanpa kategori. Tindakan ini tidak bisa dibatalkan.')) return;
        var data = new FormData();
        data.append('id_kategori', id);
        pending = true;
        tambah.disabled = true;
        hapus.disabled = true;
        fetch('kategori_hapus.php', { method: 'POST', body: data })
            .then(function (res) { return res.json().catch(function () { return null; }); })
            .then(function (hasil) {
                if (!hasil) { tampilError('Gagal menghapus. Muat ulang halaman dan login kembali.'); return; }
                if (!hasil.ok) { tampilError(hasil.error || 'Kategori belum berhasil dihapus.'); return; }
                var opsi = Array.prototype.find.call(select.options, function (item) { return item.value === id; });
                if (opsi) opsi.remove();
                sinkron();
            })
            .catch(function () { tampilError('Koneksi bermasalah. Coba lagi.'); })
            .then(function () { pending = false; tambah.disabled = false; hapus.disabled = false; });
    });
    sinkron();
})();
</script>

<script>
// pratinjau gambar yang dipilih + cek ukuran/format sebelum dikirim
(function () {
    var input = document.getElementById('gambar-upload');
    var preview = document.getElementById('gambar-preview');
    if (!input) return;
    var gambarSemula = preview.getAttribute('src');
    input.addEventListener('change', function () {
        var file = input.files[0];
        if (!file) { preview.src = gambarSemula; return; }
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
            alert('Format gambar harus JPG, PNG, atau WebP.');
            input.value = ''; preview.src = gambarSemula; return;
        }
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran gambar maksimal 2 MB.');
            input.value = ''; preview.src = gambarSemula; return;
        }
        preview.src = URL.createObjectURL(file);
    });
})();
</script>


<?php require __DIR__ . '/includes/footer.php'; ?>