<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->load('department');

        return view('profile.edit', [
            'user' => $user,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'position' => ['nullable', 'string', 'max:120'],
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'position' => isset($validated['position']) && trim($validated['position']) !== ''
                ? trim($validated['position'])
                : null,
        ]);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Profil akun berhasil diperbarui.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.',
        ]);

        $user->update([
            'password' => $validated['password'],
        ]);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Kata sandi berhasil diperbarui.');
    }

    public function updateSignature(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'signature_file' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'remove_signature' => ['nullable', 'boolean'],
        ], [
            'signature_file.mimes' => 'Format tanda tangan harus PNG, JPG, JPEG, WEBP, atau SVG.',
            'signature_file.max' => 'Ukuran file tanda tangan maksimal 2 MB.',
        ]);

        if ($request->boolean('remove_signature') && ! $request->hasFile('signature_file')) {
            $this->deleteOldSignature($user->signature_path);
            $user->update(['signature_path' => null]);

            return redirect()
                ->route('profile.edit')
                ->with('success', 'Tanda tangan digital berhasil dihapus.');
        }

        if (! $request->hasFile('signature_file')) {
            return redirect()
                ->route('profile.edit')
                ->withErrors(['signature_file' => 'Silakan pilih file gambar tanda tangan terlebih dahulu.']);
        }

        $file = $request->file('signature_file');
        $targetDir = public_path('uploads/signatures');
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = sprintf('sig-user-%d-%s.%s', $user->id, Str::random(8), $ext);
        $file->move($targetDir, $filename);

        $this->deleteOldSignature($user->signature_path);
        $user->update(['signature_path' => 'uploads/signatures/'.$filename]);

        return redirect()
            ->route('profile.edit')
            ->with('success', 'Tanda tangan digital berhasil disimpan dan siap digunakan pada cetak PDF e-SPL.');
    }

    private function deleteOldSignature(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }

        $fullPath = public_path($relativePath);
        if (File::exists($fullPath)) {
            @File::delete($fullPath);
        }
    }
}
