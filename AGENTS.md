# SynchTech Solution Accounting — Laravel Edition (AGENTS.md)

Panduan arsitektur, aturan domain, dan konvensi pengembangan untuk **SynchTech Solution Accounting v2.0 (Laravel Edition)**.

## Stack Utama
- **Backend**: PHP 8.3 + Laravel 13 (Modular Monolith OOP Services)
- **Frontend**: **Murni Blade + Tailwind CSS v4 + Alpine.js** (tanpa Livewire, tanpa React)
- **Database**: MySQL / MariaDB (Laragon / XAMPP, lihat `.env.example`) + SQLite lokal opsional & SQLite `:memory:` untuk PHPUnit / Self-Test
- **QR & PDF**: `chillerlan/php-qrcode` v6 (SVG & PNG base64 in-memory) + `barryvdh/laravel-dompdf` v3

## Aturan Keras Domain
1. **Double-Entry Seimbang**: Seluruh jurnal dibuat melalui `AccountingLedgerService::createBalancedJournal()` dan dihitung dengan `App\Support\Money` (`bcmath`, skala 2, `ROUND_HALF_UP`). Wajib `SUM(debit) == SUM(credit) > 0`.
2. **Append-Only Immutable**: `AuditLog`, `StockMovement`, dan `TicketStatusHistory` menggunakan trait `HasAppendOnlySync` — dilarang update kolom bisnis maupun delete (hanya `sync_status` & `synced_at`).
3. **ID Terkunci & QR Otomatis**: Semua nomor dokumen dan kode entitas (`PC-SRV-...`, `PC-INV-...`, `PC-PB-...`, `DEV-...`, `PART-...`, `WAR-...`) digenerate via `DocumentCodeGenerator` dan ditampilkan `readonly` beserta mini QR SVG.
4. **RBAC & `AUDIT_PRELAUNCH`**:
   - Hak akses terpusat di `App\Services\RbacPolicy` + middleware `role:...`.
   - `AUDIT_PRELAUNCH=true` di `.env` hanya untuk pengujian pra-peluncuran (Admin setara SPV + toolbar ganti role cepat). **WAJIB `false` saat produksi.**
5. **Dual-AI Tersanitasi**: Seluruh prompt ke Gemini Cloud wajib melewati `PIISanitizer::sanitize()` sebelum dikirim & di-cache di `ai_response_caches`.
6. **Sinkronisasi 2-Arah**: Endpoint `/api/sync/*` dilindungi header `X-Sync-Secret` (`VerifySyncSecret`) dengan urutan 31 tabel parent-before-child.

## Berpindah ke MySQL / MariaDB (Laragon / XAMPP)
1. Nyalakan MySQL/MariaDB di Laragon/XAMPP.
2. Buat database `synchtech_accounting` (`utf8mb4_unicode_ci`).
3. Edit `.env`: aktifkan blok `DB_CONNECTION=mysql` dan komentari `DB_CONNECTION=sqlite`.
4. Jalankan `php artisan migrate:fresh --seed`.

## Perintah Harian
- **Build aset frontend**: `npm run build`
- **Jalankan test**: `php artisan test` (mencakup Fase 1, Fase 2 + 12 skenario Self-Test, dan Fase 3 E2E HTTP/PDF)
- **Jalankan server LAN**: `run.bat` (port `8001`, tidak bentrok dengan referensi FastAPI di port `8000`)
