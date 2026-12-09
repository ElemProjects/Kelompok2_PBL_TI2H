<?php
require_once __DIR__ . '/includes/koneksi.php';
require_once __DIR__ . '/includes/menu_helper.php';
require_once __DIR__ . '/includes/gambar_upload.php';
require_once __DIR__ . '/includes/queries/tambah_menu.php';

$kategoriList = $pdo->query(
    'SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori'
)->fetchAll();

$pesanError = '';
$formData = [
    'nama_menu' => '',
    'harga_menu' => '',
    'deskripsi' => '',
    'id_kategori' => '',
    'nama_kategori' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'nama_menu' => trim($_POST['nama_menu'] ?? ''),
        'harga_menu' => trim($_POST['harga_menu'] ?? ''),
        'deskripsi' => trim($_POST['deskripsi'] ?? ''),
        'id_kategori' => trim($_POST['id_kategori'] ?? ''),
        'nama_kategori' => trim($_POST['nama_kategori'] ?? ''),
    ];

    // gambar wajib diupload (tidak ada lagi pilihan gambar bawaan)
    $adaUpload = isset($_FILES['gambar_upload'])
        && ($_FILES['gambar_upload']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if (uploadMelebihiBatasServer()) {
        $pesanError = 'Ukuran gambar terlalu besar. Maksimal 2 MB.';
    } elseif ($formData['nama_menu'] === '') {
        $pesanError = 'Nama menu wajib diisi.';
    } elseif (!is_numeric($formData['harga_menu']) || (float) $formData['harga_menu'] < 1000) {
        $pesanError = 'Harga menu minimal Rp1.000.';
    } elseif ($formData['nama_kategori'] !== '') {
        $pesanError = 'Pilih kategori dari daftar atau tambahkan kategori baru.';
    } elseif ( $formData['id_kategori'] !== '' &&
                !in_array(
                    (int) $formData['id_kategori'],
                    array_map('intval', array_column($kategoriList, 'id_kategori')),
                    true
                )
            ) {
                $pesanError = 'Kategori tidak valid.';
    } elseif (!$adaUpload) {
        $pesanError = 'Gambar menu wajib diupload.';
    } else {
        $gambarSimpan = null;
        $fileBaru = null;

        $hasilUpload = simpanGambarMenuUpload($_FILES['gambar_upload']);
        if ($hasilUpload['error'] !== '') {
            $pesanError = $hasilUpload['error'];
        } else {
            $fileBaru = $hasilUpload['path'];
            $gambarSimpan = $fileBaru;
        }

        if ($pesanError === '') {
            try {
                // Cari admin yang sudah ada supaya fk id_admin valid
                $idAdmin = $pdo->query(
                    'SELECT id_admin FROM admin ORDER BY id_admin LIMIT 1'
                )->fetchColumn();

                if ($idAdmin === false) {
                    throw new RuntimeException('Tabel admin masih kosong. Masukkan data admin dulu.');
                }

                $kategoriIds = $formData['id_kategori'] !== ''
                ? [(int) $formData['id_kategori']]
                : [];

            tambahMenu(
                $pdo,
                (int) $idAdmin,
                $kategoriIds,
                $formData['nama_menu'],
                (float) $formData['harga_menu'],
                $formData['deskripsi'] !== '' ? $formData['deskripsi'] : null,
                $gambarSimpan
);

                header('Location: katalog.php?pesan=tambah');
                exit;
            } catch (Throwable $error) {
                // menu gagal disimpan: jangan tinggalkan file upload yang tidak terpakai
                hapusGambarUpload($fileBaru);
                $pesanError = 'Menu belum berhasil disimpan. Detail: ' . $error->getMessage();
            }
        }
    }
}

$pageTitle = 'Tambah Menu';
$activeNav = 'katalog';
require __DIR__ . '/includes/header.php';
?>

<section class="page-heading">
    <div>
        <h1>Tambah Menu</h1>
        <p class="page-description">Isi data menu baru, lalu simpan ke database.</p>
    </div>
    <a class="button button-neutral"
                href="katalog.php"
                onclick="return confirm('Yakin ingin membatalkan? Data yang belum disimpan akan hilang.');">
                Kembali ke Katalog
            </a>
