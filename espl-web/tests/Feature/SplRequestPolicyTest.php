<?php

namespace Tests\Feature;

use App\Enums\SplStatus;
use App\Models\Department;
use App\Models\SplRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SplRequestPolicyTest extends TestCase
{
    use RefreshDatabase;

    private Department $cuttingDept;

    private Department $maintenanceDept;

    private Department $hrDept;

    private User $cuttingAdmin;

    private User $cuttingManager;

    private User $maintenanceAdmin;

    private User $hrVerifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cuttingDept = Department::factory()->create(['code' => 'CUTTING', 'name' => 'Cutting']);
        $this->maintenanceDept = Department::factory()->create(['code' => 'MAINT', 'name' => 'Maintenance']);
        $this->hrDept = Department::factory()->create(['code' => 'HR-GA', 'name' => 'HR & GA']);

        $this->cuttingAdmin = User::factory()->adminDept()->create([
            'department_id' => $this->cuttingDept->id,
        ]);
        $this->cuttingManager = User::factory()->manager()->create([
            'department_id' => $this->cuttingDept->id,
        ]);
        $this->maintenanceAdmin = User::factory()->adminDept()->create([
            'department_id' => $this->maintenanceDept->id,
        ]);
        $this->hrVerifier = User::factory()->hrVerifier()->create([
            'department_id' => $this->hrDept->id,
        ]);
    }

    private function makeSpl(Department $department, SplStatus $status, User $creator): SplRequest
    {
        return SplRequest::factory()->create([
            'department_id' => $department->id,
            'status' => $status,
            'created_by' => $creator->id,
        ]);
    }

    public function test_admin_dept_can_view_own_department_and_edit_only_in_draft_or_rejected(): void
    {
        $draft = $this->makeSpl($this->cuttingDept, SplStatus::DRAFT, $this->cuttingAdmin);
        $rejected = $this->makeSpl($this->cuttingDept, SplStatus::REJECTED, $this->cuttingAdmin);
        $submitted = $this->makeSpl($this->cuttingDept, SplStatus::SUBMITTED, $this->cuttingAdmin);
        $approved = $this->makeSpl($this->cuttingDept, SplStatus::APPROVED_MANAGER, $this->cuttingAdmin);
        $verified = $this->makeSpl($this->cuttingDept, SplStatus::VERIFIED_HR, $this->cuttingAdmin);
        $otherDraft = $this->makeSpl($this->maintenanceDept, SplStatus::DRAFT, $this->maintenanceAdmin);

        $this->assertTrue($this->cuttingAdmin->can('viewAny', SplRequest::class));
        $this->assertTrue($this->cuttingAdmin->can('create', SplRequest::class));
        $this->assertTrue($this->cuttingAdmin->can('create', [SplRequest::class, $this->cuttingDept->id]));
        $this->assertFalse($this->cuttingAdmin->can('create', [SplRequest::class, $this->maintenanceDept->id]));

        // Own department visibility + mutation only on DRAFT / REJECTED
        $this->assertTrue($this->cuttingAdmin->can('view', $draft));
        $this->assertTrue($this->cuttingAdmin->can('view', $submitted));
        $this->assertTrue($this->cuttingAdmin->can('update', $draft));
        $this->assertTrue($this->cuttingAdmin->can('delete', $draft));
        $this->assertTrue($this->cuttingAdmin->can('submit', $draft));

        $this->assertTrue($this->cuttingAdmin->can('update', $rejected));
        $this->assertTrue($this->cuttingAdmin->can('delete', $rejected));
        $this->assertTrue($this->cuttingAdmin->can('submit', $rejected));

        // Locked once submitted / approved / verified
        foreach ([$submitted, $approved, $verified] as $lockedSpl) {
            $this->assertFalse($this->cuttingAdmin->can('update', $lockedSpl));
            $this->assertFalse($this->cuttingAdmin->can('delete', $lockedSpl));
            $this->assertFalse($this->cuttingAdmin->can('submit', $lockedSpl));
        }

        // Cross-department strictly blocked
        $this->assertFalse($this->cuttingAdmin->can('view', $otherDraft));
        $this->assertFalse($this->cuttingAdmin->can('update', $otherDraft));
        $this->assertFalse($this->cuttingAdmin->can('delete', $otherDraft));

        // Admin dept cannot approve, reject, fill actuals, or verify
        $this->assertFalse($this->cuttingAdmin->can('approve', $submitted));
        $this->assertFalse($this->cuttingAdmin->can('reject', $submitted));
        $this->assertFalse($this->cuttingAdmin->can('updateActuals', $approved));
        $this->assertFalse($this->cuttingAdmin->can('verify', $approved));
    }

    public function test_manager_can_only_approve_or_reject_submitted_spl_in_own_department(): void
    {
        $draft = $this->makeSpl($this->cuttingDept, SplStatus::DRAFT, $this->cuttingAdmin);
        $submitted = $this->makeSpl($this->cuttingDept, SplStatus::SUBMITTED, $this->cuttingAdmin);
        $rejected = $this->makeSpl($this->cuttingDept, SplStatus::REJECTED, $this->cuttingAdmin);
        $approved = $this->makeSpl($this->cuttingDept, SplStatus::APPROVED_MANAGER, $this->cuttingAdmin);
        $verified = $this->makeSpl($this->cuttingDept, SplStatus::VERIFIED_HR, $this->cuttingAdmin);
        $otherSubmitted = $this->makeSpl($this->maintenanceDept, SplStatus::SUBMITTED, $this->maintenanceAdmin);

        $this->assertTrue($this->cuttingManager->can('view', $submitted));
        $this->assertTrue($this->cuttingManager->can('approve', $submitted));
        $this->assertTrue($this->cuttingManager->can('reject', $submitted));

        // Non-SUBMITTED statuses cannot be approved/rejected
        foreach ([$draft, $rejected, $approved, $verified] as $nonSubmitted) {
            $this->assertFalse($this->cuttingManager->can('approve', $nonSubmitted));
            $this->assertFalse($this->cuttingManager->can('reject', $nonSubmitted));
        }

        // Other department strictly denied
        $this->assertFalse($this->cuttingManager->can('view', $otherSubmitted));
        $this->assertFalse($this->cuttingManager->can('approve', $otherSubmitted));
        $this->assertFalse($this->cuttingManager->can('reject', $otherSubmitted));

        // Manager cannot create, edit, submit, enter actuals, or verify
        $this->assertFalse($this->cuttingManager->can('create', SplRequest::class));
        $this->assertFalse($this->cuttingManager->can('update', $draft));
        $this->assertFalse($this->cuttingManager->can('updateActuals', $approved));
        $this->assertFalse($this->cuttingManager->can('verify', $approved));
    }

    public function test_hr_verifier_can_view_all_departments_and_verify_only_approved_manager(): void
    {
        $cuttingDraft = $this->makeSpl($this->cuttingDept, SplStatus::DRAFT, $this->cuttingAdmin);
        $cuttingSubmitted = $this->makeSpl($this->cuttingDept, SplStatus::SUBMITTED, $this->cuttingAdmin);
        $cuttingApproved = $this->makeSpl($this->cuttingDept, SplStatus::APPROVED_MANAGER, $this->cuttingAdmin);
        $maintApproved = $this->makeSpl($this->maintenanceDept, SplStatus::APPROVED_MANAGER, $this->maintenanceAdmin);
        $cuttingVerified = $this->makeSpl($this->cuttingDept, SplStatus::VERIFIED_HR, $this->cuttingAdmin);

        // Global view across departments
        $this->assertTrue($this->hrVerifier->can('view', $cuttingDraft));
        $this->assertTrue($this->hrVerifier->can('view', $cuttingSubmitted));
        $this->assertTrue($this->hrVerifier->can('view', $cuttingApproved));
        $this->assertTrue($this->hrVerifier->can('view', $maintApproved));
        $this->assertTrue($this->hrVerifier->can('view', $cuttingVerified));

        // Fill actuals & VERIFY allowed on APPROVED_MANAGER across all departments
        $this->assertTrue($this->hrVerifier->can('updateActuals', $cuttingApproved));
        $this->assertTrue($this->hrVerifier->can('verify', $cuttingApproved));
        $this->assertTrue($this->hrVerifier->can('updateActuals', $maintApproved));
        $this->assertTrue($this->hrVerifier->can('verify', $maintApproved));

        // Denied on non-APPROVED_MANAGER statuses
        foreach ([$cuttingDraft, $cuttingSubmitted, $cuttingVerified] as $otherStatus) {
            $this->assertFalse($this->hrVerifier->can('updateActuals', $otherStatus));
            $this->assertFalse($this->hrVerifier->can('verify', $otherStatus));
        }

        // HR verifier cannot create, edit drafts, or approve/reject as manager
        $this->assertFalse($this->hrVerifier->can('create', SplRequest::class));
        $this->assertFalse($this->hrVerifier->can('update', $cuttingDraft));
        $this->assertFalse($this->hrVerifier->can('approve', $cuttingSubmitted));
        $this->assertFalse($this->hrVerifier->can('reject', $cuttingSubmitted));
    }

    public function test_verified_hr_is_immutable_and_inactive_users_are_blocked(): void
    {
        $verified = $this->makeSpl($this->cuttingDept, SplStatus::VERIFIED_HR, $this->cuttingAdmin);
        $abilities = ['update', 'delete', 'submit', 'approve', 'reject', 'updateActuals', 'verify'];

        foreach ([$this->cuttingAdmin, $this->cuttingManager, $this->hrVerifier] as $actor) {
            foreach ($abilities as $ability) {
                $this->assertFalse(
                    $actor->can($ability, $verified),
                    "Role {$actor->role->value} must NOT perform '{$ability}' on VERIFIED_HR."
                );
            }
        }

        $this->hrVerifier->update(['is_active' => false]);
        $approved = $this->makeSpl($this->cuttingDept, SplStatus::APPROVED_MANAGER, $this->cuttingAdmin);
        $this->assertFalse($this->hrVerifier->can('view', $approved));
        $this->assertFalse($this->hrVerifier->can('verify', $approved));
    }
}
