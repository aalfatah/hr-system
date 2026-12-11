<ul class="nav nav-list flex-column">
    <li>
        <a href="{{ route('dashboard') }}" title="Dashboard KPI"
           class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="fa-solid fa-gauge-high fa-fw"></i>
            <span class="nav-text">Dashboard KPI</span>
        </a>
    </li>
    <li>
        <a href="{{ route('spl.index') }}" title="Daftar & Riwayat SPL"
           class="{{ request()->routeIs('spl.index', 'spl.show', 'spl.edit') ? 'active' : '' }}">
            <i class="fa-solid fa-file-lines fa-fw"></i>
            <span class="nav-text">Daftar &amp; Riwayat SPL</span>
        </a>
    </li>
    @can('create', App\Models\SplRequest::class)
        <li>
            <a href="{{ route('spl.create') }}" title="Ajukan SPL Baru"
               class="{{ request()->routeIs('spl.create') ? 'active' : '' }}">
                <i class="fa-solid fa-circle-plus fa-fw"></i>
                <span class="nav-text">Ajukan SPL Baru</span>
            </a>
        </li>
    @endcan
    @if(auth()->user()?->hasPermission('shift.manage'))
        <li>
            <a href="{{ route('shifts.index') }}" title="Jadwal Shift Karyawan"
               class="{{ request()->routeIs('shifts.*') ? 'active' : '' }}">
                <i class="fa-solid fa-calendar-days fa-fw"></i>
                <span class="nav-text">Jadwal Shift</span>
            </a>
        </li>
    @endif
    @if(auth()->user()?->hasPermission('spl.verify_hr') && (auth()->user()?->isHrVerifier() || auth()->user()?->isSuperAdmin()))
        <li>
            <a href="{{ route('hr.verification.index') }}" title="Verifikasi HR & Export"
               class="{{ request()->routeIs('hr.verification.*') ? 'active' : '' }}">
                <i class="fa-solid fa-user-check fa-fw"></i>
                <span class="nav-text">Verifikasi HR &amp; Export</span>
            </a>
        </li>
    @endif

    @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('users.manage') || auth()->user()?->hasPermission('departments.manage') || auth()->user()?->hasPermission('settings.manage'))
        <li class="sidebar-section-label mt-2">Administrasi</li>
    @endif

    @if(auth()->user()?->isSuperAdmin())
        <li>
            <a href="{{ route('employees.index') }}" title="Master Karyawan Lembur"
               class="{{ request()->routeIs('employees.*') ? 'active' : '' }}">
                <i class="fa-solid fa-address-book fa-fw"></i>
                <span class="nav-text">Master Karyawan</span>
            </a>
        </li>
        <li>
            <a href="{{ route('holidays.index') }}" title="Master Hari Libur"
               class="{{ request()->routeIs('holidays.*') ? 'active' : '' }}">
                <i class="fa-solid fa-calendar-check fa-fw"></i>
                <span class="nav-text">Master Hari Libur</span>
            </a>
        </li>
    @endif

    @if(auth()->user()?->hasPermission('users.manage'))
        <li>
            <a href="{{ route('admin.users.index') }}" title="Manajemen User & Hak Akses"
               class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                <i class="fa-solid fa-users-gear fa-fw"></i>
                <span class="nav-text">User &amp; Hak Akses</span>
            </a>
        </li>
    @endif

    @if(auth()->user()?->hasPermission('departments.manage'))
        <li>
            <a href="{{ route('admin.departments.index') }}" title="Manajemen Departemen"
               class="{{ request()->routeIs('admin.departments.*') ? 'active' : '' }}">
                <i class="fa-solid fa-building fa-fw"></i>
                <span class="nav-text">Departemen</span>
            </a>
        </li>
    @endif

    @if(auth()->user()?->hasPermission('settings.manage'))
        <li>
            <a href="{{ route('admin.settings.index') }}" title="Pengaturan Logo & Kop PDF"
               class="{{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
                <i class="fa-solid fa-image fa-fw"></i>
                <span class="nav-text">Logo &amp; Kop SPL</span>
            </a>
        </li>
    @endif

    <li class="sidebar-section-label mt-2">Akun Saya</li>
    <li>
        <a href="{{ route('profile.edit') }}" title="Profil & Ubah Password"
           class="{{ request()->routeIs('profile.*') ? 'active' : '' }}">
            <i class="fa-solid fa-id-card fa-fw"></i>
            <span class="nav-text">Profil &amp; Password</span>
        </a>
    </li>
</ul>
