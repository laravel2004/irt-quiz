# Rencana Implementasi: Export Data Riwayat Presensi Mentor (Excel & CSV) di `/admin/participants/{id}/attendances`

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Export Data (Excel `.xlsx` dan CSV `.csv`)** pada halaman Riwayat Presensi Mentor (`GET /admin/participants/{id}/attendances`, contoh: `http://localhost:8000/admin/participants/134/attendances`).

Data yang di-export **mengikuti filter yang sedang diterapkan** (`start_date`, `end_date`, `classroom_id`, `status`), **mengambil seluruh data tanpa pagination**, dan berisi kolom: **Tanggal Pertemuan, Classroom, Status (beserta Waktu Absen), serta seluruh Link yang tersedia** (Screenshot Zoom, File Materi, Link Materi, dan Link Record Zoom).

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru.** Seluruh data sudah tersedia di tabel `classroom_attendances` (relasi `classroom`).
> 2. **TIDAK PERLU install package Composer baru** (jangan jalankan `composer require maatwebsite/excel`, `phpoffice/phpspreadsheet`, atau `openspout/openspout`).
>    - **Alasan:** Project ini memakai **Laravel 13**, lingkungan PHP lokal Windows belum tentu mengaktifkan ekstensi `ext-zip`, dan container production dibatasi `memory_limit = 128M`.
>    - **Solusi:** Kita membuat class ringan `App\Services\SimpleXlsxBuilder` (pure PHP + `zlib` bawaan PHP) yang menghasilkan file **`.xlsx` asli (Office Open XML)** yang valid, bisa dibuka langsung di Microsoft Excel, Google Sheets, dan LibreOffice Calc **tanpa peringatan format rusak**, tanpa `ext-zip`, dan hemat memori.
> 3. **Export WAJIB Tanpa Pagination:** Halaman web menggunakan `->paginate(15)`, sedangkan endpoint export **WAJIB** menggunakan `->get()` agar **semua** baris hasil filter ikut ter-export (meskipun user sedang berada di `?page=2`).
> 4. **Query Filter WAJIB Reusable (DRY):** Validasi filter dan builder query pada `ParticipantController::attendances()` dan `ParticipantController::exportAttendances()` **HARUS** memakai private helper method yang sama agar hasil tabel web dan hasil file export selalu 100% sinkron.
> 5. **Kompatibilitas MySQL & SQLite (Test):** Filter tanggal **WAJIB** tetap menggunakan `whereDate('meeting_date', '>=', ...)` dan `whereDate('meeting_date', '<=', ...)` — jangan ubah menjadi `where('meeting_date', ...)`, karena SQLite menyimpan kolom `date` dengan akhiran `00:00:00`.
> 6. **Aturan Kolom Link:** Mengikuti tampilan tabel web (`attendances.blade.php`), 4 link bukti & materi hanya ditampilkan jika status **Sudah Absen** (`$attendance->isSubmitted()`). Jika **Belum Absen** atau kolom link kosong, tampilkan tanda `-`.
> 7. **Urutan Data Export:** Harus sama persis dengan tabel web: `orderByDesc('meeting_date')->orderByDesc('submitted_at')->orderByDesc('id')` (terbaru paling atas).

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (Superadmin)
1. Superadmin membuka halaman Riwayat Presensi Mentor:
   - `GET /admin/participants/{id}/attendances` (contoh: `http://localhost:8000/admin/participants/134/attendances`).
2. Di pojok kanan atas card **Daftar Presensi di Semua Classroom**, tersedia **2 tombol export**:
   - **Export Excel** (warna hijau `#059669`, ikon `fa-file-excel`) $\rightarrow$ mengunduh file `.xlsx`.
   - **Export CSV** (warna putih border teal `#0f766e`, ikon `fa-file-csv`) $\rightarrow$ mengunduh file `.csv`.
3. Superadmin dapat langsung klik export (mengambil **seluruh** riwayat presensi mentor tersebut di semua classroom), **ATAU** menerapkan filter terlebih dahulu:
   - `start_date` (Tanggal Mulai)
   - `end_date` (Tanggal Akhir)
   - `classroom_id` (Classroom tertentu)
   - `status` (`submitted` = Sudah Absen / `pending` = Belum Absen)
4. Setelah klik **Filter**, URL tombol **Export Excel** dan **Export CSV** otomatis menyertakan parameter filter yang sedang aktif (`start_date`, `end_date`, `classroom_id`, `status`) **tanpa** parameter `page`.
5. Ketika Superadmin klik salah satu tombol export:
   - Request dikirim ke `GET /admin/participants/{id}/attendances/export?format=xlsx&...` atau `?format=csv&...`.
   - Server mengambil **semua** data presensi milik mentor tersebut yang cocok dengan filter aktif (**tanpa pagination**).
   - Browser langsung mengunduh file `.xlsx` atau `.csv`.
6. Jika hasil filter kosong (0 baris), export tetap berjalan normal dan menghasilkan file valid berisi baris header (0 baris data) tanpa error 500.

### 1.2. Spesifikasi Kolom File Export (Excel & CSV)

| No | Nama Kolom (Header) | Sumber Data | Format / Nilai Jika Kosong | Contoh Nilai |
| :--- | :--- | :--- | :--- | :--- |
| 1 | `No` | Nomor urut mulai dari `1` | Integer (`1, 2, 3, ...`) | `1` |
| 2 | `Tanggal Pertemuan` | `$attendance->meeting_date` | Format `Y-m-d` (mudah di-sort di Excel); jika null: `-` | `2026-12-10` |
| 3 | `Classroom` | `$attendance->classroom?->name` | Jika classroom null: `-` | `Kelas Matematika` |
| 4 | `Status` | `$attendance->isSubmitted()` | `Sudah Absen` atau `Belum Absen` | `Sudah Absen` |
| 5 | `Waktu Absen` | `$attendance->submitted_at` | Jika submitted: `Y-m-d H:i` + ` WIB`; jika belum: `-` | `2026-12-10 10:00 WIB` |
| 6 | `Link Screenshot Zoom` | `$attendance->screenshoot_zoom` | Hanya jika `isSubmitted()` & terisi: `asset('storage/' . ltrim($path, '/'))`; selain itu: `-` | `http://localhost:8000/storage/attendances/zoom/img.png` |
| 7 | `Link File Materi` | `$attendance->file_materi` | Hanya jika `isSubmitted()` & terisi: `asset('storage/' . ltrim($path, '/'))`; selain itu: `-` | `http://localhost:8000/storage/attendances/materi/modul.pdf` |
| 8 | `Link Materi` | `$attendance->link_materi` | Hanya jika `isSubmitted()` & terisi: URL asli; selain itu: `-` | `https://drive.google.com/dec-10` |
| 9 | `Link Record Zoom` | `$attendance->link_record_zoom` | Hanya jika `isSubmitted()` & terisi: URL asli; selain itu: `-` | `https://zoom.us/rec/share/abc` |

