<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminDepartmentController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPermission('departments.manage')) {
            abort(403, 'Anda tidak memiliki izin mengelola data departemen.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        $departments = Department::query()
            ->withCount(['users', 'employees', 'splRequests'])
            ->orderBy('code')
            ->get();

        return view('admin.departments.index', [
            'departments' => $departments,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        Department::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Departemen baru berhasil ditambahkan.');
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('departments', 'code')->ignore($department->id)],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $department->update([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Departemen {$department->code} berhasil diperbarui.");
    }

    public function destroy(Request $request, Department $department): RedirectResponse
    {
        $this->authorizeManage($request);

        if ($department->users()->exists() || $department->employees()->exists() || $department->splRequests()->exists()) {
            return back()->withErrors([
                'department' => "Departemen {$department->code} masih memiliki data user, karyawan, atau SPL. Nonaktifkan saja bila tidak dipakai.",
            ]);
        }

        $department->delete();

        return back()->with('success', "Departemen {$department->code} berhasil dihapus.");
    }
}
