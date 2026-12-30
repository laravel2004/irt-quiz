@extends('layouts.admin')

@section('title', 'Detail Classroom - ' . $classroom->name)
@section('header_title', 'Detail Classroom')

@section('content')
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="{{ route('admin.classrooms.schedule.edit', $classroom->id) }}" class="btn-primary" style="background: #7c3aed; text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-calendar-check"></i> Setting Jadwal
        </a>
        <a href="{{ route('admin.classrooms.edit', $classroom->id) }}" class="btn-primary" style="text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-edit"></i> Edit Classroom
        </a>
    </div>
</div>

<!-- Ringkasan Info Classroom -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
        <div>
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 8px;">
                <h2 style="font-family: 'Outfit', sans-serif; margin: 0;">{{ $classroom->name }}</h2>
                <span class="badge" style="padding: 6px 12px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                    {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </div>
            <p style="color: var(--text-secondary); font-size: 0.92rem; max-width: 720px; margin-bottom: 14px;">
                {{ $classroom->description ?: 'Tidak ada deskripsi.' }}
            </p>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <span class="badge" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; padding: 5px 12px; font-weight: 600;">
                    <i class="fas fa-chalkboard-teacher" style="margin-right: 5px;"></i>{{ number_format($totalMentorsCount) }} Mentor
                </span>
                <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; padding: 5px 12px; font-weight: 600;">
                    <i class="fas fa-user-graduate" style="margin-right: 5px;"></i>{{ number_format($totalStudentsCount) }} Siswa
                </span>
                @if($classroom->total_meetings !== null)
                    <span class="badge" style="padding: 5px 12px; font-weight: 600; {{ $classroom->total_meetings > 0 ? 'background: rgba(13, 148, 136, 0.12); color: #0f766e;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                        <i class="fas fa-calendar-alt" style="margin-right: 5px;"></i>{{ number_format($classroom->total_meetings) }} Pertemuan
                    </span>
                @endif
                @if($classroom->schedule?->formattedTimeRange())
                    <span class="badge" style="background: rgba(13, 148, 136, 0.1); color: #0f766e; padding: 5px 12px; font-weight: 600;">
                        <i class="fas fa-clock" style="margin-right: 5px;"></i>{{ $classroom->schedule->formattedTimeRange() }}
                    </span>
                @endif
            </div>
        </div>

        <button type="button"
                onclick="toggleStatus()"
                class="btn-primary"
                style="background: {{ $classroom->is_active ? '#ef4444' : '#10b981' }};">
            <i class="fas {{ $classroom->is_active ? 'fa-ban' : 'fa-check' }}"></i>
            {{ $classroom->is_active ? 'Nonaktifkan Kelas' : 'Aktifkan Kelas' }}
        </button>
    </div>
</div>

