# Brief v3: Tab Stok Obat & Alkes (lanjutan Dasbor Pelayanan)

Aturan kerja sama dengan docs/DASHBOARD_BPJS_BRIEF.md (ikuti pola repo, SIMRS hanya SELECT, jangan query SIMRS
saat development, jangan baca .env, hemat token). Semua tabel/kolom di bawah sudah diverifikasi di SIMRS.

## Tujuan
Farmasi dan manajemen melihat obat/alkes yang habis atau segera habis di Gudang Farmasi dan Farmasi Central,
berapa hari stok masih cukup, dan batch yang mendekati kedaluwarsa.

## Rumus stok (WAJIB persis seperti layar info stok SIMRS, view infostokobatalkes_v)
- Stok saat ini per (ruangan_id, obatalkes_id) = `SUM(COALESCE(qtystok_in,0) - COALESCE(qtystok_out,0))` dari `stokobatalkes_t`
  **TANPA filter is_deleted / is_active.** Batch induk ditandai is_active = false setelah dipakai; kalau disaring,
  saldo jadi minus (sudah dibuktikan: dengan rumus ini 0 saldo minus, dengan filter 385 minus).
- JANGAN pakai `stokobatalkes_r.qty_sisa`: tabel rekap itu usang (terakhir berubah 7 Des, Gudang tidak pernah).
- Pemakaian 30 hari = `SUM(qtystok_out)` dengan `tglstok_out >= now() - interval '30 days'` (tanpa filter juga).
  Ini mencakup resep pasien (Farmasi Central) dan mutasi keluar (Gudang Farmasi).
- per_hari = pemakaian_30hari / 30; sisa_hari = stok / per_hari.
- Batas minimal stok di master (obatalkes_m.minimalstok) hanya terisi 3 dari 1.722 obat: tampilkan bila ada, tapi status
  TIDAK bergantung padanya.

Status per item:
| Status | Syarat |
|---|---|
| Habis | stok <= 0 dan ada pemakaian 30 hari |
| Kritis | sisa_hari < 7 |
| Waspada | 7 <= sisa_hari < 14 |
| Aman | sisa_hari >= 14 |
| Tidak bergerak | tidak ada pemakaian 30 hari (stok > 0) |
Ambang 7 dan 14 hari disimpan di config agar mudah diubah.

## Sumber nama
- Ruangan: ruangan_m.ruangan_nama (penyimpan stok aktif: 9 FARMASI CENTRAL, 25 GUDANG FARMASI, 14 LABORATORIUM, 6 RADIOLOGI).
- Obat: obatalkes_m.obatalkes_kode, obatalkes_nama, minimalstok, is_formularium, is_highalert, is_narcotic; jenis via
  obatalkes_m.jenisobatalkes_id → jenisobatalkes_m.jenisobatalkes_nama; satuan via obatalkes_m.satuankecil_id →
  satuanunit_m.satuanunit_nama. Abaikan obat yang obatalkes_m.is_deleted = true.

## Kedaluwarsa
Saldo per batch = `SUM(qtystok_in - qtystok_out)` dikelompokkan per (ruangan_id, obatalkes_id, nobatch, tglkadaluarsa),
tanpa filter is_deleted/is_active, hanya yang saldo > 0 dan tglkadaluarsa terisi.
Kelompok: sudah lewat, < 30 hari, 30–90 hari. (Rumus batch ini belum dicocokkan ke layar SIMRS: tampilkan catatan
"perkiraan, cek di kartu stok" di bawah tabel.)

## Sync & tabel lokal (pola command yang sudah ada, SyncLog, prepare() read-only)
Command `simrs:sync-stok` tiap 15 menit (withoutOverlapping). Agregasi di SQL (GROUP BY), satu transaksi, ganti isi penuh.
- `simrs_stok`: ruangan_id, ruangan_nama, obatalkes_id, kode, nama, jenis, satuan, stok, pakai_30hari, per_hari,
  sisa_hari, status, minimalstok, is_highalert, is_narcotic, synced_at. Unique (ruangan_id, obatalkes_id).
- `simrs_stok_batch`: ruangan_id, obatalkes_id, nama, nobatch, tglkadaluarsa, sisa, synced_at.

## Tampilan: tab baru "Stok Obat" di /admin/bpjs
- Filter global periode/penjamin/instalasi/kelas/DPJP DISEMBUNYIKAN di tab ini. Filter khusus tab: Ruangan
  (Farmasi Central default, Gudang Farmasi, Semua), Jenis, Status, kotak cari nama/kode, centang "high alert saja".
- KPI: Habis, Kritis (<7 hari), Waspada (7–14), Batch sudah kedaluwarsa, Kedaluwarsa < 30 hari.
- Grafik: batang bertumpuk status per ruangan; batang horizontal top 10 pemakaian 30 hari.
- Tabel utama (default urut sisa_hari terkecil): kode, nama, jenis, stok + satuan, pemakaian/hari, sisa hari (badge warna),
  **stok di Gudang Farmasi untuk obat yang sama** (kalau Farmasi Central kritis tapi gudang ada → tandai "bisa mutasi";
  kalau keduanya rendah → tandai "perlu pengadaan"), saran jumlah = max(0, per_hari × 30 − stok total) dengan label "saran kasar".
- Tabel kedaluwarsa: obat, ruangan, nobatch, tgl kedaluwarsa, sisa, kelompok.
- Unduh CSV untuk kedua tabel. "Data per <MAX(synced_at)>", peringatan bila > 30 menit.

## Akses
Modul baru `stok` di Modules.php (menu + hak akses otomatis). Role "Dashboard BPJS" mendapat `stok` juga (seeder update).
Role baru "Dashboard Stok" (hanya modul stok) untuk petugas farmasi: kalau hanya punya `stok`, /admin/bpjs langsung membuka
tab Stok Obat dan tab lain tidak ditampilkan.

## Selesai bila
- Test: rumus stok tanpa filter (kasus batch induk is_active=false tidak membuat minus), status per ambang, sisa_hari dengan
  pemakaian 0, saran jumlah, akses role stok-saja.
- Tidak ada query ke SIMRS saat halaman dibuka.
- Daftar perintah untuk saya (seeder update role, sync pertama).
