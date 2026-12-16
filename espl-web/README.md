# espl-web — Portal Web e-SPL (Laravel 11)

Aplikasi portal web **Sistem Surat Perintah Lembur (e-SPL)** PT. KCC Glass Indonesia yang dibangun menggunakan **Laravel 11**, **Blade + Bootstrap 5**, **DomPDF**, dan **BaconQrCode**.

Portal ini mengelola autentikasi, isolasi data per departemen, hak akses granular, alur persetujuan berurutan, profil & tanda tangan digital pengguna, pencetakan dokumen PDF (`KGI-FO-HR-0001`), serta berkomunikasi dengan microservice internal **`espl-engine`** (Rust) untuk kalkulasi jam/indeks lembur dan ekspor `.xlsx`.

---

## Modul & Komponen Utama

### 1. Autentikasi, Profil & Tanda Tangan Digital
- `AuthController`: login/logout dengan tampilan branding logo yang dapat dikustomisasi Super Admin.
- `ProfileController` (`/profile`): tersedia bagi **semua user aktif** untuk mengubah nama/jabatan, memperbarui kata sandi (`current_password` + minimal 8 karakter), serta mengunggah/menghapus gambar tanda tangan digital (`users.signature_path`, tersimpan di `public/uploads/signatures/`).

### 2. Pengajuan e-SPL, Pop-up Approval & Persetujuan Berurutan
- `SplRequestController` (`/spl`):
  - Membuat, menyimpan draft, mengedit (`DRAFT`/`REJECTED`), dan mengajukan SPL dengan pratinjau estimasi jam real-time (`OvertimePreviewController` -> `POST /internal/calculate`).
  - Input Shift menggunakan dropdown dari daftar shift departemen; dropdown pejabat approval di pop-up sebelum submit difilter ketat hanya untuk user aktif di departemen terkait.
- `SplApprovalController` (`/spl/{splRequest}/approve` & `/reject`) & `SplRequestPolicy`:
  - Menegakkan **approval berurutan per `user_id` tahap aktif** (`ORDER_BY_1` -> `ORDER_BY_2` -> `APPROVED_BY_1` -> `APPROVED_BY_2`). User dengan jabatan/role sama di departemen yang sama tidak dapat saling mendahului level.
  - Setiap keputusan tercatat pada `spl_approval_logs` dan berstatus terkunci permanen (*immutable*) saat mencapai `VERIFIED_HR`.

### 3. Cetak PDF Resmi & Verifikasi QR
- `SplPrintController` (`/spl/{splRequest}/print` & `/verify/{token}`) + `resources/views/pdf/spl-print.blade.php`:
  - Menampilkan kolom `NIK` dan kolom paraf karyawan, QR Code token digital, serta blok tanda tangan dinamis (2–4 kolom approval + HR).
  - Tanda tangan gambar masing-masing pejabat hanya dirender setelah tahap tersebut disetujui/diverifikasi; saat masih pending hanya menampilkan *Menunggu* / *Belum diverifikasi*.

### 4. Verifikasi HR & Ekspor Excel
- `HrVerificationController` (`/hr/verification`, `/hr/export`):
  - Khusus `hr_verifier` dan `super_admin` untuk mengisi jam realisasi aktual, menghitung ulang melalui `RustEngineService`, mengunci SPL menjadi `VERIFIED_HR`, dan mengunduh laporan `.xlsx` periode cut-off (16–15) via `/internal/export` (PostgreSQL) atau `/internal/export-rows` (SQLite).

### 5. Jadwal Shift & Administrasi Master Data
- `ShiftScheduleController` (`/shifts`): kelola jadwal shift harian departemen dengan dropdown shift, pemisahan opsional dari `group_shift` Master Karyawan, template CSV per departemen, dan impor CSV fleksibel (UTF-8 BOM, delimiter `,`/`;`/`\t`, multi-format tanggal).
- **Khusus `super_admin`**:
  - `EmployeeController` (`/employees`): CRUD Master Karyawan Lembur, filter departemen/shift/status, & impor CSV.
  - `HolidayController` (`/holidays`): CRUD Master Hari Libur, filter tahun/tipe, preset hari libur nasional (`2025`–`2027`), & impor CSV.
  - `AdminDepartmentController` (`/admin/departments`): manajemen departemen.
  - `AdminUserController` (`/admin/users`): manajemen akun user & checkbox hak akses granular (`UserRole::availablePermissions()`).
  - `AdminSettingController` (`/admin/settings`): unggah & atur ukuran logo Navbar, form Login, dan Kop Cetak PDF.

---

## Setup & Konfigurasi Lokal

1. **Install dependensi & siapkan `.env`**:
   ```bash
   composer install
   cp .env.example .env
   php artisan key:generate
   ```

2. **Pastikan variabel kunci di `.env` sesuai**:
   ```env
   APP_TIMEZONE=Asia/Jakarta
   RUST_ENGINE_URL=http://127.0.0.1:8081
   INTERNAL_API_SECRET=samakan-dengan-espl-engine
   RUST_ENGINE_TIMEOUT=10
   ```
   Untuk PostgreSQL, atur `DB_CONNECTION=pgsql` beserta `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD`.

3. **Migrasi database & seeder**:
   ```bash
   # Mode local (mengisi data demo departemen, user, karyawan, hari libur, & contoh SPL):
   php artisan migrate --seed

   # Mode production (hanya mengisi AppSetting & 1 akun super_admin):
   php artisan migrate --force
   php artisan db:seed --force
   ```

4. **Jalankan server pengembangan**:
   ```bash
   php artisan serve
   ```
   *(Pastikan `espl-engine` sudah berjalan di `127.0.0.1:8081` agar kalkulasi jam lembur dan ekspor Excel berfungsi.)*

---

## Perintah Maintenance & Pengujian

```bash
# Membersihkan cache konfigurasi & Blade setelah update .env / kode
php artisan optimize:clear

# Mempercepat performa pada environment production
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Menjalankan seluruh Feature & Unit test PHPUnit (Linux/macOS)
APP_ENV=testing php vendor/phpunit/phpunit/phpunit --testdox

# Menjalankan seluruh Feature & Unit test PHPUnit (Windows PowerShell)
$env:APP_ENV='testing'; php vendor\phpunit\phpunit\phpunit --testdox
```

> [!NOTE]
> File unggahan pengguna (logo aplikasi di `public/uploads/` dan gambar tanda tangan digital user di `public/uploads/signatures/`) disimpan secara lokal di folder publik aplikasi dan perlu disertakan dalam rutinitas backup server bersama database.
