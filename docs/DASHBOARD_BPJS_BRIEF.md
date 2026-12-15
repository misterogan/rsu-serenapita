# Brief: Dashboard Monitoring Biaya Pasien BPJS (RS Serenapita)

Baca file ini sekali. Semua fakta database di bawah SUDAH diverifikasi; jangan eksplorasi ulang database.

## Tujuan
Halaman dashboard di aplikasi web yang sudah ada, menampilkan tagihan berjalan pasien BPJS rawat inap
yang masih dirawat dibanding batas biaya (tier per kelas), diperbarui tiap 5 menit.
Hanya user dengan role baru `dashboard-bpjs` (dan admin yang sudah ada) yang boleh melihat.

## Aturan kerja
- Jangan ubah fitur lain. Tambah file baru; ubah file lama hanya untuk mendaftarkan route, menu, role, scheduler.
- Ikuti pola yang sudah ada di repo (struktur folder, auth/role, layout view, gaya kode). Jangan tambah package composer/npm kecuali sudah terpasang.
- Database SIMRS hanya dibaca (SELECT). Migration hanya untuk database aplikasi sendiri, bukan SIMRS.
- Jangan jalankan query ke database SIMRS dan jangan menampilkan isi `.env`; cukup sebut nama key yang dipakai.
- Hemat token: pakai `ls`, `grep -rn`, dan baca potongan file yang relevan saja. Jangan membaca seluruh repo, vendor/, node_modules/, storage/, atau file build.

## Koneksi SIMRS (tambahkan ke config/database.php)
- Nama koneksi: `simrs_ro`, driver `pgsql`, PostgreSQL 10, schema `public`.
- Env: `SIMRS_DB_HOST` (192.168.3.111), `SIMRS_DB_PORT` (5432), `SIMRS_DB_DATABASE` (db_serenapita), `SIMRS_DB_USERNAME`, `SIMRS_DB_PASSWORD`.
- User DB-nya sudah read-only. Sebagai pengaman tambahan, di awal command jalankan
  `SET default_transaction_read_only = on` dan `SET statement_timeout = '30s'` pada koneksi `simrs_ro`.

## Data (semua tabel di schema public)
Pasien rawat inap BPJS yang masih dirawat:
```sql
FROM pasienadmisi_t a
JOIN pendaftaran_t p ON p.pasienadmisi_id = a.pasienadmisi_id
JOIN pasien_m ps     ON ps.pasien_id = a.pasien_id
LEFT JOIN kelaspelayanan_m k ON k.kelaspelayanan_id = a.kelaspelayanan_id
LEFT JOIN ruangan_m r        ON r.ruangan_id = a.ruangan_id
LEFT JOIN pegawai_m d        ON d.pegawai_id = a.pegawai_id      -- DPJP
LEFT JOIN bpjs_t b           ON b.bpjs_id = a.bpjs_id            -- b.klsrawat = hak kelas (1/2/3)
WHERE a.is_deleted = false
  AND a.tgl_pulang IS NULL
  AND a.status_ranap <> 453      -- 453 = Batal Periksa
  AND a.carabayar_id = 6         -- 6 = BPJS
```
Kolom tampilan: `ps.no_rekam_medik`, inisial dari `ps.nama_pasien` (jangan tampilkan nama lengkap),
`r.ruangan_nama`, `k.kelaspelayanan_nama`, `b.klsrawat`, `d.nama_pegawai`, `a.tgl_admisi`, lama rawat (hari).

Tagihan berjalan per `p.pendaftaran_id` (sudah divalidasi, sama dengan data casemix 99,3%):
- Tindakan: `SUM(tarif_tindakan)` dari `tindakanpelayanan_t` WHERE `is_deleted = false` (sudah termasuk qty, kamar/akomodasi).
- Obat/alkes: `SUM(hargajual_oa)` dari `obatalkespasien_t` WHERE `is_deleted = false` (retur sudah tertangani oleh filter ini).
- Rincian per kelompok: tindakan → `daftartindakan_m.groupinacbg_id` (join `daftartindakan_id`);
  obat → `obatalkes_m.groupinacbg_id` (join `obatalkes_id`); nama di `groupinacbg_m.groupinacbg_nama`.
- Index `pendaftaran_id` sudah ada di kedua tabel transaksi. Hitung dengan agregasi per pendaftaran (GROUP BY), bukan subquery per baris di PHP.

Pembanding (urutan prioritas):
1. Estimasi INA-CBG: `monitorsetdiagnosa_t.total` WHERE `is_deleted = false AND total > 0`, join `pasienadmisi_id`
   (saat ini praktis kosong, tapi siapkan). Status: hijau < 75%, kuning 75–99%, merah >= 100%.
2. Tier per kelas dari tabel setting milik aplikasi (bukan SIMRS), bisa diubah admin. Nilai awal (Rp):

| kelaspelayanan_id | kelas | waspada | batas |
|---|---|---|---|
| 1 | KELAS 1 | 5.473.528 | 9.560.621 |
| 2 | KELAS 2 | 7.182.570 | 9.428.091 |
| 3 | KELAS 3 | 6.252.563 | 7.685.055 |
| 5 | KELAS UTAMA (NICU) | 9.346.635 | 10.264.466 |
| 4 | VIP (ICU/PICU) | (kosong) | (kosong) |
| 6 | GENERAL | (kosong) | (kosong) |

   Status: hijau < waspada, kuning >= waspada dan < batas, merah >= batas.
3. Tanpa pembanding: abu-abu "belum ada batas".
Tandai juga lama rawat > 30 hari sebagai "perlu dicek".

## Mekanisme
- Command terjadwal tiap 5 menit (`withoutOverlapping`) menghitung data di atas → simpan ke tabel snapshot di database aplikasi
  (1 baris per pendaftaran yang masih dirawat + riwayat per jam untuk grafik kenaikan tagihan). Hapus baris snapshot pasien yang sudah pulang.
- Halaman dashboard hanya membaca snapshot, auto-refresh 2 menit. Isi:
  1. Kartu ringkasan: jumlah pasien merah / kuning / hijau / abu-abu.
  2. Ringkasan per ruangan.
  3. Tabel pasien diurutkan dari persentase terhadap batas tertinggi; filter ruangan, kelas, status.
  4. Detail pasien: rincian per kelompok INA-CBG + grafik kenaikan tagihan dari riwayat snapshot.
  5. Teks "Data per <waktu snapshot terakhir>" dan "Batas = tier sementara RS, bukan tarif INA-CBG" bila memakai tier.
- Halaman setting tier sederhana (hanya admin) untuk mengubah nilai waspada/batas per kelas.

## Role
Satu role baru `dashboard-bpjs` memakai mekanisme role/permission yang SUDAH dipakai aplikasi.
Role ini hanya bisa membuka dashboard (bukan setting tier, bukan menu lain). Tambahkan menu dashboard yang hanya muncul untuk role ini dan admin.
