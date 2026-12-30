@extends('layouts.admin')

@section('title', 'Manajemen Classroom')
@section('header_title', 'Manajemen Classroom')

@section('content')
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

<!-- Modal Filter Export Rekap Presensi (Excel / CSV) + Preview -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in export-modal-content" id="exportAttendanceModalContent" style="text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk melihat pratinjau atau mengekspor data (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup" style="flex-shrink: 0;">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <form id="exportAttendanceForm" onsubmit="submitExportAttendance(event)">
            <input type="hidden" id="exportFormatInput" name="format" value="xlsx">

            <div class="export-date-grid">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="exportStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                    <input type="date"
                           id="exportStartDate"
                           name="start_date"
                           class="form-input"
                           value="{{ $defaultExportStartDate }}"
                           required>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="exportEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                    <input type="date"
                           id="exportEndDate"
                           name="end_date"
                           class="form-input"
                           value="{{ $defaultExportEndDate }}"
                           required>
                </div>
            </div>

            <small style="color: var(--text-secondary); display: block; margin: 8px 0 14px 0;">
                Rentang maksimal 366 hari. Baris paling bawah berisi <strong>TOTAL PERTEMUAN</strong> per mentor.
            </small>

            <div id="exportColorLegend" style="padding: 12px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 16px; font-size: 0.82rem; color: var(--text-secondary);">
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

            <!-- Area Preview Matriks Rekap Presensi -->
            <div id="exportPreviewSection" style="display: none; margin-bottom: 18px;">
                <div class="export-preview-header">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span id="exportPreviewModeBadge" class="badge" style="background: rgba(5, 150, 105, 0.12); color: #047857; font-weight: 600;">
                            Preview Excel (.xlsx)
                        </span>
                        <div id="exportPreviewSummary" class="export-preview-summary"></div>
                    </div>
                    <button type="button"
                            onclick="resetExportPreview()"
                            style="background: none; border: none; color: var(--text-secondary); font-size: 0.82rem; cursor: pointer; text-decoration: underline; padding: 2px 4px;">
                        Tutup Preview
                    </button>
                </div>

                <!-- Peringatan jika tanggal diubah setelah preview dimuat -->
                <div id="exportPreviewStaleNotice" class="export-preview-stale" style="display: none;">
                    <span>
                        <i class="fas fa-info-circle" style="margin-right: 6px;"></i>
                        Rentang tanggal berubah. Klik <strong>Preview</strong> untuk memperbarui data pratinjau.
                    </span>
                    <button type="button"
                            onclick="loadExportAttendancePreview()"
                            class="export-preview-refresh-btn">
                        <i class="fas fa-sync-alt"></i> Perbarui Preview
                    </button>
                </div>

                <!-- State Loading -->
                <div id="exportPreviewLoading" class="export-preview-state" style="display: none;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 1.2rem; color: var(--accent); margin-right: 8px;"></i>
                    <span>Memuat preview rekap presensi...</span>
                </div>

                <!-- State Error -->
                <div id="exportPreviewError" class="export-preview-state is-error" style="display: none;"></div>

                <!-- Tabel Matriks Preview -->
                <div id="exportPreviewTableWrapper" class="export-preview-table-wrapper" style="display: none;">
                    <table id="exportPreviewTable" class="export-preview-table"></table>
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
                        onclick="loadExportAttendancePreview()">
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

    /* Export Modal & Preview Matrix Styles */
    .export-modal-content {
        width: 92%;
        max-width: 540px;
        transition: max-width 0.25s ease;
    }
    .export-modal-content.is-expanded {
        width: 95%;
        max-width: 1120px;
    }
    .export-date-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }
    @media (max-width: 640px) {
        .export-date-grid {
            grid-template-columns: 1fr;
        }
    }
    .export-preview-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }
    .export-preview-summary {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 0.78rem;
        color: var(--text-secondary);
    }
    .export-preview-pill {
        background: #f1f5f9;
        color: #334155;
        padding: 3px 9px;
        border-radius: 999px;
        font-weight: 600;
    }
    .export-preview-stale {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        padding: 10px 12px;
        margin-bottom: 10px;
        border-radius: 8px;
        background: #fffbeb;
        border: 1px solid #fcd34d;
        color: #92400e;
        font-size: 0.82rem;
    }
    .export-preview-refresh-btn {
        background: #ffffff;
        color: #92400e;
        border: 1px solid #f59e0b;
        border-radius: 6px;
        padding: 4px 10px;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .export-preview-refresh-btn:hover {
        background: #fef3c7;
    }
    .export-preview-state {
        padding: 28px 16px;
        border-radius: 10px;
        border: 1px solid var(--glass-border);
        background: #f8fafc;
        text-align: center;
        color: var(--text-secondary);
        font-size: 0.88rem;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .export-preview-state.is-error {
        background: #fef2f2;
        border-color: #fecaca;
        color: #b91c1c;
    }
    .export-preview-table-wrapper {
        max-height: 400px;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
    }
    .export-preview-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.8rem;
        color: #0f172a;
    }
    .export-preview-table thead {
        position: sticky;
        top: 0;
        z-index: 4;
    }
    .export-preview-table tfoot {
        position: sticky;
        bottom: 0;
        z-index: 4;
    }
    .export-preview-table th,
    .export-preview-table td {
        padding: 7px 10px;
        border-right: 1px solid #cbd5e1;
        border-bottom: 1px solid #cbd5e1;
        vertical-align: middle;
    }
    .export-preview-table thead th {
        background: #e2e8f0;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-day {
        min-width: 88px;
        width: 88px;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-date {
        min-width: 108px;
        width: 108px;
        text-align: center;
        white-space: nowrap;
    }
    .export-preview-table .col-mentor {
        min-width: 155px;
    }
    .export-preview-table .sticky-col-day {
        position: sticky;
        left: 0;
        z-index: 2;
        background: #ffffff;
    }
    .export-preview-table .sticky-col-date {
        position: sticky;
        left: 88px;
        z-index: 2;
        background: #ffffff;
    }
    .export-preview-table thead .sticky-col-day,
    .export-preview-table thead .sticky-col-date {
        z-index: 6;
        background: #e2e8f0;
    }
    .export-preview-table tfoot td {
        background: #f1f5f9;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        border-top: 2px solid #94a3b8;
    }
    .export-preview-table tfoot .sticky-col-day,
    .export-preview-table tfoot .sticky-col-date {
        z-index: 5;
        background: #f1f5f9;
    }
    /* Mode Excel: Pewarnaan sel hijau & kuning sesuai SimpleXlsxBuilder */
    .export-preview-table.mode-xlsx td.cell-submitted {
        background: #bbf7d0;
        color: #166534;
        font-weight: 500;
    }
    .export-preview-table.mode-xlsx td.cell-pending {
        background: #fef08a;
        color: #854d0e;
        font-weight: 500;
    }
    .export-preview-table.mode-xlsx td.cell-empty {
        background: #ffffff;
    }
    /* Mode CSV: Teks polos tanpa warna sel */
    .export-preview-table.mode-csv td.cell-mentor {
        background: #ffffff;
        color: #0f172a;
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

    let exportPreviewAbortController = null;
    let lastLoadedPreviewKey = null;

    function escapeExportHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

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

    function resetExportPreview() {
        if (exportPreviewAbortController) {
            exportPreviewAbortController.abort();
            exportPreviewAbortController = null;
        }

        lastLoadedPreviewKey = null;

        const modalContent = document.getElementById('exportAttendanceModalContent');
        if (modalContent) modalContent.classList.remove('is-expanded');

        const section = document.getElementById('exportPreviewSection');
        if (section) section.style.display = 'none';

        const loadingEl = document.getElementById('exportPreviewLoading');
        if (loadingEl) loadingEl.style.display = 'none';

        const errorEl = document.getElementById('exportPreviewError');
        if (errorEl) {
            errorEl.style.display = 'none';
            errorEl.innerText = '';
        }

        const staleEl = document.getElementById('exportPreviewStaleNotice');
        if (staleEl) staleEl.style.display = 'none';

        const tableWrapper = document.getElementById('exportPreviewTableWrapper');
        if (tableWrapper) tableWrapper.style.display = 'none';

        const tableEl = document.getElementById('exportPreviewTable');
        if (tableEl) tableEl.innerHTML = '';

        const summaryEl = document.getElementById('exportPreviewSummary');
        if (summaryEl) summaryEl.innerHTML = '';

        const previewBtn = document.getElementById('previewExportBtn');
        if (previewBtn) {
            previewBtn.disabled = false;
            previewBtn.innerHTML = '<i class="fas fa-eye"></i> Preview';
        }
    }

    function checkExportPreviewStale() {
        const staleEl = document.getElementById('exportPreviewStaleNotice');
        if (!staleEl || !lastLoadedPreviewKey) return;

        const format = document.getElementById('exportFormatInput').value === 'csv' ? 'csv' : 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;
        const currentKey = `${format}|${startDate}|${endDate}`;

        staleEl.style.display = currentKey !== lastLoadedPreviewKey ? 'flex' : 'none';
    }

    function openExportAttendanceModal(format) {
        const safeFormat = format === 'csv' ? 'csv' : 'xlsx';
        const isExcel = safeFormat === 'xlsx';

        resetExportPreview();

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
        resetExportPreview();
        document.getElementById('exportAttendanceModal').classList.remove('active');
    }

    function renderExportPreview(data) {
        const isCsv = data.format === 'csv';
        const mentors = Array.isArray(data.mentors) ? data.mentors : [];
        const rows = Array.isArray(data.rows) ? data.rows : [];
        const summary = data.summary || {};

        const modeBadge = document.getElementById('exportPreviewModeBadge');
        if (modeBadge) {
            if (isCsv) {
                modeBadge.style.background = 'rgba(15, 118, 110, 0.12)';
                modeBadge.style.color = '#0f766e';
                modeBadge.innerText = 'Preview CSV (.csv — Teks Polos)';
            } else {
                modeBadge.style.background = 'rgba(5, 150, 105, 0.12)';
                modeBadge.style.color = '#047857';
                modeBadge.innerText = 'Preview Excel (.xlsx)';
            }
        }

        const summaryEl = document.getElementById('exportPreviewSummary');
        if (summaryEl) {
            summaryEl.innerHTML = `
                <span class="export-preview-pill">${escapeExportHtml(data.start_date)} s/d ${escapeExportHtml(data.end_date)}</span>
                <span class="export-preview-pill">${Number(summary.total_days || rows.length)} Hari</span>
                <span class="export-preview-pill">${Number(summary.total_mentors || mentors.length)} Mentor</span>
                <span class="export-preview-pill">Total Presensi: ${Number(summary.total_submitted_meetings || 0)}</span>
            `;
        }

        const tableEl = document.getElementById('exportPreviewTable');
        if (!tableEl) return;

        tableEl.className = `export-preview-table ${isCsv ? 'mode-csv' : 'mode-xlsx'}`;

        if (mentors.length === 0) {
            tableEl.innerHTML = `
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        <th>Informasi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 28px; color: var(--text-secondary);">
                            Belum ada mentor (Admin Sesi) yang terdaftar.
                        </td>
                    </tr>
                </tbody>
            `;
            return;
        }

        // Bangun thead sesuai format (Excel = 2 baris dengan merge Nama Mentor; CSV = 1 baris datar)
        let theadHtml = '';
        if (isCsv) {
            theadHtml = `
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        ${mentors.map(m => `<th class="col-mentor">${escapeExportHtml(m.name)}</th>`).join('')}
                    </tr>
                </thead>
            `;
        } else {
            theadHtml = `
                <thead>
                    <tr>
                        <th rowspan="2" class="col-day sticky-col-day">Hari</th>
                        <th rowspan="2" class="col-date sticky-col-date">Tanggal</th>
                        <th colspan="${mentors.length}">Nama Mentor</th>
                    </tr>
                    <tr>
                        ${mentors.map(m => `<th class="col-mentor">${escapeExportHtml(m.name)}</th>`).join('')}
                    </tr>
                </thead>
            `;
        }

        // Bangun tbody (baris tanggal x kolom mentor)
        const tbodyRowsHtml = rows.map(row => {
            const cells = Array.isArray(row.cells) ? row.cells : [];
            const mentorCellsHtml = cells.map(cell => {
                const statusClass = cell.status === 'submitted'
                    ? 'cell-submitted'
                    : (cell.status === 'pending' ? 'cell-pending' : 'cell-empty');
                return `<td class="col-mentor cell-mentor ${statusClass}">${escapeExportHtml(cell.text)}</td>`;
            }).join('');

            return `
                <tr>
                    <td class="col-day sticky-col-day">${escapeExportHtml(row.day_name)}</td>
                    <td class="col-date sticky-col-date">${escapeExportHtml(row.date)}</td>
                    ${mentorCellsHtml}
                </tr>
            `;
        }).join('');

        // Bangun tfoot (TOTAL PERTEMUAN) sesuai format
        const totalMentorCellsHtml = mentors
            .map(m => `<td class="col-mentor">${Number(m.total_meetings || 0)}</td>`)
            .join('');

        const tfootHtml = isCsv
            ? `
                <tfoot>
                    <tr>
                        <td class="col-day sticky-col-day">TOTAL PERTEMUAN</td>
                        <td class="col-date sticky-col-date"></td>
                        ${totalMentorCellsHtml}
                    </tr>
                </tfoot>
            `
            : `
                <tfoot>
                    <tr>
                        <td colspan="2" class="sticky-col-day">TOTAL PERTEMUAN</td>
                        ${totalMentorCellsHtml}
                    </tr>
                </tfoot>
            `;

        tableEl.innerHTML = `${theadHtml}<tbody>${tbodyRowsHtml}</tbody>${tfootHtml}`;
    }

    async function loadExportAttendancePreview() {
        const range = validateExportDateRange();
        if (!range) return;

        if (exportPreviewAbortController) {
            exportPreviewAbortController.abort();
        }
        const controller = new AbortController();
        exportPreviewAbortController = controller;

        const modalContent = document.getElementById('exportAttendanceModalContent');
        const section = document.getElementById('exportPreviewSection');
        const loadingEl = document.getElementById('exportPreviewLoading');
        const errorEl = document.getElementById('exportPreviewError');
        const staleEl = document.getElementById('exportPreviewStaleNotice');
        const tableWrapper = document.getElementById('exportPreviewTableWrapper');
        const previewBtn = document.getElementById('previewExportBtn');

        if (modalContent) modalContent.classList.add('is-expanded');
        if (section) section.style.display = 'block';
        if (loadingEl) loadingEl.style.display = 'flex';
        if (errorEl) {
            errorEl.style.display = 'none';
            errorEl.innerText = '';
        }
        if (staleEl) staleEl.style.display = 'none';
        if (tableWrapper) tableWrapper.style.display = 'none';

        if (previewBtn) {
            previewBtn.disabled = true;
            previewBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Memuat...';
        }

        const params = new URLSearchParams({
            format: range.format,
            start_date: range.startDate,
            end_date: range.endDate
        });

        try {
            const response = await fetch(`${exportPreviewBaseUrl}?${params.toString()}`, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin',
                signal: controller.signal
            });

            const contentType = response.headers.get('content-type') || '';
            if (response.redirected || !contentType.includes('application/json')) {
                throw new Error('Sesi Anda telah berakhir. Silakan muat ulang halaman dan login kembali.');
            }

            const payload = await response.json();

            if (!response.ok || payload.status !== 'success' || !payload.data) {
                let errorMessage = payload.message || 'Gagal memuat preview rekap presensi.';
                if (payload.data && typeof payload.data === 'object') {
                    const firstErrors = Object.values(payload.data).flat();
                    if (firstErrors.length > 0 && typeof firstErrors[0] === 'string') {
                        errorMessage = firstErrors[0];
                    }
                }
                throw new Error(errorMessage);
            }

            renderExportPreview(payload.data);
            lastLoadedPreviewKey = `${range.format}|${range.startDate}|${range.endDate}`;

            if (loadingEl) loadingEl.style.display = 'none';
            if (tableWrapper) tableWrapper.style.display = 'block';
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            const message = err?.message || 'Terjadi kesalahan saat memuat preview rekap presensi.';
            if (loadingEl) loadingEl.style.display = 'none';
            if (errorEl) {
                errorEl.innerText = message;
                errorEl.style.display = 'flex';
            }
            showToast(message, 'error');
        } finally {
            if (exportPreviewAbortController === controller) {
                exportPreviewAbortController = null;
                if (previewBtn) {
                    previewBtn.disabled = false;
                    previewBtn.innerHTML = '<i class="fas fa-eye"></i> Preview';
                }
            }
        }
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

    // Pantau perubahan tanggal untuk menampilkan peringatan stale jika preview sedang terbuka
    document.getElementById('exportStartDate').addEventListener('change', checkExportPreviewStale);
    document.getElementById('exportEndDate').addEventListener('change', checkExportPreviewStale);

    // Tutup modal jika klik area overlay di luar kotak modal
    document.getElementById('exportAttendanceModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeExportAttendanceModal();
        }
    });
</script>
@endpush
