@extends('layouts.admin')

@section('title', 'Preview Rekap Presensi Classroom')
@section('header_title', 'Preview Rekap Presensi Classroom')

@section('content')
@php
    $isCsv = ($preview['format'] ?? 'xlsx') === 'csv';
    $mentors = $preview['mentors'] ?? [];
    $rows = $preview['rows'] ?? [];
    $summary = $preview['summary'] ?? [];
    $exportParamsBase = [
        'start_date' => $preview['start_date'],
        'end_date' => $preview['end_date'],
    ];
@endphp

<!-- Bar Navigasi Atas & Tombol Download Cepat -->
<div style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
    <a href="{{ $backUrl }}"
       id="backToClassroomsBtn"
       class="btn-primary"
       style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border); text-decoration: none; padding: 10px 16px;">
        <i class="fas fa-arrow-left"></i> Kembali ke Daftar Classroom
    </a>

    <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
        <a href="{{ route('admin.classrooms.attendances.export', array_merge($exportParamsBase, ['format' => 'xlsx'])) }}"
           id="previewDownloadXlsxBtn"
           class="btn-primary"
           style="background: #059669; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-excel"></i> Download Excel
        </a>
        <a href="{{ route('admin.classrooms.attendances.export', array_merge($exportParamsBase, ['format' => 'csv'])) }}"
           id="previewDownloadCsvBtn"
           class="btn-primary"
           style="background: #ffffff; color: #0f766e; border: 1px solid #0f766e; text-decoration: none; padding: 10px 18px;">
            <i class="fas fa-file-csv"></i> Download CSV
        </a>
    </div>
</div>

@if($errors->any())
    <div class="glass animate-fade-in" style="padding: 16px 20px; margin-bottom: 20px; background: rgba(239, 68, 68, 0.1); border-left: 4px solid #ef4444; color: #991b1b;">
        <strong style="display: block; margin-bottom: 6px;">Parameter filter preview tidak valid:</strong>
        <ul style="margin: 0; padding-left: 18px;">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<!-- Filter Rentang Tanggal & Format Preview -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <form method="GET" action="{{ route('admin.classrooms.attendances.preview') }}" style="margin: 0;">
        @foreach($returnParams as $paramKey => $paramValue)
            <input type="hidden" name="{{ $paramKey }}" value="{{ $paramValue }}">
        @endforeach

        <div class="preview-filter-grid">
            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewStartDate">Tanggal Mulai <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="previewStartDate"
                       name="start_date"
                       class="form-input"
                       value="{{ old('start_date', $preview['start_date']) }}"
                       required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewEndDate">Tanggal Akhir <span style="color: #ef4444;">*</span></label>
                <input type="date"
                       id="previewEndDate"
                       name="end_date"
                       class="form-input"
                       value="{{ old('end_date', $preview['end_date']) }}"
                       required>
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="previewFormat">Mode Tampilan Preview</label>
                <select id="previewFormat" name="format" class="form-input" style="margin-bottom: 0;">
                    <option value="xlsx" {{ ! $isCsv ? 'selected' : '' }}>Excel (.xlsx — Berwarna)</option>
                    <option value="csv" {{ $isCsv ? 'selected' : '' }}>CSV (.csv — Teks Polos)</option>
                </select>
            </div>

            <div style="display: flex; align-items: flex-end;">
                <button type="submit" class="btn-primary" style="width: 100%; height: 45px;">
                    <i class="fas fa-sync-alt"></i> Tampilkan Preview
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Kartu Ringkasan -->
<div class="glass animate-fade-in" style="padding: 24px; margin-bottom: 24px;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 16px;">
        <div style="padding: 16px 20px; border-radius: 12px; background: #f8fafc; border: 1px solid var(--glass-border);">
            <div style="font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 4px;">Periode Rekap</div>
            <div style="font-size: 1.05rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: var(--text-primary);">
                {{ $preview['start_date'] }} s/d {{ $preview['end_date'] }}
            </div>
            <div style="font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px;">
                {{ number_format($summary['total_days'] ?? count($rows)) }} Hari
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(59, 130, 246, 0.06); border: 1px solid rgba(59, 130, 246, 0.22);">
            <div style="font-size: 0.8rem; color: #1d4ed8; margin-bottom: 4px;">Jumlah Mentor</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #2563eb;">
                {{ number_format($summary['total_mentors'] ?? count($mentors)) }}
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: rgba(16, 185, 129, 0.06); border: 1px solid rgba(16, 185, 129, 0.25);">
            <div style="font-size: 0.8rem; color: #047857; margin-bottom: 4px;">Total Pertemuan Presensi</div>
            <div style="font-size: 1.6rem; font-weight: 700; font-family: 'Outfit', sans-serif; color: #059669;">
                {{ number_format($summary['total_submitted_meetings'] ?? 0) }}
            </div>
        </div>

        <div style="padding: 16px 20px; border-radius: 12px; background: {{ $isCsv ? 'rgba(15, 118, 110, 0.06)' : 'rgba(5, 150, 105, 0.06)' }}; border: 1px solid {{ $isCsv ? 'rgba(15, 118, 110, 0.25)' : 'rgba(5, 150, 105, 0.25)' }};">
            <div style="font-size: 0.8rem; color: {{ $isCsv ? '#0f766e' : '#047857' }}; margin-bottom: 6px;">Format Preview</div>
            <span class="badge" style="background: {{ $isCsv ? 'rgba(15, 118, 110, 0.14)' : 'rgba(5, 150, 105, 0.14)' }}; color: {{ $isCsv ? '#0f766e' : '#047857' }}; font-size: 0.85rem; padding: 6px 12px; font-weight: 600;">
                <i class="fas {{ $isCsv ? 'fa-file-csv' : 'fa-file-excel' }}" style="margin-right: 5px;"></i>
                {{ $isCsv ? 'CSV (.csv — Teks Polos)' : 'Excel (.xlsx)' }}
            </span>
        </div>
    </div>
