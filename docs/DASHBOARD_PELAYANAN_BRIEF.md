# Brief v2: Dasbor Pelayanan & Biaya Pasien (lanjutan Dasbor BPJS)

Lanjutan dari docs/DASHBOARD_BPJS_BRIEF.md. Semua aturan kerja di brief itu tetap berlaku
(ikuti pola repo, SIMRS hanya SELECT, jangan query SIMRS saat development, jangan baca .env, hemat token).
Fitur monitoring tier yang sudah ada TETAP dan menjadi salah satu tab. Semua kolom di bawah sudah diverifikasi.

## Tujuan
Satu dasbor informatif dengan grafik, untuk role `Dashboard BPJS` (dan admin):
berapa pasien datang, dirawat, dan pulang; berapa biayanya; siapa yang perlu perhatian.
Semua angka bisa difilter.

## Filter global (query string, berlaku ke semua tab, diingat saat pindah tab)
- Periode: Hari ini, 7 hari, Bulan ini (default), Bulan lalu, Rentang tanggal.
- Penjamin: BPJS (default, carabayar_id = 6), Umum (carabayar_id = 5), Semua.
- Instalasi, Ruangan, Kelas, DPJP (dropdown dari data lokal).
- Kartu KPI menampilkan perbandingan dengan periode sebelumnya yang sama panjang (naik/turun %).

## Sumber data: dua tabel lokal baru (bukan query ke SIMRS saat halaman dibuka)
Command baru `simrs:sync-kunjungan`, jadwal tiap 15 menit (`withoutOverlapping`): proses ulang pendaftaran dengan
`tgl_pendaftaran >= awal bulan lalu` ATAU admisi yang belum pulang. Opsi `--full` untuk semua data sejak 2026-11-01,
dijadwalkan tiap hari 02.00. Volume kecil (sekitar 1.500 pendaftaran per bulan). Agregasi di SQL (GROUP BY), bukan loop PHP.

### Tabel `simrs_kunjungan` (1 baris per pendaftaran, TANPA nama/no RM/NIK)
| Kolom lokal | Sumber SIMRS |
|---|---|
| pendaftaran_id (unique) | pendaftaran_t.pendaftaran_id |
| tgl_pendaftaran | pendaftaran_t.tgl_pendaftaran |
| instalasi_id, instalasi_nama | pendaftaran_t.instalasi_id → instalasi_m.instalasi_nama (1 RJ, 2 IGD, 3 RI, 4 Lab, 5 Rad) |
| ruangan_daftar_id, ruangan_daftar_nama | pendaftaran_t.ruangan_id → ruangan_m.ruangan_nama (poli/IGD) |
| carabayar_id, carabayar_nama | pendaftaran_t.carabayar_id → carabayar_m.carabayar_nama |
| dokter_id, dokter_nama | pendaftaran_t.pegawai_id → pegawai_m.nama_pegawai |
| is_batal | pendaftaran_t.status_periksa IN (402 Batal Periksa, 628 Batal Kunjungan) |
| pasienadmisi_id, tgl_admisi, tgl_pulang | pasienadmisi_t (join pendaftaran_t.pasienadmisi_id), is_deleted = false, status_ranap <> 453 |
| ruangan_ranap_id/nama, kelas_ranap_id/nama | pasienadmisi_t.ruangan_id → ruangan_m; pasienadmisi_t.kelaspelayanan_id → kelaspelayanan_m |
| dpjp_id, dpjp_nama | pasienadmisi_t.pegawai_id → pegawai_m.nama_pegawai |
| lama_rawat_hari | GREATEST(1, tgl_pulang::date − tgl_admisi::date); null kalau belum pulang |
| carakeluar_nama, is_meninggal | pasienpulang_t (pendaftaran_id, is_deleted = false): carakeluar_id → carakeluar_m.carakeluar_nama, is_meninggal |
| hak_kelas, naik_kelas | bpjs_t.klsrawat via pasienadmisi_t.bpjs_id; naik_kelas = kelas_ranap_id IN (1,2,3) AND kelas_ranap_id < hak_kelas |
| ada_sep | ada bpjs_t aktif (is_deleted = false) untuk pendaftaran (bpjs_t.pendaftaran_id) |
| diag_kode, diag_nama, diag_sumber | Berurutan: (koreksi) koreksidiagnosa_t kelompokdiagnosa_id = 2 → diagnosa_m; (resume, khusus rawat inap) resumemedisri_t.diag_utama JSON kode/nama; (morbiditas) pasienmorbiditas_t kelompokdiagnosa_id = 2, JSON diagnosa_pasien kode/nama atau text. Baris terbaru menang. kasusdiagnosa dan pasienmorbiditas_t.diagnosa_id tidak dipakai |
| status_periksa | pendaftaran_t.status_periksa; '4' = Pulang (dasar "pulang rawat jalan & IGD", menurut tgl_pendaftaran) |
| pasien_hash | SHA-256 (pendaftaran_t.pasien_id + APP_KEY), untuk COUNT(DISTINCT) pasien. Bila APP_KEY diganti, jalankan ulang `--full` |
| total_tindakan, total_obat, total | sama dengan rumus di brief v1 (is_deleted = false) |
| rincian (json) | total per groupinacbg_m.groupinacbg_nama (seperti snapshot v1) |
| status_tier, persen_batas | hitung dengan BpjsStatus + bpjs_tier_settings yang sudah ada (khusus rawat inap) |
| synced_at | waktu sync |
Index: tgl_pendaftaran, tgl_admisi, tgl_pulang, carabayar_id, instalasi_id, ruangan_ranap_id.

