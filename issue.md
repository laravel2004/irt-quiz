# Rencana Implementasi: Export Rekap Presensi Classroom (Format Matriks Excel & CSV) di `/admin/classrooms`

Dokumen ini disusun sebagai panduan spesifikasi teknis dan implementasi langkah-demi-langkah bagi **Junior Programmer** atau **Model AI (Cost-effective / Budget AI)** untuk menambahkan fitur **Export Rekap Presensi Mentor (Excel `.xlsx` dan CSV `.csv`)** pada halaman Daftar Classroom (`GET /admin/classrooms`, contoh: `http://localhost:8000/admin/classrooms`).

Format file export mengikuti layout matriks referensi di `example.xlsx`:
- **Ke bawah (baris):** Seluruh tanggal dalam rentang filter (`start_date` s/d `end_date`), lengkap dengan nama hari (`Senin`, `Selasa`, dst.) dan tanggal (`YYYY-MM-DD`).
- **Ke samping (kolom):** Nama seluruh mentor (`role = 'admin_sesi'`).
- **Isi sel:** Nama classroom yang dijadwalkan/presensi untuk mentor pada tanggal tersebut. Jika dalam 1 hari seorang mentor memiliki lebih dari 1 classroom, pisahkan dengan tanda koma dan spasi (`, `), contoh: `Kelas Matematika, Kelas Fisika`.
- **Pewarnaan sel di Excel (`.xlsx`):**
  - **Hijau (`#BBF7D0`, teks `#166534`)**: Seluruh transaksi presensi pada hari & mentor tersebut **sudah presensi** (`submitted_at !== null`).
  - **Kuning (`#FEF08A`, teks `#854D0E`)**: Ada jadwal presensi (`classroom_attendances`), tetapi **belum presensi** (`submitted_at === null`), termasuk jika ada 2 kelas di hari yang sama dan salah satunya masih belum presensi.
  - **Putih / Polos**: Tidak ada jadwal/transaksi presensi pada tanggal tersebut.
- **Baris paling bawah sendiri:** `TOTAL PERTEMUAN` berisi jumlah total pertemuan yang **sudah presensi (`submitted_at !== null`)** per mentor dalam rentang tanggal filter.

> **Catatan Penting (WAJIB DIBACA SEBELUM MULAI):**
> 1. **Tidak diperlukan migration database baru & TIDAK PERLU install package Composer baru.**
>    - Project sudah memiliki `App\Services\SimpleXlsxBuilder` (pure PHP + `zlib`, tanpa `ext-zip`, aman di Laravel 13 & container `memory_limit = 128M`).
>    - **WAJIB** menjaga method lama `SimpleXlsxBuilder::build()` tetap **100% backward compatible** (style index `0` dan `1` tidak boleh berubah!) agar export presensi per mentor (`MentorAttendanceExportService` & `AdminMentorAttendanceExportTest`) tetap berjalan normal.
> 2. **Sumber Data:** Seluruh data jadwal/presensi berasal dari tabel `classroom_attendances` (bukan generate jadwal fiktif dari `classroom_schedules`), karena transaksi yang dihapus, dipindah tanggal, atau diganti mentornya sudah tercermin akurat di `classroom_attendances` — persis seperti struktur `example.xlsx`.
> 3. **Kompatibilitas MySQL & SQLite (Test):** Filter tanggal **WAJIB** menggunakan `whereDate('meeting_date', '>=', $startDate)` dan `whereDate('meeting_date', '<=', $endDate)` — **JANGAN** gunakan `whereBetween('meeting_date', ...)` karena SQLite menyimpan kolom `date` dengan akhiran `00:00:00`.
> 4. **Urutan Route di `routes/web.php`:** Route `GET /admin/classrooms/attendances/export` **WAJIB** didaftarkan **SEBELUM** route wildcard `GET /admin/classrooms/{id}` agar tidak pernah tertangkap sebagai parameter `{id}`.
> 5. **Aturan Merge Cell Valid di OOXML (`.xlsx`):**
>    - Di Excel, tag `<mergeCells>` **WAJIB** diletakkan tepat setelah `</sheetData>` di dalam `<worksheet>`.
>    - **DILARANG** membuat merge 1 sel tunggal seperti `C1:C1` (Excel akan menampilkan peringatan *"We found a problem with some content"*!). Hanya merge header `Nama Mentor` (`C1:{lastCol}1`) jika jumlah mentor **`>= 2`**.
> 6. **Batas Rentang Tanggal:** Validasi `end_date >= start_date` dan maksimal **366 hari** agar export tetap ringan dan aman dari batas memori server.
> 7. **Nama Hari Statis Bahasa Indonesia:** Gunakan konstanta array `DAY_NAMES` berdasarkan `$date->dayOfWeek` (`0 => Minggu .. 6 => Sabtu`), jangan bergantung pada locale sistem operasi agar selalu tampil dalam Bahasa Indonesia (`Senin`, `Selasa`, dst.) di Mac, Windows, maupun Docker Linux.

---

## 1. Ringkasan & Spesifikasi Fitur

### 1.1. Alur Pengguna (Superadmin)
1. Superadmin membuka halaman Daftar Classroom: `http://localhost:8000/admin/classrooms`.
2. Di sebelah tombol **Lihat Jadwal** dan **Tambah Classroom**, tersedia 2 tombol export baru:
   - **Export Excel** (warna hijau `#059669`, ikon `fa-file-excel`).
   - **Export CSV** (warna putih border teal `#0f766e`, ikon `fa-file-csv`).
3. Ketika salah satu tombol diklik, muncul **Modal Filter Tanggal Export** (`#exportAttendanceModal`):
   - Format export otomatis ter-set sesuai tombol yang diklik (`xlsx` atau `csv`) dan ditampilkan di judul/tombol submit modal.
   - Input **Tanggal Mulai (`start_date`)** — default otomatis tanggal 1 bulan berjalan (WIB, misal `2026-12-01`).
   - Input **Tanggal Akhir (`end_date`)** — default otomatis tanggal terakhir bulan berjalan (WIB, misal `2026-12-31`).
   - Informasi singkat legenda warna (Hijau = Sudah Presensi, Kuning = Ada Jadwal Belum Presensi).
4. Superadmin memilih rentang tanggal lalu klik **Download Excel** atau **Download CSV**:
   - Request dikirim ke `GET /admin/classrooms/attendances/export?format=xlsx&start_date=2026-12-01&end_date=2026-12-31` (atau `format=csv`).
   - Browser langsung mengunduh file `.xlsx` atau `.csv` dan modal otomatis ditutup.

