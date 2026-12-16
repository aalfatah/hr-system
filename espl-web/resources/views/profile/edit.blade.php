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

        <!-- Upload Tanda Tangan Digital (TTD) untuk Cetak PDF e-SPL -->
        <div class="col-12">
            <div class="espl-card p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h5 class="m-0" style="font-size: 1rem;">
                            <i class="fa-solid fa-signature text-primary me-1"></i> Tanda Tangan Digital (Cetak PDF e-SPL)
                        </h5>
                        <div class="text-muted small">
                            Tanda tangan ini akan otomatis tampil pada kolom <strong>Diperintahkan Oleh</strong>, <strong>Disetujui Oleh</strong>, atau <strong>Diketahui Oleh (Verifikator HR)</strong> di dokumen cetak PDF e-SPL setelah Anda menyetujui/memverifikasi SPL.
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('profile.signature.update') }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')

                    <div class="row g-3 align-items-center">
                        <div class="col-12 col-md-7">
                            <label for="signature_file" class="form-label small fw-bold">
                                Upload Gambar Tanda Tangan (PNG Transparan disarankan / JPG / WEBP / SVG, Maks 2MB)
                            </label>
                            <input type="file" id="signature_file" name="signature_file"
                                   accept="image/png,image/jpeg,image/webp,image/svg+xml"
                                   class="form-control form-control-sm">

                            @if(!empty($user->signature_path))
                                <div class="form-check mt-2">
                                    <input type="hidden" name="remove_signature" value="0">
                                    <input type="checkbox" name="remove_signature" value="1" id="removeSignatureCheck" class="form-check-input">
                                    <label class="form-check-label small text-danger" for="removeSignatureCheck">
                                        Hapus tanda tangan tersimpan
                                    </label>
                                </div>
                            @endif

                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fa-solid fa-upload me-1"></i> Simpan Tanda Tangan
                                </button>
                            </div>
                        </div>

                        <div class="col-12 col-md-5">
                            <div class="border rounded bg-white p-3 text-center">
                                <div class="small text-muted mb-2">Pratinjau Tanda Tangan</div>
                                <div id="signaturePreviewWrap" class="{{ empty($user->signature_path) ? 'd-none' : '' }}">
                                    <img id="signaturePreviewImg"
                                         src="{{ !empty($user->signature_path) ? asset($user->signature_path) : '' }}"
                                         alt="Pratinjau TTD"
                                         style="max-height: 75px; max-width: 220px; width: auto; height: auto; object-fit: contain;">
                                </div>
                                <div id="signatureEmptyText" class="{{ !empty($user->signature_path) ? 'd-none' : '' }} text-muted small py-3">
                                    <i class="fa-regular fa-image me-1"></i> Belum ada tanda tangan diunggah
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const fileInput = document.getElementById('signature_file');
    const removeCheck = document.getElementById('removeSignatureCheck');
    const previewWrap = document.getElementById('signaturePreviewWrap');
    const previewImg = document.getElementById('signaturePreviewImg');
    const emptyText = document.getElementById('signatureEmptyText');

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            const file = this.files && this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function (ev) {
                previewImg.src = ev.target.result;
                previewWrap.classList.remove('d-none');
                emptyText.classList.add('d-none');
                if (removeCheck) removeCheck.checked = false;
            };
            reader.readAsDataURL(file);
        });
    }

    if (removeCheck) {
        removeCheck.addEventListener('change', function () {
            previewWrap.classList.toggle('d-none', this.checked);
            emptyText.classList.toggle('d-none', !this.checked);
        });
    }
})();
</script>
@endpush
