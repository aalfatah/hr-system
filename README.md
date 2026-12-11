# e-SPL — Sistem Surat Perintah Lembur Digital

![Laravel](https://img.shields.io/badge/Laravel-11-FF2D20?style=flat-square&logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)
![Rust](https://img.shields.io/badge/Rust-Axum%200.7-000000?style=flat-square&logo=rust&logoColor=white)
![PostgreSQL](https://img.shields.io/badge/Database-PostgreSQL%20%2F%20SQLite-4169E1?style=flat-square&logo=postgresql&logoColor=white)

Sistem **Surat Perintah Lembur (e-SPL)** berbasis arsitektur **Hybrid Monorepo** untuk digitalisasi pengajuan, persetujuan berjenjang per departemen, perhitungan jam & indeks lembur presisi tinggi, verifikasi HR, pencetakan PDF resmi (`KGI-FO-HR-0001`), serta ekspor laporan Excel periode *cut-off*.

---

## Arsitektur Sistem

Sistem memisahkan tanggung jawab **Web Portal & Workflow** (`espl-web/`) dan **Calculation & Export Engine** (`espl-engine/`):

```mermaid
flowchart LR
    User[Browser / Pengguna] --> Web[espl-web: Laravel 11]
    Web -->|Auth, RBAC, Approval, PDF DomPDF| DB[(PostgreSQL / SQLite)]
    Web -->|HTTP + X-Internal-Secret| Rust[espl-engine: Rust Axum]
    Rust -->|chrono-tz Asia/Jakarta + rust_decimal| Calc[Kalkulasi Lembur & Indeks]
    Rust -->|rust_xlsxwriter| Xlsx[Laporan .xlsx Cut-off 16-15]
    Rust -.->|Read-Only PostgreSQL| DB
```

| Komponen | Direktori | Teknologi Utama | Tanggung Jawab |
| :--- | :--- | :--- | :--- |
| **Web Portal & Workflow** | `espl-web/` | Laravel 11, PHP 8.2+, Blade, Bootstrap 5, DomPDF, BaconQrCode | Autentikasi, isolasi departemen & RBAC, form e-SPL, multi-stage approval, audit log, cetak PDF + QR, manajemen shift & branding logo |
| **Calculation & Export Engine** | `espl-engine/` | Rust, Axum `0.7`, `chrono-tz` (`Asia/Jakarta`), `rust_decimal`, `rust_xlsxwriter`, `sqlx` | Perhitungan jam bersih/potongan istirahat bertingkat/indeks lembur (`1.5x`–`4x`), validasi kuota & bentrok jam, serta generasi binary `.xlsx` |

---

## Fitur Utama

- **Isolasi Departemen & Granular RBAC**:
  - Role `super_admin` (lintas departemen, manajemen user, departemen, hak akses checkbox granular, dan kustomisasi logo Navbar/Login/Kop PDF).
  - Role `admin_dept`, `manager`, dan `hr_verifier` dengan kebijakan ketat pada `SplRequestPolicy`.
- **Perhitungan Lembur Presisi (`Asia/Jakarta`)**:
  - Mendukung hari kerja (`REGULAR`), akhir pekan/libur nasional (`HOLIDAY`), lembur lintas tengah malam (*cross-midnight*), potongan istirahat bertingkat, pembulatan 0.5 jam, dan pratinjau real-time via Rust Engine.
  - Pencegahan otomatis bentrok jam lembur pada tanggal & karyawan yang sama.
- **Alur Approval Dinamis & Opsional per Departemen**:
  - Pemilihan pejabat *Diperintahkan Oleh* (1–2) dan *Disetujui Oleh* (1–2) yang terfilter ketat dari departemen terkait.
  - Audit trail lengkap (`spl_approval_logs`) beserta catatan wajib saat *Reject* dan penguncian permanen pada status `VERIFIED_HR`.
- **Cetak PDF Resmi & Verifikasi Digital**:
  - Template A4 (`KGI-FO-HR-0001`) dengan kop dinamis, kolom NIK, kolom paraf/persetujuan karyawan, blok tanda tangan dinamis, dan QR Code token tanda tangan digital.
- **Verifikasi HR & Export Excel**:
  - Input jam realisasi oleh Verifikator HR, hitung ulang otomatis via Rust, dan ekspor `.xlsx` rapi sesuai filter cut-off (16–15), departemen, status, dan pencarian.
- **Manajemen Jadwal Shift**:
  - Input manual dan impor CSV jadwal shift karyawan per departemen.

---

## Struktur Direktori

```text
.
├── espl-web/                 # Aplikasi Web Laravel 11
│   ├── app/                  # Controllers, Models, Policies, Services, Enums
│   ├── database/             # Migrations & Seeders
│   ├── resources/views/      # Blade UI & Template PDF (spl-print.blade.php)
│   └── tests/                # PHPUnit Feature & Unit Tests
├── espl-engine/              # Microservice Internal Rust (Axum)
│   ├── src/                  # overtime.rs, export.rs, handlers.rs, middleware.rs
│   └── tests/                # Golden Tests (golden_tests.rs)
├── docs/
│   └── TEST_CASES.json       # Golden test scenarios untuk verifikasi rumus Rust
└── .github/workflows/ci.yml  # GitHub Actions CI
```

---

## Panduan Instalasi & Menjalankan Lokal

### Prasyarat
- **PHP >= 8.2** & **Composer**
- **Rust & Cargo** (stable toolchain)
- **PostgreSQL** (produksi/penuh) atau **SQLite** (pengembangan lokal cepat)

### 1. Jalankan `espl-engine` (Rust Service)

```bash
cd espl-engine
cp .env.example .env
# Sesuaikan INTERNAL_API_SECRET dan DATABASE_URL (jika memakai PostgreSQL)
cargo run
```
Secara default engine berjalan di `http://127.0.0.1:8081`.

### 2. Jalankan `espl-web` (Laravel Portal)

```bash
cd espl-web
cp .env.example .env
composer install
php artisan key:generate
# Sesuaikan RUST_ENGINE_URL dan INTERNAL_API_SECRET agar sama dengan espl-engine/.env
php artisan migrate --seed
php artisan serve
```
Akses aplikasi di `http://127.0.0.1:8000`.

---

## Menjalankan Automated Tests

### Rust Engine (`espl-engine`)
```bash
cd espl-engine
cargo test
```

### Laravel Web (`espl-web`)
```bash
cd espl-web
php vendor/phpunit/phpunit/phpunit --testdox
```

---

## Endpoint Internal Rust Engine (`X-Internal-Secret`)

| Method | Endpoint | Fungsi |
| :--- | :--- | :--- |
| `GET` | `/internal/health` | Pemeriksaan status layanan & zona waktu |
| `POST` | `/internal/calculate` | Kalkulasi jam lembur, potongan istirahat, indeks, dan validasi bentrok |
| `POST` | `/internal/export` | Ekspor `.xlsx` langsung dari PostgreSQL (read-only) |
| `POST` | `/internal/export-rows` | Ekspor `.xlsx` dari payload baris pre-fetched |