### 1.2. Struktur Tabel File Export (Mengacu pada `example.xlsx`)

#### A. Struktur Excel (`.xlsx`):
```text
+----------+------------+---------------------------------------------------------------+
|          |            |                         Nama Mentor                           |  <- Row 1 (Merge A1:A2, B1:B2, C1:E1)
|   Hari   |  Tanggal   +---------------------+---------------------+-------------------+
|          |            |     Mentor Andi     |     Mentor Budi     |    Mentor Citra   |  <- Row 2 (Header Center Bold)
+----------+------------+---------------------+---------------------+-------------------+
| Selasa   | 2026-12-01 | [HIJAU] Kelas A     |                     | [KUNING] Kelas C  |  <- Row 3
| Rabu     | 2026-12-02 | [HIJAU] Kelas A, B  | [KUNING] Kelas D    |                   |  <- Row 4 (lebih dari 1 kelas -> dipisah ", ")
| Kamis    | 2026-12-03 |                     | [HIJAU] Kelas D     |                   |  <- Row 5
+----------+------------+---------------------+---------------------+-------------------+
|    TOTAL PERTEMUAN    |          3          |          1          |         0         |  <- Row Terakhir (Merge A{last}:B{last})
+-----------------------+---------------------+---------------------+-------------------+
```

#### B. Struktur CSV (`.csv`):
Karena CSV tidak mendukung *merged cells* dan warna latar belakang:
- **Baris 1 (Header):** `Hari,Tanggal,Mentor Andi,Mentor Budi,Mentor Citra`
- **Baris 2..N (Data per tanggal):** `Rabu,2026-12-02,"Kelas A, Kelas B",Kelas D,`
- **Baris Terakhir:** `TOTAL PERTEMUAN,,3,1,0`
- Diawali **UTF-8 BOM** (`"\xEF\xBB\xBF"`) dan proteksi **CSV Formula Injection**.

### 1.3. Aturan Isi Sel, Pewarnaan, dan Perhitungan `TOTAL PERTEMUAN`

| Kondisi Transaksi `(tanggal, mentor)` di `classroom_attendances` | Isi Teks Sel | Warna Background Excel (`.xlsx`) | Kontribusi ke `TOTAL PERTEMUAN` |
| :--- | :--- | :--- | :--- |
| Tidak ada transaksi | `""` (kosong) | Putih / Default (`STYLE_DEFAULT = 0`) | `+0` |
| 1 transaksi, sudah presensi (`submitted_at !== null`) | `"Kelas Matematika"` | **Hijau** (`#BBF7D0`, teks `#166534`, `STYLE_SUBMITTED_GREEN = 4`) | `+1` |
| 2 transaksi, keduanya sudah presensi | `"Kelas Matematika, Kelas Fisika"` | **Hijau** (`STYLE_SUBMITTED_GREEN = 4`) | `+2` |
| 1 transaksi, belum presensi (`submitted_at === null`) | `"Kelas Kimia"` | **Kuning** (`#FEF08A`, teks `#854D0E`, `STYLE_PENDING_YELLOW = 5`) | `+0` |
| 2 transaksi, 1 sudah presensi & 1 belum presensi (campuran) | `"Kelas Matematika, Kelas Kimia"` | **Kuning** (`STYLE_PENDING_YELLOW = 5`, menandakan masih ada jadwal belum presensi) | `+1` (hanya yang sudah presensi) |

### 1.4. Spesifikasi Nama File & Validasi Request
- **Format Nama File:**
  - `Rekap_Presensi_Classroom_{start_date}_sd_{end_date}_{YYYYMMDD_HHMMSS}.{ext}`
  - Contoh: `Rekap_Presensi_Classroom_2026-12-01_sd_2026-12-31_20261224_153000.xlsx`
  - Timestamp menggunakan timezone `Asia/Jakarta`.
- **Hak Akses:** Hanya **Superadmin** (`AdminMiddleware` + `SuperAdminMiddleware`):
  - Guest $\rightarrow$ redirect login (`302`).
  - Role `basic`, `admin_sesi`, `admin` $\rightarrow$ **`403 Forbidden`**.
- **Validasi Query Parameter:**
  - `format`: `nullable|in:csv,xlsx` (default `'xlsx'`).
  - `start_date`: `required|date_format:Y-m-d`.
  - `end_date`: `required|date_format:Y-m-d|after_or_equal:start_date`.
  - Rentang maksimal: `start_date` ke `end_date` tidak lebih dari **366 hari** (jika lebih $\rightarrow$ error validasi pada `end_date`).

---

## 2. Daftar File yang Akan Dibuat & Dimodifikasi

| No | File | Jenis Perubahan | Deskripsi |
| :--- | :--- | :--- | :--- |
| 1 | `app/Services/SimpleXlsxBuilder.php` | **Edit** | Tambahkan style index baru (`2` s/d `6`: header center, tanggal, **hijau**, **kuning**, total), jadikan `columnLetter()` `public`, dan tambahkan method `buildStyledGrid()` dengan dukungan per-cell style & `<mergeCells>`. Method lama `build()` tetap utuh. |
| 2 | `app/Services/ClassroomAttendanceRecapExportService.php` | **File Baru** | Service untuk membangun matriks tanggal $\times$ mentor dari `classroom_attendances`, menggabungkan multi-classroom dengan `", "`, menghitung `TOTAL PERTEMUAN`, serta menghasilkan download `.xlsx` (berwarna hijau/kuning) dan `.csv`. |
| 3 | `routes/web.php` | **Edit** | Daftarkan route `GET /admin/classrooms/attendances/export` (`admin.classrooms.attendances.export`) di dalam grup `SuperAdminMiddleware`, sebelum route `/admin/classrooms/{id}`. |
| 4 | `app/Http/Controllers/Admin/ClassroomScheduleController.php` | **Edit** | Tambahkan method `exportRecap()` untuk validasi parameter tanggal & format, lalu memanggil `ClassroomAttendanceRecapExportService`. |
| 5 | `resources/views/admin/classrooms/index.blade.php` | **Edit** | Tambahkan tombol **Export Excel** & **Export CSV** di header card Daftar Classroom serta modal pilih filter **Tanggal Mulai** & **Tanggal Akhir** (`#exportAttendanceModal`) beserta JavaScript-nya. |
| 6 | `tests/Feature/AdminClassroomRecapExportTest.php` | **File Baru** | Automated Feature Test untuk hak akses, validasi tanggal/format, isi matriks CSV & XLSX, pemisah koma `, ` untuk >1 classroom/hari, warna hijau (`s="4"`) & kuning (`s="5"`), `<mergeCells>`, baris `TOTAL PERTEMUAN`, dan tampilan tombol/modal di UI. |

