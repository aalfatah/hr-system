<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminSettingController extends Controller
{
    private function authorizeManage(Request $request): void
    {
        if (! $request->user()?->hasPermission('settings.manage')) {
            abort(403, 'Anda tidak memiliki izin mengubah pengaturan sistem.');
        }
    }

    public function index(Request $request): View
    {
        $this->authorizeManage($request);

        return view('admin.settings.index', [
            'printConfig' => AppSetting::printConfig(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'company_subtitle' => ['nullable', 'string', 'max:150'],
            'show_logo_subtitle' => ['nullable', 'boolean'],
            'logo_height_px' => ['required', 'integer', 'min:24', 'max:120'],
            'logo_width_px' => ['required', 'integer', 'min:80', 'max:320'],
            'remove_logo' => ['nullable', 'boolean'],
            'logo_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'navbar_logo_height_px' => ['nullable', 'integer', 'min:20', 'max:64'],
            'remove_navbar_logo' => ['nullable', 'boolean'],
            'navbar_logo_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'login_logo_height_px' => ['nullable', 'integer', 'min:24', 'max:100'],
            'remove_login_logo' => ['nullable', 'boolean'],
            'login_logo_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
        ]);

        AppSetting::setValue('company_name', trim($validated['company_name']));
        AppSetting::setValue('company_subtitle', trim((string) ($validated['company_subtitle'] ?? '')));
        AppSetting::setValue('show_logo_subtitle', $request->boolean('show_logo_subtitle') ? '1' : '0');
        AppSetting::setValue('logo_height_px', (string) $validated['logo_height_px']);
        AppSetting::setValue('logo_width_px', (string) $validated['logo_width_px']);

        if (isset($validated['navbar_logo_height_px'])) {
            AppSetting::setValue('navbar_logo_height_px', (string) $validated['navbar_logo_height_px']);
        }
        if (isset($validated['login_logo_height_px'])) {
            AppSetting::setValue('login_logo_height_px', (string) $validated['login_logo_height_px']);
        }

        $this->handleLogoUpload($request, 'logo_path', 'logo_file', 'remove_logo', 'print-logo');
        $this->handleLogoUpload($request, 'navbar_logo_path', 'navbar_logo_file', 'remove_navbar_logo', 'navbar-logo');
        $this->handleLogoUpload($request, 'login_logo_path', 'login_logo_file', 'remove_login_logo', 'login-logo');

        return back()->with('success', 'Pengaturan logo (Kop PDF, Header Navbar, & Form Login) berhasil disimpan.');
    }

    private function handleLogoUpload(
        Request $request,
        string $settingKey,
        string $fileInput,
        string $removeInput,
        string $prefix
    ): void {
        $current = AppSetting::getValue($settingKey, '');

        if ($request->boolean($removeInput) && $current) {
            if (File::exists(public_path($current))) {
                File::delete(public_path($current));
            }
            AppSetting::setValue($settingKey, '');
            $current = '';
        }

        if ($request->hasFile($fileInput)) {
            $dir = public_path('uploads/logos');
            File::ensureDirectoryExists($dir);

            $file = $request->file($fileInput);
            $filename = $prefix.'-'.Str::random(10).'.'.$file->getClientOriginalExtension();
            $file->move($dir, $filename);

            if ($current && File::exists(public_path($current))) {
                File::delete(public_path($current));
            }

            AppSetting::setValue($settingKey, 'uploads/logos/'.$filename);
        }
    }
}
