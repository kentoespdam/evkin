# 07. Async Export & Storage Lifecycle

Dokumen ini mendokumentasikan mekanisme ekspor laporan ke format Microsoft Excel (`.xlsx`) secara asinkron di antrean background queue, pelacakan progres berbasis Redis/Cache, streaming download dengan pembersihan instan, serta pembersihan otomatis file lama.

---

## 1. Arsitektur Siklus Hidup Ekspor Asinkron

Pembuatan file Excel dengan ribuan sel formula dan format kustom memerlukan resource memori dan waktu komputasi yang besar. Oleh karena itu, sistem menggunakan pendekatan asynchronous job:

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna (Browser)
    participant UI as React Frontend (useDownloadPolling)
    participant Controller as Export Controller
    participant Cache as Redis / Cache Layer
    participant Queue as Worker Queue
    participant Disk as Storage Disk (public)
    participant Cron as Scheduler (PurgeExportFiles)

    User->>UI: Klik Tombol "Export Excel"
    UI->>Controller: POST .../export (filter payload)
    Controller->>Controller: Generate UUID (exportId)
    Controller->>Cache: Simpan status 'pending', progress: 0 (TTL 3600s)
    Controller->>Queue: Dispatch Export*Job(exportId, params)
    Controller-->>UI: Response JSON { export_id, message }

    loop Polling Status Tiap 5 Detik
        UI->>Controller: GET .../export/{exportId}/status
        Controller->>Cache: Baca status & progress
        Controller-->>UI: Response JSON { status, progress, ... }
    end

    Note over Queue,Disk: Job memproses PhpSpreadsheet<br/>Update progress: 10% -> 50% -> 100%<br/>Tulis file .xlsx ke storage/app/public/
    Queue->>Cache: Update status 'completed', file_path, file_size

    UI->>Controller: GET .../export/{exportId}/download
    Controller->>Disk: Baca file & streamDownload (fpassthru)
    Controller-->>UI: Binary Stream .xlsx (Download Otomatis)
    Note over Controller,Disk: Blok finally dijalankan:<br/>unlink(file_path) & hapus cache
    Controller->>Disk: Hapus file fisik segera setelah stream selesai

    Note over Cron,Disk: Fallback Harian (02:00)<br/>PurgeExportFiles menghapus file yatim > 7 hari
```

---

## 2. Komponen Antrean & Job Ekspor

Sistem menyediakan 4 queued job spesifik sesuai jenis laporan:

| Nama Job | Service Builder Terkait | Output Laporan |
|:---|:---|:---|
| `ExportReportJob` | `ExportReportPerhitunganKepmendagriService`<br>`ExportReportPerhitunganPuprService` | Matriks Tahunan Kinerja (33 kolom untuk Kepmendagri, 47 kolom untuk PUPR). |
| `ExportReportDetailJob` | `ExportReportPerhitunganDetailService` | Rincian perhitungan matematis bulanan per indikator. |
| `ExportRekapBulananJob` | `ExportRekapBulananService` | Rekapitulasi input transaksi 12 bulan berjalan. |
| `ExportRekapTahunanJob` | `ExportRekapTahunanService` | Rekapitulasi input multi-tahun. |

### Trait `App\Traits\ExcelProgressTracker`
Trait ini disematkan pada background job untuk memperbarui status dan persentase progres ke cache:
```php
public function updateProgress(string $exportId, int $progress, string $status = 'processing', ?string $message = null): void
{
    Cache::put("export.{$exportId}", [
        'status' => $status,
        'progress' => min(100, max(0, $progress)),
        'message' => $message,
        'updated_at' => now()->toISOString(),
    ], 3600);
}
```

---

## 3. Arsitektur Builder PhpSpreadsheet (`app/Services/`)

Pembuatan spreadsheet dipisahkan menjadi komponen-komponen terstruktur di dalam direktori `app/Services/`:

### A. Data Provider & Excel Builder
- **`Kepmendagri\PerhitunganReportDataProvider` & `PerhitunganReportExcelBuilder`**:
  Menyusun struktur kolom A s/d AG (33 kolom), memformat header aspek Keuangan, Operasional, Administrasi, serta menempatkan capaian di kolom AD–AE.
- **`Pupr\PerhitunganReportDataProvider` & `PerhitunganReportExcelBuilder`**:
  Menyusun struktur kolom A s/d AU (47 kolom), memformat indikator rasio teknis, bobot, nilai, serta capaian di kolom AP–AR.

### B. Komponen Pendukung Styling & Posisi
- **`App\Services\Excel\ExcelStyleManager`**:
  Mengelola palette warna, border style, format number/currency, dan font styling standar secara konsisten.
- **`App\Services\Excel\PositionTracker` & `PositionTrackerBuilder`**:
  Objek immutable untuk melacak nomor baris aktif secara otomatis saat menulis header grup aspek, baris indikator, dan baris subtotal/total.
- **`App\Data\ExcelConfiguration`**:
  Data transfer object dengan pola fluent builder untuk konfigurasi layout lembar kerja.
- **`App\Helpers\CellHelper` & `DateHelper`**:
  Utilitas konversi koordinat sel Excel dan penamaan bulan dalam bahasa Indonesia.

---

## 4. Keamanan Penyimpanan & Download Streaming

Untuk mencegah penumpukan file dan kebocoran path file sembarangan:

### A. Verifikasi Status Download
Pada controller download (`downloadReport`, `downloadRekapBulanan`, dll):
```php
public function download(string $exportId)
{
    $cacheData = Cache::get("export.{$exportId}");

    if (! $cacheData || $cacheData['status'] !== 'completed') {
        abort(404, 'File ekspor tidak ditemukan atau proses belum selesai.');
    }

    $filePath = Storage::disk(config('exports.disk', 'public'))->path($cacheData['file_name']);

    if (! file_exists($filePath)) {
        abort(404, 'File fisik telah dihapus.');
    }

    return response()->streamDownload(function () use ($filePath) {
        $stream = fopen($filePath, 'rb');
        fpassthru($stream);
        fclose($stream);
    }, $cacheData['download_name'], [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ])->sendContent();
}
```

### B. Auto-Unlink Segera (Immediate Cleanup)
File fisik langsung dihapus dari disk penyimpanan begitu transmisi data ke browser selesai, sehingga disk server tetap bersih dari file ekspor sekali pakai.

### C. Pembersihan Terjadwal Fallback (`PurgeExportFiles`)
Jika proses download dibatalkan oleh pengguna sehingga file tidak sempat di-unlink, Artisan Command `PurgeExportFiles` (`exports:purge`) bertindak sebagai fallback:
- **Konfigurasi (`config/exports.php`):**
  - `disk`: `'public'`
  - `retention_days`: `7`
- **Jadwal Eksekusi (`routes/console.php`):**
  ```php
  Schedule::command('exports:purge')->dailyAt('02:00');
  ```
- Command ini memindai direktori ekspor dan menghapus seluruh file `.xlsx` yang memiliki `filemtime` lebih tua dari batas retensi hari yang ditetapkan.