---

## 3. Peta Urutan Pengerjaan (Dependency Graph)

```text
[Task 1] Service: Update app/Services/SimpleXlsxBuilder.php (tambah style hijau/kuning + buildStyledGrid)
    │
    ▼
[Task 2] Service Baru: app/Services/ClassroomAttendanceRecapExportService.php
    │
    ▼
[Task 3] Route: routes/web.php (daftarkan GET /admin/classrooms/attendances/export)
    │
    ▼
[Task 4] Controller: app/Http/Controllers/Admin/ClassroomScheduleController.php (method exportRecap)
    │
    ▼
[Checkpoint 1: php -l, route:list & jalankan test export lama AdminMentorAttendanceExportTest]
    │
    ▼
[Task 5] View: resources/views/admin/classrooms/index.blade.php (tombol Export + Modal filter tanggal)
    │
    ▼
[Task 6] Feature Test: tests/Feature/AdminClassroomRecapExportTest.php
    │
    ▼
[Checkpoint Final: php artisan test & QA Manual Buka File di Excel / LibreOffice / Google Sheets]
```

---

## 4. Rincian Langkah Implementasi (Step-by-Step)

### Task 1: Perluas `app/Services/SimpleXlsxBuilder.php` (Tambah Warna Hijau/Kuning & `buildStyledGrid()`)

Buka `app/Services/SimpleXlsxBuilder.php` dan lakukan perubahan berikut secara hati-hati (jangan ubah perilaku method `build()` yang sudah ada!):

#### 1.1. Tambahkan Konstanta Style di Awal Class (tepat di bawah `class SimpleXlsxBuilder {`)
```php
    public const STYLE_DEFAULT = 0;
    public const STYLE_HEADER = 1;
    public const STYLE_HEADER_CENTER = 2;
    public const STYLE_DATE = 3;
    public const STYLE_SUBMITTED_GREEN = 4;
    public const STYLE_PENDING_YELLOW = 5;
    public const STYLE_TOTAL = 6;
```

#### 1.2. Tambahkan Method `buildStyledGrid()` tepat setelah `build()` (sekitar baris **27**)
```php
    /**
     * Bangun file .xlsx dengan dukungan custom style per sel dan mergeCells (misal matriks rekap presensi).
     *
     * @param  array<int, array<int, array{value: string|int|float|null, style?: int}>>  $gridRows
     * @param  array<int, string>  $mergeCells  Contoh: ['A1:A2', 'B1:B2', 'C1:E1', 'A34:B34']
     */
    public function buildStyledGrid(array $gridRows, array $mergeCells = [], string $sheetName = 'Rekap Presensi'): string
    {
        $safeSheetName = $this->sanitizeSheetName($sheetName);

        $files = [
            '[Content_Types].xml' => $this->contentTypesXml(),
            '_rels/.rels' => $this->rootRelsXml(),
            'xl/workbook.xml' => $this->workbookXml($safeSheetName),
            'xl/_rels/workbook.xml.rels' => $this->workbookRelsXml(),
            'xl/styles.xml' => $this->stylesXml(),
            'xl/worksheets/sheet1.xml' => $this->styledWorksheetXml($gridRows, $mergeCells),
        ];

        return $this->buildZip($files);
    }
```

#### 1.3. Ubah Visibility `columnLetter()` dari `private` Menjadi `public` (sekitar baris **50**)
Ubah:
```php
    private function columnLetter(int $index): string
```
Menjadi:
```php
    public function columnLetter(int $index): string
```

#### 1.4. Perluas `stylesXml()` dengan Menambahkan Style `2` s/d `6` (sekitar baris **106–135**)
Ganti seluruh isi method `stylesXml()` menjadi:

```php
    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            .'<font><sz val="11"/><color rgb="FF166534"/><name val="Calibri"/></font>'
            .'<font><sz val="11"/><color rgb="FF854D0E"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="6">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFBBF7D0"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFFEF08A"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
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
            .'<cellXfs count="7">'
            // s="0": Default (tetap identik untuk kompatibilitas backward)
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
            // s="1": Header default (tetap identik untuk kompatibilitas backward)
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
            // s="2": Header center + wrap (Hari, Tanggal, Nama Mentor, nama-nama mentor)
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            // s="3": Kolom Hari & Tanggal (center)
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            // s="4": HIJAU - Sudah Presensi (bg #BBF7D0, teks #166534)
            .'<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // s="5": KUNING - Ada Jadwal Tapi Belum Presensi (bg #FEF08A, teks #854D0E)
            .'<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            // s="6": Baris TOTAL PERTEMUAN (bold, bg #F1F5F9, center)
            .'<xf numFmtId="0" fontId="1" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
```

#### 1.5. Tambahkan Private Method `styledWorksheetXml()` tepat setelah `worksheetXml()` (sekitar baris **204**)
```php
    /**
     * Bangun XML worksheet untuk grid dengan style kustom per sel dan dukungan mergeCells.
     *
     * @param  array<int, array<int, array{value: string|int|float|null, style?: int}>>  $gridRows
     * @param  array<int, string>  $mergeCells
     */
    private function styledWorksheetXml(array $gridRows, array $mergeCells = []): string
    {
        $maxColCount = 0;
        $maxLengths = [];

        foreach ($gridRows as $row) {
            $cells = array_values($row);
            $count = count($cells);
            if ($count > $maxColCount) {
                $maxColCount = $count;
            }

            foreach ($cells as $colIndex => $cell) {
                $len = mb_strlen((string) ($cell['value'] ?? ''));
                if (! isset($maxLengths[$colIndex]) || $len > $maxLengths[$colIndex]) {
                    $maxLengths[$colIndex] = $len;
                }
            }
        }

        $colsXml = '';
        if ($maxColCount > 0) {
            $colsXml .= '<cols>';
            for ($i = 0; $i < $maxColCount; $i++) {
                $minWidth = $i < 2 ? 13 : 18;
                $width = min(max(($maxLengths[$i] ?? $minWidth) + 4, $minWidth), 45);
                $colNum = $i + 1;
                $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $sheetData = '<sheetData>';
        $rowNum = 1;

        foreach ($gridRows as $row) {
            $sheetData .= '<row r="'.$rowNum.'">';
            foreach (array_values($row) as $colIndex => $cell) {
                $cellRef = $this->columnLetter($colIndex).$rowNum;
                $value = $cell['value'] ?? null;
                $style = (int) ($cell['style'] ?? self::STYLE_DEFAULT);

                if (is_int($value) || is_float($value)) {
                    $sheetData .= '<c r="'.$cellRef.'" s="'.$style.'"><v>'.$value.'</v></c>';
                } else {
                    $text = $this->escapeXml((string) ($value ?? ''));
                    $sheetData .= '<c r="'.$cellRef.'" t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.$text.'</t></is></c>';
                }
            }
            $sheetData .= '</row>';
            $rowNum++;
        }

        $sheetData .= '</sheetData>';

        $mergeXml = '';
        if (! empty($mergeCells)) {
            $mergeXml = '<mergeCells count="'.count($mergeCells).'">';
            foreach ($mergeCells as $ref) {
                $mergeXml .= '<mergeCell ref="'.$this->escapeXml($ref).'"/>';
            }
            $mergeXml .= '</mergeCells>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$colsXml
            .$sheetData
            .$mergeXml
            .'</worksheet>';
    }
```

