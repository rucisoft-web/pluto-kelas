<?php

return [
    // Panel "Coba sebagai…" di halaman masuk. Matikan (false) setelah masa uji coba selesai.
    'demo_login' => (bool) env('PLUTO_DEMO_LOGIN', false),
    'demo_password' => env('PLUTO_DEMO_PASSWORD', 'PlutoDemo2026'),
    'demo_domains' => ['pluto-demo.id', 'sdnharapan.sch.id', 'smpcahaya.sch.id', 'smabintang.sch.id', 'smkkarya.sch.id'],

    // Alamat aplikasi Pluto lain (untuk tautan dan petunjuk)
    'studio_url' => env('PLUTO_STUDIO_URL', 'https://studio.pluto-edukasi.com'),
    'player_url' => env('PLUTO_PLAYER_URL', 'https://studio.pluto-edukasi.com/player'),
    'marketplace_url' => env('PLUTO_MARKETPLACE_URL', 'https://market.pluto-edukasi.com'),

    // Versi skema sinkronisasi yang diterima server
    'sync_schema_versions' => ['1.0'],
    // Batas jumlah event per batch sinkronisasi (IMP-05)
    'sync_max_events' => (int) env('KELAS_SYNC_MAX_EVENTS', 500),
    // Selisih jam perangkat dan server yang dianggap mencurigakan (menit)
    'clock_tolerance_minutes' => (int) env('KELAS_CLOCK_TOLERANCE', 5),

    // Masa berlaku izin offline guru di IFP (hari) dan masa berlaku token perangkat
    'offline_permit_days' => (int) env('KELAS_OFFLINE_PERMIT_DAYS', 14),
    // Retensi lokal hasil anotasi di IFP (hari) dan ukuran maksimum per anotasi (KB)
    'annotation_retention_days' => (int) env('KELAS_ANNOTATION_RETENTION_DAYS', 30),
    'annotation_max_kb' => (int) env('KELAS_ANNOTATION_MAX_KB', 800),

    // Ukuran maksimum paket .pluto yang diunggah ke Pustaka Media (MB)
    'package_max_mb' => (int) env('KELAS_PACKAGE_MAX_MB', 512),

    // Laporan: IFP dianggap "tertinggal" bila tidak sinkron selama N jam
    'device_stale_hours' => (int) env('KELAS_DEVICE_STALE_HOURS', 48),
];