</div>

<!-- Tabel Matriks Preview Full-Width -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Matriks Rekap Presensi Mentor</h3>
            <p style="color: var(--text-secondary); font-size: 0.86rem; margin: 0;">
                Baris = tanggal pertemuan (ascending), Kolom = mentor (Admin Sesi), baris paling bawah = <strong>TOTAL PERTEMUAN</strong> sudah presensi.
            </p>
        </div>

        @if(! $isCsv)
            <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: center; padding: 8px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); font-size: 0.82rem; color: var(--text-secondary);">
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 14px; border-radius: 4px; background: #bbf7d0; border: 1px solid #86efac; display: inline-block;"></span>
                    Sudah Presensi
                </span>
                <span style="display: inline-flex; align-items: center; gap: 6px;">
                    <span style="width: 14px; height: 14px; border-radius: 4px; background: #fef08a; border: 1px solid #fde047; display: inline-block;"></span>
                    Ada Jadwal (Belum Presensi)
                </span>
            </div>
        @else
            <div style="padding: 8px 14px; border-radius: 10px; background: #f8fafc; border: 1px solid var(--glass-border); font-size: 0.82rem; color: var(--text-secondary);">
                <i class="fas fa-info-circle" style="margin-right: 5px; color: #0f766e;"></i>
                Mode CSV menampilkan data teks polos tanpa pewarnaan sel sesuai file <code>.csv</code>.
            </div>
        @endif
    </div>

    <div class="preview-matrix-wrapper">
        <table id="recapPreviewTable" class="preview-matrix-table {{ $isCsv ? 'mode-csv' : 'mode-xlsx' }}">
            @if(count($mentors) === 0)
                <thead>
                    <tr>
                        <th class="col-day sticky-col-day">Hari</th>
                        <th class="col-date sticky-col-date">Tanggal</th>
                        <th>Informasi</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td colspan="3" style="text-align: center; padding: 36px; color: var(--text-secondary);">
                            Belum ada mentor (Admin Sesi) yang terdaftar.
                        </td>
                    </tr>
                </tbody>
            @else
                <thead>
                    @if($isCsv)
                        <tr>
                            <th class="col-day sticky-col-day">Hari</th>
                            <th class="col-date sticky-col-date">Tanggal</th>
                            @foreach($mentors as $mentor)
                                <th class="col-mentor">{{ $mentor['name'] }}</th>
                            @endforeach
                        </tr>
                    @else
                        <tr>
                            <th rowspan="2" class="col-day sticky-col-day">Hari</th>
                            <th rowspan="2" class="col-date sticky-col-date">Tanggal</th>
                            <th colspan="{{ count($mentors) }}">Nama Mentor</th>
                        </tr>
                        <tr>
                            @foreach($mentors as $mentor)
                                <th class="col-mentor">{{ $mentor['name'] }}</th>
                            @endforeach
                        </tr>
                    @endif
                </thead>

                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="col-day sticky-col-day">{{ $row['day_name'] }}</td>
                            <td class="col-date sticky-col-date">{{ $row['date'] }}</td>
                            @foreach($row['cells'] as $cell)
                                @php
                                    $statusClass = match ($cell['status']) {
                                        'submitted' => 'cell-submitted',
                                        'pending' => 'cell-pending',
                                        default => 'cell-empty',
                                    };
                                @endphp
                                <td class="col-mentor cell-mentor {{ $statusClass }}">{{ $cell['text'] }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>

                <tfoot>
                    <tr>
                        @if($isCsv)
                            <td class="col-day sticky-col-day">TOTAL PERTEMUAN</td>
                            <td class="col-date sticky-col-date"></td>
                        @else
                            <td colspan="2" class="sticky-col-day">TOTAL PERTEMUAN</td>
                        @endif
                        @foreach($mentors as $mentor)
                            <td class="col-mentor">{{ (int) ($mentor['total_meetings'] ?? 0) }}</td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>

<style>
    .preview-filter-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        align-items: end;
    }
    @media (max-width: 900px) {
        .preview-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (max-width: 560px) {
        .preview-filter-grid {
            grid-template-columns: 1fr;
        }
    }
    .preview-matrix-wrapper {
        max-height: 68vh;
        overflow: auto;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #ffffff;
    }
    .preview-matrix-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 0.84rem;
        color: #0f172a;
    }
    .preview-matrix-table thead {
        position: sticky;
        top: 0;
        z-index: 4;
    }
    .preview-matrix-table tfoot {
        position: sticky;
        bottom: 0;
        z-index: 4;
    }
    .preview-matrix-table th,
    .preview-matrix-table td {
        padding: 9px 12px;
        border-right: 1px solid #cbd5e1;
        border-bottom: 1px solid #cbd5e1;
        vertical-align: middle;
    }
    .preview-matrix-table thead th {
        background: #e2e8f0;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-day {
        min-width: 94px;
        width: 94px;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-date {
        min-width: 114px;
        width: 114px;
        text-align: center;
        white-space: nowrap;
    }
    .preview-matrix-table .col-mentor {
        min-width: 170px;
    }
    .preview-matrix-table .sticky-col-day {
        position: sticky;
        left: 0;
        z-index: 2;
        background: #ffffff;
    }
    .preview-matrix-table .sticky-col-date {
        position: sticky;
        left: 94px;
        z-index: 2;
        background: #ffffff;
    }
    .preview-matrix-table thead .sticky-col-day,
    .preview-matrix-table thead .sticky-col-date {
        z-index: 6;
        background: #e2e8f0;
    }
    .preview-matrix-table tfoot td {
        background: #f1f5f9;
        color: #0f172a;
        font-weight: 700;
        text-align: center;
        border-top: 2px solid #94a3b8;
    }
    .preview-matrix-table tfoot .sticky-col-day,
    .preview-matrix-table tfoot .sticky-col-date {
        z-index: 5;
        background: #f1f5f9;
    }
    /* Mode Excel: Pewarnaan sel hijau & kuning sesuai SimpleXlsxBuilder */
    .preview-matrix-table.mode-xlsx td.cell-submitted {
        background: #bbf7d0;
        color: #166534;
        font-weight: 500;
    }
    .preview-matrix-table.mode-xlsx td.cell-pending {
        background: #fef08a;
        color: #854d0e;
        font-weight: 500;
    }
    .preview-matrix-table.mode-xlsx td.cell-empty {
        background: #ffffff;
    }
    /* Mode CSV: Teks polos tanpa warna sel */
    .preview-matrix-table.mode-csv td.cell-mentor {
        background: #ffffff;
        color: #0f172a;
    }
</style>
@endsection
