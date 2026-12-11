<?php

namespace Tests\Feature;

use App\Enums\HolidayType;
use App\Models\Holiday;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class HolidayAndProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_master_holidays_is_restricted_to_super_admin(): void
    {
        $adminDept = User::where('role', 'admin_dept')->firstOrFail();
        $manager = User::where('role', 'manager')->firstOrFail();
        $hr = User::where('role', 'hr_verifier')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $this->actingAs($adminDept)->get('/holidays')->assertForbidden();
        $this->actingAs($manager)->get('/holidays')->assertForbidden();
        $this->actingAs($hr)->get('/holidays')->assertForbidden();

        $this->actingAs($superAdmin)->get('/holidays')->assertOk()->assertSee('Master Hari Libur');
    }

    public function test_super_admin_can_crud_preset_and_import_holidays(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Create holiday
        $this->actingAs($superAdmin)
            ->post('/holidays', [
                'holiday_date' => '2026-11-11',
                'name' => 'Libur Khusus Plant',
                'type' => HolidayType::COMPANY->value,
                'is_recurring' => '0',
                'notes' => 'Maintenance Tahunan',
            ])
            ->assertRedirect();

        $holiday = Holiday::whereDate('holiday_date', '2026-11-11')->firstOrFail();
        $this->assertSame('Libur Khusus Plant', $holiday->name);

        // Update holiday
        $this->actingAs($superAdmin)
            ->put("/holidays/{$holiday->id}", [
                'holiday_date' => '2026-11-11',
                'name' => 'Libur Khusus Plant (Updated)',
                'type' => HolidayType::COLLECTIVE_LEAVE->value,
                'is_recurring' => '1',
                'notes' => 'Revisi',
            ])
            ->assertRedirect();

        $this->assertSame('Libur Khusus Plant (Updated)', $holiday->fresh()->name);
        $this->assertTrue($holiday->fresh()->is_recurring);

        // Load Preset 2027
        $this->actingAs($superAdmin)
            ->post('/holidays/preset', ['preset_year' => 2027])
            ->assertRedirect('/holidays?year=2027');

        $this->assertDatabaseHas('holidays', [
            'name' => 'Tahun Baru 2027 Masehi',
        ]);

        // Import CSV
        $csv = UploadedFile::fake()->createWithContent(
            'holidays.csv',
            "Tanggal,Nama_Libur,Tipe,Berulang,Catatan\n"
            ."2026-11-12,Libur CSV Baru,COMPANY,0,Dari CSV\n"
        );
        $this->actingAs($superAdmin)
            ->post('/holidays/import', ['csv_file' => $csv])
            ->assertRedirect();

        $this->assertDatabaseHas('holidays', [
            'name' => 'Libur CSV Baru',
        ]);

        // Delete holiday
        $this->actingAs($superAdmin)
            ->delete("/holidays/{$holiday->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('holidays', ['id' => $holiday->id]);
    }

    public function test_all_users_can_view_profile_and_update_profile_and_password(): void
    {
        $user = User::where('role', 'admin_dept')->firstOrFail();

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Profil Akun')
            ->assertSee($user->email);

        // Update profile name & position
        $this->actingAs($user)
            ->put('/profile', [
                'name' => 'Admin Cutting Updated',
                'position' => 'Senior Admin Produksi',
            ])
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('Admin Cutting Updated', $user->name);
        $this->assertSame('Senior Admin Produksi', $user->position);

        // Reject wrong current_password
        $this->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'wrong-pass',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertSessionHasErrors(['current_password']);

        // Update password with valid current_password
        $this->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'password123',
                'password' => 'NewPassword123!',
                'password_confirmation' => 'NewPassword123!',
            ])
            ->assertRedirect('/profile')
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }
}
