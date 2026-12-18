<?php

/*
 * Dasbor Pelayanan (admin/bpjs/pelayanan).
 * 'tabs': tab yang tampil di menu, urut sesuai daftar. Tab lain (pulang, biaya, rajal, tier, klaim, ringkasan lama)
 * hanya disembunyikan: kode, route, dan query-nya tetap ada. Tambahkan kuncinya di sini untuk menampilkannya lagi.
 * 'penjamin_default': penjamin bila filter tidak dipilih (Ringkasan Pasien menghitung semua penjamin).
 */
return [
    'tabs' => [
        'pasien' => 'Ringkasan Pasien',
        'stok' => 'Ringkasan Obat',
    ],
    'penjamin_default' => 'semua',
    'monitor' => [
        'refresh_detik' => 300,
        'rotasi_detik' => 60,
    ],
];