### 1.3. Spesifikasi Format File & Nama File
- **Format Nama File:**
  - Pola dasar: `Presensi_Mentor_{slug_nama_mentor}[_{rentang_tanggal}]_{YYYYMMDD_HHMMSS}.{ext}`
  - Contoh tanpa filter tanggal: `Presensi_Mentor_mentor_budi_20261217_084500.xlsx`
  - Contoh dengan filter `start_date=2026-12-01&end_date=2026-12-31`: `Presensi_Mentor_mentor_budi_2026-12-01_sd_2026-12-31_20261217_084500.csv`
  - Timestamp menggunakan timezone `Asia/Jakarta` (`now('Asia/Jakarta')->format('Ymd_His')`).
- **CSV (`.csv`):**
  - Header HTTP: `Content-Type: text/csv; charset=UTF-8`, `Content-Disposition: attachment; filename="..."`.
  - Diawali **UTF-8 BOM** (`"\xEF\xBB\xBF"`) agar Microsoft Excel di Windows otomatis membaca karakter UTF-8 dengan benar.
  - Dilengkapi proteksi sederhana **CSV Formula Injection** (jika nilai string diawali `=`, `+`, `@`, tab, carriage return, atau `-` yang diikuti karakter lain, tambahkan prefix `'`).
- **Excel (`.xlsx`):**
  - Header HTTP: `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `Content-Disposition: attachment; filename="..."`.
  - Menggunakan format **Office Open XML (`.xlsx`)** asli dengan:
    - Baris header cetak tebal (**Bold**) + background abu-abu muda (`#E2E8F0`) + border tipis.
    - Lebar kolom otomatis (`customWidth`) sesuai panjang konten (min `8`, max `55`).
    - Semua teks menggunakan `inlineStr` dengan XML escaping (`ENT_XML1 | ENT_QUOTES`) sehingga karakter `&`, `<`, `>`, tanda kutip, dan query string URL (`?a=1&b=2`) tidak merusak XML dan tidak pernah dievaluasi sebagai formula berbahaya.

### 1.4. Aturan Hak Akses & Validasi
- Route berada di dalam middleware `AdminMiddleware` + `SuperAdminMiddleware`:
  - Guest (belum login) $\rightarrow$ redirect ke halaman login (`302`).
  - Role `basic`, `admin_sesi`, `admin` $\rightarrow$ **`403 Forbidden`**.
- Target user `{id}`:
  - Jika user tidak ditemukan $\rightarrow$ **`404 Not Found`**.
  - Jika `$mentor->role !== 'admin_sesi'` $\rightarrow$ **`404 Not Found`**.
- Validasi Query Parameter:
  - `format`: `nullable|in:csv,xlsx` (default jika tidak dikirim: `'csv'`). Jika diisi nilai tidak valid seperti `pdf` $\rightarrow$ gagal validasi.
  - `start_date`: `nullable|date`
  - `end_date`: `nullable|date|after_or_equal:start_date`
  - `status`: `nullable|in:submitted,pending`
  - `classroom_id`: `nullable|integer|exists:classrooms,id`

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `app/Services/SimpleXlsxBuilder.php` | File Baru | Builder pure-PHP untuk membentuk binary `.xlsx` (OOXML + ZIP) valid tanpa `ext-zip` dan tanpa package eksternal |
| 2 | `app/Services/MentorAttendanceExportService.php` | File Baru | Service untuk menyusun header, mapping baris presensi (termasuk 4 link), sanitasi CSV, penamaan file, dan mengembalikan response download CSV / XLSX |
| 3 | `routes/web.php` | Edit | Daftarkan route `GET /admin/participants/{id}/attendances/export` (`admin.participants.attendances.export`) di dalam grup `SuperAdminMiddleware` |
| 4 | `app/Http/Controllers/Admin/ParticipantController.php` | Edit | Refactor helper filter & query presensi mentor agar dipakai bersama oleh `attendances()` dan method baru `exportAttendances()` |
| 5 | `resources/views/admin/participants/attendances.blade.php` | Edit | Tambahkan tombol **Export Excel** dan **Export CSV** di header card daftar presensi dengan membawa parameter filter aktif (tanpa `page`) |
| 6 | `tests/Feature/AdminMentorAttendanceExportTest.php` | File Baru | Automated Feature Test untuk hak akses, validasi, export CSV & XLSX tanpa pagination (>15 data), seluruh filter, verifikasi 4 link, dan tombol export di UI |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

Kerjakan tahapan secara berurutan dari atas ke bawah agar setiap langkah bisa langsung diverifikasi tanpa error:

```text
Task 1: Buat SimpleXlsxBuilder (app/Services/SimpleXlsxBuilder.php)
   │
   ▼
Task 2: Buat MentorAttendanceExportService (app/Services/MentorAttendanceExportService.php)
   │
   ▼
Task 3: Daftarkan Route Export (routes/web.php)
   │
   ▼
Task 4: Refactor Filter & Tambah exportAttendances() (app/Http/Controllers/Admin/ParticipantController.php)
   │
   ▼
Task 5: Tambah Tombol Export Excel & CSV di View (resources/views/admin/participants/attendances.blade.php)
   │
   ▼
Checkpoint 1: Verifikasi Route & Manual Download di Browser
   │
   ▼
Task 6: Buat Automated Feature Test (tests/Feature/AdminMentorAttendanceExportTest.php)
   │
   ▼
Checkpoint 2: Jalankan Seluruh Test Suite (php artisan test)
```

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Task 1: Buat `app/Services/SimpleXlsxBuilder.php`

**Dependencies:** None | **Scope:** S (1 file baru)

Buat file baru `app/Services/SimpleXlsxBuilder.php`. Class ini bertugas mengubah array `$headers` dan `$rows` menjadi binary file `.xlsx` (OOXML) standar menggunakan kompresi `DEFLATE` bawaan `zlib` (dengan fallback `STORE` jika `gzdeflate` tidak tersedia).

Salin kode berikut ke `app/Services/SimpleXlsxBuilder.php`:

```php
<?php

namespace App\Services;

class SimpleXlsxBuilder
{
    /**
     * Bangun binary konten file .xlsx (Office Open XML) valid tanpa membutuhkan ext-zip.
     *
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    public function build(array $headers, array $rows, string $sheetName = 'Presensi Mentor'): string
    {
        $safeSheetName = $this->sanitizeSheetName($sheetName);

        $files = [
            '[Content_Types].xml' => $this->contentTypesXml(),
            '_rels/.rels' => $this->rootRelsXml(),
            'xl/workbook.xml' => $this->workbookXml($safeSheetName),
            'xl/_rels/workbook.xml.rels' => $this->workbookRelsXml(),
            'xl/styles.xml' => $this->stylesXml(),
            'xl/worksheets/sheet1.xml' => $this->worksheetXml($headers, $rows),
        ];

        return $this->buildZip($files);
    }

    private function sanitizeSheetName(string $name): string
    {
        // Excel melarang karakter \ / ? * : [ ] dan panjang maksimal 31 karakter
        $clean = preg_replace('/[\\\\\/\?\*\:\[\]]/', ' ', $name) ?? 'Sheet1';
        $clean = trim($clean);

        if ($clean === '') {
            $clean = 'Sheet1';
        }

        return mb_substr($clean, 0, 31);
    }

    private function escapeXml(string $value): string
    {
        // Hapus karakter kontrol XML 1.0 ilegal (kecuali tab, LF, CR)
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function columnLetter(int $index): string
    {
        $letter = '';
        $num = $index + 1;

        while ($num > 0) {
            $mod = ($num - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $num = intdiv($num - 1, 26);
        }

        return $letter;
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(string $sheetName): string
    {
        $escapedName = $this->escapeXml($sheetName);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'
            .'<sheet name="'.$escapedName.'" sheetId="1" r:id="rId1"/>'
            .'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/>'
            .'</border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string|int|float|null>>  $rows
     */
    private function worksheetXml(array $headers, array $rows): string
    {
        $colCount = count($headers);
        $maxLengths = [];

        foreach ($headers as $colIndex => $header) {
            $maxLengths[$colIndex] = mb_strlen((string) $header);
        }

        foreach ($rows as $row) {
            foreach (array_values($row) as $colIndex => $cellValue) {
                $len = mb_strlen((string) ($cellValue ?? ''));
                if (! isset($maxLengths[$colIndex]) || $len > $maxLengths[$colIndex]) {
                    $maxLengths[$colIndex] = $len;
                }
            }
        }

        $colsXml = '';
        if ($colCount > 0) {
            $colsXml .= '<cols>';
            for ($i = 0; $i < $colCount; $i++) {
                $width = min(max(($maxLengths[$i] ?? 10) + 4, 8), 55);
                $colNum = $i + 1;
                $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';

        // Baris 1: Header (style s="1" = bold + background abu-abu muda + border)
        $sheetData .= '<row r="1">';
        foreach ($headers as $colIndex => $header) {
            $cellRef = $this->columnLetter($colIndex).'1';
            $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="1"><is><t xml:space="preserve">'.$this->escapeXml((string) $header).'</t></is></c>';
        }
        $sheetData .= '</row>';

        // Baris 2 dst.: Data (style s="0" = normal + border)
        $rowNum = 2;
        foreach ($rows as $row) {
            $sheetData .= '<row r="'.$rowNum.'">';
            foreach (array_values($row) as $colIndex => $value) {
                $cellRef = $this->columnLetter($colIndex).$rowNum;
                if (is_int($value) || is_float($value)) {
                    $sheetData .= '<c r="'.$cellRef.'" s="0"><v>'.$value.'</v></c>';
                } else {
                    $text = $this->escapeXml((string) ($value ?? ''));
                    $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="0"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }

        $sheetData .= '</sheetData>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .'</worksheet>';
    }

    /**
     * Buat arsip ZIP standar (PKZIP 2.0) dengan kompresi DEFLATE via zlib (tanpa ext-zip).
     *
     * @param  array<string, string>  $files
     */
    private function buildZip(array $files): string
    {
        $localData = '';
        $centralDirectory = '';
        $offset = 0;
        $entryCount = 0;

        $useDeflate = function_exists('gzdeflate');

        foreach ($files as $fileName => $content) {
            $fileNameLength = strlen($fileName);
            $uncompressedLength = strlen($content);
            $crc = crc32($content) & 0xFFFFFFFF;

            if ($useDeflate) {
                $compressed = gzdeflate($content, 6);
                $compressionMethod = 8; // DEFLATE
            } else {
                $compressed = $content;
                $compressionMethod = 0; // STORE
            }

            $compressedLength = strlen($compressed);

            // Local file header (30 bytes + filename)
            $localHeader = pack(
                'VvvvvvVVVvv',
                0x04034B50,          // Local file header signature (PK\x03\x04)
                20,                  // Version needed to extract (2.0)
                0x0800,              // General purpose bit flag (UTF-8 filename)
                $compressionMethod,  // Compression method
                0,                   // File last modification time
                0,                   // File last modification date
                $crc,                // CRC-32
                $compressedLength,   // Compressed size
                $uncompressedLength, // Uncompressed size
                $fileNameLength,     // File name length
                0                    // Extra field length
            );

            $localData .= $localHeader.$fileName.$compressed;

            // Central directory file header (46 bytes + filename)
            $centralDirectory .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,          // Central file header signature (PK\x01\x02)
                20,                  // Version made by
                20,                  // Version needed to extract
                0x0800,              // General purpose bit flag (UTF-8)
                $compressionMethod,  // Compression method
                0,                   // File last modification time
                0,                   // File last modification date
                $crc,                // CRC-32
                $compressedLength,   // Compressed size
                $uncompressedLength, // Uncompressed size
                $fileNameLength,     // File name length
                0,                   // Extra field length
                0,                   // File comment length
                0,                   // Disk number start
                0,                   // Internal file attributes
                0,                   // External file attributes
                $offset              // Relative offset of local header
            ).$fileName;

            $offset = strlen($localData);
            $entryCount++;
        }

        $centralDirLength = strlen($centralDirectory);

        // End of central directory record (22 bytes)
        $eocd = pack(
            'VvvvvVVv',
            0x06054B50,        // End of central dir signature (PK\x05\x06)
            0,                 // Number of this disk
            0,                 // Disk where central directory starts
            $entryCount,       // Total entries on this disk
            $entryCount,       // Total entries
            $centralDirLength, // Size of central directory
            $offset,           // Offset of start of central directory
            0                  // Comment length
        );

        return $localData.$centralDirectory.$eocd;
    }
}
```

**Acceptance Criteria Task 1:**
- [ ] File `app/Services/SimpleXlsxBuilder.php` tersimpan dengan namespace `App\Services`.
- [ ] Tidak ada syntax error (`php -l app/Services/SimpleXlsxBuilder.php`).

---

### Task 2: Buat `app/Services/MentorAttendanceExportService.php`

**Dependencies:** Task 1 | **Scope:** S (1 file baru)

Buat file baru `app/Services/MentorAttendanceExportService.php`. Service ini bertanggung jawab untuk:
1. Menentukan daftar header kolom (konsisten antara CSV dan Excel).
2. Mengubah Collection `ClassroomAttendance` menjadi array baris (termasuk seluruh link yang tersedia bila `isSubmitted()`).
3. Membentuk nama file yang aman (tanpa spasi/karakter ilegal).
4. Menghasilkan response download CSV (`StreamedResponse` dengan UTF-8 BOM + sanitasi formula injection) atau Excel `.xlsx` (`Response` melalui `SimpleXlsxBuilder`).

Salin kode berikut ke `app/Services/MentorAttendanceExportService.php`:

```php
<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MentorAttendanceExportService
{
    public function __construct(
        private readonly SimpleXlsxBuilder $xlsxBuilder
    ) {}

    /**
     * Daftar header kolom yang digunakan oleh CSV dan Excel.
     *
     * @return array<int, string>
     */
    public function headers(): array
    {
        return [
            'No',
            'Tanggal Pertemuan',
            'Classroom',
            'Status',
            'Waktu Absen',
            'Link Screenshot Zoom',
            'Link File Materi',
            'Link Materi',
            'Link Record Zoom',
        ];
    }

    /**
     * Mapping koleksi ClassroomAttendance menjadi baris siap export.
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @return array<int, array<int, string|int>>
     */
    public function mapRows(Collection $attendances): array
    {
        $rows = [];

        foreach ($attendances->values() as $index => $attendance) {
            $isSubmitted = $attendance->isSubmitted();

            $zoomUrl = ($isSubmitted && ! empty($attendance->screenshoot_zoom))
                ? asset('storage/'.ltrim($attendance->screenshoot_zoom, '/'))
                : '-';

            $fileMateriUrl = ($isSubmitted && ! empty($attendance->file_materi))
                ? asset('storage/'.ltrim($attendance->file_materi, '/'))
                : '-';

            $linkMateri = ($isSubmitted && ! empty($attendance->link_materi))
                ? $attendance->link_materi
                : '-';

            $linkRecordZoom = ($isSubmitted && ! empty($attendance->link_record_zoom))
                ? $attendance->link_record_zoom
                : '-';

            $rows[] = [
                $index + 1,
                $attendance->meeting_date ? $attendance->meeting_date->format('Y-m-d') : '-',
                $attendance->classroom?->name ?? '-',
                $isSubmitted ? 'Sudah Absen' : 'Belum Absen',
                $isSubmitted && $attendance->submitted_at
                    ? $attendance->submitted_at->format('Y-m-d H:i').' WIB'
                    : '-',
                $zoomUrl,
                $fileMateriUrl,
                $linkMateri,
                $linkRecordZoom,
            ];
        }

        return $rows;
    }

    /**
     * Buat nama file download yang aman dan informatif.
     *
     * @param  array<string, mixed>  $filters
     */
    public function buildFilename(User $mentor, array $filters, string $extension): string
    {
        $slugName = Str::slug($mentor->name, '_');
        if ($slugName === '') {
            $slugName = 'mentor_'.$mentor->id;
        }

        $dateSuffix = '';
        if (! empty($filters['start_date']) && ! empty($filters['end_date'])) {
            $dateSuffix = '_'.$filters['start_date'].'_sd_'.$filters['end_date'];
        } elseif (! empty($filters['start_date'])) {
            $dateSuffix = '_dari_'.$filters['start_date'];
        } elseif (! empty($filters['end_date'])) {
            $dateSuffix = '_sd_'.$filters['end_date'];
        }

        $timestamp = now('Asia/Jakarta')->format('Ymd_His');

        return "Presensi_Mentor_{$slugName}{$dateSuffix}_{$timestamp}.{$extension}";
    }

    /**
     * Export data presensi dalam format CSV (dengan UTF-8 BOM & proteksi formula injection).
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @param  array<string, mixed>  $filters
     */
    public function exportCsv(User $mentor, Collection $attendances, array $filters = []): StreamedResponse
    {
        $fileName = $this->buildFilename($mentor, $filters, 'csv');
        $headers = $this->headers();
        $rows = $this->mapRows($attendances);

        $responseHeaders = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headers, $rows) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM agar Microsoft Excel otomatis membaca encoding UTF-8 dengan benar
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                $sanitizedRow = array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $row);
                fputcsv($handle, $sanitizedRow);
            }

            fclose($handle);
        }, 200, $responseHeaders);
    }

    /**
     * Export data presensi dalam format Excel (.xlsx asli / OOXML).
     *
     * @param  Collection<int, ClassroomAttendance>  $attendances
     * @param  array<string, mixed>  $filters
     */
    public function exportXlsx(User $mentor, Collection $attendances, array $filters = []): Response
    {
        $fileName = $this->buildFilename($mentor, $filters, 'xlsx');
        $headers = $this->headers();
        $rows = $this->mapRows($attendances);

        $binary = $this->xlsxBuilder->build($headers, $rows, 'Presensi Mentor');

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Content-Length' => (string) strlen($binary),
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    /**
     * Cegah CSV Formula Injection tanpa mengubah tanda '-' tunggal (placeholder kosong).
     */
    private function sanitizeCsvCell(string|int|float|null $value): string
    {
        $text = (string) ($value ?? '');

        if ($text === '' || $text === '-') {
            return $text;
        }

        $firstChar = $text[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
```

**Acceptance Criteria Task 2:**
- [ ] File `app/Services/MentorAttendanceExportService.php` tersimpan dengan namespace `App\Services`.
- [ ] Tidak ada syntax error (`php -l app/Services/MentorAttendanceExportService.php`).

---

### Task 3: Daftarkan Route Export di `routes/web.php`

**Dependencies:** None | **Scope:** XS (1 file)

Buka file `routes/web.php`. Cari blok `// Presensi Mentor (khusus role admin_sesi)` di sekitar baris **104–106** (di dalam grup `SuperAdminMiddleware`):

```php
        // Presensi Mentor (khusus role admin_sesi)
        Route::get('/admin/participants/{id}/attendances', [\App\Http\Controllers\Admin\ParticipantController::class, 'attendances'])->name('admin.participants.attendances');
```

Tambahkan 1 baris route baru **tepat di bawahnya**:

```php
        // Presensi Mentor (khusus role admin_sesi)
        Route::get('/admin/participants/{id}/attendances', [\App\Http\Controllers\Admin\ParticipantController::class, 'attendances'])->name('admin.participants.attendances');
        Route::get('/admin/participants/{id}/attendances/export', [\App\Http\Controllers\Admin\ParticipantController::class, 'exportAttendances'])->name('admin.participants.attendances.export');
```

**Acceptance Criteria Task 3:**
- [ ] Route `admin.participants.attendances.export` berada di dalam middleware `AdminMiddleware` dan `SuperAdminMiddleware`.
- [ ] Perintah `php artisan route:list --path=admin/participants` menampilkan `admin/participants/{id}/attendances/export` tanpa error.

---

### Task 4: Refactor Query Filter & Tambahkan `exportAttendances()` di `app/Http/Controllers/Admin/ParticipantController.php`

**Dependencies:** Task 2, Task 3 | **Scope:** S (1 file)

Buka file `app/Http/Controllers/Admin/ParticipantController.php`.

#### 4.1. Tambahkan `use` import di bagian atas file

Di bawah baris `use App\Jobs\GenerateReportCardAiAnalysisJob;` (sekitar baris **16**), tambahkan 2 baris import berikut:

```php
use App\Services\MentorAttendanceExportService;
use Illuminate\Database\Eloquent\Builder;
```

#### 4.2. Ganti method `attendances()` (sekitar baris **397–473**) dan tambahkan `exportAttendances()` serta 3 private helper

Dengan mengekstrak `findMentorOrAbort()`, `validateAttendanceFilters()`, dan `buildMentorAttendancesQuery()`, logika filter antara tampilan halaman web dan export dijamin **100% identik**.