### Tabel `simrs_item_harian` (untuk top tindakan/obat)
Unique (tanggal, carabayar_id, instalasi_id, jenis, item_id); kolom item_nama, groupinacbg_nama, qty, nilai.
- Tindakan: tindakanpelayanan_t (is_deleted = false), tanggal = tgl_tindakan::date, item = daftartindakan_m.daftartindakan_nama, qty = qty_tindakan, nilai = tarif_tindakan.
- Obat: obatalkespasien_t (is_deleted = false), tanggal = tglpelayanan::date, item = obatalkes_m.obatalkes_nama, qty = qty_oa, nilai = hargajual_oa.
- carabayar_id dan instalasi_id diambil dari pendaftaran_t pemiliknya.

### Tabel `simrs_pembayaran` (dasar penagihan, 1 baris per pembayaran kasir, TANPA nama/no RM)
Sumber pembayaranpelayanan_t, hanya is_deleted = false, jendela tgl_pembayaran >= awal bulan lalu (`--full`: sejak 2026-11-01).
Baris yang dibatalkan di SIMRS dihapus juga di lokal. Cocok dengan menu Kasir > Informasi Pasien Sudah Bayar.
- instalasi_akhir: 'Rawat Inap' bila pendaftaran punya pasienadmisi_id; 'Farmasi' bila pendaftaran_id null; selain itu instalasi pendaftaran.
  instalasi_akhir_id (3 = Rawat Inap, null = Farmasi) dipakai untuk filter instalasi.
- Transaksi = COUNT(DISTINCT pendaftaran_id) + pembayaran tanpa pendaftaran. Nilai = total_biayatindakan + total_biayaoa - total_discount.
  Dijamin = total_subsidiasuransi. Diskon per item umum belum termasuk.

## Halaman: tab (lazy load per tab, pola section() yang sudah ada)

1. **Ringkasan**
   - Utama: Tagihan kasir (transaksi beserta jumlah nomor pembayaran, nilai tagihan, dijamin penjamin) menurut tgl_pembayaran; batang per cara bayar dan per instalasi_akhir.
   - Pelayanan, KPI: Kunjungan (bukan batal), Pasien masuk rawat inap, Pasien pulang rawat inap, Sedang dirawat (sekarang),
     Rata-rata lama rawat (pasien pulang), Total tagihan pasien pulang, Rata-rata tagihan per pasien pulang,
     Meninggal, BOR periode (hari rawat ÷ (jumlah tempat tidur × jumlah hari); tempat tidur = kamartempattidur_m aktif dan tidak dihapus, disinkron sebagai angka).
   - Grafik garis: kunjungan per hari per instalasi.
   - Grafik batang berdampingan: masuk vs pulang rawat inap per hari.
   - Grafik garis: jumlah pasien dirawat per hari (sensus, dihitung dari tgl_admisi/tgl_pulang).

