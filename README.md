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
| **Web Portal & Workflow** | [`espl-web/`](espl-web/README.md) | Laravel 11, PHP 8.2+, Blade, Bootstrap 5, DomPDF, BaconQrCode | Autentikasi, isolasi departemen & RBAC, form e-SPL + pop-up approval, approval berurutan per tahap, profil & TTD digital user, audit log, cetak PDF + QR, master karyawan & hari libur, jadwal shift, & branding logo |
| **Calculation & Export Engine** | `espl-engine/` | Rust, Axum `0.7`, `chrono-tz` (`Asia/Jakarta`), `rust_decimal`, `rust_xlsxwriter`, `sqlx` | Perhitungan jam bersih/potongan istirahat bertingkat/indeks lembur (`1.5x`–`4x`), validasi kuota & bentrok jam, serta generasi binary `.xlsx` |

---

## Fitur Utama

- **Isolasi Departemen & Granular RBAC**:
  - Role `super_admin` (*global* / tanpa `department_id`): manajemen user, departemen, checkbox hak akses granular, **Master Karyawan Lembur** (`/employees`), **Master Hari Libur** (`/holidays`), dan kustomisasi logo Navbar/Login/Kop PDF (`/admin/settings`).
  - Role `admin_dept`, `manager`, dan `hr_verifier` dengan kebijakan ketat pada `SplRequestPolicy`.
- **Alur Approval Berurutan Ketat & Pop-up Sebelum Submit**:
  - Pemilihan pejabat approval departemen terkait (*Diperintahkan Oleh 1–2* dan *Disetujui Oleh 1–2*) melalui modal pop-up saat klik **Simpan & Submit**.
  - Validasi urutan ketat berdasarkan `user_id` pada tahap aktif (`ORDER_BY_1` → `ORDER_BY_2` → `APPROVED_BY_1` → `APPROVED_BY_2`). Meskipun dua user berada dalam departemen dan jabatan/role `manager` yang sama, keduanya tidak dapat saling mendahului atau melewati level.
  - Panel **Alur Approval Berurutan** pada detail SPL, audit trail lengkap (`spl_approval_logs`), catatan wajib saat *Reject*, serta penguncian permanen (*immutable*) pada status `VERIFIED_HR`.
- **Profil Akun, Ubah Password & Tanda Tangan Digital User**:
  - Menu **Profil & Password** (`/profile`) tersedia bagi seluruh pengguna aktif untuk memperbarui nama/jabatan, mengganti kata sandi, serta mengunggah/menghapus gambar tanda tangan digital (`public/uploads/signatures/`).
- **Cetak PDF Resmi (`KGI-FO-HR-0001`) & Verifikasi QR**:
  - Template A4 dengan kop dinamis, kolom `NIK` karyawan, tanda persetujuan + `NIK` karyawan, QR Code verifikasi tanda tangan digital (`/verify/{token}`), serta blok tanda tangan pejabat.
  - Gambar TTD masing-masing pejabat/verifikator hanya tampil setelah tahap tersebut benar-benar disetujui/diverifikasi; saat masih menunggu hanya menampilkan status *Menunggu* / *Belum diverifikasi*, dan bila TTD diunggah gambarnya tampil utuh tanpa teks stamp menumpuk.
- **Perhitungan Lembur Presisi (`Asia/Jakarta`)**:
  - Mendukung hari kerja (`REGULAR`), akhir pekan/libur (`HOLIDAY`), lembur lintas tengah malam (*cross-midnight*), potongan istirahat bertingkat, pembulatan 0.5 jam, validasi bentrok jam pada tanggal & karyawan yang sama, serta pratinjau real-time via Rust Engine.
- **Verifikasi HR & Export Excel**:
  - Input jam realisasi oleh Verifikator HR, hitung ulang otomatis via Rust, dan ekspor `.xlsx` rapi sesuai filter cut-off (16–15), departemen, status, dan pencarian (mendukung PostgreSQL via `/internal/export` maupun SQLite via `/internal/export-rows`).