Ganti seluruh method `attendances(Request $request, int $id)` di bagian bawah `ParticipantController` dengan kode berikut:

```php
    /**
     * Menampilkan riwayat presensi mentor (role admin_sesi) di seluruh classroom
     * dengan filter start_date, end_date, status, dan classroom_id (urut terbaru paling atas).
     */
    public function attendances(Request $request, int $id)
    {
        $mentor = $this->findMentorOrAbort($id);
        $validated = $this->validateAttendanceFilters($request);
        $query = $this->buildMentorAttendancesQuery($mentor, $validated);

        // Hitung ringkasan statistik sesuai filter yang aktif
        $totalCount = (clone $query)->count();
        $submittedCount = (clone $query)->whereNotNull('submitted_at')->count();
        $pendingCount = (clone $query)->whereNull('submitted_at')->count();

        // Urutkan dari data terbaru paling atas (dengan pagination 15/halaman)
        $attendances = $query
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        // Daftar classroom yang pernah memiliki presensi untuk mentor ini (untuk dropdown filter)
        $classroomIds = ClassroomAttendance::where('mentor_id', $mentor->id)
            ->distinct()
            ->pluck('classroom_id');

        $classrooms = Classroom::whereIn('id', $classroomIds)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.participants.attendances', compact(
            'mentor',
            'attendances',
            'classrooms',
            'totalCount',
            'submittedCount',
            'pendingCount'
        ));
    }

    /**
     * Export seluruh riwayat presensi mentor sesuai filter yang diterapkan (TANPA pagination)
     * dalam format Excel (.xlsx) atau CSV (.csv).
     */
    public function exportAttendances(Request $request, int $id, MentorAttendanceExportService $exportService)
    {
        $mentor = $this->findMentorOrAbort($id);
        $validated = $this->validateAttendanceFilters($request, [
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        // Ambil SEMUA data sesuai filter TANPA pagination, urut terbaru paling atas
        $attendances = $this->buildMentorAttendancesQuery($mentor, $validated)
            ->orderByDesc('meeting_date')
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        $format = $validated['format'] ?? 'csv';

        if ($format === 'xlsx') {
            return $exportService->exportXlsx($mentor, $attendances, $validated);
        }

        return $exportService->exportCsv($mentor, $attendances, $validated);
    }

    /**
     * Cari user berdasarkan ID dan pastikan ber-role admin_sesi (mentor).
     */
    private function findMentorOrAbort(int $id): User
    {
        $mentor = User::findOrFail($id);

        if ($mentor->role !== 'admin_sesi') {
            abort(404, 'Riwayat presensi hanya tersedia untuk user dengan role Admin Sesi.');
        }

        return $mentor;
    }

    /**
     * Validasi parameter filter riwayat presensi mentor.
     *
     * @param  array<string, mixed>  $extraRules
     * @return array<string, mixed>
     */
    private function validateAttendanceFilters(Request $request, array $extraRules = []): array
    {
        return $request->validate(array_merge([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:submitted,pending'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
        ], $extraRules), [
            'start_date.date' => 'Format tanggal mulai tidak valid.',
            'end_date.date' => 'Format tanggal akhir tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir tidak boleh lebih kecil dari tanggal mulai.',
            'format.in' => 'Format export harus berupa csv atau xlsx.',
        ]);
    }

    /**
     * Bangun query dasar ClassroomAttendance milik mentor dengan seluruh filter aktif.
     *
     * @param  array<string, mixed>  $filters
     */
    private function buildMentorAttendancesQuery(User $mentor, array $filters): Builder
    {
        $query = ClassroomAttendance::with('classroom')
            ->where('mentor_id', $mentor->id);

        if (! empty($filters['start_date'])) {
            $query->whereDate('meeting_date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('meeting_date', '<=', $filters['end_date']);
        }

        if (! empty($filters['classroom_id'])) {
            $query->where('classroom_id', (int) $filters['classroom_id']);
        }

        if (! empty($filters['status'])) {
            if ($filters['status'] === 'submitted') {
                $query->whereNotNull('submitted_at');
            } else {
                $query->whereNull('submitted_at');
            }
        }

        return $query;
    }
```

**Acceptance Criteria Task 4:**
- [ ] Tidak ada syntax error (`php -l app/Http/Controllers/Admin/ParticipantController.php`).
- [ ] `exportAttendances()` menggunakan `->get()` (bukan `->paginate()`).
- [ ] Test existing `php artisan test --filter=AdminMentorAttendanceHistoryTest` tetap **PASS**.

---

### Task 5: Tambahkan Tombol Export Excel & CSV di `resources/views/admin/participants/attendances.blade.php`

**Dependencies:** Task 3, Task 4 | **Scope:** XS (1 file)

Buka file `resources/views/admin/participants/attendances.blade.php`.

Cari blok header card **Daftar Presensi di Semua Classroom** pada baris **58–66**:

```blade
<!-- Filter & Daftar Presensi di Semua Classroom -->
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="margin-bottom: 20px;">
        <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Presensi di Semua Classroom</h3>
        <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
            Diurutkan mulai dari tanggal pertemuan terbaru. Gunakan filter tanggal untuk menyaring periode tertentu.
        </p>
    </div>
```

Ganti blok baris **58–66** tersebut dengan kode berikut (menyimpan query filter aktif tanpa `page` dan tanpa nilai kosong):

```blade
<!-- Filter & Daftar Presensi di Semua Classroom -->
@php
    $activeExportFilters = array_filter(
        request()->only(['start_date', 'end_date', 'classroom_id', 'status']),
        fn ($value) => filled($value)
    );
@endphp
<div class="glass animate-fade-in" style="padding: 28px;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 20px;">
        <div>
            <h3 style="font-family: 'Outfit', sans-serif; margin-bottom: 4px;">Daftar Presensi di Semua Classroom</h3>
            <p style="color: var(--text-secondary); font-size: 0.88rem; margin: 0;">
                Diurutkan mulai dari tanggal pertemuan terbaru. Gunakan filter tanggal untuk menyaring periode tertentu.
            </p>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('admin.participants.attendances.export', array_merge(['id' => $mentor->id, 'format' => 'xlsx'], $activeExportFilters)) }}"
               class="btn-primary"
               style="background: #059669; color: #ffffff; text-decoration: none; padding: 9px 14px; font-size: 0.85rem;">
                <i class="fas fa-file-excel"></i> Export Excel
            </a>
            <a href="{{ route('admin.participants.attendances.export', array_merge(['id' => $mentor->id, 'format' => 'csv'], $activeExportFilters)) }}"
               class="btn-primary"
               style="background: #ffffff; color: #0f766e; border: 1px solid #0f766e; text-decoration: none; padding: 9px 14px; font-size: 0.85rem;">
                <i class="fas fa-file-csv"></i> Export CSV
            </a>
        </div>
    </div>
```

