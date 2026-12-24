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
</script>
@endpush
