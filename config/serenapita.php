<?php

return [
    // Koneksi SIMRS. Driver "fake" memakai data contoh lokal sampai API SIMRS asli siap.
    'simrs' => [
        'driver' => env('SIMRS_DRIVER', 'fake'),          // fake | http
        'base_url' => env('SIMRS_BASE_URL', ''),
        'token' => env('SIMRS_TOKEN', ''),
        'webhook_secret' => env('SIMRS_WEBHOOK_SECRET', ''),
        'timeout' => (int) env('SIMRS_TIMEOUT', 15),
    ],

    // Database SIMRS Khanza untuk Dasbor manajemen (hanya dibaca).
    // Sebaiknya memakai user MySQL khusus dengan hak SELECT saja, atau server replika.
    'khanza' => [
        'host' => env('KHANZA_DB_HOST', ''),
        'port' => env('KHANZA_DB_PORT', '3306'),
        'database' => env('KHANZA_DB_DATABASE', ''),
        'username' => env('KHANZA_DB_USERNAME', ''),
        'password' => env('KHANZA_DB_PASSWORD', ''),
        'charset' => env('KHANZA_DB_CHARSET', 'utf8mb4'),
        'poli_igd' => env('KHANZA_POLI_IGD', 'IGDK'),       // kode poli IGD di tabel poliklinik
        'cache_minutes' => (int) env('KHANZA_CACHE_MINUTES', 10),
        'query_timeout' => (int) env('KHANZA_QUERY_TIMEOUT', 30), // detik per query
    ],

    // Tab Stok Obat. Status dihitung saat simrs:sync-stok, jadi perubahan ambang berlaku setelah sync berikutnya.
    'stok' => [
        'kritis_hari' => 7,       // sisa hari di bawah ini = Kritis; juga syarat stok tersedia Gudang untuk "bisa mutasi"
        'waspada_hari' => 14,     // sisa hari di bawah ini = Waspada
        'pemakaian_hari' => 30,   // jendela rata-rata pemakaian
        'saran_hari' => 30,       // saran jumlah menutup kebutuhan sekian hari
        'ruangan_central' => 9,   // ruangan_id SIMRS: FARMASI CENTRAL
        'ruangan_gudang' => 25,   // ruangan_id SIMRS: GUDANG FARMASI
    ],

    // Interval polling live chat dalam milidetik.
    'livechat' => [
        'visitor_poll_ms' => (int) env('LIVECHAT_VISITOR_POLL_MS', 2500),
        'agent_poll_ms' => (int) env('LIVECHAT_AGENT_POLL_MS', 2000),
    ],
];
