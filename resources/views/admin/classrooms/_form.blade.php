@php
    $isEdit = ($mode ?? 'create') === 'edit';
    $actionUrl = $isEdit ? route('admin.classrooms.update', $classroom->id) : route('admin.classrooms.store');
    $httpMethod = $isEdit ? 'PUT' : 'POST';
    $perPage = $perPage ?? 25;

    $selectedMentorsInit = $isEdit
        ? $classroom->mentors->map(fn ($m) => [
            'id' => $m->id,
            'name' => $m->name,
            'email' => $m->email,
        ])->values()
        : collect();

    $selectedStudentsInit = $isEdit
        ? $classroom->students->map(fn ($s) => [
            'id' => $s->id,
            'name' => $s->name,
            'email' => $s->email,
            'jenjang' => $s->jenjang,
        ])->values()
        : collect();
@endphp

<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>
    @if($isEdit)
        <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-eye"></i> Lihat Detail Classroom
        </a>
    @endif
</div>

<form id="classroomPageForm">
    @csrf

    <!-- Card 1: Informasi Dasar Classroom -->
    <div class="glass animate-fade-in" style="padding: 28px; margin-bottom: 24px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Informasi Classroom</h3>
        <p style="color: var(--text-secondary); font-size: 0.88rem; margin-bottom: 24px;">
            Isi nama kelas, deskripsi, dan status keaktifan kelas. Pemilihan mentor dan siswa bersifat opsional dan bisa diatur kapan saja.
        </p>

        <div class="form-group">
            <label for="classroomName">Nama Class <span style="color: #ef4444;">*</span></label>
            <input type="text"
                   id="classroomName"
                   name="name"
                   class="form-input"
                   value="{{ $isEdit ? $classroom->name : '' }}"
                   placeholder="Contoh: Kelas Intensif UTBK - Batch 1"
                   required>
            <span class="error-msg" id="error-name" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
        </div>

        <div class="form-group">
            <label for="classroomDescription">Deskripsi <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
            <textarea id="classroomDescription"
                      name="description"
                      class="form-input"
                      rows="3"
                      placeholder="Tuliskan deskripsi singkat mengenai kelas ini...">{{ $isEdit ? $classroom->description : '' }}</textarea>
            <span class="error-msg" id="error-description" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
        </div>

        <div class="form-group">
            <label for="classroomTotalMeetings">Jumlah Pertemuan <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
            <input type="number"
                   id="classroomTotalMeetings"
                   name="total_meetings"
                   class="form-input"
                   min="0"
                   max="10000"
                   step="1"
                   value="{{ ($isEdit && $classroom->total_meetings !== null) ? $classroom->total_meetings : '' }}"
                   placeholder="Contoh: 12 (kosongkan jika tidak dibatasi)">
            <small style="color: var(--text-secondary); display: block; margin-top: 4px; font-size: 0.8rem;">
                <i class="fas fa-info-circle" style="margin-right: 4px;"></i>
                Otomatis berkurang <strong>1</strong> setiap kali presensi digenerate, dan bertambah <strong>1</strong> jika transaksi presensi dihapus. Kosongkan jika tidak dibatasi.
            </small>
            <span class="error-msg" id="error-total_meetings" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
        </div>

        <div class="form-group">
            <label style="margin-bottom: 8px; display: block;">
                Jadwal Jam Kelas (WIB) <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span>
            </label>
            <div class="classroom-time-grid" style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px;">
                <div>
                    <label for="classroomStartTime" style="font-size: 0.84rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Mulai</label>
                    <input type="time"
                           id="classroomStartTime"
                           name="start_time"
                           class="form-input"
                           value="{{ $isEdit ? ($classroom->schedule?->formattedStartTime() ?? '') : '' }}"
                           style="margin-bottom: 0;">
                    <span class="error-msg" id="error-start_time" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
                </div>
                <div>
                    <label for="classroomEndTime" style="font-size: 0.84rem; color: var(--text-secondary); margin-bottom: 4px;">Jam Selesai</label>
                    <input type="time"
                           id="classroomEndTime"
                           name="end_time"
                           class="form-input"
                           value="{{ $isEdit ? ($classroom->schedule?->formattedEndTime() ?? '') : '' }}"
                           style="margin-bottom: 0;">
                    <span class="error-msg" id="error-end_time" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
                </div>
            </div>
            <small style="color: var(--text-secondary); display: block; margin-top: 6px; font-size: 0.8rem;">
                <i class="fas fa-clock" style="margin-right: 4px;"></i>
                Jadwal jam ini tersinkronisasi dengan halaman <strong>Setting Jadwal Classroom</strong> dan tetap dapat diubah kapan saja di sana.
            </small>
        </div>

        <div class="form-group" style="margin-bottom: 0; display: flex; align-items: center; gap: 10px;">
            <input type="checkbox"
                   id="classroomIsActive"
                   name="is_active"
                   {{ (! $isEdit || $classroom->is_active) ? 'checked' : '' }}
                   style="width: 18px; height: 18px; cursor: pointer;">
            <label for="classroomIsActive" style="margin-bottom: 0; cursor: pointer; font-weight: 600; color: var(--text-primary);">
                Status Kelas Aktif
            </label>
        </div>
    </div>

    <!-- Card 2 & 3: Grid Pemilihan Mentor & Siswa -->
    <div class="classroom-member-grid" style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; margin-bottom: 24px;">
        <!-- Panel Mentor (Admin Sesi) -->
        <div class="glass animate-fade-in" style="padding: 24px; display: flex; flex-direction: column;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 14px;">
                <div>
                    <h3 style="font-family: 'Outfit', sans-serif; font-size: 1.1rem; margin-bottom: 2px;">
                        Mentor (Admin Sesi) <span style="font-size: 0.78rem; font-weight: 400; color: var(--text-secondary);">(Opsional)</span>
                    </h3>
                    <p style="font-size: 0.82rem; color: var(--text-secondary);">Pilih mentor dan tandai 1 mentor sebagai <strong>Mentor Utama</strong>.</p>
                </div>
                <span id="mentorCountBadge" class="badge" style="background: rgba(139, 92, 246, 0.12); color: #7c3aed; font-weight: 600; white-space: nowrap;">
                    0 dipilih
                </span>
            </div>

            <!-- Mentor Terpilih (Compact & Scrollable) -->
            <div id="selectedMentorsWrapper" style="display: none; margin-bottom: 14px; padding: 12px; border-radius: 10px; background: #fefce8; border: 1px solid #fde68a;">
                <div style="font-size: 0.78rem; font-weight: 600; color: #92400e; margin-bottom: 8px; display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                    <span id="selectedMentorsHeader">Mentor Terpilih (Pilih 1 Utama)</span>
                    <div style="display: flex; gap: 10px;">
                        <button type="button" onclick="clearPriorityMentor()" style="background: none; border: none; color: #b45309; font-size: 0.75rem; cursor: pointer; text-decoration: underline;">
                            Reset Utama
                        </button>
                        <button type="button" onclick="clearAllMentors()" style="background: none; border: none; color: #dc2626; font-size: 0.75rem; cursor: pointer; text-decoration: underline;">
                            Hapus Semua
                        </button>
                    </div>
                </div>
                <div id="selectedMentorsList" style="display: flex; flex-direction: column; gap: 6px; max-height: 190px; overflow-y: auto; padding-right: 2px;"></div>
            </div>

            <!-- Search Mentor (Debounce 300ms) -->
            <div style="position: relative; margin-bottom: 10px;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                <input type="text"
                       id="mentorSearchInput"
                       class="form-input"
                       placeholder="Cari nama atau email mentor (Admin Sesi)..."
                       style="padding-left: 36px; padding-right: 36px; margin-bottom: 0; font-size: 0.9rem;">
                <i id="mentorSearchSpinner" class="fas fa-spinner fa-spin" style="display: none; position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--accent);"></i>
            </div>

            <div id="mentorSearchMeta" style="font-size: 0.78rem; color: var(--text-secondary); margin-bottom: 8px;">
                Menampilkan {{ $initialMentors->count() }} dari {{ number_format($totalMentors) }} mentor
            </div>

            <div style="border: 1px solid var(--glass-border); border-radius: 10px; background: #f8fafc; display: flex; flex-direction: column; flex: 1;">
                <div id="mentorResultsList" style="max-height: 320px; overflow-y: auto; padding: 8px;">
                    <!-- Rendered by JS -->
                </div>
                <div id="mentorLoadMoreBar" style="display: none; padding: 10px; border-top: 1px solid var(--glass-border); text-align: center; background: #ffffff; border-radius: 0 0 10px 10px;">
                    <button type="button" id="mentorLoadMoreBtn" onclick="loadMoreMentors()" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 7px 16px; font-size: 0.82rem; width: 100%;">
                        <i class="fas fa-chevron-down"></i> Muat Lebih Banyak Mentor
                    </button>
                </div>
            </div>

            <span class="error-msg" id="error-mentor_ids" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 6px;"></span>
            <span class="error-msg" id="error-priority_mentor_id" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 4px;"></span>
        </div>

        <!-- Panel Siswa (Role Basic) -->
        <div class="glass animate-fade-in" style="padding: 24px; display: flex; flex-direction: column;">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 14px;">
                <div>
                    <h3 style="font-family: 'Outfit', sans-serif; font-size: 1.1rem; margin-bottom: 2px;">
                        Daftar Siswa (Basic) <span style="font-size: 0.78rem; font-weight: 400; color: var(--text-secondary);">(Opsional)</span>
                    </h3>
                    <p style="font-size: 0.82rem; color: var(--text-secondary);">Cari dan centang peserta ujian dengan role <strong>Basic</strong>.</p>
                </div>
                <span id="studentCountBadge" class="badge" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; font-weight: 600; white-space: nowrap;">
                    0 dipilih
                </span>
            </div>

            <!-- Siswa Terpilih (Compact untuk ratusan siswa) -->
            <div id="selectedStudentsWrapper" style="display: none; margin-bottom: 14px; padding: 12px; border-radius: 10px; background: #eff6ff; border: 1px solid #bfdbfe;">
                <div style="font-size: 0.78rem; font-weight: 600; color: #1e40af; display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <span id="selectedStudentsHeader">Siswa Terpilih</span>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" id="toggleSelectedStudentsBtn" onclick="toggleSelectedStudentsDrawer()" style="background: none; border: none; color: #2563eb; font-size: 0.75rem; cursor: pointer; text-decoration: underline;">
                            Sembunyikan
                        </button>
                        <button type="button" onclick="clearAllStudents()" style="background: none; border: none; color: #dc2626; font-size: 0.75rem; cursor: pointer; text-decoration: underline;">
                            Hapus Semua
                        </button>
                    </div>
                </div>
                <div id="selectedStudentsDrawer" style="margin-top: 8px;">
                    <input type="text"
                           id="selectedStudentsFilterInput"
                           class="form-input"
                           placeholder="Filter siswa terpilih..."
                           style="display: none; padding: 6px 10px; font-size: 0.8rem; margin-bottom: 8px; background: #ffffff;">
                    <div id="selectedStudentsChips" style="display: flex; flex-wrap: wrap; gap: 6px; max-height: 120px; overflow-y: auto;"></div>
                </div>
            </div>

            <!-- Search Siswa (Debounce 300ms) -->
            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 10px;">
                <div style="position: relative; flex: 1;">
                    <i class="fas fa-search" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--text-secondary); font-size: 0.85rem;"></i>
                    <input type="text"
                           id="studentSearchInput"
                           class="form-input"
                           placeholder="Cari nama atau email siswa (Basic)..."
                           style="padding-left: 36px; padding-right: 36px; margin-bottom: 0; font-size: 0.9rem;">
                    <i id="studentSearchSpinner" class="fas fa-spinner fa-spin" style="display: none; position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--accent);"></i>
                </div>
                <label style="display: flex; align-items: center; gap: 6px; margin-bottom: 0; font-size: 0.82rem; cursor: pointer; white-space: nowrap; color: var(--text-secondary);" title="Centang semua siswa yang sedang tampil di hasil pencarian">
                    <input type="checkbox" id="selectAllVisibleStudents" onchange="toggleAllVisibleStudents(this)" style="width: 15px; height: 15px;">
                    Pilih Tampil
                </label>
            </div>

            <div id="studentSearchMeta" style="font-size: 0.78rem; color: var(--text-secondary); margin-bottom: 8px;">
                Menampilkan {{ $initialStudents->count() }} dari {{ number_format($totalStudents) }} siswa
            </div>

            <div style="border: 1px solid var(--glass-border); border-radius: 10px; background: #f8fafc; display: flex; flex-direction: column; flex: 1;">
                <div id="studentResultsList" style="max-height: 320px; overflow-y: auto; padding: 8px;">
                    <!-- Rendered by JS -->
                </div>
                <div id="studentLoadMoreBar" style="display: none; padding: 10px; border-top: 1px solid var(--glass-border); text-align: center; background: #ffffff; border-radius: 0 0 10px 10px;">
                    <button type="button" id="studentLoadMoreBtn" onclick="loadMoreStudents()" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); padding: 7px 16px; font-size: 0.82rem; width: 100%;">
                        <i class="fas fa-chevron-down"></i> Muat Lebih Banyak Siswa
                    </button>
                </div>
            </div>

            <span class="error-msg" id="error-student_ids" style="color: #ef4444; font-size: 0.82rem; display: none; margin-top: 6px;"></span>
        </div>
    </div>

    <!-- Action Bar -->
    <div class="glass" style="padding: 20px 28px; display: flex; justify-content: flex-end; gap: 12px; align-items: center;">
        <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); text-decoration: none;">
            Batal
        </a>
        <button type="submit" id="submitClassroomBtn" class="btn-primary">
            <i class="fas fa-save"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Classroom' }}
        </button>
    </div>