> **Kenapa menggunakan `array_filter(..., fn ($value) => filled($value))`?**
> Ketika form filter disubmit melalui browser, input yang kosong ikut muncul di URL (misalnya `?start_date=&end_date=&classroom_id=&status=submitted&page=2`).
> Dengan `request()->only(['start_date', 'end_date', 'classroom_id', 'status'])` + `array_filter`, URL tombol export menjadi bersih (hanya membawa filter yang terisi, dan parameter `page` tidak pernah ikut terbawa).

**Acceptance Criteria Task 5:**
- [ ] Tombol **Export Excel** dan **Export CSV** muncul rapi di pojok kanan atas card daftar presensi (responsif `flex-wrap: wrap`).
- [ ] Saat filter diterapkan (misalnya `status=submitted&start_date=2026-12-01&page=2`), kedua URL tombol membawa `status=submitted` dan `start_date=2026-12-01`, dan **tidak** membawa `page=2`.

---

### Checkpoint 1: Verifikasi Route & Manual Cepat

Jalankan perintah berikut di terminal sebelum menulis test:

```bash
php artisan route:list --path=admin/participants
php artisan test --filter=AdminMentorAttendanceHistoryTest
```

Pastikan:
1. Route `admin/participants/{id}/attendances/export` muncul dengan nama `admin.participants.attendances.export`.
2. Seluruh test existing di `AdminMentorAttendanceHistoryTest` tetap **PASS**.

---

### Task 6: Buat Automated Feature Test `tests/Feature/AdminMentorAttendanceExportTest.php`

**Dependencies:** Task 1–5 | **Scope:** M (1 file baru)

Buat file baru `tests/Feature/AdminMentorAttendanceExportTest.php`.

> **Catatan Penting tentang Test XLSX:**
> Jangan gunakan `new \ZipArchive()` di dalam test agar test tetap bisa dijalankan di mesin Windows yang tidak mengaktifkan ekstensi `ext-zip`. Kode test di bawah sudah menyertakan helper pure-PHP `extractXlsxRows(string $binary)` untuk membaca isi XML di dalam file `.xlsx` secara langsung!

