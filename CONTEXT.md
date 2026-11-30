# CONTEXT.md — AI Agent Onboarding & Codebase Guide: EVKIN

> **Tujuan Dokumen:** Dokumen ini dirancang sebagai panduan ringkas, padat, dan berakurasi tinggi (*high-signal context*) untuk AI Agent yang akan melanjutkan pengembangan, penambahan fitur, pemeliharaan, atau perbaikan bug pada sistem **EVKIN** (**Perumdam Tirta Satria**).

---

## 1. Executive Summary & Tech Stack

**EVKIN** adalah sistem evaluasi kinerja dan pelaporan PDAM berbasis regulasi pemerintah Indonesia (**Kepmendagri No. 47/1999** dan **PUPR**).

- **Backend:** PHP 8.5 (Sail/Docker) / PHP ^8.2 (Host), Laravel 12 (Streamlined), Laravel Octane (FrankenPHP), Laravel Fortify v1 (Session, 2FA, Rate Limiter), `red-explosion/laravel-sqids` v1.3, PhpSpreadsheet v5.4, Predis/Redis.
- **Frontend:** React 19, `@inertiajs/react` v2 (CSR & SSR via `resources/js/ssr.tsx`), TypeScript (`strict: true`), Tailwind CSS v4 (`@tailwindcss/vite`, CSS-first tanpa `tailwind.config.*`), Radix UI / shadcn/ui (`new-york`), Laravel Wayfinder v0 (type-safe routing), Lucide React, Chart.js, Sonner.
- **Infrastruktur & Tooling:** Laravel Sail (`compose.yaml`: app, MariaDB 11, Redis), Docker Production (`docker/production/`, `Makefile`), Biome, Laravel Pint, PHPUnit 11.

---

## 2. Arsitektur & Struktur Direktori

### A. Backend (Laravel 12 Streamlined)
- **`bootstrap/app.php`:** Tempat terpusat untuk middleware web (`HandleAppearance`, `HandleInertiaRequests`, `AddLinkHeadersForPreloadedAssets`), alias middleware (`'role' => CheckRole::class`), dan exception handler. **Tidak ada** `app/Http/Kernel.php` atau `app/Console/Kernel.php`.
- **`routes/`:**
  - `web.php`: Rute publik (`/`) dan dashboard (`/dashboard` dengan `['auth', 'verified']`).
  - `settings.php`: Profil, password (`throttle:6,1`), appearance, two-factor auth (`auth`).
  - `master.php`: CRUD referensi (`['auth', 'role:'.config('master.allowed_roles')]` — default role `1,4`).
  - `transaksi.php`: Input bulanan (`/transaksi/inputs`) dan toggle lock (`/transaksi/lock/{year}/{month}`).
  - `report.php`: Perhitungan kinerja (`/report/perhitungan-reports/*`), rekap bulanan/tahunan, dan endpoint ekspor asinkron.
  - `console.php`: Jadwal cron harian (`exports:purge` pukul `02:00`).

### B. Frontend (Inertia v2 + React 19 + Wayfinder)
- **Halaman Inertia:** Wajib berada di **`resources/js/pages/`** (huruf kecil `pages`, per `app.tsx` & `ssr.tsx`).
- **Komponen & Layout:** `resources/js/components/`, `resources/js/layouts/app-layout.tsx` (menyediakan `AppSidebarLayout`, toast otomatis `useErrorToast` dari `sonner`).
- **Wayfinder Routing:** Gunakan named imports dari `@/routes` (misal `master.users.destroy(id).url`) dan `@/actions` daripada mengetik string URL manual.
- **Styling:** Dikonfigurasi langsung di `resources/css/app.css` via `@import "tailwindcss";` dan `@theme`.

---

## 3. Pipa Bisnis Inti (Core Business Pipeline)

```
[1. Master Setup]
  Roles, Users, Sources, Aspects, ReportTypes
  MasterInputs (6 Tipe Agregasi: SUM, MAX, MIN, AVG, LAST, FIRST)
  RoleInputs (Pemetaan Hak Akses Input per Role)
  MasterReports (Formula Indikator, Skor, Capaian)
         │
         ▼
[2. Transaksi & Lock]
  User mengisi nilai via TransaksiInputsController (difilter RoleInputs)
  Guard Server: LockTransaksiInputs::where('is_locked', true) -> Tolak jika terkunci
  TransaksiInputs::upsert() ──► dispatch HitungJob(year, month)
         │
         ▼
[3. Calculation Engine (HitungJob)]
  Step 1: HitungInputTahunanHelper::calculate(year)
          Agregasi 12 bulan -> upsert RekapInputTahunans
  Step 2: HitungPerhitunganReportsHelper::calculate(year, month)
          Substitusi token kode & token _Prev (bulan lalu / Desember tahun lalu)
          FormulaHelper::evaluateFormula() (Rasio) -> FormulaIndicatorHelper (Skor 1-5)
          Hitung Nilai Capaian / Archivement -> upsert PerhitunganReports
         │
         ▼
[4. Pelaporan & Visualisasi]
  PerhitunganReportsController (index & detail) & RekapInputController (bulanan & tahunan)
  Frontend: hook usePerhitunganData (Map O(1) lookup, rumus Kepmendagri vs PUPR)
         │
         ▼
[5. Async Export & Cleanup]
  POST .../export ──► UUID exportId + Cache export.{uuid} (TTL 3600s) + Queue Export*Job
  Services/Excel Builders (PhpSpreadsheet) memproduksi .xlsx ke storage/app/public/
  Client Polling (useDownloadPolling) tiap 5s -> GET /download (streamDownload + unlink fisik)
  Fallback: PurgeExportFiles (cron 02:00) menghapus file yatim > 7 hari (config/exports.php)
```

