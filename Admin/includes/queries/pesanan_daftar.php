<?php
function psnDaftar(PDO $pdo, string $q = '', string $status = '', bool $belumSelesai = false, string $bayar = '', ?string $awal = null, ?string $akhir = null): array
{
    $sql = "SELECT id_pesanan, nama_pembeli, no_hp,
                   tanggal_dipesan, tanggal_pengiriman,
                   status_pesanan, status_pembayaran, total_harga, ringkasan_menu
            FROM v_daftar_pesanan
            WHERE status_pesanan <> 'Belum Dikonfirmasi'";
    $params = [];

    if ($q !== '') {
        // nama parameter dibuat beda-beda karena PDO native prepare tidak boleh memakai nama yang sama dua kali
        $sql .= " AND (nama_pembeli ILIKE :q1
                    OR no_hp ILIKE :q2
                    OR ('SKKT-' || LPAD(CAST(id_pesanan AS text), GREATEST(3, LENGTH(CAST(id_pesanan AS text))), '0')) ILIKE :q3)";
        $params[':q1'] = '%' . $q . '%';
        $params[':q2'] = '%' . $q . '%';
        $params[':q3'] = '%' . $q . '%';
    }

    if ($status !== '') {
        $sql .= " AND status_pesanan = :status";
        $params[':status'] = $status;
    }

    if ($bayar !== '') {
        $sql .= " AND status_pembayaran = :bayar";
        $params[':bayar'] = $bayar;
    }

    if ($belumSelesai) {
        $sql .= " AND status_pesanan <> 'Selesai'";
    }

    // filter tanggal dipesan (opsional, boleh hanya salah satu ujung)
    if ($awal !== null && $awal !== '') {
        $sql .= " AND tanggal_dipesan >= CAST(:awal AS date)";
        $params[':awal'] = $awal;
    }
    if ($akhir !== null && $akhir !== '') {
        $sql .= " AND tanggal_dipesan <= CAST(:akhir AS date)";
        $params[':akhir'] = $akhir;
    }

    $sql .= " ORDER BY created_at DESC, id_pesanan DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function psnDaftarKeranjang(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT id_pesanan, nama_pembeli, no_hp, tanggal_pengiriman,
                                total_harga, ringkasan_menu
                         FROM v_daftar_pesanan
                         WHERE status_pesanan = 'Belum Dikonfirmasi'
                         ORDER BY created_at DESC, id_pesanan DESC");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function PesananParseTanggal(?string $nilai): ?DateTimeImmutable
{
    if ($nilai === null || $nilai === '') {
        return null;
    }
    $t = DateTimeImmutable::createFromFormat('!Y-m-d', $nilai);
    // PHP bisa "membetulkan" 2026-02-31 jadi 3 Maret, jadi cek balik formatnya sama
    if (!$t || $t->format('Y-m-d') !== $nilai) {
        return null;
    }
    return $t;
}