</form>

<style>
    @media (max-width: 960px) {
        .classroom-member-grid {
            grid-template-columns: 1fr !important;
        }
    }
    @media (max-width: 640px) {
        .classroom-time-grid {
            grid-template-columns: 1fr !important;
        }
    }
</style>

@push('scripts')
<script>
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const searchUsersUrl = "{{ route('admin.classrooms.users.search') }}";
    const submitUrl = "{{ $actionUrl }}";
    const submitMethod = "{{ $httpMethod }}";
    const redirectAfterSaveUrl = "{{ $isEdit ? route('admin.classrooms.show', $classroom->id) : route('admin.classrooms.index') }}";
    const PER_PAGE = {{ (int) $perPage }};
    const MAX_CHIPS_COLLAPSED = 12;

    // Pagination & List State
    const mentorState = {
        items: @json($initialMentors),
        page: 1,
        total: {{ (int) $totalMentors }},
        hasMore: {{ $totalMentors > $initialMentors->count() ? 'true' : 'false' }},
        keyword: '',
        loading: false,
        abort: null
    };

    const studentState = {
        items: @json($initialStudents),
        page: 1,
        total: {{ (int) $totalStudents }},
        hasMore: {{ $totalStudents > $initialStudents->count() ? 'true' : 'false' }},
        keyword: '',
        loading: false,
        abort: null
    };

    // Selection State
    const selectedMentors = new Map();
    const selectedStudents = new Map();
    let priorityMentorId = @json($priorityMentorId ?? null);
    let selectedStudentsDrawerOpen = true;
    let showAllSelectedStudentChips = false;
    let selectedStudentsFilterKeyword = '';

    @json($selectedMentorsInit).forEach(m => selectedMentors.set(Number(m.id), m));
    @json($selectedStudentsInit).forEach(s => selectedStudents.set(Number(s.id), s));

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

    /* ======================== MENTOR RENDER & ACTIONS ======================== */
    function renderSelectedMentors() {
        const wrapper = document.getElementById('selectedMentorsWrapper');
        const container = document.getElementById('selectedMentorsList');
        const badge = document.getElementById('mentorCountBadge');
        const header = document.getElementById('selectedMentorsHeader');

        badge.innerText = `${selectedMentors.size} dipilih`;
        header.innerText = `Mentor Terpilih (${selectedMentors.size}) — Pilih 1 Utama`;

        if (selectedMentors.size === 0) {
            wrapper.style.display = 'none';
            container.innerHTML = '';
            return;
        }

        wrapper.style.display = 'block';
        container.innerHTML = Array.from(selectedMentors.values()).map(mentor => {
            const id = Number(mentor.id);
            const isPriority = Number(priorityMentorId) === id;
            return `
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; padding: 6px 10px; background: #ffffff; border: 1px solid ${isPriority ? '#f59e0b' : '#e2e8f0'}; border-radius: 8px;">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 600; font-size: 0.85rem; color: var(--text-primary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(mentor.name)}</div>
                        <div style="font-size: 0.74rem; color: var(--text-secondary); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${escapeHtml(mentor.email)}</div>
                    </div>
                    <label style="display: flex; align-items: center; gap: 5px; margin-bottom: 0; font-size: 0.78rem; font-weight: 600; color: #b45309; cursor: pointer; white-space: nowrap;">
                        <input type="radio" name="priority_mentor_radio" value="${id}" ${isPriority ? 'checked' : ''} onchange="setPriorityMentorId(${id})">
                        <i class="fas fa-star"></i> Utama
                    </label>
                    <button type="button" onclick="removeSelectedMentor(${id})" title="Hapus mentor" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 4px;">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            `;
        }).join('');
    }

    function renderMentorResults() {
        const container = document.getElementById('mentorResultsList');
        const meta = document.getElementById('mentorSearchMeta');
        const loadMoreBar = document.getElementById('mentorLoadMoreBar');
        const loadMoreBtn = document.getElementById('mentorLoadMoreBtn');

        meta.innerText = `Menampilkan ${mentorState.items.length} dari ${mentorState.total.toLocaleString('id-ID')} mentor`;

        if (!mentorState.items.length) {
            container.innerHTML = `<p style="text-align: center; color: var(--text-secondary); font-size: 0.85rem; padding: 24px 12px;">Tidak ada mentor (Admin Sesi) yang cocok.</p>`;
            loadMoreBar.style.display = 'none';
            return;
        }

        container.innerHTML = mentorState.items.map(mentor => {
            const id = Number(mentor.id);
            const checked = selectedMentors.has(id);
            return `
                <label style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; background: ${checked ? '#f5f3ff' : '#ffffff'}; border: 1px solid ${checked ? '#c4b5fd' : '#e2e8f0'}; margin-bottom: 6px; cursor: pointer;">
                    <input type="checkbox" value="${id}" ${checked ? 'checked' : ''} onchange="toggleMentorSelection(${id}, this.checked)" style="width: 16px; height: 16px;">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 600; font-size: 0.88rem; color: var(--text-primary);">${escapeHtml(mentor.name)}</div>
                        <div style="font-size: 0.76rem; color: var(--text-secondary);">${escapeHtml(mentor.email)}</div>
                    </div>
                </label>
            `;
        }).join('');

        if (mentorState.hasMore) {
            const remaining = Math.max(0, mentorState.total - mentorState.items.length);
            loadMoreBar.style.display = 'block';
            loadMoreBtn.disabled = mentorState.loading;
            loadMoreBtn.innerHTML = mentorState.loading
                ? `<i class="fas fa-spinner fa-spin"></i> Memuat...`
                : `<i class="fas fa-chevron-down"></i> Muat Lebih Banyak (${remaining.toLocaleString('id-ID')} tersisa)`;
        } else {
            loadMoreBar.style.display = 'none';
        }
    }

    function toggleMentorSelection(id, isChecked) {
        if (isChecked) {
            const mentor = mentorState.items.find(m => Number(m.id) === id);
            if (mentor) selectedMentors.set(id, mentor);
        } else {
            selectedMentors.delete(id);
            if (Number(priorityMentorId) === id) priorityMentorId = null;
        }
        renderSelectedMentors();
        renderMentorResults();
    }

    function removeSelectedMentor(id) {
        selectedMentors.delete(id);
        if (Number(priorityMentorId) === id) priorityMentorId = null;
        renderSelectedMentors();
        renderMentorResults();
    }

    function setPriorityMentorId(id) {
        priorityMentorId = id;
        renderSelectedMentors();
    }

    function clearPriorityMentor() {
        priorityMentorId = null;
        renderSelectedMentors();
    }

    function clearAllMentors() {
        selectedMentors.clear();
        priorityMentorId = null;
        renderSelectedMentors();
        renderMentorResults();
    }

    /* ======================== STUDENT RENDER & ACTIONS ======================== */
    function toggleSelectedStudentsDrawer() {
        selectedStudentsDrawerOpen = !selectedStudentsDrawerOpen;
        renderSelectedStudents();
    }

    function toggleShowAllStudentChips() {
        showAllSelectedStudentChips = !showAllSelectedStudentChips;
        renderSelectedStudents();
    }

    function renderSelectedStudents() {
        const wrapper = document.getElementById('selectedStudentsWrapper');
        const drawer = document.getElementById('selectedStudentsDrawer');
        const toggleBtn = document.getElementById('toggleSelectedStudentsBtn');
        const filterInput = document.getElementById('selectedStudentsFilterInput');
        const container = document.getElementById('selectedStudentsChips');
        const badge = document.getElementById('studentCountBadge');
        const header = document.getElementById('selectedStudentsHeader');

        badge.innerText = `${selectedStudents.size.toLocaleString('id-ID')} dipilih`;
        header.innerText = `Siswa Terpilih (${selectedStudents.size.toLocaleString('id-ID')})`;

        if (selectedStudents.size === 0) {
            wrapper.style.display = 'none';
            container.innerHTML = '';
            selectedStudentsFilterKeyword = '';
            filterInput.value = '';
            showAllSelectedStudentChips = false;
            return;
        }

        wrapper.style.display = 'block';
        drawer.style.display = selectedStudentsDrawerOpen ? 'block' : 'none';
        toggleBtn.innerText = selectedStudentsDrawerOpen ? 'Sembunyikan' : 'Tampilkan';

        if (!selectedStudentsDrawerOpen) return;

        // Tampilkan mini-filter jika siswa terpilih > 10
        filterInput.style.display = selectedStudents.size > 10 ? 'block' : 'none';

        let allSelected = Array.from(selectedStudents.values());
        if (selectedStudentsFilterKeyword) {
            const kw = selectedStudentsFilterKeyword.toLowerCase();
            allSelected = allSelected.filter(s =>
                (s.name || '').toLowerCase().includes(kw) || (s.email || '').toLowerCase().includes(kw)
            );
        }

        const shouldTruncate = !showAllSelectedStudentChips && allSelected.length > MAX_CHIPS_COLLAPSED;
        const displayed = shouldTruncate ? allSelected.slice(0, MAX_CHIPS_COLLAPSED) : allSelected;

        let html = displayed.map(student => {
            const id = Number(student.id);
            return `
                <span style="display: inline-flex; align-items: center; gap: 6px; background: #ffffff; border: 1px solid #93c5fd; color: #1e40af; padding: 3px 10px; border-radius: 999px; font-size: 0.77rem; font-weight: 500;">
                    ${escapeHtml(student.name)}
                    <button type="button" onclick="removeSelectedStudent(${id})" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 0; font-size: 0.8rem; line-height: 1;">
                        &times;
                    </button>
                </span>
            `;
        }).join('');

        if (shouldTruncate) {
            const hiddenCount = allSelected.length - MAX_CHIPS_COLLAPSED;
            html += `
                <button type="button" onclick="toggleShowAllStudentChips()" style="background: #dbeafe; border: 1px solid #93c5fd; color: #1d4ed8; padding: 3px 10px; border-radius: 999px; font-size: 0.77rem; font-weight: 600; cursor: pointer;">
                    +${hiddenCount.toLocaleString('id-ID')} lainnya (Lihat Semua)
                </button>
            `;
        } else if (showAllSelectedStudentChips && allSelected.length > MAX_CHIPS_COLLAPSED) {
            html += `
                <button type="button" onclick="toggleShowAllStudentChips()" style="background: #f1f5f9; border: 1px solid #cbd5e1; color: #475569; padding: 3px 10px; border-radius: 999px; font-size: 0.77rem; font-weight: 600; cursor: pointer;">
                    Ringkas
                </button>
            `;
        } else if (allSelected.length === 0) {
            html = `<span style="font-size: 0.78rem; color: var(--text-secondary);">Tidak ada siswa terpilih yang cocok dengan filter.</span>`;
        }

        container.innerHTML = html;
    }

    function renderStudentResults() {
        const container = document.getElementById('studentResultsList');
        const meta = document.getElementById('studentSearchMeta');
        const masterCheckbox = document.getElementById('selectAllVisibleStudents');
        const loadMoreBar = document.getElementById('studentLoadMoreBar');
        const loadMoreBtn = document.getElementById('studentLoadMoreBtn');

        meta.innerText = `Menampilkan ${studentState.items.length} dari ${studentState.total.toLocaleString('id-ID')} siswa`;

        if (!studentState.items.length) {
            container.innerHTML = `<p style="text-align: center; color: var(--text-secondary); font-size: 0.85rem; padding: 24px 12px;">Tidak ada siswa (Basic) yang cocok.</p>`;
            if (masterCheckbox) masterCheckbox.checked = false;
            loadMoreBar.style.display = 'none';
            return;
        }

        const allVisibleSelected = studentState.items.every(s => selectedStudents.has(Number(s.id)));
        if (masterCheckbox) masterCheckbox.checked = allVisibleSelected;

        container.innerHTML = studentState.items.map(student => {
            const id = Number(student.id);
            const checked = selectedStudents.has(id);
            const jenjangText = student.jenjang ? ` • ${escapeHtml(student.jenjang.toUpperCase())}` : '';
            return `
                <label style="display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 8px; background: ${checked ? '#eff6ff' : '#ffffff'}; border: 1px solid ${checked ? '#93c5fd' : '#e2e8f0'}; margin-bottom: 6px; cursor: pointer;">
                    <input type="checkbox" value="${id}" ${checked ? 'checked' : ''} onchange="toggleStudentSelection(${id}, this.checked)" style="width: 16px; height: 16px;">
                    <div style="min-width: 0; flex: 1;">
                        <div style="font-weight: 600; font-size: 0.88rem; color: var(--text-primary);">${escapeHtml(student.name)}</div>
                        <div style="font-size: 0.76rem; color: var(--text-secondary);">${escapeHtml(student.email)}${jenjangText}</div>
                    </div>
                </label>
            `;
        }).join('');

        if (studentState.hasMore) {
            const remaining = Math.max(0, studentState.total - studentState.items.length);
            loadMoreBar.style.display = 'block';
            loadMoreBtn.disabled = studentState.loading;
            loadMoreBtn.innerHTML = studentState.loading
                ? `<i class="fas fa-spinner fa-spin"></i> Memuat...`
                : `<i class="fas fa-chevron-down"></i> Muat Lebih Banyak (${remaining.toLocaleString('id-ID')} tersisa)`;
        } else {
            loadMoreBar.style.display = 'none';
        }
    }

    function toggleStudentSelection(id, isChecked) {
        if (isChecked) {
            const student = studentState.items.find(s => Number(s.id) === id);
            if (student) selectedStudents.set(id, student);
        } else {
            selectedStudents.delete(id);
        }
        renderSelectedStudents();
        renderStudentResults();
    }

    function removeSelectedStudent(id) {
        selectedStudents.delete(id);
        renderSelectedStudents();
        renderStudentResults();
    }

    function clearAllStudents() {
        selectedStudents.clear();
        renderSelectedStudents();
        renderStudentResults();
    }

    function toggleAllVisibleStudents(masterCheckbox) {
        studentState.items.forEach(student => {
            const id = Number(student.id);
            if (masterCheckbox.checked) {
                selectedStudents.set(id, student);
            } else {
                selectedStudents.delete(id);
            }
        });
        renderSelectedStudents();
        renderStudentResults();
    }

    /* ======================== AJAX PAGINATED SEARCH (DEBOUNCE 300ms) ======================== */
    async function fetchUsers(role, keyword, page = 1, append = false) {
        const isMentor = role === 'admin_sesi';
        const state = isMentor ? mentorState : studentState;

        if (state.abort) state.abort.abort();
        state.abort = new AbortController();
        state.loading = true;
        state.keyword = keyword;

        const spinner = document.getElementById(isMentor ? 'mentorSearchSpinner' : 'studentSearchSpinner');
        spinner.style.display = 'inline-block';
        if (append) {
            isMentor ? renderMentorResults() : renderStudentResults();
        }

        try {
            const params = new URLSearchParams({
                role: role,
                search: keyword,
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
                showToast(`Gagal memuat daftar ${isMentor ? 'mentor' : 'siswa'}.`, 'error');
            }
        } finally {
            state.loading = false;
            spinner.style.display = 'none';
            isMentor ? renderMentorResults() : renderStudentResults();
        }
    }

    function loadMoreMentors() {
        if (mentorState.loading || !mentorState.hasMore) return;
        fetchUsers('admin_sesi', mentorState.keyword, mentorState.page + 1, true);
    }

    function loadMoreStudents() {
        if (studentState.loading || !studentState.hasMore) return;
        fetchUsers('basic', studentState.keyword, studentState.page + 1, true);
    }

    document.getElementById('mentorSearchInput').addEventListener('input', debounce(function(e) {
        fetchUsers('admin_sesi', e.target.value.trim(), 1, false);
    }, 300));

    document.getElementById('studentSearchInput').addEventListener('input', debounce(function(e) {
        fetchUsers('basic', e.target.value.trim(), 1, false);
    }, 300));

    document.getElementById('selectedStudentsFilterInput').addEventListener('input', debounce(function(e) {
        selectedStudentsFilterKeyword = e.target.value.trim();
        renderSelectedStudents();
    }, 200));

    /* ======================== FORM SUBMIT ======================== */
    function hideErrors() {
        document.querySelectorAll('.error-msg').forEach(el => {
            el.innerText = '';
            el.style.display = 'none';
        });
    }

    document.getElementById('classroomPageForm').addEventListener('submit', function(e) {
        e.preventDefault();
        hideErrors();

        const submitBtn = document.getElementById('submitClassroomBtn');
        submitBtn.disabled = true;

        const totalMeetingsRaw = document.getElementById('classroomTotalMeetings').value.trim();

        const payload = {
            name: document.getElementById('classroomName').value,
            description: document.getElementById('classroomDescription').value,
            total_meetings: totalMeetingsRaw === '' ? null : Number(totalMeetingsRaw),
            is_active: document.getElementById('classroomIsActive').checked,
            start_time: document.getElementById('classroomStartTime').value || null,
            end_time: document.getElementById('classroomEndTime').value || null,
            mentor_ids: Array.from(selectedMentors.keys()),
            priority_mentor_id: priorityMentorId ? Number(priorityMentorId) : null,
            student_ids: Array.from(selectedStudents.keys())
        };

        fetch(submitUrl, {
            method: submitMethod,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message || 'Classroom berhasil disimpan!');
                setTimeout(() => {
                    window.location.href = redirectAfterSaveUrl;
                }, 450);
            } else {
                submitBtn.disabled = false;
                if (data.data && typeof data.data === 'object') {
                    Object.keys(data.data).forEach(field => {
                        const baseField = field.split('.')[0];
                        const errEl = document.getElementById(`error-${baseField}`);
                        if (errEl) {
                            errEl.innerText = data.data[field][0];
                            errEl.style.display = 'block';
                        }
                    });
                }
                showToast(data.message || 'Periksa kembali input Anda.', 'error');
            }
        })
        .catch(() => {
            submitBtn.disabled = false;
            showToast('Gagal memproses permintaan.', 'error');
        });
    });

    // Initial render
    renderSelectedMentors();
    renderMentorResults();
    renderSelectedStudents();
    renderStudentResults();
</script>
@endpush