</section>

<?php if ($pesanError !== ''): ?>
    <div class="form-message form-message--error"><?= eMenu($pesanError) ?></div>
<?php endif; ?>

<section class="menu-form-panel">
    <form method="post" action="tambah_menu.php" class="menu-form" enctype="multipart/form-data">
        <label>
            <span>Nama menu <span style="color: #b42318" aria-hidden="true">*</span></span>
            <input type="text" name="nama_menu" maxlength="100" required value="<?= eMenu($formData['nama_menu']) ?>">
        </label>

        <label>
            <span>Harga (Rp) <span style="color: #b42318" aria-hidden="true">*</span></span>
            <input type="number" name="harga_menu" min="1000" step="1000" required value="<?= eMenu($formData['harga_menu']) ?>">
        </label>

        <div class="menu-form-details">
            <label>
                Deskripsi
                <textarea name="deskripsi" maxlength="255" rows="3"><?= eMenu($formData['deskripsi']) ?></textarea>
            </label>
            <label>
                <span>Gambar menu <span style="color: #b42318" aria-hidden="true">*</span></span>
                <input type="file" name="gambar_upload" id="gambar-upload" accept="image/jpeg,image/png,image/webp" required>
                <small>Wajib diupload. Format JPG, PNG, atau WebP, maksimal 2 MB.</small>
                <img id="gambar-preview" alt="Pratinjau gambar" style="display:none; max-width:220px; max-height:160px; margin-top:6px; border-radius:8px; object-fit:cover;">
            </label>
        </div>

            <div class="kategori-controls">
                <label for="kategori-select">Kategori <span class="optional-label">(opsional)</span></label>
                <div class="select-with-action">
                    <select name="id_kategori" id="kategori-select">
                        <option value="">Tanpa kategori</option>
                        <?php foreach ($kategoriList as $kategori): ?>
                            <option value="<?= (int) $kategori['id_kategori'] ?>" <?= (string) $formData['id_kategori'] === (string) $kategori['id_kategori'] ? 'selected' : '' ?>><?= eMenu($kategori['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="button button-delete" id="btn-hapus-kategori" title="Hapus kategori ini secara permanen" aria-label="Hapus kategori yang dipilih" hidden>✕</button>
                </div>
                <label for="input-kategori">Tambah kategori</label>
                <div class="select-with-action">
                    <input type="text" name="nama_kategori" id="input-kategori" maxlength="50" autocomplete="off" placeholder="Nama kategori baru" value="<?= eMenu($formData['nama_kategori']) ?>">
                    <button type="button" class="button button-neutral" id="btn-simpan-kategori">+ Kategori</button>
                </div>
                <span class="modal-error" id="error-kategori" role="alert" hidden></span>
            </div>

        <div class="menu-form-actions">
            <button class="button button-primary" type="submit">Simpan Menu</button>
            <a class="button button-neutral"
                href="katalog.php"
                onclick="return confirm('Yakin ingin membatalkan? Data yang belum disimpan akan hilang.');">
                Batal
            </a>
        </div>
    </form>
</section>
<script>
// Pilih atau tambah kategori tanpa menghilangkan isian menu.
(function () {
    var input = document.getElementById('input-kategori');
    var select = document.getElementById('kategori-select');
    var errorBox = document.getElementById('error-kategori');
    var tambah = document.getElementById('btn-simpan-kategori');
    var hapus = document.getElementById('btn-hapus-kategori');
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
    input.addEventListener('change', function () {
        var file = input.files[0];
        if (!file) { preview.style.display = 'none'; return; }
        if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
            alert('Format gambar harus JPG, PNG, atau WebP.');
            input.value = ''; preview.style.display = 'none'; return;
        }
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran gambar maksimal 2 MB.');
            input.value = ''; preview.style.display = 'none'; return;
        }
        preview.src = URL.createObjectURL(file);
        preview.style.display = 'block';
    });
})();
</script>


<?php require __DIR__ . '/includes/footer.php'; ?>