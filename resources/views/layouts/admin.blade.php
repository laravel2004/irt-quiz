<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') - JagoBelajar Tryout</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- KaTeX for math rendering -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/katex.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/katex@0.16.11/dist/contrib/auto-render.min.js"></script>
    <!-- TinyMCE WYSIWYG Editor -->
    <script src="https://cdn.jsdelivr.net/npm/tinymce@6/tinymce.min.js" referrerpolicy="origin"></script>
    <!-- MathLive Visual Math Editor -->
    <script src="https://cdn.jsdelivr.net/npm/mathlive@0.101.0/dist/mathlive.min.js"></script>
    @stack('head')
</head>
<body>
    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
    
    @if(auth()->user() && in_array(auth()->user()->role, ['admin_sesi', 'admin']))
        <style>
            .sidebar, .mobile-header, .sidebar-overlay { display: none !important; }
            .main-content { margin-left: 0 !important; max-width: 100%; margin: 0 auto; width: 100%; padding: 40px 32px; }
            @media (max-width: 768px) {
                .main-content { padding: 20px 16px; }
                header { flex-direction: column; align-items: flex-start !important; gap: 20px; }
                .search-container { max-width: 100% !important; }
            }
        </style>
    @endif

    <div class="sidebar" id="sidebar">
        <div class="sidebar-logo" style="display: flex; flex-direction: column; align-items: center; gap: 8px; margin-bottom: 30px; margin-top: 10px;">
            <img src="{{ asset('img/logo.png') }}" alt="JagoBelajar Logo" style="height: 48px; width: auto;">
            <h1 style="font-size: 1.1rem; text-align: center; line-height: 1.2;">JagoBelajar Tryout</h1>
        </div>

        <ul class="nav-menu">
            <li class="nav-item">
                <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                    <i class="fas fa-th-large"></i>
                    <span>Hotspot</span>
                </a>
            </li>
            @if(auth()->user()->role === 'superadmin')
            <li class="nav-item">
                <a href="{{ route('admin.categories.index') }}" class="nav-link {{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">
                    <i class="fas fa-tags"></i>
                    <span>Pelajaran & Sub</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.questions.index') }}" class="nav-link {{ request()->routeIs('admin.questions.*') ? 'active' : '' }}">
                    <i class="fas fa-book"></i>
                    <span>Bank Soal</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.quizzes.index') }}" class="nav-link {{ request()->routeIs('admin.quizzes.*') ? 'active' : '' }}">
                    <i class="fas fa-clipboard-list"></i>
                    <span>Modul Quiz</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.quiz-settings.index') }}" class="nav-link {{ request()->routeIs('admin.quiz-settings.*') || request()->routeIs('admin.quiz-logs.*') ? 'active' : '' }}">
                    <i class="fas fa-sliders-h"></i>
                    <span>Quiz Setting</span>
                </a>
            </li>
            @endif
            <li class="nav-item">
                <a href="{{ route('admin.sessions.index') }}" class="nav-link {{ request()->routeIs('admin.sessions.*') ? 'active' : '' }}">
                    <i class="fas fa-calendar-alt"></i>
                    <span>Sesi Ujian</span>
                </a>
            </li>
            @if(auth()->user()->role === 'superadmin')
            <li class="nav-item">
                <a href="{{ route('admin.classrooms.index') }}" class="nav-link {{ request()->routeIs('admin.classrooms.*') ? 'active' : '' }}">
                    <i class="fas fa-chalkboard-teacher"></i>
                    <span>Classroom</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="{{ route('admin.participants.index') }}" class="nav-link {{ request()->routeIs('admin.participants.*') ? 'active' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>Manajemen Peserta</span>
                </a>
            </li>
            @endif
            <!-- <li class="nav-item">
                <a href="#" class="nav-link">
                    <i class="fas fa-user-plus"></i>
                    <span>Enrollment</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link">
                    <i class="fas fa-calculator"></i>
                    <span>Penilaian IRT</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="#" class="nav-link">
                    <i class="fas fa-users"></i>
                    <span>Manajemen User</span>
                </a>
            </li> -->
        </ul>

        <div style="margin-top: auto; padding-top: 24px; border-top: 1px solid var(--glass-border);">
            <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="nav-link" style="color: #ef4444;">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>

    <div class="mobile-header">
        <button class="sidebar-toggle" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>
        <div style="display: flex; align-items: center; gap: 10px;">
            <img src="{{ asset('img/logo.png') }}" alt="JagoBelajar Logo" style="height: 24px; width: auto;">
            <h1 style="font-family: 'Outfit', sans-serif; font-size: 1.1rem; font-weight: 700; margin: 0;">JagoBelajar Tryout</h1>
        </div>
    </div>

    <div class="main-content">
        <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 40px;">
            <div>
                <h2 style="font-family: 'Outfit', sans-serif; font-size: 1.5rem;">@yield('header_title', 'Overview')</h2>
                <p style="color: var(--text-secondary); font-size: 0.9rem;">Welcome back, {{ auth()->user()->name ?? 'User' }}</p>
            </div>
            <div style="display: flex; align-items: center; gap: 20px;">
                <div style="position: relative;">
                    <i class="fas fa-bell" style="color: var(--text-secondary); font-size: 1.2rem; cursor: pointer;"></i>
                    <span style="position: absolute; top: -5px; right: -5px; width: 10px; height: 10px; background: #ef4444; border-radius: 50%; border: 2px solid #ffffff;"></span>
                </div>
                <div class="glass" style="display: flex; align-items: center; gap: 12px; padding: 8px 16px; border-radius: 50px; cursor: pointer; background: #ffffff; border: 1px solid var(--glass-border);" onclick="document.getElementById('logout-form').submit();">
                    <img src="https://ui-avatars.com/api/?name={{ urlencode(auth()->user()->name ?? 'U') }}&background=3b82f6&color=fff" alt="Avatar" style="width: 32px; height: 32px; border-radius: 50%;">
                    <span style="font-weight: 500; font-size: 0.9rem;">{{ auth()->user()->name ?? 'User' }}</span>
                    <i class="fas fa-sign-out-alt" style="font-size: 0.8rem; color: var(--text-secondary); margin-left: 4px;"></i>
                </div>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                    @csrf
                </form>
            </div>
        </header>

        @yield('content')
    </div>

    <!-- Toast Container -->
    <div class="toast-container" id="toastContainer"></div>

    <!-- Custom Confirm Modal -->
    <div class="modal-overlay confirm-modal" id="confirmModal">
        <div class="modal-content glass animate-fade-in">
            <div class="confirm-icon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 style="margin-bottom: 12px; font-family: 'Outfit', sans-serif;">Apakah Anda yakin?</h3>
            <p id="confirmMessage" style="color: var(--text-secondary); margin-bottom: 32px;">Tindakan ini tidak dapat dibatalkan.</p>
            <div style="display: flex; gap: 12px;">
                <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-primary); flex: 1;" onclick="closeConfirm(false)">Batal</button>
                <button type="button" id="confirmBtn" class="btn-primary" style="background: #ef4444; color: #ffffff; flex: 1;" onclick="closeConfirm(true)">Ya, Hapus</button>
            </div>
        </div>
    </div>

    @stack('scripts')
    <script>
        // Toast System
        function showToast(message, type = 'success') {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'}"></i>
                <span>${message}</span>
            `;
            container.appendChild(toast);

            setTimeout(() => {
                toast.classList.add('fade-out');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Custom Confirm System
        let confirmCallback = null;
        function customConfirm(message, callback, btnText = 'Ya, Hapus', btnColor = '#ef4444') {
            document.getElementById('confirmMessage').innerText = message;
            document.getElementById('confirmBtn').innerText = btnText;
            document.getElementById('confirmBtn').style.background = btnColor;
            document.getElementById('confirmModal').classList.add('active');
            confirmCallback = callback;
        }

        function closeConfirm(result) {
            document.getElementById('confirmModal').classList.remove('active');
            if (result && confirmCallback) {
                confirmCallback();
            }
            confirmCallback = null;
        }

        // Mobile Sidebar Toggle
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
            
            // Prevent body scroll when sidebar is open
            if (sidebar.classList.contains('active')) {
                document.body.style.overflow = 'hidden';
            } else {
                document.body.style.overflow = 'auto';
            }
        }
    </script>
    
    @auth
    <!-- Session Expiry Warning Modal -->
    <div id="session-warning-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.6); z-index:99999; align-items:center; justify-content:center;">
        <div style="background:white; padding:30px; border-radius:12px; max-width:400px; text-align:center; box-shadow: 0 10px 40px rgba(0,0,0,0.3);">
            <h3 style="color:#e53e3e; margin-bottom:10px;">⚠️ Sesi Hampir Berakhir</h3>
            <p style="color:#4a5568; margin-bottom:20px;">Sesi Anda akan segera berakhir. Klik "Lanjutkan" untuk tetap login.</p>
            <button onclick="document.getElementById('session-warning-modal').style.display='none'; window.pingServer();" style="background:#3182ce; color:white; border:none; padding:10px 24px; border-radius:6px; cursor:pointer; margin-right:10px;">Lanjutkan</button>
            <button onclick="window.location.href='/'" style="background:#e53e3e; color:white; border:none; padding:10px 24px; border-radius:6px; cursor:pointer;">Logout</button>
        </div>
    </div>
    
    <script>
    (function() {
        var KEEP_ALIVE_INTERVAL_MS = 10 * 60 * 1000; // 10 menit
        
        window.pingServer = function() {
            fetch('{{ route("keep-alive") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').getAttribute('content') : ''
                },
                credentials: 'same-origin'
            })
            .then(function(response) {
                if (response.status === 401 || response.redirected) {
                    document.getElementById('session-warning-modal').style.display = 'flex';
                }
            })
            .catch(function(err) {
                console.warn('[KeepAlive] Ping failed:', err);
            });
        };
        
        var keepAliveTimer = setInterval(window.pingServer, KEEP_ALIVE_INTERVAL_MS);
        window.addEventListener('beforeunload', function() {
            clearInterval(keepAliveTimer);
        });
    })();
    </script>
    @endauth
</body>
</html>