- **Master Karyawan, Master Hari Libur & Jadwal Shift**:
  - **Master Karyawan** (`/employees`, khusus Super Admin): CRUD data karyawan lembur (terhubung ke Departemen & Shift Default, bukan pembuatan akun login), filter departemen/shift/status, serta impor CSV.
  - **Master Hari Libur** (`/holidays`, khusus Super Admin): CRUD tanggal libur nasional/cuti bersama/perusahaan, filter tahun/tipe, preset nasional (`2025`–`2027`), dan impor CSV.
  - **Jadwal Shift** (`/shifts`): dropdown pilihan shift, pemisahan opsional dari Shift Default Master Karyawan agar revisi jadwal harian tidak menimpa master, template CSV terisi karyawan departemen, serta impor CSV (UTF-8 BOM, delimiter `,`/`;`/`\t`, multi-format tanggal).

---

## Struktur Direktori

```text
.
├── espl-web/                 # Aplikasi Web Laravel 11 (lihat espl-web/README.md)
│   ├── app/                  # Controllers, Models, Policies, Services, Enums, Support
│   ├── database/             # Migrations & Seeders
│   ├── resources/views/      # Blade UI & Template PDF (spl-print.blade.php)
│   └── tests/                # PHPUnit Feature & Unit Tests
├── espl-engine/              # Microservice Internal Rust (Axum)
│   ├── src/                  # overtime.rs, export.rs, handlers.rs, middleware.rs, models.rs
│   └── tests/                # Golden Tests (golden_tests.rs)
└── docs/
    ├── ARCHITECTURE_RULES.md
    ├── DESIGN_TOKENS.md
    ├── GOLDEN_TESTS.json
    ├── MIGRATION_SPEC.md
    └── WINDOWS_DEPLOYMENT_GUIDE.md
```

---

## Panduan Instalasi & Menjalankan Lokal

### Prasyarat
- **PHP >= 8.2** & **Composer**
- **Rust & Cargo** (stable toolchain)
- **PostgreSQL 16+** (produksi/penuh) atau **SQLite** (pengembangan lokal cepat)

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
Akses aplikasi di `http://127.0.0.1:8000`. Detail lengkap perintah artisan, konfigurasi `.env`, dan struktur modul `espl-web` dapat dibaca di [`espl-web/README.md`](espl-web/README.md).

---

### 3. Deployment Production

Pada environment `APP_ENV=production`, seeder otomatis memproteksi database agar data dummy tidak ikut masuk:

1. Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Jakarta`, serta `INTERNAL_API_SECRET` yang kuat dan identik pada `espl-web/.env` dan `espl-engine/.env`.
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
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
   Seeder di mode `production` hanya membuat **pengaturan awal aplikasi** dan **1 akun `super_admin`**.
4. Untuk panduan deployment di server Windows LAN, lihat [`docs/WINDOWS_DEPLOYMENT_GUIDE.md`](docs/WINDOWS_DEPLOYMENT_GUIDE.md).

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
# Linux/macOS:
APP_ENV=testing php vendor/phpunit/phpunit/phpunit --testdox

# Windows PowerShell:
$env:APP_ENV='testing'; php vendor\phpunit\phpunit\phpunit --testdox
```

---

## Endpoint Internal Rust Engine (`X-Internal-Secret`)

| Method | Endpoint | Fungsi |
| :--- | :--- | :--- |
| `GET` | `/internal/health` | Pemeriksaan status layanan & zona waktu (`Asia/Jakarta`) |
| `POST` | `/internal/calculate` | Kalkulasi jam lembur, potongan istirahat, indeks, dan validasi bentrok |
| `POST` | `/internal/export` | Ekspor `.xlsx` langsung dari PostgreSQL (read-only) |
| `POST` | `/internal/export-rows` | Ekspor `.xlsx` dari payload baris pre-fetched |
