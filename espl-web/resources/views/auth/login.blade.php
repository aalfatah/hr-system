<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Login — Sistem e-SPL PT. KCC Glass Indonesia</title>
    @php
        $brand = $brandConfig ?? \App\Models\AppSetting::printConfig();
        $faviconPath = $brand['navbar_logo_path'] ?: ($brand['logo_path'] ?: 'images/kcc-favicon.svg');
    @endphp
    <link rel="icon" href="{{ asset($faviconPath) }}">

    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('css/espl-theme.css') }}">
</head>
<body class="espl-login-bg d-flex align-items-center justify-content-center">
    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-12 col-md-10 col-lg-8 col-xl-7">
                <div class="espl-card overflow-hidden shadow">
                    <div class="row g-0">
                        <!-- Brand Panel (KCC Primary Blue #1a4298) -->
                        <div class="col-md-5 espl-login-hero p-4 d-flex flex-column justify-content-between">
                            <div>
                                <div class="mb-2">
                                    <span class="badge bg-danger px-2 py-1" style="font-size: 0.7rem;">e-SPL v2.1</span>
                                </div>
                                @php
                                    $brand = $brandConfig ?? \App\Models\AppSetting::printConfig();
                                @endphp
                                @if(!empty($brand['login_logo_path']))
                                    <div class="mb-2">
                                        <img src="{{ asset($brand['login_logo_path']) }}"
                                             alt="{{ $brand['company_name'] }}"
                                             style="max-height: {{ $brand['login_logo_height_px'] }}px; width: auto; max-width: 100%; display: block;">
                                    </div>
                                @else
                                    <h2 class="text-white mb-2" style="font-size: 1.55rem;">
                                        <span style="color: #f4313f;">/</span>KCC GLASS
                                    </h2>
                                @endif
                                <p class="text-white-50 mb-3" style="font-size: 0.84rem; line-height: 1.45;">
                                    Sistem Surat Perintah Lembur Digital.
                                </p>
                            </div>
                            <div class="border-top border-light border-opacity-25 pt-2 text-white-50" style="font-size: 0.76rem;">
                                <div><i class="fa-solid fa-shield-halved me-1 text-warning"></i> Isolasi Departemen &amp; RBAC</div>
                                <div class="mt-1"><i class="fa-solid fa-qrcode me-1 text-warning"></i> Tanda Tangan Digital &amp; QR PDF</div>
                            </div>
                        </div>

                        <!-- Login Form (Presisi Center, Tanpa Scroll) -->
                        <div class="col-md-7 bg-white p-4">
                            <h3 class="mb-1" style="font-size: 1.3rem;">Masuk ke Portal e-SPL</h3>
                            <p class="text-muted mb-3" style="font-size: 0.82rem;">
                                Gunakan email perusahaan dan kata sandi Anda.
                            </p>

                            @if(session('success'))
                                <div class="alert alert-success py-2 px-3 small mb-2">{{ session('success') }}</div>
                            @endif

                            @if($errors->any())
                                <div class="alert alert-danger py-2 px-3 small mb-2">
                                    @foreach($errors->all() as $error)
                                        <div><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $error }}</div>
                                    @endforeach
                                </div>
                            @endif

                            <form method="POST" action="{{ route('login.attempt') }}">
                                @csrf
                                <div class="mb-2">
                                    <label for="email" class="form-label fw-bold small mb-1">Email</label>
                                    <input type="email" name="email" id="email" value="{{ old('email') }}"
                                           class="form-control form-control-sm" placeholder="nama@kccglass.co.id" required autofocus>
                                </div>

                                <div class="mb-2">
                                    <label for="password" class="form-label fw-bold small mb-1">Kata Sandi</label>
                                    <input type="password" name="password" id="password"
                                           class="form-control form-control-sm" placeholder="••••••••" required>
                                </div>

                                <div class="mb-3 form-check">
                                    <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                    <label class="form-check-label small" for="remember">Ingat sesi login</label>
                                </div>

                                <button type="submit" class="btn btn-primary w-100 py-2">
                                    <i class="fa-solid fa-right-to-bracket me-2"></i>Masuk Sistem
                                </button>
                            </form>

                            @if(isset($demoUsers) && $demoUsers->isNotEmpty())
                                <div class="mt-3 pt-2 border-top">
                                    <label for="demoAccountSelect" class="form-label small fw-bold text-muted mb-1">
                                        Akun Uji Lokal (<code class="font-mono-code">password123</code>)
                                    </label>
                                    <select id="demoAccountSelect" class="form-select form-select-sm">
                                        <option value="">-- Pilih cepat akun demo --</option>
                                        @foreach($demoUsers as $demo)
                                            <option value="{{ $demo->email }}">
                                                {{ $demo->role->label() }} — {{ $demo->department?->code ?? 'GLOBAL' }} ({{ $demo->name }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
    <script>
        const demoSel = document.getElementById('demoAccountSelect');
        if (demoSel) {
            demoSel.addEventListener('change', function () {
                if (!this.value) return;
                document.getElementById('email').value = this.value;
                document.getElementById('password').value = 'password123';
            });
        }
    </script>
</body>
</html>