Salin kode berikut ke `tests/Feature/AdminMentorAttendanceExportTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMentorAttendanceExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected User $mentor;

    protected User $otherMentor;

    protected User $basicUser;

    protected Classroom $classroomA;

    protected Classroom $classroomB;

    protected ClassroomSchedule $scheduleA;

    protected ClassroomSchedule $scheduleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Budi']);
        $this->otherMentor = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Mentor Lain']);
        $this->basicUser = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Ani']);

        $this->classroomA = Classroom::create(['name' => 'Kelas Matematika & IPA', 'is_active' => true]);
        $this->classroomB = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);

        $this->classroomA->mentors()->attach($this->mentor->id, ['is_priority' => true]);
        $this->classroomB->mentors()->attach($this->mentor->id, ['is_priority' => false]);

        $this->scheduleA = ClassroomSchedule::create([
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'is_monday' => true,
        ]);
        $this->scheduleB = ClassroomSchedule::create([
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'is_wednesday' => true,
        ]);
    }

    public function test_only_superadmin_can_export_and_non_admin_sesi_target_returns_404(): void
    {
        // Guest diarahkan ke login
        $this->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'csv']))
            ->assertRedirect(route('login'));

        // Role admin_sesi dan basic -> 403 Forbidden
        $this->actingAs($this->mentor)
            ->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'csv']))
            ->assertForbidden();

        $this->actingAs($this->basicUser)
            ->get(route('admin.participants.attendances.export', ['id' => $this->mentor->id, 'format' => 'xlsx']))
            ->assertForbidden();

        // Target user bukan admin_sesi -> 404 Not Found
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', ['id' => $this->basicUser->id, 'format' => 'csv']))
            ->assertNotFound();
    }

    public function test_export_validates_format_and_date_range(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'pdf',
            ]))
            ->assertSessionHasErrors('format');

        $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
                'start_date' => '2026-12-20',
                'end_date' => '2026-12-10',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_attendances_page_renders_export_links_preserving_active_filters_without_page(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances', [
                'id' => $this->mentor->id,
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'classroom_id' => $this->classroomA->id,
                'status' => 'submitted',
                'page' => 2,
            ]));

        $response->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Export CSV');

        $expectedXlsxUrl = route('admin.participants.attendances.export', [
            'id' => $this->mentor->id,
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'classroom_id' => $this->classroomA->id,
            'status' => 'submitted',
        ]);
        $expectedCsvUrl = route('admin.participants.attendances.export', [
            'id' => $this->mentor->id,
            'format' => 'csv',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'classroom_id' => $this->classroomA->id,
            'status' => 'submitted',
        ]);

        $response->assertSee($expectedXlsxUrl)
            ->assertSee($expectedCsvUrl);

        // Pastikan link export tidak mengandung parameter page=2
        $html = $response->getContent();
        $this->assertStringNotContainsString('/attendances/export?format=xlsx&amp;start_date=2026-12-01&amp;end_date=2026-12-31&amp;classroom_id='.$this->classroomA->id.'&amp;status=submitted&amp;page=2', $html);
    }

    public function test_export_csv_returns_all_rows_without_pagination_and_includes_all_available_links(): void
    {
        // Buat 20 baris presensi (> batas pagination 15) untuk mentor ini
        for ($day = 1; $day <= 20; $day++) {
            $date = sprintf('2026-11-%02d', $day);
            $isSubmitted = $day % 2 === 0;

            ClassroomAttendance::create([
                'schedule_id' => $this->scheduleA->id,
                'classroom_id' => $this->classroomA->id,
                'mentor_id' => $this->mentor->id,
                'meeting_date' => $date,
                'screenshoot_zoom' => $isSubmitted ? "attendances/zoom/zoom-{$day}.png" : null,
                'file_materi' => $isSubmitted ? "attendances/materi/materi-{$day}.pdf" : null,
                'link_materi' => $isSubmitted ? "https://drive.google.com/materi-{$day}" : null,
                'link_record_zoom' => $isSubmitted ? "https://zoom.us/rec/{$day}" : null,
                'submitted_at' => $isSubmitted ? "{$date} 10:30:00" : null,
            ]);
        }

        // Data milik mentor lain tidak boleh ikut ter-export
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->otherMentor->id,
            'meeting_date' => '2026-11-25',
            'link_materi' => 'https://drive.google.com/other-mentor',
            'submitted_at' => '2026-11-25 11:00:00',
        ]);

        // Kirim parameter page=2 untuk memastikan pagination benar-benar diabaikan saat export
        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'csv',
                'page' => 2,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', (string) $response->headers->get('Content-Disposition'));

        $rawCsv = $response->streamedContent();
        // Cek UTF-8 BOM
        $this->assertStringStartsWith("\xEF\xBB\xBF", $rawCsv);

        $rows = $this->parseCsv($rawCsv);

        // 1 header + 20 baris data (tidak terpotong pagination 15)
        $this->assertCount(21, $rows);
        $this->assertSame([
            'No',
            'Tanggal Pertemuan',
            'Classroom',
            'Status',
            'Waktu Absen',
            'Link Screenshot Zoom',
            'Link File Materi',
            'Link Materi',
            'Link Record Zoom',
        ], $rows[0]);

        // Urut terbaru paling atas -> baris pertama adalah 2026-11-20 (Sudah Absen, lengkap 4 link)
        $this->assertSame('1', $rows[1][0]);
        $this->assertSame('2026-11-20', $rows[1][1]);
        $this->assertSame('Kelas Matematika & IPA', $rows[1][2]);
        $this->assertSame('Sudah Absen', $rows[1][3]);
        $this->assertSame('2026-11-20 10:30 WIB', $rows[1][4]);
        $this->assertStringEndsWith('/storage/attendances/zoom/zoom-20.png', $rows[1][5]);
        $this->assertStringEndsWith('/storage/attendances/materi/materi-20.pdf', $rows[1][6]);
        $this->assertSame('https://drive.google.com/materi-20', $rows[1][7]);
        $this->assertSame('https://zoom.us/rec/20', $rows[1][8]);

        // Baris kedua adalah 2026-11-19 (Belum Absen -> semua link '-')
        $this->assertSame('2', $rows[2][0]);
        $this->assertSame('2026-11-19', $rows[2][1]);
        $this->assertSame('Belum Absen', $rows[2][3]);
        $this->assertSame('-', $rows[2][4]);
        $this->assertSame('-', $rows[2][5]);
        $this->assertSame('-', $rows[2][6]);
        $this->assertSame('-', $rows[2][7]);
        $this->assertSame('-', $rows[2][8]);

        // Baris terakhir adalah 2026-11-01
        $this->assertSame('20', $rows[20][0]);
        $this->assertSame('2026-11-01', $rows[20][1]);

        // Data mentor lain tidak ikut masuk
        $this->assertStringNotContainsString('other-mentor', $rawCsv);
    }

    public function test_export_xlsx_returns_valid_workbook_and_respects_all_filters(): void
    {
        // 1. Cocok dengan semua filter (2026-12-10, classroomA, submitted)
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-10',
            'screenshoot_zoom' => 'attendances/zoom/dec10.png',
            'file_materi' => 'attendances/materi/dec10.pdf',
            'link_materi' => 'https://drive.google.com/file?id=10&usp=sharing',
            'link_record_zoom' => 'https://zoom.us/rec/dec10',
            'submitted_at' => '2026-12-10 09:15:00',
        ]);

        // 2. Tidak cocok: di luar rentang tanggal
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-01',
            'link_materi' => 'https://drive.google.com/dec01',
            'submitted_at' => '2026-12-01 09:15:00',
        ]);

        // 3. Tidak cocok: classroom berbeda
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleB->id,
            'classroom_id' => $this->classroomB->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-12',
            'link_materi' => 'https://drive.google.com/dec12-fisika',
            'submitted_at' => '2026-12-12 09:15:00',
        ]);

        // 4. Tidak cocok: status pending
        ClassroomAttendance::create([
            'schedule_id' => $this->scheduleA->id,
            'classroom_id' => $this->classroomA->id,
            'mentor_id' => $this->mentor->id,
            'meeting_date' => '2026-12-14',
            'submitted_at' => null,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
                'start_date' => '2026-12-05',
                'end_date' => '2026-12-15',
                'classroom_id' => $this->classroomA->id,
                'status' => 'submitted',
            ]));

        $response->assertOk();
        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));

        $binary = $response->getContent();
        // Cek signature ZIP valid (PK\x03\x04)
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4));

        $rows = $this->extractXlsxRows($binary);

        // 1 header + 1 baris data yang lolos semua filter
        $this->assertCount(2, $rows);
        $this->assertSame('Tanggal Pertemuan', $rows[0][1]);
        $this->assertSame('1', $rows[1][0]);
        $this->assertSame('2026-12-10', $rows[1][1]);
        $this->assertSame('Kelas Matematika & IPA', $rows[1][2]);
        $this->assertSame('Sudah Absen', $rows[1][3]);
        $this->assertSame('2026-12-10 09:15 WIB', $rows[1][4]);
        $this->assertStringEndsWith('/storage/attendances/zoom/dec10.png', $rows[1][5]);
        $this->assertStringEndsWith('/storage/attendances/materi/dec10.pdf', $rows[1][6]);
        $this->assertSame('https://drive.google.com/file?id=10&usp=sharing', $rows[1][7]);
        $this->assertSame('https://zoom.us/rec/dec10', $rows[1][8]);
    }

    public function test_export_xlsx_returns_all_rows_without_pagination(): void
    {
        for ($day = 1; $day <= 18; $day++) {
            ClassroomAttendance::create([
                'schedule_id' => $this->scheduleA->id,
                'classroom_id' => $this->classroomA->id,
                'mentor_id' => $this->mentor->id,
                'meeting_date' => sprintf('2026-10-%02d', $day),
                'submitted_at' => null,
            ]);
        }

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
            ]));

        $response->assertOk();
        $rows = $this->extractXlsxRows($response->getContent());

        // 1 header + 18 data (tidak terpotong 15)
        $this->assertCount(19, $rows);
        $this->assertSame('2026-10-18', $rows[1][1]);
        $this->assertSame('2026-10-01', $rows[18][1]);
    }

    public function test_export_with_zero_matching_rows_still_downloads_valid_header_only_file(): void
    {
        $csvResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'csv',
            ]));

        $csvResponse->assertOk();
        $csvRows = $this->parseCsv($csvResponse->streamedContent());
        $this->assertCount(1, $csvRows);

        $xlsxResponse = $this->actingAs($this->superAdmin)
            ->get(route('admin.participants.attendances.export', [
                'id' => $this->mentor->id,
                'format' => 'xlsx',
            ]));

        $xlsxResponse->assertOk();
        $xlsxRows = $this->extractXlsxRows($xlsxResponse->getContent());
        $this->assertCount(1, $xlsxRows);
    }

    /**
     * Helper parsing CSV string (menghapus UTF-8 BOM terlebih dahulu).
     *
     * @return array<int, array<int, string>>
     */
    private function parseCsv(string $csvContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $clean);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream)) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Helper pure-PHP untuk membaca baris sel dari xl/worksheets/sheet1.xml di dalam binary .xlsx
     * tanpa bergantung pada ekstensi PHP ext-zip.
     *
     * @return array<int, array<int, string>>
     */
    private function extractXlsxRows(string $zipBinary): array
    {
        $sheetXml = $this->extractZipEntry($zipBinary, 'xl/worksheets/sheet1.xml');
        $this->assertNotNull($sheetXml, 'File xl/worksheets/sheet1.xml tidak ditemukan di dalam arsip .xlsx.');

        $xml = simplexml_load_string($sheetXml);
        $this->assertNotFalse($xml, 'XML worksheet di dalam .xlsx tidak valid.');

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowValues = [];
            foreach ($rowNode->c as $cellNode) {
                $rowValues[] = isset($cellNode->is->t)
                    ? (string) $cellNode->is->t
                    : (string) $cellNode->v;
            }
            $rows[] = $rowValues;
        }

        return $rows;
    }

    private function extractZipEntry(string $zipBinary, string $targetName): ?string
    {
        $pos = 0;
        $len = strlen($zipBinary);

        while ($pos + 30 <= $len && substr($zipBinary, $pos, 4) === "PK\x03\x04") {
            $hdr = unpack(
                'vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcsize/Vusize/vnamelen/vextralen',
                substr($zipBinary, $pos + 4, 26)
            );
            $name = substr($zipBinary, $pos + 30, $hdr['namelen']);
            $dataStart = $pos + 30 + $hdr['namelen'] + $hdr['extralen'];
            $raw = substr($zipBinary, $dataStart, $hdr['csize']);

            if ($name === $targetName) {
                return $hdr['method'] === 8 ? gzinflate($raw) : $raw;
            }

            $pos = $dataStart + $hdr['csize'];
        }

        return null;
    }
}
```

