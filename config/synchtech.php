<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Node Identity & Hybrid Active-Standby Sync
    |--------------------------------------------------------------------------
    */
    'node_origin' => strtoupper((string) env('NODE_ORIGIN', 'PC')),
    'node_prefix' => strtoupper((string) env('NODE_PREFIX', 'PC')),

    /*
    |--------------------------------------------------------------------------
    | Mode Audit Pra-Peluncuran
    |--------------------------------------------------------------------------
    | WAJIB false saat produksi! Ketika true, Admin/Kasir diperlakukan setara
    | SPV dan toolbar ganti role cepat aktif di bagian atas layar.
    */
    'audit_prelaunch' => (bool) env('AUDIT_PRELAUNCH', false),

    /*
    |--------------------------------------------------------------------------
    | Sinkronisasi 2-Arah (PC Server <-> Mini Gateway)
    |--------------------------------------------------------------------------
    */
    'sync_shared_secret' => env('SYNC_SHARED_SECRET', 'CHANGE_ME_INTERNAL_SYNC_SECRET'),
    'pc_api_url' => env('PC_API_URL', 'http://192.168.18.3:8001'),
    'gw_api_url' => env('GW_API_URL', 'http://127.0.0.1:8001'),
    'sync_interval_seconds' => (int) env('SYNC_INTERVAL_SECONDS', 15),

    /*
    |--------------------------------------------------------------------------
    | Dual-AI Hybrid (Ollama Lokal & Google Gemini Tersanitasi)
    |--------------------------------------------------------------------------
    */
    'ollama_base_url' => env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'),
    'ollama_model' => env('OLLAMA_MODEL', 'qwen2.5:3b-instruct-q4_K_M'),
    'gemini_api_key' => env('GEMINI_API_KEY', ''),
    'gemini_model' => env('GEMINI_MODEL', 'gemini-2.5-flash-lite'),

    /*
    |--------------------------------------------------------------------------
    | Bot Telegram & Scheduler Tutup Buku Harian
    |--------------------------------------------------------------------------
    */
    'telegram_bot_token' => env('TELEGRAM_BOT_TOKEN', ''),
    'telegram_owner_chat_id' => env('TELEGRAM_OWNER_CHAT_ID', ''),
    'daily_closing_hour' => (int) env('DAILY_CLOSING_HOUR', 21),

    /*
    |--------------------------------------------------------------------------
    | Public QR Tracking Portal
    |--------------------------------------------------------------------------
    */
    'public_tracking_base_url' => rtrim((string) env('PUBLIC_TRACKING_BASE_URL', 'http://localhost:8001/track'), '/'),
];
