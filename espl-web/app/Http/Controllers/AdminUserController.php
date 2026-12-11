<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPermission('users.manage')) {
            abort(403, 'Anda tidak memiliki izin mengelola akun dan hak akses user.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $users = User::query()
            ->with('department')
            ->orderBy('role')
            ->orderBy('name')
            ->get();

        $departments = Department::query()->orderBy('name')->get();
        $roles = UserRole::cases();
        $availablePermissions = UserRole::availablePermissions();

        $roleDefaultPermissions = [];
        foreach ($roles as $role) {
            $roleDefaultPermissions[$role->value] = $role->defaultPermissions();
        }

        return view('admin.users.index', [
            'users' => $users,
            'departments' => $departments,
            'roles' => $roles,
            'availablePermissions' => $availablePermissions,
            'roleDefaultPermissions' => $roleDefaultPermissions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $roleValues = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());
        $permKeys = array_keys(UserRole::availablePermissions());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'role' => ['required', Rule::in($roleValues)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'position' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'string', 'min:6'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($permKeys)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $roleEnum = UserRole::from($validated['role']);
        $permissions = $request->has('permissions')
            ? array_values(array_unique($validated['permissions'] ?? []))
            : $roleEnum->defaultPermissions();

        User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'role' => $roleEnum,
            'department_id' => $validated['department_id'] ?: null,
            'position' => $validated['position'] ?: $roleEnum->label(),
            'permissions' => $permissions,
            'is_active' => $request->boolean('is_active', true),
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
        ]);

        return back()->with('success', 'User baru dan hak akses berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManage($request);

        $roleValues = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());
        $permKeys = array_keys(UserRole::availablePermissions());

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in($roleValues)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'position' => ['nullable', 'string', 'max:100'],
            'password' => ['nullable', 'string', 'min:6'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($permKeys)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $roleEnum = UserRole::from($validated['role']);
        $permissions = array_values(array_unique($validated['permissions'] ?? []));

        $updateData = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'role' => $roleEnum,
            'department_id' => $validated['department_id'] ?: null,
            'position' => $validated['position'] ?: $roleEnum->label(),
            'permissions' => $permissions,
            'is_active' => $request->boolean('is_active'),
        ];

        if (! empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        return back()->with('success', "Data dan hak akses {$user->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManage($request);

        if ($request->user()->id === $user->id) {
            return back()->withErrors(['user' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang login.']);
        }

        if ($user->isSuperAdmin() && User::where('role', UserRole::SUPER_ADMIN)->count() <= 1) {
            return back()->withErrors(['user' => 'Minimal harus tersisa 1 akun Super Admin.']);
        }

        if ($user->createdSplRequests()->exists() || $user->approvalLogs()->exists()) {
            $user->update(['is_active' => false]);

            return back()->with('success', "User {$user->name} memiliki riwayat transaksi sehingga dinonaktifkan.");
        }

        $user->delete();

        return back()->with('success', "User {$user->name} berhasil dihapus.");
    }
}
