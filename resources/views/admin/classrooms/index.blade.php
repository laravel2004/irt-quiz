@extends('layouts.admin')

@section('title', 'Manajemen Classroom')
@section('header_title', 'Manajemen Classroom')

@section('content')
@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>
        {{ $errors->first() }}
    </div>
@endif

<div class="glass animate-fade-in" style="padding: 32px; margin-bottom: 24px;">
    <div class="flex-stack-mobile" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; gap: 20px; flex-wrap: wrap;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Classroom</h3>
            <p style="color: var(--text-secondary); font-size: 0.9rem;">Kelola kelas, mentor (Admin Sesi), mentor utama, dan siswa peserta ujian.</p>
        </div>

        <div class="flex-stack-mobile" style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
            <form method="GET" action="{{ route('admin.classrooms.index') }}" style="display: flex; gap: 8px; align-items: center; margin: 0; flex-wrap: wrap;">
                <div style="position: relative; width: 240px;">
                    <i class="fas fa-search" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-secondary);"></i>
                    <input type="text" name="search" class="form-input" placeholder="Cari nama kelas..." value="{{ request('search') }}" style="padding-left: 40px; margin-bottom: 0;">
                </div>
                <select name="status" class="form-input" style="width: 140px; margin-bottom: 0;" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                <button type="submit" class="btn-primary" style="padding: 10px 14px; flex-shrink: 0; white-space: nowrap;">
                    <i class="fas fa-search"></i> Cari
                </button>
                @if(request('search') || request('status'))
                    <a href="{{ route('admin.classrooms.index') }}" class="btn-primary" style="background: #f1f5f9; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 14px;">
                        Reset
                    </a>
                @endif
            </form>

            <button type="button"
                    onclick="openExportAttendanceModal('xlsx')"
                    class="btn-primary"
                    style="flex-shrink: 0; background: #059669;">
                <i class="fas fa-file-excel"></i> Export Excel
            </button>

            <button type="button"
                    onclick="openExportAttendanceModal('csv')"
                    class="btn-primary"
                    style="flex-shrink: 0; background: #ffffff; color: #0f766e; border: 1px solid #0f766e;">
                <i class="fas fa-file-csv"></i> Export CSV
            </button>

            <a href="{{ route('admin.classrooms.today-schedules.index') }}" class="btn-primary" style="flex-shrink: 0; text-decoration: none; background: #0d9488;">
                <i class="fas fa-calendar-day"></i> Lihat Jadwal
            </a>

            <a href="{{ route('admin.classrooms.create') }}" class="btn-primary" style="flex-shrink: 0; text-decoration: none;">
                <i class="fas fa-plus"></i> Tambah Classroom
            </a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 60px;">ID</th>
                    <th>NAMA CLASS</th>
                    <th>MENTOR (ADMIN SESI)</th>
                    <th style="width: 130px; text-align: center;">SISWA</th>
                    <th style="width: 140px; text-align: center;">PERTEMUAN</th>
                    <th style="width: 130px; text-align: center;">STATUS</th>
                    <th style="width: 160px; text-align: center;">AKSI</th>
                </tr>
            </thead>
            <tbody>
                @forelse($classrooms as $classroom)
                @php
                    $visibleMentors = $classroom->mentors->take(3);
                    $extraMentorsCount = max(0, $classroom->mentors_count - $visibleMentors->count());
                @endphp
                <tr id="row-{{ $classroom->id }}">
                    <td>#{{ $classroom->id }}</td>
                    <td>
                        <div style="font-weight: 600; color: var(--text-primary);">{{ $classroom->name }}</div>
                        @if($classroom->description)
                            <div style="font-size: 0.82rem; color: var(--text-secondary); margin-top: 2px;">
                                {{ \Illuminate\Support\Str::limit($classroom->description, 70) }}
                            </div>
                        @endif
                        @if($classroom->schedule?->formattedTimeRange())
                            <div style="margin-top: 6px;">
                                <span class="badge" style="background: rgba(13, 148, 136, 0.1); color: #0f766e; font-size: 0.76rem; padding: 3px 9px; font-weight: 600;">
                                    <i class="fas fa-clock" style="margin-right: 4px;"></i>{{ $classroom->schedule->formattedTimeRange() }}
                                </span>
                            </div>
                        @endif
                    </td>
                    <td>
                        <div style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center;">
                            @forelse($visibleMentors as $mentor)
                                @if($mentor->pivot->is_priority)
                                    <span class="badge" style="background: rgba(234, 179, 8, 0.15); color: #b45309; border: 1px solid rgba(234, 179, 8, 0.4); font-size: 0.78rem; padding: 4px 10px;">
                                        <i class="fas fa-star" style="margin-right: 4px;"></i>{{ $mentor->name }} (Utama)
                                    </span>
                                @else
                                    <span class="badge" style="background: rgba(139, 92, 246, 0.1); color: #7c3aed; font-size: 0.78rem; padding: 4px 10px;">
                                        {{ $mentor->name }}
                                    </span>
                                @endif
                            @empty
                                <span style="color: var(--text-secondary); font-size: 0.85rem;">-</span>
                            @endforelse
                            @if($extraMentorsCount > 0)
                                <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="badge" style="background: #f1f5f9; color: var(--text-secondary); font-size: 0.76rem; padding: 4px 8px; text-decoration: none;">
                                    +{{ $extraMentorsCount }} lainnya
                                </a>
                            @endif
                        </div>
                    </td>
                    <td style="text-align: center;">
                        <span class="badge" style="background: rgba(59, 130, 246, 0.1); color: #2563eb; font-weight: 600;">
                            {{ number_format($classroom->students_count) }} Siswa
                        </span>
                    </td>
                    <td style="text-align: center;">
                        @if($classroom->total_meetings !== null)
                            @if($classroom->total_meetings > 0)
                                <span class="badge" style="background: rgba(13, 148, 136, 0.12); color: #0f766e; font-weight: 600;">
                                    {{ number_format($classroom->total_meetings) }} Pertemuan
                                </span>
                            @else
                                <span class="badge" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; font-weight: 600;">
                                    0 Pertemuan
                                </span>
                            @endif
                        @else
                            <span style="color: var(--text-secondary); font-size: 0.85rem;">-</span>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        <button type="button"
                                onclick="toggleClassroomStatus({{ $classroom->id }})"
                                title="Klik untuk ubah status"
                                class="badge"
                                style="cursor: pointer; border: none; padding: 6px 12px; font-weight: 600; {{ $classroom->is_active ? 'background: rgba(16, 185, 129, 0.12); color: #059669;' : 'background: rgba(239, 68, 68, 0.12); color: #dc2626;' }}">
                            <i class="fas {{ $classroom->is_active ? 'fa-check-circle' : 'fa-times-circle' }}" style="margin-right: 4px;"></i>
                            {{ $classroom->is_active ? 'Aktif' : 'Nonaktif' }}
                        </button>
                    </td>
                    <td style="text-align: center;">
                        <a href="{{ route('admin.classrooms.show', $classroom->id) }}" class="btn-icon" title="Detail & Kelola Anggota" style="color: #2563eb;">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="{{ route('admin.classrooms.edit', $classroom->id) }}" class="btn-icon" title="Edit Classroom">
                            <i class="fas fa-edit"></i>
                        </a>
                        <button type="button" class="btn-icon delete" onclick="deleteClassroom({{ $classroom->id }})" title="Hapus Classroom">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 40px; color: var(--text-secondary);">
                        Belum ada classroom yang dibuat.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="classroom-pagination" style="margin-top: 24px; display: flex; justify-content: center;">
        {{ $classrooms->links() }}
    </div>