---

## 4. Aturan & Batasan Harga Mati (Non-Negotiable Constraints)

Sebagai AI Agent, Anda **WAJIB** mematuhi batasan teknis berikut:

1. **NO `eval()`:** Seluruh evaluasi ekspresi matematis wajib melewati parser regex aman (`FormulaHelper`, `FormulaIndicatorHelper`, `FormulaPerformanceHelper`). Dilarang keras memakai `eval()`.
2. **Sqids Boundary:**
   - Klien hanya menerima dan mengirim string Sqid dengan prefix model (`usr_`, `src_`, `in_`, `ti_`, `pr_`, dll.).
   - Setiap `FormRequest` yang menerima Sqid wajib mengonversinya ke integer ID pada `prepareForValidation()` (`Model::whereSqid(...)->first()?->id`) sebelum aturan `exists:...` berjalan.
3. **CamelCase JsonResource Contract:**
   - `JsonResource::withoutWrapping()` aktif secara global.
   - Resource wajib mengembalikan `'id' => $this->sqid` dan properti **camelCase** (misal: `masterReportId`, `isLocked`, `nilaiIndicator`) agar selaras dengan interface TypeScript di `resources/js/types/`.
4. **Server-Side Integrity & Period Lock:**
   - Nilai perhitungan (`RekapInputTahunans`, `PerhitunganReports`) hanya boleh dihitung oleh server (`HitungJob` & helpers), tidak boleh diterima dari payload klien.
   - Mutasi transaksi bulanan wajib ditolak di server jika `table_lock_transaksi_inputs` berstatus `is_locked = true`.
5. **Safe Export Lifecycle:**
   - File export diidentifikasi via UUID di cache, disimpan di disk publik, di-stream menggunakan `response()->streamDownload()`, dan **langsung di-unlink** pada blok `finally`.
   - Command harian `exports:purge` berjalan otomatis sebagai pembersih fallback.
6. **Log Sanitation:** Dilarang mencatat password, token sesi, secret 2FA TOTP, atau variabel lingkungan `.env` ke log.
7. **N+1 Prevention:** Selalu gunakan eager loading (`with([...])`) pada Controller, DataProvider, dan Resource.
8. **Modularitas Kode:** Target ukuran ideal controller, helper, dan komponen React adalah 150–250 LOC (maksimal 300 LOC). Jika mengubah builder Excel besar di `app/Services/`, pecah logika query/kalkulasi ke DataProvider terpisah.

---

## 5. Ringkasan Perbedaan Regulasi Laporan

| Kriteria | `TEMPLATE_KEPMENDAGRI` (No. 47/1999) | `TEMPLATE_PUPR` (Kementerian PUPR) |
|:---|:---|:---|
| **Total Nilai Aspek** | $\sum \text{nilaiIndicator}$ (Jumlah skor mentah 1–5) | $\sum \text{nilaiBobot}$ (Jumlah nilai berbobot) |
| **Normalisasi Kinerja** | $(\text{Total Nilai} / \text{aspect.maxScore}) \times \text{aspect.weight}$ | Langsung sama dengan Total Nilai (bobot sudah per indikator) |
| **Capaian (Archivement)** | Akumulasi skor indikator pada bulan terakhir terisi | Akumulasi nilai bobot capaian (`nilaiBobotArchivement`) |
| **Excel Export Builder** | `Kepmendagri\PerhitunganReportExcelBuilder` (33 kolom A–AG) | `Pupr\PerhitunganReportExcelBuilder` (47 kolom A–AU) |

---

## 6. Referensi & Toolchain Operasional

### A. Perintah Verifikasi & Build
```bash
# Melalui Laravel Sail (saat container aktif)
vendor/bin/sail artisan test --compact                  # Test suite
vendor/bin/sail artisan test --compact --filter=NamaTest # Single test
vendor/bin/sail bin pint --dirty                        # Lint PHP
vendor/bin/sail npm run lint                            # Biome lint
vendor/bin/sail npm run types                           # TypeScript check (tsc --noEmit)
vendor/bin/sail npm run build                           # Vite build

# Melalui Host (PHP 8.4+, Node 22+)
php artisan test --compact
./vendor/bin/pint --test
npm run lint && npm run types
```

> ⚠️ **Peringatan Database Testing:** `phpunit.xml` menggunakan database `testing` (`DB_DATABASE=testing`). Pastikan database testing terisolasi sebelum menjalankan pengujian di host agar tidak menimpa data lokal.

### B. Indeks Dokumentasi Lengkap
Sebelum melakukan refactor atau penambahan fitur besar, baca dokumentasi mendalam di folder [`docs/`](./docs/README.md):
- `docs/01-arsitektur-dan-konvensi.md` — Struktur Laravel 12, Sqids, CamelCase.
- `docs/02-autentikasi-dan-otorisasi.md` — Fortify, 2FA, `CheckRole`, `RoleHelper`, Dashboard.
- `docs/03-master-data.md` — Modul master, 6 tipe agregasi, `CommonDeleteRequest`.
- `docs/04-transaksi-dan-period-lock.md` — Form input, lock guard, sync `is_locked`.
- `docs/05-calculation-dan-formula-engine.md` — Pipeline `HitungJob`, parser tanpa `eval()`.
- `docs/06-pelaporan-dan-rekapitulasi.md` — Matriks laporan, `usePerhitunganData` O(1).
- `docs/07-async-export-dan-storage.md` — Async job, PhpSpreadsheet builders, purge lifecycle.
- `docs/08-frontend-dan-kontrak-api.md` — React 19, Inertia v2, Wayfinder, polling.
- `graphify-out/GRAPH_REPORT.md` — Analisis graf ketergantungan kode (3.180 nodes).