2. **Pasien Pulang**
   - KPI: total kunjungan pulang = pendaftaran unik dari gabungan pulang RJ/IGD (status_periksa '4') dan pulang rawat inap (tgl_pulang). Batang per instalasi.
   - Sisanya khusus rawat inap dengan tgl_pulang dalam periode:
   - Batang: pasien pulang per ruangan. Batang: per kelas. Batang horizontal: per DPJP (top 10).
   - Donut: cara keluar (Dipulangkan, Dirujuk, Meninggal, PAPS, Melarikan diri, ...).
   - Histogram tagihan (bucket: <2 jt, 2–5, 5–10, 10–20, >20 jt) dan status tier saat pulang (hijau/kuning/merah/abu).
   - Top 10 diagnosa utama (kode, nama, jumlah, rata-rata tagihan, rata-rata lama rawat).
   - Tabel daftar pasien pulang: tanggal pulang, ruangan, kelas, DPJP, diagnosa, lama rawat, tagihan, status (tanpa nama; tampilkan pendaftaran_id saja).

3. **Biaya**
   - Batang horizontal: tagihan per kelompok INA-CBG (nilai dan %).
   - Per kelas: median, P75, P90 tagihan pasien pulang (bisa dipakai menilai tier).
   - Tren: rata-rata tagihan per pasien pulang per minggu.
   - Top 10 tindakan dan top 10 obat/alkes berdasarkan nilai (dari simrs_item_harian).

4. **Rawat Jalan & IGD**
   - KPI: kunjungan RJ, kunjungan IGD, median tagihan per kunjungan.
   - Batang: kunjungan per poli. Garis: kunjungan per hari. Tabel: per poli dengan median dan P90 tagihan.
   - Persen IGD yang lanjut dirawat inap (ada pasienadmisi_id).

5. **Monitoring Tier** (fitur yang sudah ada: pasien sedang dirawat vs tier, tanpa perubahan logika)

6. **Kelengkapan Data Klaim** (hanya BPJS, pasien pulang dalam periode; kecuali daftar pembayaran kasir)
   - Jumlah dan daftar (pendaftaran_id, ruangan, tgl pulang): tanpa diagnosa, tanpa SEP, naik kelas.
   - Pasien dirawat lebih dari 30 hari yang belum pulang.
   - Belum ada pembayaran kasir: kunjungan tanpa admisi (tgl_pendaftaran) dan rawat inap pulang (tgl_pulang) tanpa baris di simrs_pembayaran. Mengikuti filter penjamin global; ada kolom cara bayar.

## Tampilan
- Gunakan library grafik yang sudah ada di repo. Kalau belum ada, pakai Chart.js versi stabil yang DISIMPAN LOKAL di public/vendor
  (jaringan RS bisa memblokir CDN). Jangan tambah build step npm baru.
- Warna konsisten: hijau #16a34a, kuning #eab308, merah #dc2626, abu #9ca3af untuk status; satu palet tetap untuk instalasi.
- Format Rupiah (Rp 1.234.567, singkat "Rp 4,6 jt" di kartu), tanggal Indonesia, label Bahasa Indonesia.
- Setiap grafik punya judul, keterangan sumber singkat, dan keadaan kosong ("Tidak ada data untuk filter ini").
- Responsif (dibuka manajemen dari tablet/HP). Tampilkan "Data per <synced_at terakhir>" dan peringatan bila lebih dari 30 menit.
- Tombol unduh CSV untuk tabel (pakai pola export yang ada, kalau ada).

## Selesai bila
- Test: agregasi KPI (masuk/pulang/sensus/ALOS) dengan data tiruan, filter penjamin & periode, akses 403/200.
- Tidak ada query ke SIMRS saat halaman dibuka (semua dari tabel lokal).
- Daftar perintah untuk saya: migrate (lewat deploy), sync pertama `simrs:sync-kunjungan --full`.
