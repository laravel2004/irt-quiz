@extends('layouts.admin')

@section('title', 'Edit Absensi - ' . $classroom->name)
@section('header_title', 'Edit Absensi Mentor')

@section('content')
@php
    $isFromTodaySchedules = ($redirectTo ?? request('redirect_to')) === 'today_schedules';
    $backUrl = $isFromTodaySchedules
        ? route('admin.classrooms.today-schedules.index')
        : route('admin.classrooms.schedule.edit', $classroom->id);
    $backLabel = $isFromTodaySchedules
        ? 'Kembali ke Jadwal Absensi Hari Ini'
        : 'Kembali ke Jadwal & Absensi';
@endphp
<div style="max-width: 820px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ $backUrl }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> {{ $backLabel }}
        </a>
    </div>

    @if($errors->any())
        <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
            <strong style="display: block; margin-bottom: 6px;">Gagal memperbarui absensi:</strong>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="glass animate-fade-in" style="padding: 32px;">
        <div style="margin-bottom: 24px;">
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Edit Upload Absensi — {{ $classroom->name }}</h3>
            <p style="color: var(--text-secondary); font-size: 0.9rem; margin: 0;">
                Anda dapat mengganti file yang sudah diupload atau melengkapi field yang belum diisi oleh mentor.
            </p>
        </div>

        <!-- Info Pertemuan (Read-only) -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 24px;">
            <div>
                <div style="font-size: 0.76rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Tanggal Pertemuan</div>
                <div style="font-weight: 600; margin-top: 2px;">{{ $attendance->meeting_date->translatedFormat('l, d M Y') }}</div>
                @if($attendance->effectiveTimeRange())
                    <div style="font-size: 0.8rem; color: #0f766e; font-weight: 600; margin-top: 3px;">
                        <i class="fas fa-clock" style="margin-right: 4px;"></i>{{ $attendance->effectiveTimeRange() }}
                    </div>
                @endif
            </div>
            <div>
                <div style="font-size: 0.76rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Mentor Bertugas</div>
                <div style="font-weight: 600; margin-top: 2px;">{{ $attendance->mentor->name ?? '-' }}</div>
            </div>
            <div>
                <div style="font-size: 0.76rem; color: var(--text-secondary); text-transform: uppercase; font-weight: 600;">Waktu Submit</div>
                <div style="font-weight: 600; margin-top: 2px;">{{ $attendance->submitted_at->format('d M Y, H:i') }} WIB</div>
            </div>
        </div>

        <form action="{{ route('admin.classrooms.attendances.update', [$classroom->id, $attendance->id]) }}" method="POST" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <input type="hidden" name="redirect_to" value="{{ $isFromTodaySchedules ? 'today_schedules' : 'schedule' }}">

            <!-- Screenshot Zoom -->
            <div class="form-group">
                <label for="screenshootZoom">Screenshot Zoom</label>
                @if($attendance->screenshoot_zoom)
                    <div style="margin-bottom: 10px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <a href="{{ asset('storage/' . $attendance->screenshoot_zoom) }}" target="_blank" class="badge" style="background: #eff6ff; color: #1d4ed8; text-decoration: none; padding: 6px 12px;">
                            <i class="fas fa-image"></i> Lihat Screenshot Saat Ini
                        </a>
                        <span style="font-size: 0.8rem; color: var(--text-secondary);">Biarkan kosong jika tidak ingin mengganti.</span>
                    </div>
                @endif
                <input type="file"
                       id="screenshootZoom"
                       name="screenshoot_zoom"
                       class="form-input"
                       accept="image/jpeg,image/png,image/webp">
                <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: JPG, PNG, atau WEBP (Maksimal 5 MB).</small>
            </div>

            <!-- Materi Pembelajaran (File / Link) -->
            <div style="padding: 18px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 20px;">
                <div style="font-weight: 600; font-size: 0.92rem; color: var(--text-primary); margin-bottom: 4px;">
                    Materi Pembelajaran <span style="color: #ef4444;">*</span>
                </div>
                <p style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 16px;">
                    Minimal salah satu (<strong>File Materi</strong> atau <strong>Link Materi</strong>) harus tetap terisi.
                </p>

                <div class="form-group" style="margin-bottom: 16px;">
                    <label for="fileMateri">File Materi</label>
                    @if($attendance->file_materi)
                        <div style="margin-bottom: 10px; display: flex; align-items: center; gap: 14px; flex-wrap: wrap;">
                            <a href="{{ asset('storage/' . $attendance->file_materi) }}" target="_blank" class="badge" style="background: #f0fdf4; color: #15803d; text-decoration: none; padding: 6px 12px;">
                                <i class="fas fa-file-download"></i> Lihat File Materi Saat Ini
                            </a>
                            <label style="display: inline-flex; align-items: center; gap: 6px; margin-bottom: 0; font-size: 0.82rem; color: #dc2626; cursor: pointer;">
                                <input type="checkbox" name="remove_file_materi" value="1" {{ old('remove_file_materi') ? 'checked' : '' }} style="width: 15px; height: 15px;">
                                Hapus file materi saat ini
                            </label>
                        </div>
                    @endif
                    <input type="file"
                           id="fileMateri"
                           name="file_materi"
                           class="form-input"
                           accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip">
                    <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Upload file baru untuk menambahkan atau mengganti file lama (PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, ZIP — maks 10 MB).</small>
                </div>

                <div class="form-group" style="margin-bottom: 0;">
                    <label for="linkMateri">Link Materi</label>
                    <input type="url"
                           id="linkMateri"
                           name="link_materi"
                           class="form-input"
                           value="{{ old('link_materi', $attendance->link_materi) }}"
                           placeholder="https://drive.google.com/...">
                </div>
            </div>

            <!-- Link Record Zoom -->
            <div class="form-group">
                <label for="linkRecordZoom">Link Record Zoom <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
                <input type="url"
                       id="linkRecordZoom"
                       name="link_record_zoom"
                       class="form-input"
                       value="{{ old('link_record_zoom', $attendance->link_record_zoom) }}"
                       placeholder="https://zoom.us/rec/...">
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                <a href="{{ $backUrl }}" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); text-decoration: none;">
                    Batal
                </a>
                <button type="submit" class="btn-primary">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
