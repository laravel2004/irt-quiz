@extends('layouts.admin')

@section('title', 'Isi Absensi - ' . $classroom->name)
@section('header_title', 'Form Absensi Mentor')

@section('content')
<div style="max-width: 820px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
            <i class="fas fa-arrow-left"></i> Kembali ke Detail Classroom
        </a>
    </div>

    @if($errors->any())
        <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
            <strong style="display: block; margin-bottom: 6px;">Gagal menyimpan absensi:</strong>
            <ul style="margin: 0; padding-left: 18px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="glass animate-fade-in" style="padding: 32px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 6px;">Absensi Pertemuan — {{ $classroom->name }}</h3>
        <p style="color: var(--text-secondary); font-size: 0.9rem; margin-bottom: 24px;">
            Lengkapi bukti pertemuan di bawah ini. Untuk materi, Anda wajib mengisi minimal salah satu: <strong>File Materi</strong> atau <strong>Link Materi</strong>.
        </p>

        @if($attendance->isSubmitted())
            <div style="padding: 18px; border-radius: 12px; background: rgba(16, 185, 129, 0.1); border: 1px solid #86efac; color: #065f46; margin-bottom: 20px;">
                <i class="fas fa-check-circle" style="margin-right: 6px;"></i>
                Absensi pertemuan ini sudah disubmit pada <strong>{{ $attendance->submitted_at->format('d M Y, H:i') }} WIB</strong>.
            </div>
        @else
            <form action="{{ route('admin-sesi.classrooms.attendances.submit', [$classroom->id, $attendance->id]) }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="form-group">
                    <label for="meetingDate">Tanggal Pertemuan</label>
                    <input type="date"
                           id="meetingDate"
                           class="form-input"
                           value="{{ $attendance->meeting_date->format('Y-m-d') }}"
                           readonly
                           style="background: #f1f5f9; cursor: not-allowed;">
                </div>

                <div class="form-group">
                    <label for="screenshootZoom">Screenshot Zoom <span style="color: #ef4444;">*</span></label>
                    <input type="file"
                           id="screenshootZoom"
                           name="screenshoot_zoom"
                           class="form-input"
                           accept="image/jpeg,image/png,image/webp"
                           required>
                    <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: JPG, PNG, atau WEBP (Maksimal 5 MB).</small>
                </div>

                <div style="padding: 16px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border); margin-bottom: 20px;">
                    <div style="font-weight: 600; font-size: 0.9rem; color: var(--text-primary); margin-bottom: 4px;">
                        Materi Pembelajaran <span style="color: #ef4444;">*</span>
                    </div>
                    <p style="font-size: 0.82rem; color: var(--text-secondary); margin-bottom: 16px;">
                        Isi <strong>salah satu</strong> saja (File Materi <em>atau</em> Link Materi), atau isi keduanya.
                    </p>

                    <div class="form-group" style="margin-bottom: 16px;">
                        <label for="fileMateri">File Materi <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional jika Link Materi diisi)</span></label>
                        <input type="file"
                               id="fileMateri"
                               name="file_materi"
                               class="form-input"
                               accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip">
                        <small style="color: var(--text-secondary); display: block; margin-top: 4px;">Format: PDF, DOC/DOCX, PPT/PPTX, XLS/XLSX, ZIP (Maksimal 10 MB).</small>
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="linkMateri">Link Materi <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional jika File Materi diisi)</span></label>
                        <input type="url"
                               id="linkMateri"
                               name="link_materi"
                               class="form-input"
                               value="{{ old('link_materi') }}"
                               placeholder="https://drive.google.com/...">
                    </div>
                </div>

                <div class="form-group">
                    <label for="linkRecordZoom">Link Record Zoom <span style="font-size: 0.78rem; color: var(--text-secondary);">(Opsional)</span></label>
                    <input type="url"
                           id="linkRecordZoom"
                           name="link_record_zoom"
                           class="form-input"
                           value="{{ old('link_record_zoom') }}"
                           placeholder="https://zoom.us/rec/...">
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px;">
                    <a href="{{ route('admin-sesi.classrooms.show', $classroom->id) }}" class="btn-primary" style="background: #ffffff; border: 1px solid var(--glass-border); color: var(--text-secondary); text-decoration: none;">
                        Batal
                    </a>
                    <button type="submit" class="btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit Absensi
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
