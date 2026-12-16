<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistem e-SPL — PT. KCC Glass Indonesia')</title>
    @php
        $brandConfig = \App\Models\AppSetting::printConfig();
        $faviconPath = $brandConfig['navbar_logo_path'] ?: ($brandConfig['logo_path'] ?: 'images/kcc-favicon.svg');
    @endphp
    <link rel="icon" href="{{ asset($faviconPath) }}">

    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('css/bootstrap-datepicker.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/espl-theme.css') }}">
    @stack('styles')
</head>
<body>
    <!-- Top Corporate Header -->
    <header class="espl-topbar sticky-top">
        <div class="container-fluid px-3 px-lg-4 py-2 d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2 gap-md-3">
                @auth
                    <!-- Mobile Offcanvas Trigger -->
                    <button class="btn btn-default btn-sm d-lg-none" type="button"
                            data-bs-toggle="offcanvas" data-bs-target="#mobileSidebarDrawer"
                            aria-controls="mobileSidebarDrawer" aria-label="Buka Menu">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                    <!-- Desktop Collapsible Sidebar Toggle -->
                    <button id="sidebarToggleDesktop" class="btn btn-default btn-sm d-none d-lg-inline-flex align-items-center"
                            type="button" title="Buka / Tutup Sidebar" aria-label="Toggle Sidebar">
                        <i class="fa-solid fa-bars"></i>
                    </button>
                @endauth

                @php
                    $brandConfig = \App\Models\AppSetting::printConfig();
                @endphp
                <a href="{{ route('dashboard') }}" class="text-decoration-none d-flex align-items-center gap-2">
                    @if(!empty($brandConfig['navbar_logo_path']))
                        <img src="{{ asset($brandConfig['navbar_logo_path']) }}"
                             alt="{{ $brandConfig['company_name'] }}"
                             style="max-height: {{ $brandConfig['navbar_logo_height_px'] }}px; width: auto; display: block;">
                    @else
                        <div>
                            <div class="kcc-brand-title">
                                <span class="kcc-brand-slash">/</span>KCC GLASS <span class="text-dark fw-normal fs-6 ms-1">e-SPL</span>
                            </div>
                            <div class="kcc-brand-sub d-none d-sm-block">
                                PT. KCC Glass Indonesia — Overtime Order System
                            </div>
                        </div>
                    @endif
                </a>
            </div>

            @auth
                <div class="d-flex align-items-center gap-2 gap-md-3">
                    <div class="text-end d-none d-md-flex">
                        <a href="{{ route('profile.edit') }}"
                        class="d-none d-md-flex align-items-center gap-2 text-decoration-none"
                        title="Buka Profil & Ubah Password">
                            <span class="fw-bold text-nowrap" style="font-size: 0.86rem;">
                                {{ auth()->user()->name }}
                            </span>
                            <span class="badge badge-primary" style="font-size: 0.7rem;">
                                {{ auth()->user()->role->label() }}
                            </span>
                            @if(auth()->user()->department)
                                <span class="badge badge-secondary" style="font-size: 0.7rem;">
                                    {{ auth()->user()->department->code }}
                                </span>
                            @endif
                        </a>
                    </div>

                    <a href="{{ route('profile.edit') }}" class="btn btn-default btn-sm" title="Profil & Password">
                        <i class="fa-solid fa-user-gear"></i>
                        <span class="d-none d-md-inline ms-1">Profil</span>
                    </a>

                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-default btn-sm" title="Keluar Sistem">
                            <i class="fa-solid fa-right-from-bracket"></i>
                            <span class="d-none d-sm-inline ms-1">Keluar</span>
                        </button>
                    </form>
                </div>
            @endauth
        </div>
    </header>

    <!-- Toast Notification Container -->
    <div id="alert-container">
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif
    </div>

    <!-- Mobile Responsive Sidebar Drawer -->
    @auth
        <div class="offcanvas offcanvas-start d-lg-none" tabindex="-1" id="mobileSidebarDrawer" aria-labelledby="mobileSidebarLabel">
            <div class="offcanvas-header border-bottom">
                <div>
                    <h5 class="offcanvas-title kcc-brand-title m-0" id="mobileSidebarLabel">
                        <span class="kcc-brand-slash">/</span>KCC GLASS e-SPL
                    </h5>
                    <small class="text-muted">{{ auth()->user()->name }} &bull; {{ auth()->user()->department?->code ?? '-' }}</small>
                </div>
                <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
            </div>
            <div class="offcanvas-body">
                @include('partials.nav-links')
            </div>
        </div>
    @endauth

    <!-- Main Shell with Collapsible Desktop Sidebar -->
    <div class="espl-shell" id="esplShell">
        @auth
            <aside class="espl-sidebar d-none d-lg-block" id="esplSidebar">
                <div class="sidebar-section-label">Main Menu</div>
                @include('partials.nav-links')

                <div class="mt-3 p-2 rounded sidebar-footer-card" style="background: #eef2fa; border: 1px solid #dbe2ee;">
                    <div class="fw-bold mb-1" style="font-size: 0.76rem; color: #1a4298;">
                        <i class="fa-solid fa-clock me-1"></i> Zona Waktu WIB
                    </div>
                    <div class="font-mono-code" style="font-size: 0.76rem; color: #1e293b;">Asia/Jakarta</div>
                    <div class="text-muted mt-1" style="font-size: 0.72rem;">
                        Cut-Off: Tgl 16 s/d 15
                    </div>
                </div>
            </aside>
        @endauth

        <main class="espl-main">
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                    <div class="fw-bold mb-1">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i> Terjadi Kesalahan Validasi:
                    </div>
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <!-- Global Error Pop-up Modal -->
    <div class="modal fade" id="esplErrorModal" tabindex="-1" aria-labelledby="esplErrorModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-danger">
                    <h5 class="modal-title m-0" id="esplErrorModalLabel">
                        <i class="fa-solid fa-circle-xmark me-2"></i>Validasi Lembur Ditolak
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p id="esplErrorModalMessage" class="mb-2 fw-bold"></p>
                    <ul id="esplErrorModalList" class="mb-0 ps-3 text-danger small"></ul>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Mengerti</button>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/jquery.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/bootstrap-datepicker.min.js') }}"></script>
    <script>
        (function () {
            const shell = document.getElementById('esplShell');
            const toggleBtn = document.getElementById('sidebarToggleDesktop');
            const STORAGE_KEY = 'espl_sidebar_collapsed';

            if (shell && localStorage.getItem(STORAGE_KEY) === '1') {
                shell.classList.add('sidebar-collapsed');
            }

            if (shell && toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    shell.classList.toggle('sidebar-collapsed');
                    localStorage.setItem(STORAGE_KEY, shell.classList.contains('sidebar-collapsed') ? '1' : '0');
                });
            }
        })();

        window.showEsplErrorPopup = function (message, items) {
            const msgEl = document.getElementById('esplErrorModalMessage');
            const listEl = document.getElementById('esplErrorModalList');
            const modalEl = document.getElementById('esplErrorModal');
            if (!msgEl || !listEl || !modalEl) return;

            msgEl.textContent = message || 'Permintaan tidak dapat diproses.';
            listEl.innerHTML = '';
            if (Array.isArray(items)) {
                items.forEach(function (err) {
                    const li = document.createElement('li');
                    li.textContent = err.message || String(err);
                    listEl.appendChild(li);
                });
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        };

        @if(session('popup_error'))
            document.addEventListener('DOMContentLoaded', function () {
                window.showEsplErrorPopup(@json(session('popup_error')), []);
            });
        @endif
    </script>
    @stack('scripts')
</body>
</html>