Jalankan pengujian:

```bash
php artisan test --filter=AdminMentorAttendanceExportTest
php artisan test --filter=AdminMentorAttendanceHistoryTest
php artisan test
```

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
- [ ] `php artisan test --filter=AdminMentorAttendanceExportTest` $\rightarrow$ **SEMUA PASS**
- [ ] `php artisan test --filter=AdminMentorAttendanceHistoryTest` $\rightarrow$ **SEMUA PASS** (tidak ada regresi pada fitur riwayat presensi existing)
- [ ] `php artisan test` $\rightarrow$ seluruh test suite project **PASS**

### 5.2. Verifikasi Manual di Browser
1. [ ] **Tampilan Tombol Export:**
   - Login sebagai **Superadmin** $\rightarrow$ buka `http://localhost:8000/admin/participants/134/attendances` (atau ID mentor `admin_sesi` lainnya).
   - Pastikan tombol **Export Excel** (hijau) dan **Export CSV** (outline teal) tampil rapi di pojok kanan atas card **Daftar Presensi di Semua Classroom**.
2. [ ] **Export Tanpa Filter (Cek Tanpa Pagination):**
   - Klik **Export Excel** $\rightarrow$ file `.xlsx` terunduh.
   - Buka file `.xlsx` di Microsoft Excel / Google Sheets / LibreOffice Calc:
     - Tidak muncul peringatan *"file format and extension don't match"*.
     - Baris header tampil bold dengan background abu-abu muda dan lebar kolom rapi.
     - Jumlah baris data **sama dengan Total Pertemuan** pada kartu statistik (tidak terpotong 15 baris).
     - Kolom tersedia lengkap: `No`, `Tanggal Pertemuan`, `Classroom`, `Status`, `Waktu Absen`, `Link Screenshot Zoom`, `Link File Materi`, `Link Materi`, `Link Record Zoom`.
     - Untuk baris **Sudah Absen**, link yang terisi muncul sebagai URL penuh (`http://localhost:8000/storage/...` atau `https://...`) dan yang kosong tampil `-`.
     - Untuk baris **Belum Absen**, seluruh kolom waktu absen & link tampil `-`.
   - Klik **Export CSV** $\rightarrow$ file `.csv` terunduh, buka di Excel / text editor, pastikan isi dan jumlah baris sama persis dengan versi Excel.
3. [ ] **Export Dengan Filter Aktif:**
   - Terapkan filter (contoh: `Tanggal Mulai`, `Tanggal Akhir`, pilih `Classroom`, pilih `Status = Sudah Absen`), lalu klik **Filter**.
   - Jika hasil lebih dari 1 halaman, pindah ke **Halaman 2** (`?page=2`).
   - Klik **Export Excel** dan **Export CSV**.
   - Pastikan data yang terunduh **hanya** sesuai filter yang diterapkan, dan **seluruh** baris hasil filter ikut terunduh (bukan hanya baris di halaman 2).
4. [ ] **Export Saat Data Kosong:**
   - Terapkan filter tanggal yang tidak memiliki data presensi (Total Pertemuan = `0`), klik **Export Excel** dan **Export CSV**.
   - Pastikan file tetap terunduh normal (hanya berisi baris header, tidak error 500).
5. [ ] **Hak Akses:**
   - Login sebagai `admin_sesi` atau `basic` $\rightarrow$ akses `http://localhost:8000/admin/participants/134/attendances/export?format=xlsx` $\rightarrow$ harus ditolak (`403 Forbidden`).

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

| Risiko | Dampak | Cara Menghindari |
| :--- | :--- | :--- |
| Menginstall `phpspreadsheet` / `openspout` / `maatwebsite/excel` | Tinggi (gagal install di Windows tanpa `ext-zip`, konflik versi Laravel 13, boros RAM 128MB di Docker) | Gunakan `App\Services\SimpleXlsxBuilder` pure-PHP berbasis `zlib` sesuai Task 1 |
| Memakai `new \ZipArchive()` di test PHPUnit | Tinggi (`Class "ZipArchive" not found` saat menjalankan `php artisan test` di Windows) | Gunakan helper pure-PHP `extractZipEntry()` pada Task 6 |
| Lupa menghapus `paginate(15)` pada method export | Tinggi (data export terpotong 15 baris pertama saja) | Gunakan `->get()` di `ParticipantController::exportAttendances()` |
| Query filter ditulis ulang secara terpisah antara `attendances()` dan `exportAttendances()` | Sedang (hasil filter tabel web dan hasil export bisa berbeda jika salah satu diubah) | Gunakan private helper `buildMentorAttendancesQuery()` bersama (Task 4) |
| Mengirim `request()->query()` langsung ke tombol export di Blade | Sedang (parameter `page=2` atau filter kosong `?start_date=` ikut terbawa) | Gunakan `array_filter(request()->only(['start_date', 'end_date', 'classroom_id', 'status']), fn ($v) => filled($v))` |
| Tidak menambahkan UTF-8 BOM di file CSV | Sedang (karakter non-ASCII rusak saat dibuka langsung di Microsoft Excel Windows) | Tulis `"\xEF\xBB\xBF"` sebelum `fputcsv()` header pertama |
| Tidak meng-escape karakter `&`, `<`, `>` pada nilai sel `.xlsx` (misal URL `?id=1&usp=sharing` atau nama kelas `Matematika & IPA`) | Tinggi (file `.xlsx` korup dan ditolak Excel) | Selalu lewatkan teks ke `htmlspecialchars(..., ENT_XML1 \| ENT_QUOTES, 'UTF-8')` di `SimpleXlsxBuilder::escapeXml()` |
| Menampilkan link pada baris berstatus `Belum Absen` | Rendah (tidak konsisten dengan tabel web) | Cek `$attendance->isSubmitted()` sebelum mengisi 4 kolom link |
| Membuat file Excel palsu (HTML table diberi ekstensi `.xls`) | Sedang (Excel memunculkan popup peringatan keamanan setiap file dibuka) | Hasilkan file `.xlsx` OOXML asli menggunakan `SimpleXlsxBuilder` |
