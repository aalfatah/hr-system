@extends('layouts.app')

@section('title', 'Profil & Ubah Password — Sistem e-SPL')

@section('content')
    <div class="mb-3">
        <h2 class="m-0" style="font-size: 1.45rem;">Profil Akun &amp; Keamanan</h2>
        <div class="text-muted small">
            Kelola informasi profil Anda dan perbarui kata sandi akun secara berkala.
        </div>
    </div>

    <div class="row g-3">
        <!-- Informasi Profil -->
        <div class="col-12 col-lg-6">
            <div class="espl-card p-3 h-100">
                <h5 class="mb-3" style="font-size: 1rem;">
                    <i class="fa-solid fa-id-card text-primary me-1"></i> Informasi Profil
                </h5>

                <form method="POST" action="{{ route('profile.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label for="name" class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" id="name" name="name" value="{{ old('name', $user->name) }}"
                               class="form-control form-control-sm" required>
                    </div>

                    <div class="mb-3">
                        <label for="position" class="form-label small fw-bold">Jabatan</label>
                        <input type="text" id="position" name="position" value="{{ old('position', $user->position) }}"
                               class="form-control form-control-sm" placeholder="Contoh: Staff Produksi / Supervisor">
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Email Perusahaan</label>
                        <input type="text" class="form-control form-control-sm bg-light" value="{{ $user->email }}" readonly>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Role Sistem</label>
                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $user->role->label() }}" readonly>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Departemen</label>
                            <input type="text" class="form-control form-control-sm bg-light"
                                   value="{{ $user->department ? ($user->department->code . ' — ' . $user->department->name) : 'Semua Departemen (Global)' }}" readonly>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Profil
                    </button>
                </form>
            </div>
        </div>

        <!-- Ubah Password -->
        <div class="col-12 col-lg-6">
            <div class="espl-card p-3 h-100">
                <h5 class="mb-3" style="font-size: 1rem;">
                    <i class="fa-solid fa-key text-primary me-1"></i> Ubah Kata Sandi
                </h5>

                <form method="POST" action="{{ route('profile.password.update') }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label for="current_password" class="form-label small fw-bold">Kata Sandi Saat Ini <span class="text-danger">*</span></label>
                        <input type="password" id="current_password" name="current_password"
                               class="form-control form-control-sm" autocomplete="current-password" required>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label small fw-bold">Kata Sandi Baru <span class="text-danger">*</span></label>
                        <input type="password" id="password" name="password"
                               class="form-control form-control-sm" minlength="8" autocomplete="new-password" required>
                        <div class="form-text small">Minimal 8 karakter dan berbeda dari kata sandi saat ini.</div>
                    </div>

                    <div class="mb-3">
                        <label for="password_confirmation" class="form-label small fw-bold">Konfirmasi Kata Sandi Baru <span class="text-danger">*</span></label>
                        <input type="password" id="password_confirmation" name="password_confirmation"
                               class="form-control form-control-sm" minlength="8" autocomplete="new-password" required>
                    </div>

                    <button type="submit" class="btn btn-warning btn-sm fw-bold">
                        <i class="fa-solid fa-lock me-1"></i> Perbarui Kata Sandi
                    </button>
                </form>
            </div>
        </div>
    </div>
@endsection