---

### Task 2: Buat Service Baru `app/Services/ClassroomAttendanceRecapExportService.php`

Buat file baru `app/Services/ClassroomAttendanceRecapExportService.php` dengan isi lengkap berikut:

```php
<?php

namespace App\Services;

use App\Models\ClassroomAttendance;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClassroomAttendanceRecapExportService
{
    private const DAY_NAMES = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function __construct(
        private readonly SimpleXlsxBuilder $xlsxBuilder
    ) {}

    /**
     * Membangun data matriks rekap presensi:
     * - Baris: seluruh tanggal dari start_date s/d end_date (ascending)
     * - Kolom: seluruh mentor (role admin_sesi, urut nama)
     * - Sel: daftar nama classroom dipisah ", " + status warna ('empty' | 'submitted' | 'pending')
     * - Total: jumlah pertemuan yang sudah presensi (submitted_at !== null) per mentor
     *
     * @return array{
     *     mentors: Collection<int, User>,
     *     rows: array<int, array{day_name: string, date: string, cells: array<int, array{text: string, status: string}>}>,
     *     totals: array<int, int>
     * }
     */
    public function buildMatrixData(string $startDate, string $endDate): array
    {
        $mentors = User::where('role', 'admin_sesi')
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $attendances = ClassroomAttendance::with('classroom:id,name')
            ->whereNotNull('mentor_id')
            ->whereDate('meeting_date', '>=', $startDate)
            ->whereDate('meeting_date', '<=', $endDate)
            ->orderBy('meeting_date')
            ->orderBy('id')
            ->get();

        // Kelompokkan transaksi presensi berdasarkan [tanggal][mentor_id]
        $grouped = [];
        foreach ($attendances as $attendance) {
            if (! $attendance->meeting_date || ! $attendance->mentor_id) {
                continue;
            }

            $dateKey = $attendance->meeting_date->format('Y-m-d');
            $mentorId = (int) $attendance->mentor_id;
            $grouped[$dateKey][$mentorId][] = $attendance;
        }

        $totals = [];
        foreach ($mentors as $mentor) {
            $totals[(int) $mentor->id] = 0;
        }

        $period = CarbonPeriod::create(
            Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay(),
            Carbon::createFromFormat('Y-m-d', $endDate)->startOfDay()
        );

        $rows = [];
        foreach ($period as $date) {
            $dateKey = $date->format('Y-m-d');
            $dayName = self::DAY_NAMES[$date->dayOfWeek];
            $cells = [];

            foreach ($mentors as $mentor) {
                $mentorId = (int) $mentor->id;
                $items = $grouped[$dateKey][$mentorId] ?? [];

                if (empty($items)) {
                    $cells[$mentorId] = [
                        'text' => '',
                        'status' => 'empty',
                    ];

                    continue;
                }

                $classroomNames = [];
                $submittedCount = 0;
                $hasPending = false;

                foreach ($items as $item) {
                    $classroomNames[] = $item->classroom?->name ?? '-';
                    if ($item->isSubmitted()) {
                        $submittedCount++;
                    } else {
                        $hasPending = true;
                    }
                }

                $totals[$mentorId] += $submittedCount;

                $cells[$mentorId] = [
                    'text' => implode(', ', $classroomNames),
                    'status' => $hasPending ? 'pending' : 'submitted',
                ];
            }

            $rows[] = [
                'day_name' => $dayName,
                'date' => $dateKey,
                'cells' => $cells,
            ];
        }

        return [
            'mentors' => $mentors,
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Buat nama file download yang informatif.
     */
    public function buildFilename(string $startDate, string $endDate, string $extension): string
    {
        $timestamp = now('Asia/Jakarta')->format('Ymd_His');

        return "Rekap_Presensi_Classroom_{$startDate}_sd_{$endDate}_{$timestamp}.{$extension}";
    }

    /**
     * Export matriks rekap presensi ke format CSV (UTF-8 BOM + proteksi CSV formula injection).
     */
    public function exportCsv(string $startDate, string $endDate): StreamedResponse
    {
        $fileName = $this->buildFilename($startDate, $endDate, 'csv');
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];

        $headerRow = ['Hari', 'Tanggal'];
        foreach ($mentors as $mentor) {
            $headerRow[] = $mentor->name;
        }

        $responseHeaders = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($headerRow, $matrix, $mentors) {
            $handle = fopen('php://output', 'w');

            // UTF-8 BOM agar Microsoft Excel otomatis membaca UTF-8 dengan benar
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $headerRow));

            foreach ($matrix['rows'] as $row) {
                $csvRow = [
                    $row['day_name'],
                    $row['date'],
                ];

                foreach ($mentors as $mentor) {
                    $cell = $row['cells'][(int) $mentor->id] ?? ['text' => '', 'status' => 'empty'];
                    $csvRow[] = $cell['text'];
                }

                fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $csvRow));
            }

            // Baris paling bawah: TOTAL PERTEMUAN
            $totalRow = ['TOTAL PERTEMUAN', ''];
            foreach ($mentors as $mentor) {
                $totalRow[] = (int) ($matrix['totals'][(int) $mentor->id] ?? 0);
            }
            fputcsv($handle, array_map(fn ($cell) => $this->sanitizeCsvCell($cell), $totalRow));

            fclose($handle);
        }, 200, $responseHeaders);
    }

    /**
     * Export matriks rekap presensi ke format Excel (.xlsx asli) dengan warna hijau (sudah presensi),
     * kuning (ada jadwal belum presensi), header merge seperti example.xlsx, dan baris TOTAL PERTEMUAN.
     */
    public function exportXlsx(string $startDate, string $endDate): Response
    {
        $fileName = $this->buildFilename($startDate, $endDate, 'xlsx');
        $matrix = $this->buildMatrixData($startDate, $endDate);
        $mentors = $matrix['mentors'];
        $mentorCount = $mentors->count();

        $gridRows = [];
        $mergeCells = ['A1:A2', 'B1:B2'];

        // Baris 1: Hari | Tanggal | Nama Mentor (merged lintas seluruh kolom mentor)
        $row1 = [
            ['value' => 'Hari', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
            ['value' => 'Tanggal', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
        ];
        if ($mentorCount > 0) {
            $row1[] = ['value' => 'Nama Mentor', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
            for ($i = 1; $i < $mentorCount; $i++) {
                $row1[] = ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
            }
            if ($mentorCount > 1) {
                $lastColLetter = $this->xlsxBuilder->columnLetter(1 + $mentorCount);
                $mergeCells[] = 'C1:'.$lastColLetter.'1';
            }
        }
        $gridRows[] = $row1;

        // Baris 2: (kosong merged) | (kosong merged) | Nama tiap mentor
        $row2 = [
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER],
        ];
        foreach ($mentors as $mentor) {
            $row2[] = ['value' => $mentor->name, 'style' => SimpleXlsxBuilder::STYLE_HEADER_CENTER];
        }
        $gridRows[] = $row2;

        // Baris 3 dst.: Data setiap tanggal
        foreach ($matrix['rows'] as $row) {
            $dataRow = [
                ['value' => $row['day_name'], 'style' => SimpleXlsxBuilder::STYLE_DATE],
                ['value' => $row['date'], 'style' => SimpleXlsxBuilder::STYLE_DATE],
            ];

            foreach ($mentors as $mentor) {
                $cell = $row['cells'][(int) $mentor->id] ?? ['text' => '', 'status' => 'empty'];
                $style = match ($cell['status']) {
                    'submitted' => SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN,
                    'pending' => SimpleXlsxBuilder::STYLE_PENDING_YELLOW,
                    default => SimpleXlsxBuilder::STYLE_DEFAULT,
                };

                $dataRow[] = [
                    'value' => $cell['text'],
                    'style' => $style,
                ];
            }

            $gridRows[] = $dataRow;
        }

        // Baris paling bawah sendiri: TOTAL PERTEMUAN
        $totalRowNumber = count($gridRows) + 1;
        $totalRow = [
            ['value' => 'TOTAL PERTEMUAN', 'style' => SimpleXlsxBuilder::STYLE_TOTAL],
            ['value' => '', 'style' => SimpleXlsxBuilder::STYLE_TOTAL],
        ];
        foreach ($mentors as $mentor) {
            $totalRow[] = [
                'value' => (int) ($matrix['totals'][(int) $mentor->id] ?? 0),
                'style' => SimpleXlsxBuilder::STYLE_TOTAL,
            ];
        }
        $gridRows[] = $totalRow;
        $mergeCells[] = "A{$totalRowNumber}:B{$totalRowNumber}";

        $binary = $this->xlsxBuilder->buildStyledGrid($gridRows, $mergeCells, 'Rekap Presensi');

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
     * Cegah CSV Formula Injection tanpa mengubah tanda '-' tunggal.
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

---

### Task 3: Daftarkan Route Export di `routes/web.php`

Buka `routes/web.php` (sekitar baris **118–126**, di dalam grup `SuperAdminMiddleware`), lalu tambahkan route `admin.classrooms.attendances.export` tepat setelah `today-schedules` dan **SEBELUM** `Route::get('/admin/classrooms/{id}', ...)`:

```php
        Route::get('/admin/classrooms/today-schedules', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'todaySchedules'])->name('admin.classrooms.today-schedules.index');
        Route::get('/admin/classrooms/attendances/export', [\App\Http\Controllers\Admin\ClassroomScheduleController::class, 'exportRecap'])->name('admin.classrooms.attendances.export');
        Route::post('/admin/classrooms', [\App\Http\Controllers\Admin\ClassroomController::class, 'store'])->name('admin.classrooms.store');
