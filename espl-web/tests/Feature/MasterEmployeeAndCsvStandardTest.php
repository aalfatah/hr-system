<?php

namespace Tests\Feature;

use App\Enums\OvertimeScheme;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\ShiftSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MasterEmployeeAndCsvStandardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_holiday_csv_import_reads_bom_semicolon_and_updates_existing_dates(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        Holiday::whereDate('holiday_date', '2026-12-25')->delete();
        Holiday::create([
            'holiday_date' => '2026-12-25',
            'name' => 'Nama Lama Natal',
            'type' => 'NATIONAL',
            'is_recurring' => true,
        ]);

        // UTF-8 BOM + semicolon delimiter + DD/MM/YYYY date format
        $csvContent = "\xEF\xBB\xBF"
            ."Tanggal;Nama_Libur;Tipe;Berulang;Catatan\r\n"
            ."25/12/2026;Hari Raya Natal (Update);NASIONAL;1;Updated via Excel CSV\r\n"
            ."26-12-2026;Cuti Bersama Akhir Tahun;CUTI BERSAMA;0;Baru\r\n";

        $file = UploadedFile::fake()->createWithContent('holidays_excel.csv', $csvContent);

        $this->actingAs($superAdmin)
            ->post('/holidays/import', ['csv_file' => $file])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $updated = Holiday::whereDate('holiday_date', '2026-12-25')->firstOrFail();
        $this->assertSame('Hari Raya Natal (Update)', $updated->name);
        $this->assertSame('Updated via Excel CSV', $updated->notes);

        $created = Holiday::whereDate('holiday_date', '2026-12-26')->firstOrFail();
        $this->assertSame('Cuti Bersama Akhir Tahun', $created->name);
        $this->assertSame('COLLECTIVE_LEAVE', $created->type->value);
    }

    public function test_master_employee_crud_filter_and_super_admin_only_access(): void
    {
        $cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $cuttingManager = User::where('role', 'manager')->where('department_id', $cuttingAdmin->department_id)->firstOrFail();
        $hrVerifier = User::where('role', 'hr_verifier')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Non-Super-Admin roles are forbidden from Master Karyawan
        $this->actingAs($cuttingAdmin)->get('/employees')->assertForbidden();
        $this->actingAs($cuttingManager)->get('/employees')->assertForbidden();
        $this->actingAs($hrVerifier)->get('/employees')->assertForbidden();

        // Super Admin creates, updates, and deletes new employee (without SPL history)
        $this->actingAs($superAdmin)
            ->post('/employees', [
                'employee_code' => '100999',
                'full_name' => 'Karyawan Baru Cutting',
                'position' => 'Operator Mesin',
                'department_id' => $cuttingAdmin->department_id,
                'group_shift' => 'B',
                'overtime_scheme' => OvertimeScheme::INDEX->value,
                'is_active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $emp = Employee::where('employee_code', '100999')->firstOrFail();
        $this->assertSame($cuttingAdmin->department_id, $emp->department_id);

        $this->actingAs($superAdmin)
            ->put("/employees/{$emp->id}", [
                'employee_code' => '100999',
                'full_name' => 'Karyawan Baru Updated',
                'position' => 'Senior Operator',
                'department_id' => $cuttingAdmin->department_id,
                'group_shift' => 'C',
                'overtime_scheme' => OvertimeScheme::FLAT->value,
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertSame('Karyawan Baru Updated', $emp->fresh()->full_name);
        $this->assertSame('C', $emp->fresh()->group_shift);

        // Super Admin can filter across departments and import CSV
        $deptCode = Department::findOrFail($cuttingAdmin->department_id)->code;
        $empCsv = "\xEF\xBB\xBF"
            ."NIK;Nama_Lengkap;Kode_Departemen;Jabatan;Shift_Default;Skema_Lembur;Status_Aktif\r\n"
            ."100998;Import CSV Emp;{$deptCode};Leader;A;INDEX;1\r\n";

        $this->actingAs($superAdmin)
            ->post('/employees/import', [
                'csv_file' => UploadedFile::fake()->createWithContent('emp.csv', $empCsv),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('employees', [
            'employee_code' => '100998',
            'full_name' => 'Import CSV Emp',
            'department_id' => $cuttingAdmin->department_id,
        ]);

        // Delete newly created employee with no SPL history
        $this->actingAs($superAdmin)
            ->delete("/employees/{$emp->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('employees', ['id' => $emp->id]);
    }

    public function test_shift_template_is_department_scoped_and_import_supports_admin_standard_csv(): void
    {
        $cuttingAdmin = User::where('email', 'admin.cutting@kccglass.co.id')->firstOrFail();
        $cuttingEmp = Employee::where('department_id', $cuttingAdmin->department_id)->active()->firstOrFail();
        $otherEmp = Employee::where('department_id', '!=', $cuttingAdmin->department_id)->active()->firstOrFail();

        $tplRes = $this->actingAs($cuttingAdmin)->get('/shifts/template?shift_date=2026-12-12');
        $tplRes->assertOk();
        $content = $tplRes->getContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('NIK,Nama_Karyawan,Departemen,Tanggal,Shift,Jam_Mulai,Jam_Selesai,Catatan', $content);
        $this->assertStringContainsString($cuttingEmp->employee_code, $content);
        $this->assertStringNotContainsString($otherEmp->employee_code, $content);

        // Import 8-column admin standard CSV with semicolon, DD/MM/YYYY date, and dot time 15.00
        $shiftCsv = "\xEF\xBB\xBF"
            ."NIK;Nama_Karyawan;Departemen;Tanggal;Shift;Jam_Mulai;Jam_Selesai;Catatan\r\n"
            ."{$cuttingEmp->employee_code};{$cuttingEmp->full_name};CUTTING;12/12/2026;B;15.00;23.00;Shift Siang Standar\r\n";

        $this->actingAs($cuttingAdmin)
            ->post('/shifts/import', [
                'csv_file' => UploadedFile::fake()->createWithContent('shift_admin.csv', $shiftCsv),
                'sync_default_shift' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shift_schedules', [
            'employee_id' => $cuttingEmp->id,
            'shift_code' => 'B',
            'start_time' => '15:00',
            'end_time' => '23:00',
        ]);
        $this->assertSame('B', $cuttingEmp->fresh()->group_shift);
        $this->assertSame(1, ShiftSchedule::where('employee_id', $cuttingEmp->id)->whereDate('shift_date', '2026-12-12')->count());
    }
}
