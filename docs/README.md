# Dokumentasi Resmi — SynchTech Solution Accounting (Laravel 13 Edition)

Folder ini menyimpan paket dokumentasi standar industri perangkat lunak untuk proyek **SynchTech Solution Accounting**, dipisahkan berdasarkan jenis dokumen agar mudah dibaca, diaudit, dan diperbarui per versi.

## Indeks Master Dokumentasi

| Kode | Judul Dokumen | Versi Aktif | File | Acuan Standar | Target Pembaca |
| :--- | :--- | :---: | :--- | :--- | :--- |
| `DOC-01` | Entity Relationship Diagram (ERD) Lengkap | `v1.1` | [ERD-SynchTech-Accounting-v1.1.pdf](ERD-SynchTech-Accounting-v1.1.pdf) *(8 hal. A4 Landscape)* | Crow's Foot / UML Data Model | Developer, DBA, Owner |
| `DOC-02` | Audit, Koreksi & Perbandingan ERD vs Accurate 5 | `v1.1` | [Audit-Koreksi-dan-Perbandingan-ERD-SynchTech-v1.1.pdf](Audit-Koreksi-dan-Perbandingan-ERD-SynchTech-v1.1.pdf) *(3 hal. A4 Portrait)* | Database Audit Report | Owner, Manager, Developer |
| `DOC-03` | Software Architecture Document (SAD) — MVC & Sistem | `v1.0` | [SAD-Arsitektur-MVC-dan-Sistem-SynchTech-v1.0.pdf](SAD-Arsitektur-MVC-dan-Sistem-SynchTech-v1.0.pdf) *(4 hal. A4 Portrait)* | arc42 / C4 Model | Developer, Architect, SPV |
| `DOC-04` | Software Requirements & Accounting Specification (SRS) | `v1.0` | [SRS-Spesifikasi-Fitur-dan-Aturan-Akuntansi-SynchTech-v1.0.pdf](SRS-Spesifikasi-Fitur-dan-Aturan-Akuntansi-SynchTech-v1.0.pdf) *(4 hal. A4 Portrait)* | IEEE 830 / SAK EMKM | Owner, Manager, Admin, Akuntan |
| `DOC-05` | QA, Audit MVC & Verifikasi Pengujian Otomatis | `v1.1` | [QA-Laporan-Audit-MVC-dan-Verifikasi-Pengujian-SynchTech-v1.1.pdf](QA-Laporan-Audit-MVC-dan-Verifikasi-Pengujian-SynchTech-v1.1.pdf) *(3 hal. A4 Portrait)* | IEEE 829 / Test Summary Report | Owner, QA, Manager, Developer |

## Arsip Baseline Historis

Dokumen versi sebelumnya tetap disimpan sebagai pembanding jejak perubahan:
- [ERD-SynchTech-Accounting-v1.0.pdf](ERD-SynchTech-Accounting-v1.0.pdf) *(baseline 35 tabel bisnis & 27 akun COA)*
- [Audit-Koreksi-dan-Perbandingan-ERD-SynchTech-v1.0.pdf](Audit-Koreksi-dan-Perbandingan-ERD-SynchTech-v1.0.pdf) *(baseline 6 temuan koreksi)*
- [QA-Laporan-Audit-MVC-dan-Verifikasi-Pengujian-SynchTech-v1.0.pdf](QA-Laporan-Audit-MVC-dan-Verifikasi-Pengujian-SynchTech-v1.0.pdf) *(baseline audit kode 7 temuan & 33/33 PHPUnit)*

## Aturan Penomoran Versi

- **`v1.0`** — Rilis baseline pertama sebuah dokumen.
- **`v1.1`, `v1.2`, dst.** — Penambahan/pengurangan minor tabel, kolom, fitur, atau perbaikan audit tanpa merombak arsitektur inti.
- **`v2.0`** — Perubahan arsitektur besar atau perubahan alur bisnis utama.
