<?php

return [
    'schema_version' => '1.0',

    // Integrasi Pluto Marketplace: alamat Marketplace (mis. https://market.pluto-edukasi.com).
    // Kosongkan untuk memakai alur pengajuan internal Studio (tanpa Marketplace).
    'marketplace_url' => rtrim((string) env('PLUTO_MARKETPLACE_URL', ''), '/'),

    // Panel "Akun demo" di halaman masuk (pilih peran → email & sandi terisi otomatis).
    // Matikan (false) setelah masa uji coba selesai.
    'demo_login' => (bool) env('PLUTO_DEMO_LOGIN', false),
    'demo_password' => env('PLUTO_DEMO_PASSWORD', 'PlutoDemo2026'),
    'demo_domains' => ['pluto-demo.id', 'sdnharapan.sch.id', 'sdcendekia.sch.id', 'sdntunas.sch.id'],
    'minimum_player_version' => '1.0',
    'storage_disk' => env('PLUTO_DISK', 'local'),

    // Batas unggah per berkas (MB) per jenis
    'upload_max_mb' => [
        'image' => (int) env('PLUTO_MAX_IMAGE_MB', 10),
        'audio' => (int) env('PLUTO_MAX_AUDIO_MB', 30),
        'video' => (int) env('PLUTO_MAX_VIDEO_MB', 500),
        'document' => (int) env('PLUTO_MAX_DOC_MB', 20),
    ],
    'video_max_seconds' => 15 * 60,
    'package_max_mb' => (int) env('PLUTO_PACKAGE_MAX_MB', 1024),
    'package_max_files' => 2000,

    'allowed_mimes' => [
        'image' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif'],
        'audio' => ['audio/mpeg', 'audio/mp3', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/webm', 'audio/mp4', 'audio/aac', 'audio/x-m4a'],
        'video' => ['video/mp4', 'video/webm', 'video/ogg'],
        'document' => ['application/pdf', 'text/plain', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
    ],
    'allowed_ext' => [
        'image' => ['png', 'jpg', 'jpeg', 'webp', 'gif'],
        'audio' => ['mp3', 'ogg', 'wav', 'webm', 'm4a', 'aac'],
        'video' => ['mp4', 'webm', 'ogv'],
        'document' => ['pdf', 'txt', 'docx'],
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', 'anthropic'),
        'anthropic_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('AI_MODEL', 'claude-opus-5-5'),
        'max_source_chars' => (int) env('AI_MAX_SOURCE_CHARS', 120000),
        'user_daily_quota' => (int) env('AI_USER_DAILY_QUOTA', 30),
        // perkiraan harga per 1 juta token (USD) untuk catatan biaya
        'price_in' => (float) env('AI_PRICE_IN', 4.0),
        'price_out' => (float) env('AI_PRICE_OUT', 20.0),
    ],

    'subjects' => ['Matematika', 'Bahasa Indonesia', 'IPAS', 'Pendidikan Pancasila', 'Pendidikan Agama', 'Seni Budaya', 'PJOK', 'Bahasa Inggris', 'Muatan Lokal'],
];
