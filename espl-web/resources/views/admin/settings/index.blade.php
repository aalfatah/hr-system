@extends('layouts.app')

@section('title', 'Pengaturan Logo & Branding — Sistem e-SPL')

@section('content')
    <div class="mb-3">
        <h2 class="m-0" style="font-size: 1.45rem;">Pengaturan Logo &amp; Kop Template Cetak SPL</h2>
        <div class="text-muted small">Upload logo perusahaan untuk Header Navbar, Halaman Login, dan Kop Cetak PDF dari file lokal serta lihat pratinjau langsung.</div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="espl-card p-3">
                <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
                    @csrf

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nama Perusahaan</label>
                        <input type="text" name="company_name" value="{{ old('company_name', $printConfig['company_name']) }}"
                               class="form-control form-control-sm" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Upload Logo Perusahaan (PNG/JPG/WEBP/SVG, Maks 2MB)</label>
                        <input type="file" name="logo_file" id="logoFileInput" accept="image/*" class="form-control form-control-sm">
                        @if(!empty($printConfig['logo_path']))
                            <div class="form-check mt-2">
                                <input type="hidden" name="remove_logo" value="0">
                                <input type="checkbox" name="remove_logo" value="1" id="removeLogoCheck" class="form-check-input">
                                <label class="form-check-label small text-danger" for="removeLogoCheck">
                                    Hapus logo terupload &amp; kembali ke teks tipografi /KCC GLASS
                                </label>
                            </div>
                        @endif
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-bold">Tinggi Maks Logo (<span id="lblHeight">{{ $printConfig['logo_height_px'] }}</span> px)</label>
                            <input type="range" name="logo_height_px" id="logoHeightInput" min="24" max="120"
                                   value="{{ old('logo_height_px', $printConfig['logo_height_px']) }}" class="form-range">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Lebar Maks Logo (<span id="lblWidth">{{ $printConfig['logo_width_px'] }}</span> px)</label>
                            <input type="range" name="logo_width_px" id="logoWidthInput" min="80" max="320"
                                   value="{{ old('logo_width_px', $printConfig['logo_width_px']) }}" class="form-range">
                        </div>
                    </div>

                    <div class="mb-2">
                        <div class="form-check">
                            <input type="hidden" name="show_logo_subtitle" value="0">
                            <input type="checkbox" name="show_logo_subtitle" value="1" id="showSubtitleCheck"
                                   class="form-check-input" @checked(old('show_logo_subtitle', $printConfig['show_logo_subtitle']))>
                            <label class="form-check-label small fw-bold" for="showSubtitleCheck">
                                Tampilkan Sub-Title di Bawah Logo
                            </label>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold">Teks Sub-Title</label>
                        <input type="text" name="company_subtitle" id="subtitleInput"
                               value="{{ old('company_subtitle', $printConfig['company_subtitle']) }}"
                               class="form-control form-control-sm">
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold small text-uppercase text-primary mb-2">
                        <i class="fa-solid fa-window-maximize me-1"></i> Logo Header Navbar
                    </h6>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Upload Logo Navbar (PNG/JPG/WEBP/SVG, Maks 2MB)</label>
                        <input type="file" name="navbar_logo_file" id="navbarLogoInput" accept="image/*" class="form-control form-control-sm">
                        @if(!empty($printConfig['navbar_logo_path']))
                            <div class="form-check mt-1">
                                <input type="hidden" name="remove_navbar_logo" value="0">
                                <input type="checkbox" name="remove_navbar_logo" value="1" id="removeNavbarLogoCheck" class="form-check-input">
                                <label class="form-check-label small text-danger" for="removeNavbarLogoCheck">
                                    Hapus logo navbar &amp; gunakan tipografi default
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Tinggi Maks Logo Navbar (<span id="lblNavbarHeight">{{ $printConfig['navbar_logo_height_px'] }}</span> px)</label>
                        <input type="range" name="navbar_logo_height_px" id="navbarHeightInput" min="20" max="64"
                               value="{{ old('navbar_logo_height_px', $printConfig['navbar_logo_height_px']) }}" class="form-range">
                    </div>

                    <hr class="my-3">
                    <h6 class="fw-bold small text-uppercase text-primary mb-2">
                        <i class="fa-solid fa-right-to-bracket me-1"></i> Logo Form Login
                    </h6>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Upload Logo Login (PNG/JPG/WEBP/SVG, Maks 2MB)</label>
                        <input type="file" name="login_logo_file" id="loginLogoInput" accept="image/*" class="form-control form-control-sm">
                        @if(!empty($printConfig['login_logo_path']))
                            <div class="form-check mt-1">
                                <input type="hidden" name="remove_login_logo" value="0">
                                <input type="checkbox" name="remove_login_logo" value="1" id="removeLoginLogoCheck" class="form-check-input">
                                <label class="form-check-label small text-danger" for="removeLoginLogoCheck">
                                    Hapus logo login &amp; gunakan tipografi default
                                </label>
                            </div>
                        @endif
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Tinggi Maks Logo Login (<span id="lblLoginHeight">{{ $printConfig['login_logo_height_px'] }}</span> px)</label>
                        <input type="range" name="login_logo_height_px" id="loginHeightInput" min="24" max="100"
                               value="{{ old('login_logo_height_px', $printConfig['login_logo_height_px']) }}" class="form-range">
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Semua Pengaturan Logo
                    </button>
                </form>
            </div>
        </div>

        <!-- Live Preview Template Kop Print PDF -->
        <div class="col-12 col-lg-6">
            <div class="espl-card p-3">
                <h5 class="mb-2" style="font-size: 0.95rem;">
                    <i class="fa-solid fa-eye text-primary me-1"></i> Pratinjau Kop Dokumen Cetak SPL (A4)
                </h5>
                <div class="bg-white p-2 border">
                    <table style="width: 100%; border-collapse: collapse; border: 1.5px solid #000;">
                        <tr>
                            <td style="width: 58%; border-right: 1.5px solid #000; padding: 10px 12px; vertical-align: middle;">
                                <div id="previewLogoWrap" class="{{ empty($printConfig['logo_path']) ? 'd-none' : '' }}">
                                    <img id="previewLogoImg"
                                         src="{{ !empty($printConfig['logo_path']) ? asset($printConfig['logo_path']) : '' }}"
                                         alt="Logo Preview"
                                         style="max-height: {{ $printConfig['logo_height_px'] }}px; max-width: {{ $printConfig['logo_width_px'] }}px; width: auto; height: auto; display: block;">
                                </div>
                                <div id="previewTextLogo" class="{{ !empty($printConfig['logo_path']) ? 'd-none' : '' }}"
                                     style="font-size: 22px; font-weight: 900; font-style: italic; color: #1a4298;">
                                    <span style="color: #cc0000;">/</span>KCC GLASS
                                </div>
                                <div id="previewSubtitle"
                                     class="{{ empty($printConfig['show_logo_subtitle']) ? 'd-none' : '' }}"
                                     style="font-size: 9px; font-weight: bold; color: #1a4298; letter-spacing: 0.4px; margin-top: 3px;">
                                    {{ $printConfig['company_subtitle'] }}
                                </div>
                            </td>
                            <td style="width: 42%; padding: 0; vertical-align: top;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                                    <tr style="border-bottom: 1px solid #000;">
                                        <td style="width: 42%; border-right: 1px solid #000; padding: 3px 6px;">Doc. No.</td>
                                        <td style="padding: 3px 6px;" class="font-mono-code fw-bold">KGI-FO-HR-0001</td>
                                    </tr>
                                    <tr style="border-bottom: 1px solid #000;">
                                        <td style="border-right: 1px solid #000; padding: 3px 6px;">Made Date</td>
                                        <td style="padding: 3px 6px;">{{ now('Asia/Jakarta')->format('d/m/Y') }}</td>
                                    </tr>
                                    <tr style="border-bottom: 1px solid #000;">
                                        <td style="border-right: 1px solid #000; padding: 3px 6px;">Rev. No.</td>
                                        <td style="padding: 3px 6px;" class="font-mono-code">00</td>
                                    </tr>
                                    <tr>
                                        <td style="border-right: 1px solid #000; padding: 3px 6px;">Page</td>
                                        <td style="padding: 3px 6px;" class="font-mono-code">01</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </div>

                <h6 class="mt-3 mb-2 fw-bold" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-window-maximize text-primary me-1"></i> Pratinjau Header Navbar
                </h6>
                <div class="bg-white border rounded p-2 d-flex align-items-center justify-content-between">
                    <div id="previewNavbarLogoWrap" class="{{ empty($printConfig['navbar_logo_path']) ? 'd-none' : '' }}">
                        <img id="previewNavbarLogoImg"
                             src="{{ !empty($printConfig['navbar_logo_path']) ? asset($printConfig['navbar_logo_path']) : '' }}"
                             alt="Navbar Logo"
                             style="max-height: {{ $printConfig['navbar_logo_height_px'] }}px; width: auto; display: block;">
                    </div>
                    <div id="previewNavbarText" class="{{ !empty($printConfig['navbar_logo_path']) ? 'd-none' : '' }}"
                         style="font-weight: 800; color: #1a4298;">
                        <span style="color: #f4313f;">/</span>KCC GLASS <span class="text-dark fw-normal small">e-SPL</span>
                    </div>
                    <span class="badge bg-light text-muted border small">Navbar</span>
                </div>

                <h6 class="mt-3 mb-2 fw-bold" style="font-size: 0.9rem;">
                    <i class="fa-solid fa-right-to-bracket text-primary me-1"></i> Pratinjau Panel Login
                </h6>
                <div class="rounded p-3 text-white" style="background: linear-gradient(135deg, #1a4298, #122d6b);">
                    <div id="previewLoginLogoWrap" class="{{ empty($printConfig['login_logo_path']) ? 'd-none' : '' }}">
                        <img id="previewLoginLogoImg"
                             src="{{ !empty($printConfig['login_logo_path']) ? asset($printConfig['login_logo_path']) : '' }}"
                             alt="Login Logo"
                             style="max-height: {{ $printConfig['login_logo_height_px'] }}px; width: auto; display: block;">
                    </div>
                    <div id="previewLoginText" class="{{ !empty($printConfig['login_logo_path']) ? 'd-none' : '' }}"
                         style="font-size: 1.2rem; font-weight: 800;">
                        <span style="color: #f4313f;">/</span>KCC GLASS
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const fileInput = document.getElementById('logoFileInput');
    const heightInput = document.getElementById('logoHeightInput');
    const widthInput = document.getElementById('logoWidthInput');
    const showSub = document.getElementById('showSubtitleCheck');
    const subInput = document.getElementById('subtitleInput');
    const removeCheck = document.getElementById('removeLogoCheck');

    const imgWrap = document.getElementById('previewLogoWrap');
    const imgEl = document.getElementById('previewLogoImg');
    const textLogo = document.getElementById('previewTextLogo');
    const subPreview = document.getElementById('previewSubtitle');

    function syncPreviewStyles() {
        document.getElementById('lblHeight').textContent = heightInput.value;
        document.getElementById('lblWidth').textContent = widthInput.value;
        imgEl.style.maxHeight = heightInput.value + 'px';
        imgEl.style.maxWidth = widthInput.value + 'px';
        subPreview.textContent = subInput.value;
        subPreview.classList.toggle('d-none', !showSub.checked);
    }

    heightInput.addEventListener('input', syncPreviewStyles);
    widthInput.addEventListener('input', syncPreviewStyles);
    showSub.addEventListener('change', syncPreviewStyles);
    subInput.addEventListener('input', syncPreviewStyles);

    if (removeCheck) {
        removeCheck.addEventListener('change', function () {
            imgWrap.classList.toggle('d-none', this.checked);
        });
    }

    function bindBrandPreview(fileId, heightId, lblId, removeId, wrapId, imgId, textId) {
        const fInput = document.getElementById(fileId);
        const hInput = document.getElementById(heightId);
        const lblEl = document.getElementById(lblId);
        const rCheck = document.getElementById(removeId);
        const wEl = document.getElementById(wrapId);
        const iEl = document.getElementById(imgId);
        const tEl = document.getElementById(textId);
        if (!hInput || !iEl) return;

        hInput.addEventListener('input', function () {
            lblEl.textContent = hInput.value;
            iEl.style.maxHeight = hInput.value + 'px';
        });
        if (rCheck) {
            rCheck.addEventListener('change', function () {
                wEl.classList.toggle('d-none', this.checked);
                tEl.classList.toggle('d-none', !this.checked);
            });
        }
        if (fInput) {
            fInput.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = function (ev) {
                    iEl.src = ev.target.result;
                    wEl.classList.remove('d-none');
                    tEl.classList.add('d-none');
                    if (rCheck) rCheck.checked = false;
                };
                reader.readAsDataURL(file);
            });
        }
    }

    bindBrandPreview('navbarLogoInput', 'navbarHeightInput', 'lblNavbarHeight', 'removeNavbarLogoCheck', 'previewNavbarLogoWrap', 'previewNavbarLogoImg', 'previewNavbarText');
    bindBrandPreview('loginLogoInput', 'loginHeightInput', 'lblLoginHeight', 'removeLoginLogoCheck', 'previewLoginLogoWrap', 'previewLoginLogoImg', 'previewLoginText');
            textLogo.classList.toggle('d-none', !this.checked);
        });
    }

    fileInput.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function (e) {
            imgEl.src = e.target.result;
            imgWrap.classList.remove('d-none');
            textLogo.classList.add('d-none');
            if (removeCheck) removeCheck.checked = false;
        };
        reader.readAsDataURL(file);
    });
})();
</script>
@endpush
