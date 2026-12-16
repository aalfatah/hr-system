<?php

use App\Http\Controllers\AdminDepartmentController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\HrVerificationController;
use App\Http\Controllers\OvertimePreviewController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShiftScheduleController;
use App\Http\Controllers\SplApprovalController;
use App\Http\Controllers\SplPrintController;
use App\Http\Controllers\SplRequestController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return Auth::check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::get('/verify/{token}', [SplPrintController::class, 'verifySignature'])
    ->name('spl.verify-signature');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::post('/spl/preview-calculate', OvertimePreviewController::class)
        ->name('spl.preview');

    Route::get('/spl', [SplRequestController::class, 'index'])->name('spl.index');
    Route::get('/spl/create', [SplRequestController::class, 'create'])->name('spl.create');
    Route::post('/spl', [SplRequestController::class, 'store'])->name('spl.store');
    Route::get('/spl/{splRequest}', [SplRequestController::class, 'show'])->name('spl.show');
    Route::get('/spl/{splRequest}/edit', [SplRequestController::class, 'edit'])->name('spl.edit');
    Route::put('/spl/{splRequest}', [SplRequestController::class, 'update'])->name('spl.update');
    Route::delete('/spl/{splRequest}', [SplRequestController::class, 'destroy'])->name('spl.destroy');

    Route::post('/spl/{splRequest}/submit', [SplRequestController::class, 'submit'])->name('spl.submit');
    Route::post('/spl/{splRequest}/approve', [SplApprovalController::class, 'approve'])->name('spl.approve');
    Route::post('/spl/{splRequest}/reject', [SplApprovalController::class, 'reject'])->name('spl.reject');
    Route::post('/spl/{splRequest}/verify', [HrVerificationController::class, 'verify'])->name('spl.verify');
    Route::get('/spl/{splRequest}/print', [SplPrintController::class, 'print'])->name('spl.print');

    // Verifikasi HR & Export Excel
    Route::get('/hr/verification', [HrVerificationController::class, 'index'])->name('hr.verification.index');
    Route::get('/hr/verification/{splRequest}', [HrVerificationController::class, 'showVerifyForm'])->name('hr.verification.show');
    Route::post('/hr/export', [HrVerificationController::class, 'exportExcel'])->name('hr.export');
    Route::get('/hr/export', [HrVerificationController::class, 'exportExcel'])->name('hr.export.download');

    // Master Karyawan Lembur (Admin Dept / HR / Super Admin)
    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
    Route::post('/employees/import', [EmployeeController::class, 'importCsv'])->name('employees.import');
    Route::get('/employees/template', [EmployeeController::class, 'downloadTemplate'])->name('employees.template');

    // Jadwal Shift Karyawan (Admin Dept / HR / Super Admin)
    Route::get('/shifts', [ShiftScheduleController::class, 'index'])->name('shifts.index');
    Route::post('/shifts', [ShiftScheduleController::class, 'store'])->name('shifts.store');
    Route::post('/shifts/import', [ShiftScheduleController::class, 'import'])->name('shifts.import');
    Route::get('/shifts/template', [ShiftScheduleController::class, 'downloadTemplate'])->name('shifts.template');

    // Master Hari Libur (Super Admin & HR Verifier)
    Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays.index');
    Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
    Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])->name('holidays.update');
    Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
    Route::post('/holidays/preset', [HolidayController::class, 'importPreset'])->name('holidays.preset');
    Route::post('/holidays/import', [HolidayController::class, 'importCsv'])->name('holidays.import');
    Route::get('/holidays/template', [HolidayController::class, 'downloadTemplate'])->name('holidays.template');

    // Profil & Ubah Password (Semua User)
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::put('/profile/signature', [ProfileController::class, 'updateSignature'])->name('profile.signature.update');

    // Panel Super Admin: Departemen, User + Checkbox Hak Akses, Logo & Kop Cetak
    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/departments', [AdminDepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [AdminDepartmentController::class, 'store'])->name('departments.store');
        Route::put('/departments/{department}', [AdminDepartmentController::class, 'update'])->name('departments.update');
        Route::delete('/departments/{department}', [AdminDepartmentController::class, 'destroy'])->name('departments.destroy');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [AdminUserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

        Route::get('/settings', [AdminSettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [AdminSettingController::class, 'update'])->name('settings.update');
    });
});