<!-- Section 1: Daftar Mentor (Admin Sesi) -->
<div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">
                Daftar Mentor ({{ number_format($totalMentorsCount) }})
            </h3>
            <p style="color: var(--text-secondary); font-size: 0.85rem;">User dengan role <strong>Admin Sesi</strong> yang mengampu kelas ini.</p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <form id="enrolledMentorSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                @if(request('student_search'))
                    <input type="hidden" name="student_search" value="{{ request('student_search') }}">
                @endif
                @if(request('student_page'))
                    <input type="hidden" name="student_page" value="{{ request('student_page') }}">
                @endif
                <div style="position: relative; width: 220px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledMentorSearchInput"
                           name="mentor_search"
                           class="form-input"
                           value="{{ request('mentor_search') }}"
                           placeholder="Cari mentor di kelas..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('mentor_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'student_search' => request('student_search'), 'student_page' => request('student_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>

            <button type="button" class="btn-primary" onclick="toggleInlinePanel('addMentorPanel')">
                <i class="fas fa-user-plus"></i> Tambah Mentor
            </button>
        </div>
    </div>

    <!-- Inline Panel Tambah Mentor (Tanpa Modal + Debounce 300ms + Load More) -->
    <div id="addMentorPanel" style="display: none; margin-bottom: 24px; padding: 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 10px; flex-wrap: wrap;">
            <strong style="font-size: 0.95rem;">Tambah Mentor (Admin Sesi)</strong>
            <span id="detailSelectedMentorCount" class="badge" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed; font-weight: 600;">0 mentor dipilih</span>
        </div>

        <div style="position: relative; margin-bottom: 8px;">
            <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
            <input type="text" id="detailMentorSearchInput" class="form-input" placeholder="Cari mentor Admin Sesi (ketik nama atau email)..." style="padding-left: 36px; padding-right: 36px; margin-bottom: 0;">
            <i id="detailMentorSpinner" class="fas fa-spinner fa-spin" style="display: none; position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--accent);"></i>
        </div>

        <div id="detailMentorMeta" style="font-size: 0.78rem; color: var(--text-secondary); margin-bottom: 8px;">
            Menampilkan {{ $availableMentors->count() }} dari {{ number_format($availableMentorsTotal) }} mentor tersedia
        </div>

        <div style="border: 1px solid var(--glass-border); border-radius: 10px; background: #ffffff; margin-bottom: 14px;">
            <div id="detailMentorResults" style="max-height: 240px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; padding: 8px;"></div>
            <div id="detailMentorLoadMoreBar" style="display: none; padding: 8px; border-top: 1px solid var(--glass-border); text-align: center;">
                <button type="button" id="detailMentorLoadMoreBtn" onclick="loadMoreDetailMentors()" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 7px 14px; font-size: 0.82rem; width: 100%;">
                    <i class="fas fa-chevron-down"></i> Muat Lebih Banyak
                </button>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); padding: 8px 16px;" onclick="toggleInlinePanel('addMentorPanel')">Tutup</button>
            <button type="button" class="btn-primary" style="padding: 8px 18px;" onclick="submitAddMentors()">
                <i class="fas fa-check"></i> Tambahkan Mentor Terpilih
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>NAMA MENTOR</th>
                    <th>EMAIL</th>
                    <th>STATUS MENTOR</th>
                    <th style="width: 220px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($enrolledMentors as $mentor)
                <tr>
                    <td style="font-weight: 600;">{{ $mentor->name }}</td>
                    <td>{{ $mentor->email }}</td>
                    <td>
                        @if($mentor->pivot->is_priority)
                            <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); padding: 6px 12px; font-weight: 600;">
                                <i class="fas fa-star"></i> Mentor Utama
                            </span>
                        @else
                            <span class="badge" style="background: rgba(100, 116, 139, 0.12); color: #475569; padding: 6px 12px;">
                                Mentor Pendamping
                            </span>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        @if(! $mentor->pivot->is_priority)
                            <button type="button" class="btn-primary" onclick="setPriorityMentor({{ $mentor->id }})" style="padding: 6px 12px; font-size: 0.8rem; background: #f59e0b; margin-right: 6px;">
                                <i class="fas fa-star"></i> Jadikan Utama
                            </button>
                        @endif
                        <button type="button" class="btn-icon delete" onclick="removeMentor({{ $mentor->id }})" title="Hapus dari Kelas">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="4" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                        {{ request('mentor_search') ? 'Tidak ada mentor yang cocok dengan pencarian.' : 'Belum ada mentor di classroom ini.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($enrolledMentors->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $enrolledMentors->firstItem() }}–{{ $enrolledMentors->lastItem() }} dari {{ number_format($enrolledMentors->total()) }} mentor
            </span>
            <div class="classroom-pagination">
                {{ $enrolledMentors->links() }}
            </div>
        </div>
    @endif
</div>

<!-- Section 2: Daftar Siswa (Role Basic) -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">
                Daftar Siswa ({{ number_format($totalStudentsCount) }})
            </h3>
            <p style="color: var(--text-secondary); font-size: 0.85rem;">Peserta ujian dengan role <strong>Basic</strong> yang tergabung di kelas ini.</p>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <form id="enrolledStudentSearchForm" method="GET" action="{{ route('admin.classrooms.show', $classroom->id) }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                @if(request('mentor_search'))
                    <input type="hidden" name="mentor_search" value="{{ request('mentor_search') }}">
                @endif
                @if(request('mentor_page'))
                    <input type="hidden" name="mentor_page" value="{{ request('mentor_page') }}">
                @endif
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="enrolledStudentSearchInput"
                           name="student_search"
                           class="form-input"
                           value="{{ request('student_search') }}"
                           placeholder="Cari siswa (nama/email/HP)..."
                           style="padding: 9px 12px 9px 34px; margin-bottom: 0; font-size: 0.88rem;">
                </div>
                <button type="submit" class="btn-primary" style="padding: 9px 14px; font-size: 0.85rem; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('student_search'))
                    <a href="{{ route('admin.classrooms.show', array_filter(['id' => $classroom->id, 'mentor_search' => request('mentor_search'), 'mentor_page' => request('mentor_page')])) }}"
                       class="btn-primary"
                       style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 9px 12px; font-size: 0.85rem;">
                        Reset
                    </a>
                @endif
            </form>

            <button type="button" class="btn-primary" style="background: #10b981;" onclick="toggleInlinePanel('addStudentPanel')">
                <i class="fas fa-user-plus"></i> Tambah Siswa
            </button>
        </div>
    </div>

    <!-- Inline Panel Tambah Siswa (Tanpa Modal + Debounce 300ms + Load More) -->
    <div id="addStudentPanel" style="display: none; margin-bottom: 24px; padding: 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 10px; flex-wrap: wrap;">
            <strong style="font-size: 0.95rem;">Tambah Siswa (Peserta Basic)</strong>
            <div style="display: flex; gap: 12px; align-items: center;">
                <span id="detailSelectedStudentCount" class="badge" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; font-weight: 600;">0 siswa dipilih</span>
                <button type="button" id="clearDetailStudentsBtn" onclick="clearNewStudents()" style="display: none; background: none; border: none; color: #dc2626; font-size: 0.78rem; cursor: pointer; text-decoration: underline;">
                    Reset Pilihan
                </button>
            </div>
        </div>

        <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 8px; flex-wrap: wrap;">
            <div style="position: relative; flex: 1; min-width: 220px;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                <input type="text" id="detailStudentSearchInput" class="form-input" placeholder="Cari peserta Basic (ketik nama atau email)..." style="padding-left: 36px; padding-right: 36px; margin-bottom: 0;">
                <i id="detailStudentSpinner" class="fas fa-spinner fa-spin" style="display: none; position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--accent);"></i>
            </div>
            <label style="display: flex; align-items: center; gap: 6px; margin-bottom: 0; font-size: 0.84rem; color: var(--text-secondary); cursor: pointer; white-space: nowrap;">
                <input type="checkbox" id="detailSelectAllStudents" onchange="toggleAllDetailStudents(this)" style="width: 15px; height: 15px;">
                Pilih Tampil
            </label>
        </div>

        <div id="detailStudentMeta" style="font-size: 0.78rem; color: var(--text-secondary); margin-bottom: 8px;">
            Menampilkan {{ $availableStudents->count() }} dari {{ number_format($availableStudentsTotal) }} siswa tersedia
        </div>

        <div style="border: 1px solid var(--glass-border); border-radius: 10px; background: #ffffff; margin-bottom: 14px;">
            <div id="detailStudentResults" style="max-height: 260px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; padding: 8px;"></div>
            <div id="detailStudentLoadMoreBar" style="display: none; padding: 8px; border-top: 1px solid var(--glass-border); text-align: center;">
                <button type="button" id="detailStudentLoadMoreBtn" onclick="loadMoreDetailStudents()" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 7px 14px; font-size: 0.82rem; width: 100%;">
                    <i class="fas fa-chevron-down"></i> Muat Lebih Banyak
                </button>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); padding: 8px 16px;" onclick="toggleInlinePanel('addStudentPanel')">Tutup</button>
            <button type="button" class="btn-primary" style="background: #10b981; padding: 8px 18px;" onclick="submitAddStudents()">
                <i class="fas fa-check"></i> Tambahkan Siswa Terpilih
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 60px;">NO</th>
                    <th>NAMA SISWA</th>
                    <th>EMAIL</th>
                    <th>WHATSAPP</th>
                    <th>JENJANG</th>
                    <th style="width: 100px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($enrolledStudents as $student)
                <tr>
                    <td style="color: var(--text-secondary);">{{ $enrolledStudents->firstItem() + $loop->index }}</td>
                    <td style="font-weight: 600;">{{ $student->name }}</td>
                    <td>{{ $student->email }}</td>
                    <td>{{ $student->phone ?? '-' }}</td>
                    <td>{{ $student->jenjang ? strtoupper($student->jenjang) : '-' }}</td>
                    <td style="text-align: center;">
                        <button type="button" class="btn-icon delete" onclick="removeStudent({{ $student->id }})" title="Keluarkan Siswa">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" style="text-align: center; padding: 32px; color: var(--text-secondary);">
                        {{ request('student_search') ? 'Tidak ada siswa yang cocok dengan pencarian.' : 'Belum ada siswa yang terdaftar di classroom ini.' }}
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($enrolledStudents->total() > 0)
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-top: 16px;">
            <span style="font-size: 0.84rem; color: var(--text-secondary);">
                Menampilkan {{ $enrolledStudents->firstItem() }}–{{ $enrolledStudents->lastItem() }} dari {{ number_format($enrolledStudents->total()) }} siswa
            </span>
            <div class="classroom-pagination">
                {{ $enrolledStudents->links() }}
            </div>
        </div>
    @endif
</div>

<style>
    .classroom-pagination .pagination {
        display: flex !important;
        gap: 6px !important;
        list-style: none !important;
        padding: 0 !important;
        margin: 0 !important;
        align-items: center !important;
        justify-content: center !important;
        flex-wrap: wrap !important;
    }
    .classroom-pagination .page-item {
        margin: 0 !important;
    }
    .classroom-pagination .page-item .page-link {
        min-width: 36px !important;
        height: 36px !important;
        padding: 0 10px !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        background: #f8fafc !important;
        border: 1px solid var(--glass-border) !important;
        border-radius: 10px !important;
        color: var(--text-secondary) !important;
        text-decoration: none !important;
        font-weight: 600 !important;
        font-size: 0.85rem !important;
        transition: all 0.2s ease !important;
    }
    .classroom-pagination .page-item.active .page-link {
        background: var(--accent) !important;
        border-color: var(--accent) !important;
        color: #ffffff !important;
        box-shadow: 0 4px 12px rgba(37, 99, 235, 0.25) !important;
    }
    .classroom-pagination .page-item.disabled .page-link {
        opacity: 0.4 !important;
        cursor: not-allowed !important;
    }
    .classroom-pagination .page-item .page-link:hover:not(.disabled):not(.active) {
        background: #eff6ff !important;
        color: var(--accent) !important;
    }
    .classroom-pagination nav > div:first-child {
        display: none !important;
    }
    .classroom-pagination nav > div:last-child {
        display: flex !important;
        justify-content: center !important;
        width: 100% !important;
    }
</style>
@endsection

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const classroomId = {{ $classroom->id }};
    const searchUsersUrl = "{{ route('admin.classrooms.users.search') }}";
    const PER_PAGE = {{ (int) $perPage }};

    const detailMentorState = {
        items: @json($availableMentors),
        page: 1,
        total: {{ (int) $availableMentorsTotal }},
        hasMore: {{ $availableMentorsTotal > $availableMentors->count() ? 'true' : 'false' }},
        keyword: '',
        loading: false,
        abort: null
    };

    const detailStudentState = {
        items: @json($availableStudents),
        page: 1,
        total: {{ (int) $availableStudentsTotal }},
        hasMore: {{ $availableStudentsTotal > $availableStudents->count() ? 'true' : 'false' }},
        keyword: '',
        loading: false,
        abort: null
    };

    const selectedNewMentors = new Set();
    const selectedNewStudents = new Set();

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function debounce(fn, delay = 300) {
        let timer = null;
        return function(...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    function toggleInlinePanel(panelId) {
        const el = document.getElementById(panelId);
        el.style.display = el.style.display === 'none' ? 'block' : 'none';
    }

    function renderDetailMentors() {
        const container = document.getElementById('detailMentorResults');
        const meta = document.getElementById('detailMentorMeta');
        const loadMoreBar = document.getElementById('detailMentorLoadMoreBar');
        const loadMoreBtn = document.getElementById('detailMentorLoadMoreBtn');

        document.getElementById('detailSelectedMentorCount').innerText = `${selectedNewMentors.size} mentor dipilih`;
        meta.innerText = `Menampilkan ${detailMentorState.items.length} dari ${detailMentorState.total.toLocaleString('id-ID')} mentor tersedia`;

        if (!detailMentorState.items.length) {
            container.innerHTML = `<p style="text-align: center; padding: 16px; color: var(--text-secondary); font-size: 0.85rem;">Tidak ada mentor Admin Sesi yang tersedia.</p>`;
            loadMoreBar.style.display = 'none';
            return;
        }

        container.innerHTML = detailMentorState.items.map(mentor => {
            const id = Number(mentor.id);
            const checked = selectedNewMentors.has(id);
            return `
                <label style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; background: ${checked ? '#f5f3ff' : '#ffffff'}; border: 1px solid ${checked ? '#c4b5fd' : '#e2e8f0'}; border-radius: 8px; cursor: pointer;">
                    <input type="checkbox" value="${id}" ${checked ? 'checked' : ''} onchange="toggleNewMentor(${id}, this.checked)" style="width: 16px; height: 16px;">
                    <div>
                        <div style="font-weight: 600; font-size: 0.88rem;">${escapeHtml(mentor.name)}</div>
                        <div style="font-size: 0.76rem; color: var(--text-secondary);">${escapeHtml(mentor.email)}</div>
                    </div>
                </label>
            `;
        }).join('');

        if (detailMentorState.hasMore) {
            const remaining = Math.max(0, detailMentorState.total - detailMentorState.items.length);
            loadMoreBar.style.display = 'block';
            loadMoreBtn.disabled = detailMentorState.loading;
            loadMoreBtn.innerHTML = detailMentorState.loading
                ? `<i class="fas fa-spinner fa-spin"></i> Memuat...`
                : `<i class="fas fa-chevron-down"></i> Muat Lebih Banyak (${remaining.toLocaleString('id-ID')} tersisa)`;
        } else {
            loadMoreBar.style.display = 'none';
        }
    }

    function toggleNewMentor(id, isChecked) {
        if (isChecked) selectedNewMentors.add(id);
        else selectedNewMentors.delete(id);
        renderDetailMentors();
    }

    function renderDetailStudents() {
        const container = document.getElementById('detailStudentResults');
        const meta = document.getElementById('detailStudentMeta');
        const loadMoreBar = document.getElementById('detailStudentLoadMoreBar');
        const loadMoreBtn = document.getElementById('detailStudentLoadMoreBtn');
        const masterCheckbox = document.getElementById('detailSelectAllStudents');
        const clearBtn = document.getElementById('clearDetailStudentsBtn');

        document.getElementById('detailSelectedStudentCount').innerText = `${selectedNewStudents.size.toLocaleString('id-ID')} siswa dipilih`;
        clearBtn.style.display = selectedNewStudents.size > 0 ? 'inline-block' : 'none';
        meta.innerText = `Menampilkan ${detailStudentState.items.length} dari ${detailStudentState.total.toLocaleString('id-ID')} siswa tersedia`;

        if (!detailStudentState.items.length) {
            container.innerHTML = `<p style="text-align: center; padding: 16px; color: var(--text-secondary); font-size: 0.85rem;">Tidak ada peserta Basic yang tersedia.</p>`;
            if (masterCheckbox) masterCheckbox.checked = false;
            loadMoreBar.style.display = 'none';
            return;
        }

        if (masterCheckbox) {
            masterCheckbox.checked = detailStudentState.items.every(s => selectedNewStudents.has(Number(s.id)));
        }

        container.innerHTML = detailStudentState.items.map(student => {
            const id = Number(student.id);
            const checked = selectedNewStudents.has(id);
            const jenjangText = student.jenjang ? ` • ${escapeHtml(student.jenjang.toUpperCase())}` : '';
            return `
                <label style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; background: ${checked ? '#eff6ff' : '#ffffff'}; border: 1px solid ${checked ? '#93c5fd' : '#e2e8f0'}; border-radius: 8px; cursor: pointer;">
                    <input type="checkbox" value="${id}" ${checked ? 'checked' : ''} onchange="toggleNewStudent(${id}, this.checked)" style="width: 16px; height: 16px;">
                    <div>
                        <div style="font-weight: 600; font-size: 0.88rem;">${escapeHtml(student.name)}</div>
                        <div style="font-size: 0.76rem; color: var(--text-secondary);">${escapeHtml(student.email)}${jenjangText}</div>
                    </div>
                </label>
            `;
        }).join('');

        if (detailStudentState.hasMore) {
            const remaining = Math.max(0, detailStudentState.total - detailStudentState.items.length);
            loadMoreBar.style.display = 'block';
            loadMoreBtn.disabled = detailStudentState.loading;
            loadMoreBtn.innerHTML = detailStudentState.loading
                ? `<i class="fas fa-spinner fa-spin"></i> Memuat...`
                : `<i class="fas fa-chevron-down"></i> Muat Lebih Banyak (${remaining.toLocaleString('id-ID')} tersisa)`;
        } else {
            loadMoreBar.style.display = 'none';
        }
    }

    function toggleNewStudent(id, isChecked) {
        if (isChecked) selectedNewStudents.add(id);
        else selectedNewStudents.delete(id);
        renderDetailStudents();
    }

    function toggleAllDetailStudents(masterCheckbox) {
        detailStudentState.items.forEach(student => {
            const id = Number(student.id);
            if (masterCheckbox.checked) selectedNewStudents.add(id);
            else selectedNewStudents.delete(id);
        });
        renderDetailStudents();
    }

    function clearNewStudents() {
        selectedNewStudents.clear();
        renderDetailStudents();
    }

    async function searchDetailUsers(role, keyword, page = 1, append = false) {
        const isMentor = role === 'admin_sesi';
        const state = isMentor ? detailMentorState : detailStudentState;

        if (state.abort) state.abort.abort();
        state.abort = new AbortController();
        state.loading = true;
        state.keyword = keyword;

        const spinner = document.getElementById(isMentor ? 'detailMentorSpinner' : 'detailStudentSpinner');
        spinner.style.display = 'inline-block';
        if (append) {
            isMentor ? renderDetailMentors() : renderDetailStudents();
        }

        try {
            const params = new URLSearchParams({
                role: role,
                search: keyword,
                exclude_classroom_id: String(classroomId),
                page: String(page),
                per_page: String(PER_PAGE)
            });
            const res = await fetch(`${searchUsersUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: state.abort.signal
            });
            const json = await res.json();
            if (json.status === 'success') {
                const incoming = json.data.users || [];
                state.items = append ? state.items.concat(incoming) : incoming;
                state.page = Number(json.data.current_page || page);
                state.total = Number(json.data.total || 0);
                state.hasMore = Boolean(json.data.has_more);
            }
        } catch (err) {
            if (err.name !== 'AbortError') {
                showToast('Gagal melakukan pencarian.', 'error');
            }
        } finally {
            state.loading = false;
            spinner.style.display = 'none';
            isMentor ? renderDetailMentors() : renderDetailStudents();
        }
    }

    function loadMoreDetailMentors() {
        if (detailMentorState.loading || !detailMentorState.hasMore) return;
        searchDetailUsers('admin_sesi', detailMentorState.keyword, detailMentorState.page + 1, true);
    }

    function loadMoreDetailStudents() {
        if (detailStudentState.loading || !detailStudentState.hasMore) return;
        searchDetailUsers('basic', detailStudentState.keyword, detailStudentState.page + 1, true);
    }

    // Debounce 300ms untuk quick-add panels
    document.getElementById('detailMentorSearchInput').addEventListener('input', debounce(function(e) {
        searchDetailUsers('admin_sesi', e.target.value.trim(), 1, false);
    }, 300));

    document.getElementById('detailStudentSearchInput').addEventListener('input', debounce(function(e) {
        searchDetailUsers('basic', e.target.value.trim(), 1, false);
    }, 300));

    // Debounce 400ms untuk auto-submit pencarian tabel mentor & siswa terdaftar
    document.getElementById('enrolledMentorSearchInput').addEventListener('input', debounce(function() {
        document.getElementById('enrolledMentorSearchForm').submit();
    }, 400));

    document.getElementById('enrolledStudentSearchInput').addEventListener('input', debounce(function() {
        document.getElementById('enrolledStudentSearchForm').submit();
    }, 400));

    function toggleStatus() {
        fetch(`/admin/classrooms/${classroomId}/toggle-status`, {
            method: 'PATCH',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengubah status', 'error');
            }
        });
    }

    function submitAddMentors() {
        const mentorIds = Array.from(selectedNewMentors);
        if (mentorIds.length === 0) {
            showToast('Pilih minimal 1 mentor.', 'error');
            return;
        }
        fetch(`/admin/classrooms/${classroomId}/mentors`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ mentor_ids: mentorIds })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal menambahkan mentor.', 'error');
            }
        });
    }

    function setPriorityMentor(userId) {
        fetch(`/admin/classrooms/${classroomId}/mentors/${userId}/priority`, {
            method: 'PATCH',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal mengatur mentor utama.', 'error');
            }
        });
    }

    function removeMentor(userId) {
        customConfirm('Hapus mentor ini dari classroom?', function() {
            fetch(`/admin/classrooms/${classroomId}/mentors/${userId}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(data.message || 'Gagal menghapus mentor.', 'error');
                }
            });
        });
    }

    function submitAddStudents() {
        const studentIds = Array.from(selectedNewStudents);
        if (studentIds.length === 0) {
            showToast('Pilih minimal 1 siswa.', 'error');
            return;
        }
        fetch(`/admin/classrooms/${classroomId}/students`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ student_ids: studentIds })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message);
                setTimeout(() => location.reload(), 400);
            } else {
                showToast(data.message || 'Gagal menambahkan siswa.', 'error');
            }
        });
    }

    function removeStudent(userId) {
        customConfirm('Keluarkan siswa ini dari classroom?', function() {
            fetch(`/admin/classrooms/${classroomId}/students/${userId}`, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message);
                    setTimeout(() => location.reload(), 400);
                } else {
                    showToast(data.message || 'Gagal mengeluarkan siswa.', 'error');
                }
            });
        });
    }

    // Initial render
    renderDetailMentors();
    renderDetailStudents();
</script>
@endpush