</div>

@php
    $defaultExportStartDate = now('Asia/Jakarta')->startOfMonth()->toDateString();
    $defaultExportEndDate = now('Asia/Jakarta')->endOfMonth()->toDateString();
@endphp

<!-- Modal Filter Export Rekap Presensi (Excel / CSV) -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 500px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk melihat pratinjau di halaman baru atau langsung download (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup" style="flex-shrink: 0;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="exportAttendanceForm" onsubmit="submitExportAttendance(event)">
            <input type="hidden" id="exportFormatInput" name="format" value="xlsx">

            <div class="form-group">
                <label for="exportStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="exportStartDate"
                       name="start_date"
                       class="form-input"
                       value="{{ $defaultExportStartDate }}"
                       required>
            </div>

            <div class="form-group">
                <label for="exportEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="exportEndDate"
                       name="end_date"
                       class="form-input"
                       value="{{ $defaultExportEndDate }}"
                       required>
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">
                    Rentang maksimal 366 hari. Baris paling bawah berisi <strong>TOTAL PERTEMUAN</strong> per mentor.
                </small>
            </div>

            <div id="exportColorLegend" style="padding: 12px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 18px; font-size: 0.82rem; color: var(--text-secondary);">
                <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 6px;">Keterangan Warna Excel:</div>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center;">
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #bbf7d0; border: 1px solid #86efac; display: inline-block;"></span>
                        Sudah Presensi
                    </span>
                    <span style="display: inline-flex; align-items: center; gap: 6px;">
                        <span style="width: 14px; height: 14px; border-radius: 4px; background: #fef08a; border: 1px solid #fde047; display: inline-block;"></span>
                        Ada Jadwal (Belum Presensi)
                    </span>
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <button type="button"
                        class="btn-primary"
                        style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);"
                        onclick="closeExportAttendanceModal()">
                    Batal
                </button>
                <button type="button"
                        id="previewExportBtn"
                        class="btn-primary"
                        style="background: #eff6ff; color: #1d4ed8; border: 1px solid #93c5fd;"
                        onclick="openExportAttendancePreview()">
                    <i class="fas fa-eye"></i> Preview
                </button>
                <button type="submit" id="confirmExportBtn" class="btn-primary" style="background: #059669;">
                    <i class="fas fa-download"></i> Download Excel
                </button>
            </div>
        </form>
    </div>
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
        min-width: 38px !important;
        height: 38px !important;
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
        font-size: 0.88rem !important;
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

    function toggleClassroomStatus(id) {
        fetch(`/admin/classrooms/${id}/toggle-status`, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            }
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

    function deleteClassroom(id) {
        customConfirm('Hapus classroom ini? Data relasi mentor dan siswa di kelas ini juga akan dihapus.', function() {
            fetch(`/admin/classrooms/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                }
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message || 'Classroom berhasil dihapus!');
                    const row = document.getElementById(`row-${id}`);
                    if (row) row.remove();
                } else {
                    showToast(data.message || 'Gagal menghapus classroom.', 'error');
                }
            });
        });
    }

    const exportRecapBaseUrl = "{{ route('admin.classrooms.attendances.export') }}";
    const exportPreviewBaseUrl = "{{ route('admin.classrooms.attendances.preview') }}";

    function validateExportDateRange() {
        const format = document.getElementById('exportFormatInput').value === 'csv' ? 'csv' : 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;

        if (!startDate || !endDate) {
            showToast('Tanggal mulai dan tanggal akhir wajib diisi.', 'error');
            return null;
        }

        if (endDate < startDate) {
            showToast('Tanggal akhir harus sama atau setelah tanggal mulai.', 'error');
            return null;
        }

        const startMs = new Date(`${startDate}T00:00:00`).getTime();
        const endMs = new Date(`${endDate}T00:00:00`).getTime();
        const diffDays = Math.round((endMs - startMs) / (1000 * 60 * 60 * 24));
        if (diffDays > 366) {
            showToast('Rentang tanggal export maksimal 366 hari.', 'error');
            return null;
        }

        return { format, startDate, endDate };
    }

    function openExportAttendanceModal(format) {
        const safeFormat = format === 'csv' ? 'csv' : 'xlsx';
        const isExcel = safeFormat === 'xlsx';

        document.getElementById('exportFormatInput').value = safeFormat;
        document.getElementById('exportModalTitle').innerText = isExcel
            ? 'Export Rekap Presensi (Excel)'
            : 'Export Rekap Presensi (CSV)';

        const legendEl = document.getElementById('exportColorLegend');
        if (legendEl) {
            legendEl.style.display = isExcel ? 'block' : 'none';
        }

        const confirmBtn = document.getElementById('confirmExportBtn');
        if (confirmBtn) {
            confirmBtn.style.background = isExcel ? '#059669' : '#0f766e';
            confirmBtn.innerHTML = isExcel
                ? '<i class="fas fa-file-excel"></i> Download Excel'
                : '<i class="fas fa-file-csv"></i> Download CSV';
        }

        document.getElementById('exportAttendanceModal').classList.add('active');
    }

    function closeExportAttendanceModal() {
        document.getElementById('exportAttendanceModal').classList.remove('active');
    }

    function openExportAttendancePreview() {
        const range = validateExportDateRange();
        if (!range) return;

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        // Simpan query halaman asal (mis. ?page=2) agar tombol Kembali bisa kembali ke posisi semula
        const currentParams = new URLSearchParams(window.location.search);
        if (currentParams.get('page')) {
            params.set('return_page', currentParams.get('page'));
        }
        if (currentParams.get('search')) {
            params.set('return_search', currentParams.get('search'));
        }
        if (currentParams.get('status')) {
            params.set('return_status', currentParams.get('status'));
        }

        closeExportAttendanceModal();
        window.location.href = `${exportPreviewBaseUrl}?${params.toString()}`;
    }

    function submitExportAttendance(event) {
        event.preventDefault();

        const range = validateExportDateRange();
        if (!range) return;

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        closeExportAttendanceModal();
        window.location.href = `${exportRecapBaseUrl}?${params.toString()}`;
    }

    // Tutup modal jika klik area overlay di luar kotak modal
    document.getElementById('exportAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeExportAttendanceModal();
        }
    });
</script>
@endpush
