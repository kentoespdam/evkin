# EVKIN (Sistem Evaluasi Kinerja PDAM) — Technical Documentation

Selamat datang di dokumentasi teknis sistem **EVKIN** (**Perumdam Tirta Satria**). Sistem ini dibangun untuk mengelola penilaian evaluasi kinerja berkala (bulanan dan tahunan) berdasarkan regulasi pemerintah Indonesia, khususnya **Kepmendagri** (Keputusan Menteri Dalam Negeri No. 47 Tahun 1999) dan **PUPR** (Kementerian Pekerjaan Umum dan Perumahan Rakyat).

Dokumentasi ini disusun secara terstruktur berdasarkan pemetaan Graphify (`graphify-out/GRAPH_REPORT.md`: 3.180 nodes, 8.853 edges, 206 communities) dan mengulas alur kerja sistem, spesifikasi service, helper, job, model, serta kontrak client-server.

---

## 📚 Daftar Isi Dokumentasi Domain

| No | Dokumen | Domain Utama | Deskripsi Pokok |
|:---|:---|:---|:---|
| 01 | [01. Arsitektur & Konvensi Sistem](file:///mnt/DATA/php/evkin/docs/01-arsitektur-dan-konvensi.md) | Fondasi Arsitektur | Struktur Laravel 12 streamlined, Octane FrankenPHP, konvensi Sqids, kontrak CamelCase, serta environment Sail & Docker. |
| 02 | [02. Autentikasi & Otorisasi](file:///mnt/DATA/php/evkin/docs/02-autentikasi-dan-otorisasi.md) | Auth & User Management | Laravel Fortify, Two-Factor Authentication (2FA), Rate Limiting, Middleware `CheckRole`, `RoleHelper`, dan agregasi Dashboard. |
| 03 | [03. Master Data Management](file:///mnt/DATA/php/evkin/docs/03-master-data.md) | Master Data | Manajemen Sumber Data, Tipe Laporan, Aspek, Indikator Input (6 tipe agregasi), Hak Input Role (`RoleInputs`), dan Master Laporan. |
| 04 | [04. Transaksi & Period Lock](file:///mnt/DATA/php/evkin/docs/04-transaksi-dan-period-lock.md) | Transaksi Input & Lock | Form input bulanan berbasis role, validasi & sinkronisasi status penguncian periode (`LockTransaksiInputs`), dan pemicu kalkulasi. |
| 05 | [05. Calculation & Engine Formula](file:///mnt/DATA/php/evkin/docs/05-calculation-dan-formula-engine.md) | Calculation Engine | Pipeline `HitungJob`, agregasi tahunan (`HitungInputTahunanHelper`), evaluasi rumus bulanan & capaian (`HitungPerhitunganReportsHelper`), serta parser aman tanpa `eval()`. |
| 06 | [06. Pelaporan & Rekapitulasi](file:///mnt/DATA/php/evkin/docs/06-pelaporan-dan-rekapitulasi.md) | Analytics & Reports | Penyajian matriks perhitungan tahunan, detail bulanan, rekapitulasi bulanan/tahunan, serta logika hook frontend `usePerhitunganData`. |
| 07 | [07. Async Export & Storage Lifecycle](file:///mnt/DATA/php/evkin/docs/07-async-export-dan-storage.md) | Export & Storage | Pembuatan spreadsheet asinkron (`Export*Job`), builder PhpSpreadsheet (Kepmendagri & PUPR), cache progress tracking, streaming download, dan auto-purge. |
| 08 | [08. Frontend & Kontrak Client-Server](file:///mnt/DATA/php/evkin/docs/08-frontend-dan-kontrak-api.md) | Frontend & API Contract | Integrasi React 19 + Inertia v2 + TypeScript, routing Wayfinder, state filter, download polling, serta konvensi UI Tailwind v4 & Radix. |

---

## 🗺️ Peta Alur Kerja Sistem (End-to-End Pipeline)

Sistem EVKIN beroperasi dalam satu siklus data terintegrasi:

```mermaid
flowchart TD
    subgraph S1["1. Master Setup"]
        A1["Role & User"] --> A2["MasterSources & Aspects & ReportTypes"]
        A2 --> A3["MasterInputs (Agregasi: SUM/MAX/MIN/AVG/LAST/FIRST)"]
        A3 --> A4["RoleInputs (Hak Input per Role)"]
        A3 --> A5["MasterReports (Formula Indikator & Bobot)"]
    end

    subgraph S2["2. Input Transaksi & Lock"]
        B1["User Login (Role-based)"] --> B2["TransaksiInputsController (Filter via RoleInputs)"]
        B2 --> B3{"LockTransaksiInputs (is_locked?)"}
        B3 -- "Ya (Terkunci)" --> B4["Tolak Simpan (Error Flash)"]
        B3 -- "Tidak (Terbuka)" --> B5["TransaksiInputs::upsert()"]
        B5 --> B6["Dispatch HitungJob(year, month)"]
    end

    subgraph S3["3. Calculation Engine (HitungJob)"]
        B6 --> C1["HitungInputTahunanHelper::calculate(year)"]
        C1 --> C2["Upsert RekapInputTahunans"]
        C2 --> C3["HitungPerhitunganReportsHelper::calculate(year, month)"]
        C3 --> C4["FormulaHelper & FormulaIndicatorHelper (No eval)"]
        C4 --> C5["Upsert PerhitunganReports (Bulanan & Capaian/Archivement)"]
    end

    subgraph S4["4. Pelaporan & Visualisasi"]
        C5 --> D1["PerhitunganReportsController (Index & Detail)"]
        C5 --> D2["RekapInputController (Bulanan & Tahunan)"]
        D1 & D2 --> D3["Inertia Props (Sqids & CamelCase JsonResource)"]
        D3 --> D4["React Frontend (usePerhitunganData & Charts)"]
    end

    subgraph S5["5. Async Export & Cleanup"]
        D4 -- "POST .../export" --> E1["Cache::put(export.uuid, pending)"]
        E1 --> E2["Queue: Export*Job"]
        E2 --> E3["Excel Builders (PhpSpreadsheet)"]
        E3 --> E4["File .xlsx tersimpan di storage/app/public"]
        E4 --> E5["Client Polling /status -> /download (Stream & Unlink)"]
        E4 --> E6["PurgeExportFiles (Harian 02:00, Retensi 7 Hari)"]
    end

    S1 --> S2
    S2 --> S3
    S3 --> S4
    S4 --> S5
```

---

## 🛠️ Ringkasan Tech Stack

- **Backend Framework:** Laravel 12 (PHP 8.5 di Docker/Sail, PHP ^8.2 required).
- **Runtime & Web Server:** Laravel Octane dengan FrankenPHP.
- **Autentikasi:** Laravel Fortify v1 (Session Guard, Two-Factor Authentication, Rate Limiter).
- **ID Obfuscation:** `red-explosion/laravel-sqids` (Prefix per model: `usr`, `rol`, `src`, `as`, `in`, `ri`, `rt`, `mr`, `ti`, `lti`, `pr`, `rit`).
- **Reporting Engine:** PhpSpreadsheet v5.4, Math evaluation regex-based without `eval()`.
- **Frontend Stack:** React 19, `@inertiajs/react` v2 (SSR support via `ssr.tsx`), TypeScript (`strict: true`), Tailwind CSS v4 (`@tailwindcss/vite`), Radix UI / shadcn/ui.
- **Routing & Client Actions:** Laravel Wayfinder v0 (Type-safe route generator).
- **Cache & Queue:** Redis / Predis via Laravel Sail.

---

## 🛡️ Aturan & Standar Keamanan Utama (Constraints)

1. **No `eval()`:** Seluruh evaluasi ekspresi matematis wajib melewati `FormulaHelper`, `FormulaIndicatorHelper`, dan `FormulaPerformanceHelper` dengan whitelist karakter dan regex tokenizer. Dilarang keras memanggil fungsi `eval()`.
2. **Sqids Boundary:** Klien tidak pernah menerima atau mengirim integer Primary Key. Semua ID di-decode otomatis di `FormRequest::prepareForValidation()` dan di-encode oleh `JsonResource`.
3. **CamelCase Contract:** Seluruh payload API dan Inertia Resource wajib menggunakan format `camelCase` agar selaras dengan interface TypeScript di frontend.
4. **Enforcement Role & Lock:**
   - Rute master dilindungi middleware `['auth', 'role:1,4']`.
   - Penyimpanan transaksi bulanan wajib ditolak apabila `LockTransaksiInputs` periode tersebut aktif (`is_locked = true`).
5. **Safe Storage Lifecycle:** File export di-stream langsung ke klien dan langsung dihapus saat download selesai (`unlink`), dengan pembersihan terjadwal otomatis (`exports:purge`) untuk mencegah pembengkakan disk.