```

---

### Task 4: Tambahkan Method `exportRecap()` di `app/Http/Controllers/Admin/ClassroomScheduleController.php`

Buka `app/Http/Controllers/Admin/ClassroomScheduleController.php`:

#### 4.1. Tambahkan Import `ClassroomAttendanceRecapExportService` dan `Carbon` (sekitar baris **5–15**)
```php
use App\Services\ClassroomAttendanceGeneratorService;
use App\Services\ClassroomAttendanceRecapExportService;
use App\Traits\ResponseTrait;
use Carbon\Carbon;
```

#### 4.2. Tambahkan Method `exportRecap()` tepat setelah `todaySchedules()` (sekitar baris **78**)
```php
    /**
     * Export rekap presensi semua classroom & mentor (format matriks Excel/CSV) sesuai rentang tanggal.
     */
    public function exportRecap(Request $request, ClassroomAttendanceRecapExportService $exportService)
    {
        $validator = Validator::make($request->all(), [
            'format' => ['nullable', 'in:csv,xlsx'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'format.in' => 'Format export harus csv atau xlsx.',
            'start_date.required' => 'Tanggal mulai wajib diisi.',
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.required' => 'Tanggal akhir wajib diisi.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ]);

        $validator->after(function (\Illuminate\Validation\Validator $v) use ($request) {
            if ($v->errors()->has('start_date') || $v->errors()->has('end_date')) {
                return;
            }

            $start = Carbon::createFromFormat('Y-m-d', (string) $request->input('start_date'))->startOfDay();
            $end = Carbon::createFromFormat('Y-m-d', (string) $request->input('end_date'))->startOfDay();

            if ($start->diffInDays($end) > 366) {
                $v->errors()->add('end_date', 'Rentang tanggal export maksimal 366 hari.');
            }
        });

        $validated = $validator->validate();

        $format = $validated['format'] ?? 'xlsx';
        $startDate = $validated['start_date'];
        $endDate = $validated['end_date'];

        if ($format === 'csv') {
            return $exportService->exportCsv($startDate, $endDate);
        }

        return $exportService->exportXlsx($startDate, $endDate);
    }
```

---

### Checkpoint 1: Verifikasi Syntax, Route, & Test Export Lama

Jalankan perintah berikut untuk memastikan tidak ada syntax error, route terdaftar benar, dan export presensi per mentor yang lama (`AdminMentorAttendanceExportTest`) tidak rusak:

```bash
php -l app/Services/SimpleXlsxBuilder.php && \
php -l app/Services/ClassroomAttendanceRecapExportService.php && \
php -l app/Http/Controllers/Admin/ClassroomScheduleController.php && \
php artisan route:list --name=admin.classrooms.attendances.export && \
php artisan test tests/Feature/AdminMentorAttendanceExportTest.php
```

Pastikan semua **PASS** sebelum lanjut ke Task 5!

---

### Task 5: Tambahkan Tombol Export & Modal Filter Tanggal di `resources/views/admin/classrooms/index.blade.php`

Buka `resources/views/admin/classrooms/index.blade.php`:

#### 5.1. Tambahkan Tombol **Export Excel** & **Export CSV** di Baris Aksi (sekitar baris **32–39**)
Tepat di atas `<a href="{{ route('admin.classrooms.today-schedules.index') }}" ...>`, sisipkan 2 tombol berikut:

```blade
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
```

#### 5.2. Tambahkan Modal Filter Tanggal Export (sebelum tag `<style>` / `@endsection`, sekitar baris **150**)
Tepat setelah penutup `</div>` card Daftar Classroom (sebelum `<style>`), tambahkan markup modal berikut:

```blade
@php
    $defaultExportStartDate = now('Asia/Jakarta')->startOfMonth()->toDateString();
    $defaultExportEndDate = now('Asia/Jakarta')->endOfMonth()->toDateString();
@endphp

<!-- Modal Filter Export Rekap Presensi (Excel / CSV) -->
<div class="modal-overlay" id="exportAttendanceModal">
    <div class="modal-content glass animate-fade-in" style="max-width: 500px; width: 92%; text-align: left;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
            <div>
                <h3 id="exportModalTitle" style="font-family: 'Outfit', sans-serif; margin: 0;">Export Rekap Presensi</h3>
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin: 4px 0 0 0;">
                    Pilih rentang tanggal pertemuan untuk diekspor (baris = tanggal, kolom = mentor).
                </p>
            </div>
            <button type="button" class="btn-icon" onclick="closeExportAttendanceModal()" title="Tutup">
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

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button"
                        class="btn-primary"
                        style="background: #ffffff; color: var(--text-primary); border: 1px solid var(--glass-border);"
                        onclick="closeExportAttendanceModal()">
                    Batal
                </button>
                <button type="submit" id="confirmExportBtn" class="btn-primary" style="background: #059669;">
                    <i class="fas fa-download"></i> Download Excel
                </button>
            </div>
        </form>
    </div>
</div>
```

#### 5.3. Tambahkan Script Handler Modal di `@push('scripts')` (bagian bawah `index.blade.php`)
Di dalam tag `<script> ... </script>` (setelah fungsi `deleteClassroom`), tambahkan:

```javascript
    const exportRecapBaseUrl = "{{ route('admin.classrooms.attendances.export') }}";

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

    function submitExportAttendance(event) {
        event.preventDefault();

        const format = document.getElementById('exportFormatInput').value || 'xlsx';
        const startDate = document.getElementById('exportStartDate').value;
        const endDate = document.getElementById('exportEndDate').value;

        if (!startDate || !endDate) {
            showToast('Tanggal mulai dan tanggal akhir wajib diisi.', 'error');
            return;
        }

        if (endDate < startDate) {
            showToast('Tanggal akhir harus sama atau setelah tanggal mulai.', 'error');
            return;
        }

        const startMs = new Date(`${startDate}T00:00:00`).getTime();
        const endMs = new Date(`${endDate}T00:00:00`).getTime();
        const diffDays = Math.round((endMs - startMs) / (1000 * 60 * 60 * 24));
        if (diffDays > 366) {
            showToast('Rentang tanggal export maksimal 366 hari.', 'error');
            return;
        }

        const params = new URLSearchParams({
            format: format,
            start_date: startDate,
            end_date: endDate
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
```

---

### Task 6: Buat Automated Feature Test `tests/Feature/AdminClassroomRecapExportTest.php`

Buat file baru `tests/Feature/AdminClassroomRecapExportTest.php` dengan isi lengkap berikut:

```php
<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\ClassroomAttendance;
use App\Models\ClassroomSchedule;
use App\Models\User;
use App\Services\SimpleXlsxBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminClassroomRecapExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $mentorAndi;
    protected User $mentorBudi;
    protected User $regularAdmin;
    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => 'superadmin', 'name' => 'Super Admin']);
        $this->mentorAndi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Andi Mentor']);
        $this->mentorBudi = User::factory()->create(['role' => 'admin_sesi', 'name' => 'Budi Mentor']);
        $this->regularAdmin = User::factory()->create(['role' => 'admin', 'name' => 'Admin Biasa']);
        $this->student = User::factory()->create(['role' => 'basic', 'name' => 'Siswa Satu']);
    }

    public function test_classrooms_index_displays_export_buttons_and_filter_modal(): void
    {
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.index'))
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('Export CSV')
            ->assertSee('id="exportAttendanceModal"', false)
            ->assertSee('id="exportStartDate"', false)
            ->assertSee('id="exportEndDate"', false)
            ->assertSee(route('admin.classrooms.attendances.export'), false);
    }

    public function test_only_superadmin_can_access_classroom_recap_export(): void
    {
        $params = [
            'format' => 'xlsx',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-03',
        ];

        $this->get(route('admin.classrooms.attendances.export', $params))
            ->assertRedirect(route('login'));

        foreach ([$this->student, $this->mentorAndi, $this->regularAdmin] as $user) {
            $this->actingAs($user)
                ->get(route('admin.classrooms.attendances.export', $params))
                ->assertForbidden();
        }
    }

    public function test_export_validates_required_dates_range_and_format(): void
    {
        // Tanpa start_date & end_date -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', ['format' => 'xlsx']))
            ->assertSessionHasErrors(['start_date', 'end_date']);

        // end_date < start_date -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'xlsx',
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('end_date');

        // Format tidak valid -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'pdf',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-05',
            ]))
            ->assertSessionHasErrors('format');

        // Rentang lebih dari 366 hari -> gagal validasi
        $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'csv',
                'start_date' => '2025-01-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_export_xlsx_builds_matrix_with_comma_join_green_yellow_colors_and_total_row(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);
        $classChem = Classroom::create(['name' => 'Kelas Kimia', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedChem = ClassroomSchedule::create(['classroom_id' => $classChem->id, 'mentor_id' => $this->mentorBudi->id]);

        // 2026-12-01 (Selasa):
        // - Andi: 2 kelas (Matematika & Fisika), KEDUANYA sudah presensi -> teks dipisah ", " & warna HIJAU
        // - Budi: 1 kelas (Kimia), BELUM presensi -> warna KUNING
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 19:30:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 20:45:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => null,
        ]);

        // 2026-12-02 (Rabu):
        // - Andi: 2 kelas campuran (1 sudah presensi, 1 belum presensi) -> warna KUNING, total +1
        // - Budi: kosong -> warna DEFAULT (putih)
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => '2026-12-02 19:15:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-02',
            'submitted_at' => null,
        ]);

        // 2026-12-03 (Kamis):
        // - Budi: 1 kelas sudah presensi -> warna HIJAU, total +1
        ClassroomAttendance::create([
            'schedule_id' => $schedChem->id,
            'classroom_id' => $classChem->id,
            'mentor_id' => $this->mentorBudi->id,
            'meeting_date' => '2026-12-03',
            'submitted_at' => '2026-12-03 18:00:00',
        ]);

        // Data di luar rentang filter (2026-12-05) -> TIDAK boleh masuk
        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-05',
            'submitted_at' => '2026-12-05 19:00:00',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'xlsx',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-03',
            ]));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('Content-Type')
        );
        $this->assertStringContainsString(
            'Rekap_Presensi_Classroom_2026-12-01_sd_2026-12-03_',
            (string) $response->headers->get('Content-Disposition')
        );

        $binary = $response->getContent();
        $stylesXml = $this->extractZipEntry($binary, 'xl/styles.xml');
        $this->assertNotNull($stylesXml);
        $this->assertStringContainsString('FFBBF7D0', $stylesXml); // Warna Hijau
        $this->assertStringContainsString('FFFEF08A', $stylesXml); // Warna Kuning

        [$rows, $merges] = $this->extractXlsxCellsAndMerges($binary);

        // Total baris: 2 header + 3 tanggal (1..3 Des) + 1 total = 6 baris
        $this->assertCount(6, $rows);
        $this->assertSame(['A1:A2', 'B1:B2', 'C1:D1', 'A6:B6'], $merges);

        // Row 1 & Row 2: Header
        $this->assertSame('Hari', $rows[0][0]['value']);
        $this->assertSame('Tanggal', $rows[0][1]['value']);
        $this->assertSame('Nama Mentor', $rows[0][2]['value']);
        $this->assertSame('Andi Mentor', $rows[1][2]['value']);
        $this->assertSame('Budi Mentor', $rows[1][3]['value']);

        // Row 3: 2026-12-01 (Selasa)
        $this->assertSame('Selasa', $rows[2][0]['value']);
        $this->assertSame('2026-12-01', $rows[2][1]['value']);
        $this->assertSame('Kelas Matematika, Kelas Fisika', $rows[2][2]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN, $rows[2][2]['style']);
        $this->assertSame('Kelas Kimia', $rows[2][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_PENDING_YELLOW, $rows[2][3]['style']);

        // Row 4: 2026-12-02 (Rabu) - Andi campuran (kuning), Budi kosong (default)
        $this->assertSame('Rabu', $rows[3][0]['value']);
        $this->assertSame('2026-12-02', $rows[3][1]['value']);
        $this->assertSame('Kelas Matematika, Kelas Fisika', $rows[3][2]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_PENDING_YELLOW, $rows[3][2]['style']);
        $this->assertSame('', $rows[3][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_DEFAULT, $rows[3][3]['style']);

        // Row 5: 2026-12-03 (Kamis) - Budi submitted (hijau)
        $this->assertSame('Kamis', $rows[4][0]['value']);
        $this->assertSame('2026-12-03', $rows[4][1]['value']);
        $this->assertSame('', $rows[4][2]['value']);
        $this->assertSame('Kelas Kimia', $rows[4][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_SUBMITTED_GREEN, $rows[4][3]['style']);

        // Row 6 (paling bawah): TOTAL PERTEMUAN -> Andi = 3 (2 di tgl 1 + 1 di tgl 2), Budi = 1 (di tgl 3)
        $this->assertSame('TOTAL PERTEMUAN', $rows[5][0]['value']);
        $this->assertSame('3', $rows[5][2]['value']);
        $this->assertSame('1', $rows[5][3]['value']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_TOTAL, $rows[5][0]['style']);
        $this->assertSame(SimpleXlsxBuilder::STYLE_TOTAL, $rows[5][2]['style']);
    }

    public function test_export_csv_builds_matching_matrix_and_total_row(): void
    {
        $classMath = Classroom::create(['name' => 'Kelas Matematika', 'is_active' => true]);
        $classPhysics = Classroom::create(['name' => 'Kelas Fisika', 'is_active' => true]);

        $schedMath = ClassroomSchedule::create(['classroom_id' => $classMath->id, 'mentor_id' => $this->mentorAndi->id]);
        $schedPhysics = ClassroomSchedule::create(['classroom_id' => $classPhysics->id, 'mentor_id' => $this->mentorAndi->id]);

        ClassroomAttendance::create([
            'schedule_id' => $schedMath->id,
            'classroom_id' => $classMath->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 19:00:00',
        ]);
        ClassroomAttendance::create([
            'schedule_id' => $schedPhysics->id,
            'classroom_id' => $classPhysics->id,
            'mentor_id' => $this->mentorAndi->id,
            'meeting_date' => '2026-12-01',
            'submitted_at' => '2026-12-01 20:00:00',
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('admin.classrooms.attendances.export', [
                'format' => 'csv',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-02',
            ]));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $content = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = $this->parseCsv($content);

        // 1 header + 2 tanggal + 1 TOTAL PERTEMUAN = 4 baris
        $this->assertCount(4, $rows);
        $this->assertSame(['Hari', 'Tanggal', 'Andi Mentor', 'Budi Mentor'], $rows[0]);
        $this->assertSame(['Selasa', '2026-12-01', 'Kelas Matematika, Kelas Fisika', ''], $rows[1]);
        $this->assertSame(['Rabu', '2026-12-02', '', ''], $rows[2]);
        $this->assertSame(['TOTAL PERTEMUAN', '', '2', '0'], $rows[3]);
    }

    /**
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
     * @return array{0: array<int, array<int, array{value: string, style: int}>>, 1: array<int, string>}
     */
    private function extractXlsxCellsAndMerges(string $zipBinary): array
    {
        $sheetXml = $this->extractZipEntry($zipBinary, 'xl/worksheets/sheet1.xml');
        $this->assertNotNull($sheetXml);

        $xml = simplexml_load_string($sheetXml);
        $this->assertNotFalse($xml);

        $rows = [];
        foreach ($xml->sheetData->row as $rowNode) {
            $rowCells = [];
            foreach ($rowNode->c as $cellNode) {
                $val = isset($cellNode->is->t)
                    ? (string) $cellNode->is->t
                    : (string) $cellNode->v;
                $rowCells[] = [
                    'value' => $val,
                    'style' => (int) ($cellNode['s'] ?? 0),
                ];
            }
            $rows[] = $rowCells;
        }

        $merges = [];
        if (isset($xml->mergeCells->mergeCell)) {
            foreach ($xml->mergeCells->mergeCell as $mergeNode) {
                $merges[] = (string) $mergeNode['ref'];
            }
        }

        return [$rows, $merges];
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

---

## 5. Checkpoint Final & Verifikasi Manual (QA Acceptance Criteria)

### 5.1. Automated Verification
Jalankan test baru bersama test export & classroom eksisting:

```bash
php artisan test \
  tests/Feature/AdminClassroomRecapExportTest.php \
  tests/Feature/AdminMentorAttendanceExportTest.php \
  tests/Feature/ClassroomModuleTest.php \
  tests/Feature/AdminClassroomTodaySchedulesTest.php
```

Target: **0 failed, 0 errors**.

### 5.2. Verifikasi Manual di Browser & Aplikasi Spreadsheet
Jalankan server lokal (`php artisan serve`), login sebagai **Superadmin**, lalu uji checklist berikut:

- [ ] **Tombol & Modal di `/admin/classrooms`:**
  1. Buka `http://localhost:8000/admin/classrooms`.
  2. Pastikan muncul tombol **Export Excel** dan **Export CSV** di sebelah tombol **Lihat Jadwal**.
  3. Klik **Export Excel** $\rightarrow$ modal terbuka dengan judul *Export Rekap Presensi (Excel)*, legenda warna hijau/kuning tampil, serta Tanggal Mulai & Tanggal Akhir terisi default bulan berjalan.
  4. Klik **Export CSV** $\rightarrow$ modal terbuka dengan judul *Export Rekap Presensi (CSV)* dan tombol *Download CSV*.
- [ ] **Validasi Modal:**
  1. Set Tanggal Akhir lebih kecil dari Tanggal Mulai $\rightarrow$ muncul toast error dan tidak men-download.
- [ ] **Verifikasi File Excel (`.xlsx`):**
  1. Pilih rentang tanggal yang memiliki data presensi *Sudah Absen*, *Belum Absen*, dan mentor yang punya >1 classroom dalam 1 hari $\rightarrow$ klik **Download Excel**.
  2. Buka file `.xlsx` di **Microsoft Excel / Google Sheets / LibreOffice Calc** $\rightarrow$ pastikan terbuka **tanpa peringatan file rusak**.
  3. Pastikan baris header `Hari` & `Tanggal` ter-merge vertikal (`A1:A2`, `B1:B2`) dan `Nama Mentor` ter-merge horizontal lintas kolom mentor.
  4. Pastikan tanggal berurut ke bawah sesuai filter dan nama mentor berjajar ke samping.
  5. Pastikan sel dengan >1 classroom dalam 1 hari terpisah dengan koma (`, `).
  6. Pastikan sel **Sudah Presensi** berwarna **Hijau** dan sel **Ada Jadwal Belum Presensi** berwarna **Kuning**.
  7. Pastikan baris paling bawah sendiri menampilkan **`TOTAL PERTEMUAN`** dengan angka yang sesuai untuk tiap mentor.
- [ ] **Verifikasi File CSV (`.csv`):**
  1. Ulangi dengan **Export CSV**, buka file `.csv`, pastikan kolom dan baris `TOTAL PERTEMUAN` cocok dengan file Excel.

---

## 6. Risiko & Jebakan Umum (Agar Tidak Terjadi Bug)

1. **Merusak Style Index `0` dan `1` di `SimpleXlsxBuilder::stylesXml()`:**
   - *Jebakan:* Mengubah urutan `cellXfs` index `0` atau `1` akan merusak format export lama di `MentorAttendanceExportService` (`/admin/participants/{id}/attendances/export`).
   - *Solusi:* Wajib mempertahankan `s="0"` & `s="1"` persis seperti semula, lalu tambahkan style baru di index `2..6`.
2. **Merge Cell Tunggal `C1:C1` Saat Hanya Ada 1 Mentor:**
   - *Jebakan:* Jika di database hanya ada 1 mentor (`admin_sesi`), menambahkan `<mergeCell ref="C1:C1"/>` membuat Microsoft Excel memunculkan dialog *"We found a problem with some content"* saat file dibuka.
   - *Solusi:* Hanya tambahkan merge `'C1:'.$lastColLetter.'1'` jika `$mentorCount > 1`.
3. **Salah Urutan Tag XML di `<worksheet>`:**
   - *Jebakan:* Menaruh `<mergeCells>` sebelum `<sheetData>` melanggar schema OOXML dan ditolak Excel.
   - *Solusi:* Urutan wajib: `<cols>` $\rightarrow$ `<sheetData>` $\rightarrow$ `<mergeCells>`.
4. **Menggunakan `whereBetween('meeting_date', [$start, $end])`:**
   - *Jebakan:* Di SQLite (saat PHPUnit test), kolom `date` tersimpan sebagai `'2026-12-01 00:00:00'` sehingga `whereBetween` dengan string `'2026-12-01'` bisa gagal mencocokkan batas tanggal akhir.
   - *Solusi:* Selalu gunakan `whereDate('meeting_date', '>=', $startDate)->whereDate('meeting_date', '<=', $endDate)`.
5. **Mendaftarkan Route Export Setelah `/admin/classrooms/{id}`:**
   - *Jebakan:* Risiko konflik route wildcard `{id}`.
   - *Solusi:* Letakkan `GET /admin/classrooms/attendances/export` tepat di bawah `today-schedules` (sebelum `/admin/classrooms/{id}`).
6. **Mengandalkan `Carbon::translatedFormat('l')` Tanpa Mengatur Locale:**
   - *Jebakan:* Di server Docker/Linux dengan locale default `en`, hari keluar sebagai `Monday`, `Tuesday` bukannya `Senin`, `Selasa`.
   - *Solusi:* Gunakan array konstanta `DAY_NAMES` berdasarkan `$date->dayOfWeek`.
7. **Lupa Escape Karakter XML (`&`, `<`, `>`) pada Nama Classroom/Mentor:**
   - *Jebakan:* Nama classroom seperti `"Matematika & Fisika"` akan membuat XML `.xlsx` corrupt jika tidak di-escape.
   - *Solusi:* `SimpleXlsxBuilder::styledWorksheetXml()` wajib memanggil `$this->escapeXml(...)` pada setiap sel teks.
