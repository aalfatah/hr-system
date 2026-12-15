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


### Diagram Architecture

[![Architecture diagram of aalfatah/hr-system](https://gitdiagram.com/aalfatah/hr-system/diagram.png)](https://gitdiagram.com/aalfatah/hr-system?utm_source=readme&utm_medium=picture)

[![Architecture diagram](https://gitdiagram.com/diagram-badge.svg)](https://gitdiagram.com/aalfatah/hr-system?utm_source=readme&utm_medium=badge)

---

| Komponen | Direktori | Teknologi Utama | Tanggung Jawab |
| :--- | :--- | :--- | :--- |
| **Web Portal & Workflow** | `espl-web/` | Laravel 11, PHP 8.2+, Blade, Bootstrap 5, DomPDF, BaconQrCode | Autentikasi, isolasi departemen & RBAC, form e-SPL + pop-up approval, audit log, cetak PDF + QR, master karyawan & hari libur, jadwal shift, profil user, & branding logo |
| **Calculation & Export Engine** | `espl-engine/` | Rust, Axum `0.7`, `chrono-tz` (`Asia/Jakarta`), `rust_decimal`, `rust_xlsxwriter`, `sqlx` | Perhitungan jam bersih/potongan istirahat bertingkat/indeks lembur (`1.5x`–`4x`), validasi kuota & bentrok jam, serta generasi binary `.xlsx` |

---

## Fitur Utama

- **Isolasi Departemen & Granular RBAC**:
  - Role `super_admin` (tanpa departemen / global: manajemen user, departemen, hak akses checkbox granular, Master Karyawan Lembur, Master Hari Libur, dan kustomisasi logo Navbar/Login/Kop PDF).
  - Role `admin_dept`, `manager`, dan `hr_verifier` dengan kebijakan ketat pada `SplRequestPolicy`.
  - Menu **Profil & Ubah Password** (`/profile`) untuk seluruh pengguna aktif.
- **Perhitungan Lembur Presisi (`Asia/Jakarta`)**:
  - Mendukung hari kerja (`REGULAR`), akhir pekan/libur nasional (`HOLIDAY`), lembur lintas tengah malam (*cross-midnight*), potongan istirahat bertingkat, pembulatan 0.5 jam, dan pratinjau real-time via Rust Engine.
  - Pencegahan otomatis bentrok jam lembur pada tanggal & karyawan yang sama.
- **Alur Approval Dinamis via Pop-up Sebelum Submit**:
  - Pemilihan pejabat *Diperintahkan Oleh* (1–2) dan *Disetujui Oleh* (1–2) dari departemen terkait melalui modal pop-up saat klik **Simpan & Submit**.
  - Audit trail lengkap (`spl_approval_logs`) beserta catatan wajib saat *Reject* dan penguncian permanen pada status `VERIFIED_HR`.
- **Cetak PDF Resmi & Verifikasi Digital**:
  - Template A4 (`KGI-FO-HR-0001`) dengan kop dinamis, kolom `NIK` karyawan, label paraf persetujuan + `NIK` pada kolom TTD karyawan, blok tanda tangan dinamis, dan QR Code token tanda tangan digital.
- **Verifikasi HR & Export Excel**:
  - Input jam realisasi oleh Verifikator HR, hitung ulang otomatis via Rust, dan ekspor `.xlsx` rapi sesuai filter cut-off (16–15), departemen, status, dan pencarian (mendukung PostgreSQL via `/internal/export` maupun SQLite via `/internal/export-rows`).
- **Master Karyawan Lembur & Master Hari Libur (Khusus Super Admin)**:
  - **Master Karyawan** (`/employees`): CRUD data karyawan lembur (terhubung ke Departemen & Shift Default, bukan pembuatan akun login), filter departemen/shift/status, serta impor CSV.
  - **Master Hari Libur** (`/holidays`): CRUD tanggal libur nasional/cuti bersama/perusahaan, filter tahun/tipe, preset hari libur nasional (`2025`–`2027`), dan impor CSV.
- **Manajemen Jadwal Shift Standar Admin**:
  - Input manual dengan dropdown shift (terpisah secara default dari Shift Default Master Karyawan agar revisi jadwal harian tidak merusak master), unduh template CSV terisi daftar karyawan departemen, serta impor CSV fleksibel (mendukung UTF-8 BOM, delimiter `,`/`;`, dan format tanggal `YYYY-MM-DD` / `DD/MM/YYYY`).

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

### 3. Deployment Production (Keamanan Akun & Seeder)

Pada environment `APP_ENV=production`, sistem menerapkan proteksi seeder agar data dummy tidak masuk ke database produksi:

1. Atur `APP_ENV=production`, `APP_DEBUG=false`, dan `INTERNAL_API_SECRET` yang kuat (samakan antara `espl-web/.env` dan `espl-engine/.env`).
2. Isi kredensial Super Admin awal di `espl-web/.env`:
   ```env
   SEED_SUPER_ADMIN_NAME="Super Administrator"
   SEED_SUPER_ADMIN_EMAIL=admin@perusahaan-anda.co.id
   SEED_SUPER_ADMIN_PASSWORD="PasswordMinimal12Karakter!"
   ```
3. Jalankan migrasi & seeder:
   ```bash
   php artisan migrate --force
   php artisan db:seed --force
   ```
   Seeder hanya akan membuat **pengaturan awal aplikasi** dan **1 akun `super_admin`** (tanpa user dummy, departemen dummy, karyawan dummy, maupun SPL dummy).
4. Login ke portal menggunakan akun `super_admin`, lalu buat **Departemen**, **Karyawan**, dan **User** (`admin_dept`, `manager`, `hr_verifier`) melalui menu Admin.

### Akun Demo Lokal (`APP_ENV=local`)

Khusus saat dijalankan di mode lokal (`php artisan migrate --seed`), tersedia akun dummy dengan password default `password123`:

| Role | Email | Departemen |
| :--- | :--- | :--- |
| `super_admin` | `super.admin@kccglass.co.id` | *Global (Tanpa Departemen)* |
| `admin_dept` | `admin.cutting@kccglass.co.id` | `CUTTING` |
| `manager` | `manager.cutting@kccglass.co.id` | `CUTTING` |
| `hr_verifier` | `hr.verifier1@kccglass.co.id` | `HR-GA` (Verifikasi Lintas Dept) |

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
*(Jika `.env` menggunakan `APP_ENV=production`, jalankan dengan `APP_ENV=testing` di shell sebelum perintah di atas.)*

---

## Endpoint Internal Rust Engine (`X-Internal-Secret`)

| Method | Endpoint | Fungsi |
| :--- | :--- | :--- |
| `GET` | `/internal/health` | Pemeriksaan status layanan & zona waktu |
| `POST` | `/internal/calculate` | Kalkulasi jam lembur, potongan istirahat, indeks, dan validasi bentrok |
| `POST` | `/internal/export` | Ekspor `.xlsx` langsung dari PostgreSQL (read-only) |
| `POST` | `/internal/export-rows` | Ekspor `.xlsx` dari payload baris pre-fetched |