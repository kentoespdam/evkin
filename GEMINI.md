# Project Rules for AI Agents: EVKIN (`evkin`)

## Konteks Project

Project **EVKIN** (`evkin`) adalah sistem evaluasi kinerja dan pelaporan PDAM (**Perumdam Tirta Satria**) berbasis **Laravel 12 / PHP ^8.2** (PHP 8.5 di Sail/Docker, PHP 8.4 di CI) dan **React 19 + TypeScript** via **Inertia.js v2**, disesuaikan dengan kerangka penilaian pemerintah Indonesia (**Kepmendagri** & **PUPR**).

Referensi utama repository:
- Aturan GitNexus: [`AGENTS.md`](./AGENTS.md) dan [`CLAUDE.md`](./CLAUDE.md)
- Panduan Laravel Boost: [`.github/copilot-instructions.md`](./.github/copilot-instructions.md)
- Knowledge Graph (`graphify`): [`graphify-out/GRAPH_REPORT.md`](./graphify-out/GRAPH_REPORT.md)
- Dokumentasi lokal: [`docs-report.md`](./docs-report.md) (hook `usePerhitunganData`) dan [`docker/production/README.md`](./docker/production/README.md)

Tech stack inti:
- **Backend:** PHP `^8.2` (`8.5` di container Sail/FrankenPHP), Laravel 12, Laravel Fortify (termasuk 2FA), Inertia Laravel v2, Laravel Octane (FrankenPHP), Laravel Wayfinder, `red-explosion/laravel-sqids`, PhpSpreadsheet, Predis/phpredis, PHPUnit 11, Laravel Pint.
- **Frontend:** React 19, `@inertiajs/react` v2 (SSR via `resources/js/ssr.tsx`), TypeScript (`strict: true`), Tailwind CSS v4 (`@tailwindcss/vite`), Radix UI / shadcn/ui (`new-york`), Lucide React, Chart.js (`react-chartjs-2`), `mathjs`, Sonner, Vite 7, Biome, ESLint, Prettier.
- **Infrastruktur & CI:** Laravel Sail (`compose.yaml`: app + MariaDB 11 + Redis), Docker Production (`Makefile` + `docker/production/`), GitHub Actions (`.github/workflows/lint.yml`, `.github/workflows/tests.yml`).

---

## 1. Eksplorasi & Navigasi Kode (`Graphify` & `GitNexus`)

1. **Utamakan `graphify` untuk Eksplorasi:**
   - Saat menganalisis arsitektur, alur fitur, atau relasi lintas modul, utamakan membaca [`graphify-out/GRAPH_REPORT.md`](./graphify-out/GRAPH_REPORT.md) dan menjalankan `graphify query "<topik>"` (atau `graphify path` / `graphify explain`) sebelum membuka banyak file secara acak.
2. **GitNexus Targeted Gate (`--repo evkin`):**
   - Patuhi [`AGENTS.md`](./AGENTS.md): jalankan `gitnexus_impact` sebelum mengubah function/class/method inti, gunakan `gitnexus_query` / `gitnexus_context` untuk menelusuri call-graph, dan jalankan `gitnexus_detect_changes()` sebelum menyimpulkan perubahan.
   - Jika memakai CLI `npx gitnexus`, selalu sertakan `--repo evkin` (kecuali `npx gitnexus analyze`).

---

## 2. Batas Risiko & Delegasi Tugas

Sesuaikan pendekatan eksekusi dengan kompleksitas dan risiko domain `evkin`:

### Area Berisiko Tinggi (Wajib Analisis Mendalam Sebelum Mengedit)
- **Calculation & Formula Engine:** Perubahan pada `app/Helpers/FormulaHelper.php`, `FormulaIndicatorHelper.php`, `FormulaPerformanceHelper.php`, `EvaluateRulesHelper.php`, `HitungInputTahunanHelper.php`, `HitungPerhitunganReportsHelper.php`, dan `app/Jobs/HitungJob.php`.
- **Auth, 2FA & Role Access Control:** Perubahan pada `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `app/Actions/Fortify/*`, `app/Http/Middleware/CheckRole.php`, `app/Helpers/RoleHelper.php`, dan `config/master.php`.
- **Transaksi, Period Lock & Kontrak Sqids:** Perubahan pada `TransaksiInputsController.php`, `LockTransaksiInputsController.php`, `FormRequest::prepareForValidation()` (konversi Sqid ke integer PK), serta kontrak camelCase `JsonResource` yang dikonsumsi frontend TypeScript.
- **Async Export & Storage Lifecycle:** Perubahan pada `app/Traits/ExcelProgressTracker.php`, `app/Jobs/Export*Job.php`, `app/Services/*Export*`, `app/Console/Commands/PurgeExportFiles.php`, dan `config/exports.php`.
- **Schema & Interface Break:** Migrasi pengubahan kolom database (wajib mempertahankan seluruh atribut kolom sesuai aturan Laravel 12) atau perubahan signature publik pada `app/Services/` dan `app/Models/`.

### Tugas Rutin / Terlokalisasi
- CRUD master standar mengikuti pola sibling controller/request/resource, perbaikan UI React/Tailwind v4, atau penambahan unit/feature test PHPUnit dengan kontrak yang sudah jelas.
- Delegasikan eksplorasi multi-file atau eksekusi test/log panjang ke `@fast-worker` dalam satu batch terstruktur sesuai aturan routing aktif.

---

## 3. Protokol Eksekusi & Ekonomi Konteks

- **No Preamble & Concise Output:** Mulai langsung pada substansi tanpa basa-basi.
- **Selective Reading & Micro-Diffs:** Baca hanya rentang baris yang relevan jika posisi simbol sudah diketahui melalui `graphify`/`gitnexus`; edit hanya bagian yang berubah.
- **Quiet Commands:** Gunakan output ringkas (`--compact`, `-q`, `head`, `tail`) agar tidak membanjiri konteks.
- **Bounded Self-Fix:** Perbaikan mandiri error deterministik (syntax, import, Pint, Biome, `tsc`, atau assertion test yang jelas penyebabnya) maksimal **2 kali percobaan lokal** sebelum berhenti dan mengevaluasi ulang akar masalah.
- **Format Laporan Teknis:** Sertakan referensi `file:baris`, status `CONSTRAINT CHECK` (`no-eval formula`, `role & period-lock`, `sqid & $fillable`, `log sanitation`, `N+1`), dan hasil verifikasi nyata tanpa stack trace penuh.

---

## 4. Arsitektur, Toolchain & Domain Rules (`evkin`)

### Struktur Laravel 12 & Frontend Inertia/React
- **Streamlined Laravel 12 Structure:**
  - Middleware, exception handling, dan routing didefinisikan di [`bootstrap/app.php`](./bootstrap/app.php) (`'role' => CheckRole::class`); service provider di [`bootstrap/providers.php`](./bootstrap/providers.php); jadwal command di [`routes/console.php`](./routes/console.php). Tidak ada `app/Http/Kernel.php`, `app/Console/Kernel.php`, atau `routes/api.php`.
- **Domain Routing:**
  - `routes/web.php`: `/` (`home`), `/dashboard` (`auth`, `verified`).
  - `routes/settings.php`: profil, password (`throttle:6,1`), appearance, two-factor (`auth`).
  - `routes/master.php`: `['auth', 'role:'.config('master.allowed_roles')]` (default `'1,4'`) untuk `users`, `roles`, `sources`, `inputs`, `role-inputs`, `report-types`, `aspects`, `reports`.
  - `routes/transaksi.php`: `auth` untuk `transaksi/inputs` dan `PATCH transaksi/lock/{year}/{month}`.
  - `routes/report.php`: `auth` untuk `report/perhitungan-reports/*` dan `rekap/*` (index, detail, POST export, polling `status`, dan `download`).
- **Frontend Inertia v2 + React 19 + Wayfinder:**
  - View Blade hanya [`resources/views/app.blade.php`](./resources/views/app.blade.php) (tanpa Livewire).
  - Halaman Inertia berada di **`resources/js/pages/`** (lowercase `pages` per [`resources/js/app.tsx`](./resources/js/app.tsx#L13)), komponen di `resources/js/components/`, hook di `resources/js/hooks/`, utilitas di `resources/js/lib/`.
  - Gunakan named import Wayfinder dari `@/routes/...` dan `@/actions/...`, navigasi via `router.visit()` / `<Link>`, dan form via `<Form>` atau `useForm`.
  - Tailwind CSS v4 dikonfigurasi CSS-first di [`resources/css/app.css`](./resources/css/app.css) (`@import "tailwindcss";`, `@theme`, tanpa `tailwind.config.*`).

### Konvensi Model, Sqids, FormRequest & Resource
- **Sqids & Model:** Seluruh model domain menggunakan trait `HasSqids` (`config/sqids.php`: `min_length => 10`, `separator => '_'`), mendeklarasikan `$fillable` secara eksplisit, dan memakai method `casts(): array`.
- **FormRequest Decoding:** Konversi Sqid dari klien menjadi integer PK dilakukan di `prepareForValidation()` (`Model::whereSqid(...)->first()?->id`) sebelum rule `exists:...` dijalankan. Penghapusan data master menggunakan `CommonDeleteRequest` (`confirmation: 'DELETE'`).
- **JsonResource & CamelCase Contract:** `JsonResource::withoutWrapping()` aktif di `AppServiceProvider`. Resource wajib mengembalikan `'id' => $this->sqid` dan properti **camelCase** agar cocok dengan interface TypeScript di React.

### Alur Bisnis Inti (`Master -> Transaksi & Lock -> HitungJob -> Report & Export`)
1. **Master Data:** Pengelolaan `Roles`, `Users`, `MasterSources`, `ReportTypes` (`Kepmendagri`, `PUPR`), `Aspects`, `MasterInputs` (`SUM`/`MAX`/`MIN`/`AVG`/`LAST`/`FIRST`), `RoleInputs`, dan `MasterReports`.
2. **Transaksi Input & Period Lock:** `TransaksiInputsController` memfilter input berdasarkan `RoleInputs` milik `role_id` user, menolak penyimpanan bila `LockTransaksiInputs` periode tersebut terkunci (`is_locked = true`), melakukan `TransaksiInputs::upsert(...)`, lalu mendispatch `HitungJob($year, $month)`.
3. **Engine Perhitungan (`HitungJob`):** Menjalankan `HitungInputTahunanHelper::calculate($year)` (agregasi ke `RekapInputTahunans`) diikuti `HitungPerhitunganReportsHelper::calculate($year, $month)` (evaluasi formula bulanan & archivement ke `PerhitunganReports`).
4. **Pelaporan & Async Export:** Export Excel (`ExportReportJob`, `ExportReportDetailJob`, `ExportRekapBulananJob`, `ExportRekapTahunanJob`) melacak progres via `ExcelProgressTracker` (`Cache::put("export.{$exportId}", ..., 3600)`), dipolling frontend via `useDownloadPolling` (`resources/js/lib/download_helper.ts`), di-stream dan langsung dihapus saat diunduh, serta dibersihkan otomatis tiap `02:00` oleh `PurgeExportFiles` (`exports:purge`, retensi 7 hari di `config/exports.php`).

### Modularitas & Ukuran File
- Target ukuran untuk Controller, FormRequest, Helper, dan komponen React: **150–250 LOC** (batas ideal **≤ 300 LOC**).
- **Catatan Pengecualian Eksisting:** Beberapa service export Excel PhpSpreadsheet di `app/Services/` (`Kepmendagri/PerhitunganReportExcelBuilder.php`, `Pupr/PerhitunganReportExcelBuilder.php`, `ExportRekapBulananService.php`, `ExportRekapTahunanService.php`, `ExportReportPerhitunganDetailService.php`, `ExcelStyleManager.php`) saat ini berukuran 319–804 LOC. Saat mengubah logika di area tersebut, pisahkan perhitungan/query ke `DataProvider` atau helper terpisah daripada memperbesar file builder.

### Toolchain (`Sail` & Host/CI)
Selaras dengan [`boost.json`](./boost.json) (`sail: true`) dan CI (`.github/workflows/lint.yml`, `.github/workflows/tests.yml`):
```bash
# Via Laravel Sail (saat container Sail aktif)
vendor/bin/sail artisan test --compact
vendor/bin/sail artisan test --compact --filter=NamaTest
vendor/bin/sail bin pint --dirty
vendor/bin/sail npm run lint
vendor/bin/sail npm run format:check
vendor/bin/sail npm run types
vendor/bin/sail npm run build

# Via Host / CI (PHP 8.4+, Node 22+)
php artisan test --compact         # atau ./vendor/bin/phpunit
./vendor/bin/pint --test           # atau ./vendor/bin/pint untuk fix
npm run lint                       # Biome lint
npm run format                     # Biome format --write resources/
npm run types                      # tsc --noEmit
npm run build                      # Vite build (atau composer run dev)

# Docker Production
make setup && make up
```
> **Catatan Testing DB:** [`phpunit.xml`](./phpunit.xml) menetapkan `DB_DATABASE=testing` tanpa memaksa `DB_CONNECTION=sqlite`/`:memory:`. Sebelum menjalankan test suite di host, pastikan `.env` / environment testing memakai database terisolasi agar tidak menyentuh database lokal aktif.

### Keamanan & Domain Constraints (Harga Mati)
1. **No `eval()` pada Evaluasi Rumus:** Seluruh evaluasi ekspresi matematika dan indikator wajib melewati parser aman (`FormulaHelper`, `FormulaIndicatorHelper`, `FormulaPerformanceHelper`, `EvaluateRulesHelper`) dengan whitelist karakter/operator dan penanganan `DivisionByZeroError`. DILARANG keras menggunakan `eval()`.
2. **Role & Period Lock Enforcement:** Route `/master/*` wajib melewati middleware `role:`.config('master.allowed_roles'); input transaksi wajib dibatasi sesuai `RoleInputs` milik role user dan wajib diblokir jika `LockTransaksiInputs` periode tersebut berstatus terkunci.
3. **Server-Side Calculation Integrity:** Nilai `RekapInputTahunans` dan `PerhitunganReports` wajib dihitung di server (`HitungJob` & Helpers), tidak boleh ditetapkan dari input klien.
4. **Mass Assignment & Sqids Boundary:** Setiap Model wajib mendeklarasikan `$fillable` secara eksplisit (tanpa `$guarded = []`). ID dari klien wajib di-decode melalui `FormRequest` (`whereSqid`) dan tidak membocorkan integer PK internal pada API/Inertia props jika model memakai `HasSqids`.
5. **Safe Export & Storage Lifecycle:** File export disimpan di disk `config('exports.disk')` (`public`), diidentifikasi melalui UUID `exportId` di cache, di-stream dan dihapus setelah diunduh (plus `exports:purge`), tanpa menerima path file arbitrer dari klien.
6. **Log Sanitation:** DILARANG keras mencatat password, 2FA secret/recovery codes, token sesi, atau nilai sensitif `.env` ke log.
7. **N+1 Prevention:** Wajib menggunakan eager loading (`with(...)`) pada query relasi di Controller, `DataProvider`, dan `Resource`.
8. **Mutation Integrity:** Gunakan `upsert()` atau `DB::transaction()` secara konsisten untuk mutasi massal atau sinkronisasi lock periode (`LockTransaksiInputs` + `TransaksiInputs`).

---

## 5. Prosedur Penyelesaian Pekerjaan

Sebelum menyatakan task selesai:
1. Jalankan `gitnexus_detect_changes()` untuk memverifikasi cakupan perubahan terhadap simbol dan flow terdampak.
2. Jalankan test PHPUnit yang relevan (`vendor/bin/sail artisan test --compact` atau `php artisan test --compact` sesuai environment) dan pastikan semua lulus.
3. Jalankan pemeriksaan format & type checking: Pint (`vendor/bin/sail bin pint --dirty` atau `./vendor/bin/pint --test`), `npm run lint`, `npm run format:check`, dan `npm run types` (sesuai file yang diubah).
4. **Git Hygiene:** Jangan melakukan `git add`, `git commit`, atau `git push` kecuali diminta secara eksplisit oleh user.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to enhance the user's satisfaction building Laravel applications.

## Foundational Context
This application is a Laravel application and its main Laravel ecosystems package & versions are below. You are an expert with them all. Ensure you abide by these specific packages & versions.

- php - 8.5.0
- inertiajs/inertia-laravel (INERTIA) - v2
- laravel/fortify (FORTIFY) - v1
- laravel/framework (LARAVEL) - v12
- laravel/octane (OCTANE) - v2
- laravel/prompts (PROMPTS) - v0
- laravel/wayfinder (WAYFINDER) - v0
- laravel/mcp (MCP) - v0
- laravel/pint (PINT) - v1
- laravel/sail (SAIL) - v1
- phpunit/phpunit (PHPUNIT) - v11
- @inertiajs/react (INERTIA) - v2
- react (REACT) - v19
- tailwindcss (TAILWINDCSS) - v4
- @laravel/vite-plugin-wayfinder (WAYFINDER) - v0
- eslint (ESLINT) - v9
- prettier (PRETTIER) - v3

## Conventions
- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts
- Do not create verification scripts or tinker when tests cover that functionality and prove it works. Unit and feature tests are more important.

## Application Structure & Architecture
- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling
- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `vendor/bin/sail npm run build`, `vendor/bin/sail npm run dev`, or `vendor/bin/sail composer run dev`. Ask them.

## Replies
- Be concise in your explanations - focus on what's important rather than explaining obvious details.

## Documentation Files
- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

## Laravel Boost
- Laravel Boost is an MCP server that comes with powerful tools designed specifically for this application. Use them.

## Artisan
- Use the `list-artisan-commands` tool when you need to call an Artisan command to double-check the available parameters.

## URLs
- Whenever you share a project URL with the user, you should use the `get-absolute-url` tool to ensure you're using the correct scheme, domain/IP, and port.

## Tinker / Debugging
- You should use the `tinker` tool when you need to execute PHP to debug code or query Eloquent models directly.
- Use the `database-query` tool when you only need to read from the database.

## Reading Browser Logs With the `browser-logs` Tool
- You can read browser logs, errors, and exceptions using the `browser-logs` tool from Boost.
- Only recent browser logs will be useful - ignore old logs.

## Searching Documentation (Critically Important)
- Boost comes with a powerful `search-docs` tool you should use before any other approaches when dealing with Laravel or Laravel ecosystem packages. This tool automatically passes a list of installed packages and their versions to the remote Boost API, so it returns only version-specific documentation for the user's circumstance. You should pass an array of packages to filter on if you know you need docs for particular packages.
- The `search-docs` tool is perfect for all Laravel-related packages, including Laravel, Inertia, Livewire, Filament, Tailwind, Pest, Nova, Nightwatch, etc.
- You must use this tool to search for Laravel ecosystem documentation before falling back to other approaches.
- Search the documentation before making code changes to ensure we are taking the correct approach.
- Use multiple, broad, simple, topic-based queries to start. For example: `['rate limiting', 'routing rate limiting', 'routing']`.
- Do not add package names to queries; package information is already shared. For example, use `test resource table`, not `filament 4 test resource table`.

### Available Search Syntax
- You can and should pass multiple queries at once. The most relevant results will be returned first.

1. Simple Word Searches with auto-stemming - query=authentication - finds 'authenticate' and 'auth'.
2. Multiple Words (AND Logic) - query=rate limit - finds knowledge containing both "rate" AND "limit".
3. Quoted Phrases (Exact Position) - query="infinite scroll" - words must be adjacent and in that order.
4. Mixed Queries - query=middleware "rate limit" - "middleware" AND exact phrase "rate limit".
5. Multiple Queries - queries=["authentication", "middleware"] - ANY of these terms.

=== php rules ===

## PHP

- Always use curly braces for control structures, even if it has one line.

### Constructors
- Use PHP 8 constructor property promotion in `__construct()`.
    - <code-snippet>public function __construct(public GitHub $github) { }</code-snippet>
- Do not allow empty `__construct()` methods with zero parameters unless the constructor is private.

### Type Declarations
- Always use explicit return type declarations for methods and functions.
- Use appropriate PHP type hints for method parameters.

<code-snippet name="Explicit Return Types and Method Params" lang="php">
protected function isAccessible(User $user, ?string $path = null): bool
{
    ...
}
</code-snippet>

## Comments
- Prefer PHPDoc blocks over inline comments. Never use comments within the code itself unless there is something very complex going on.

## PHPDoc Blocks
- Add useful array shape type definitions for arrays when appropriate.

## Enums
- Typically, keys in an Enum should be TitleCase. For example: `FavoritePerson`, `BestLake`, `Monthly`.

=== sail rules ===

## Laravel Sail

- This project runs inside Laravel Sail's Docker containers. You MUST execute all commands through Sail.
- Start services using `vendor/bin/sail up -d` and stop them with `vendor/bin/sail stop`.
- Open the application in the browser by running `vendor/bin/sail open`.
- Always prefix PHP, Artisan, Composer, and Node commands with `vendor/bin/sail`. Examples:
    - Run Artisan Commands: `vendor/bin/sail artisan migrate`
    - Install Composer packages: `vendor/bin/sail composer install`
    - Execute Node commands: `vendor/bin/sail npm run dev`
    - Execute PHP scripts: `vendor/bin/sail php [script]`
- View all available Sail commands by running `vendor/bin/sail` without arguments.

=== tests rules ===

## Test Enforcement

- Every change must be programmatically tested. Write a new test or update an existing test, then run the affected tests to make sure they pass.
- Run the minimum number of tests needed to ensure code quality and speed. Use `vendor/bin/sail artisan test --compact` with a specific filename or filter.

=== inertia-laravel/core rules ===

## Inertia

- Inertia.js components should be placed in the `resources/js/Pages` directory unless specified differently in the JS bundler (`vite.config.js`).
- Use `Inertia::render()` for server-side routing instead of traditional Blade views.
- Use the `search-docs` tool for accurate guidance on all things Inertia.

<code-snippet name="Inertia Render Example" lang="php">
// routes/web.php example
Route::get('/users', function () {
    return Inertia::render('Users/Index', [
        'users' => User::all()
    ]);
});
</code-snippet>

=== inertia-laravel/v2 rules ===

## Inertia v2

- Make use of all Inertia features from v1 and v2. Check the documentation before making any changes to ensure we are taking the correct approach.

### Inertia v2 New Features
- Deferred props.
- Infinite scrolling using merging props and `WhenVisible`.
- Lazy loading data on scroll.
- Polling.
- Prefetching.

### Deferred Props & Empty States
- When using deferred props on the frontend, you should add a nice empty state with pulsing/animated skeleton.

### Inertia Form General Guidance
- The recommended way to build forms when using Inertia is with the `<Form>` component - a useful example is below. Use the `search-docs` tool with a query of `form component` for guidance.
- Forms can also be built using the `useForm` helper for more programmatic control, or to follow existing conventions. Use the `search-docs` tool with a query of `useForm helper` for guidance.
- `resetOnError`, `resetOnSuccess`, and `setDefaultsOnSuccess` are available on the `<Form>` component. Use the `search-docs` tool with a query of `form component resetting` for guidance.

=== laravel/core rules ===

## Do Things the Laravel Way

- Use `vendor/bin/sail artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using the `list-artisan-commands` tool.
- If you're creating a generic PHP class, use `vendor/bin/sail artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Database
- Always use proper Eloquent relationship methods with return type hints. Prefer relationship methods over raw queries or manual joins.
- Use Eloquent models and relationships before suggesting raw database queries.
- Avoid `DB::`; prefer `Model::query()`. Generate code that leverages Laravel's ORM capabilities rather than bypassing them.
- Generate code that prevents N+1 query problems by using eager loading.
- Use Laravel's query builder for very complex database operations.

### Model Creation
- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `list-artisan-commands` to check the available options to `vendor/bin/sail artisan make:model`.

### APIs & Eloquent Resources
- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

### Controllers & Validation
- Always create Form Request classes for validation rather than inline validation in controllers. Include both validation rules and custom error messages.
- Check sibling Form Requests to see if the application uses array or string based validation rules.

### Queues
- Use queued jobs for time-consuming operations with the `ShouldQueue` interface.

### Authentication & Authorization
- Use Laravel's built-in authentication and authorization features (gates, policies, Sanctum, etc.).

### URL Generation
- When generating links to other pages, prefer named routes and the `route()` function.

### Configuration
- Use environment variables only in configuration files - never use the `env()` function directly outside of config files. Always use `config('app.name')`, not `env('APP_NAME')`.

### Testing
- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `vendor/bin/sail artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

### Vite Error
- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `vendor/bin/sail npm run build` or ask the user to run `vendor/bin/sail npm run dev` or `vendor/bin/sail composer run dev`.

=== laravel/v12 rules ===

## Laravel 12

- Use the `search-docs` tool to get version-specific documentation.
- Since Laravel 11, Laravel has a new streamlined file structure which this project uses.

### Laravel 12 Structure
- In Laravel 12, middleware are no longer registered in `app/Http/Kernel.php`.
- Middleware are configured declaratively in `bootstrap/app.php` using `Application::configure()->withMiddleware()`.
- `bootstrap/app.php` is the file to register middleware, exceptions, and routing files.
- `bootstrap/providers.php` contains application specific service providers.
- The `app\Console\Kernel.php` file no longer exists; use `bootstrap/app.php` or `routes/console.php` for console configuration.
- Console commands in `app/Console/Commands/` are automatically available and do not require manual registration.

### Database
- When modifying a column, the migration must include all of the attributes that were previously defined on the column. Otherwise, they will be dropped and lost.
- Laravel 12 allows limiting eagerly loaded records natively, without external packages: `$query->latest()->limit(10);`.

### Models
- Casts can and likely should be set in a `casts()` method on a model rather than the `$casts` property. Follow existing conventions from other models.

=== wayfinder/core rules ===

## Laravel Wayfinder

Wayfinder generates TypeScript functions and types for Laravel controllers and routes which you can import into your client-side code. It provides type safety and automatic synchronization between backend routes and frontend code.

### Development Guidelines
- Always use the `search-docs` tool to check Wayfinder correct usage before implementing any features.
- Always prefer named imports for tree-shaking (e.g., `import { show } from '@/actions/...'`).
- Avoid default controller imports (prevents tree-shaking).
- Run `vendor/bin/sail artisan wayfinder:generate` after route changes if Vite plugin isn't installed.

### Feature Overview
- Form Support: Use `.form()` with `--with-form` flag for HTML form attributes — `<form {...store.form()}>` → `action="/posts" method="post"`.
- HTTP Methods: Call `.get()`, `.post()`, `.patch()`, `.put()`, `.delete()` for specific methods — `show.head(1)` → `{ url: "/posts/1", method: "head" }`.
- Invokable Controllers: Import and invoke directly as functions. For example, `import StorePost from '@/actions/.../StorePostController'; StorePost()`.
- Named Routes: Import from `@/routes/` for non-controller routes. For example, `import { show } from '@/routes/post'; show(1)` for route name `post.show`.
- Parameter Binding: Detects route keys (e.g., `{post:slug}`) and accepts matching object properties — `show("my-post")` or `show({ slug: "my-post" })`.
- Query Merging: Use `mergeQuery` to merge with `window.location.search`, set values to `null` to remove — `show(1, { mergeQuery: { page: 2, sort: null } })`.
- Query Parameters: Pass `{ query: {...} }` in options to append params — `show(1, { query: { page: 1 } })` → `"/posts/1?page=1"`.
- Route Objects: Functions return `{ url, method }` shaped objects — `show(1)` → `{ url: "/posts/1", method: "get" }`.
- URL Extraction: Use `.url()` to get URL string — `show.url(1)` → `"/posts/1"`.

### Example Usage

<code-snippet name="Wayfinder Basic Usage" lang="typescript">
    // Import controller methods (tree-shakable)...
    import { show, store, update } from '@/actions/App/Http/Controllers/PostController'

    // Get route object with URL and method...
    show(1) // { url: "/posts/1", method: "get" }

    // Get just the URL...
    show.url(1) // "/posts/1"

    // Use specific HTTP methods...
    show.get(1) // { url: "/posts/1", method: "get" }
    show.head(1) // { url: "/posts/1", method: "head" }

    // Import named routes...
    import { show as postShow } from '@/routes/post' // For route name 'post.show'
    postShow(1) // { url: "/posts/1", method: "get" }
</code-snippet>

### Wayfinder + Inertia
If your application uses the `<Form>` component from Inertia, you can use Wayfinder to generate form action and method automatically.
<code-snippet name="Wayfinder Form Component (React)" lang="typescript">

<Form {...store.form()}><input name="title" /></Form>

</code-snippet>

=== pint/core rules ===

## Laravel Pint Code Formatter

- You must run `vendor/bin/sail bin pint --dirty` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/sail bin pint --test`, simply run `vendor/bin/sail bin pint` to fix any formatting issues.

=== phpunit/core rules ===

## PHPUnit

- This application uses PHPUnit for testing. All tests must be written as PHPUnit classes. Use `vendor/bin/sail artisan make:test --phpunit {name}` to create a new test.
- If you see a test using "Pest", convert it to PHPUnit.
- Every time a test has been updated, run that singular test.
- When the tests relating to your feature are passing, ask the user if they would like to also run the entire test suite to make sure everything is still passing.
- Tests should test all of the happy paths, failure paths, and weird paths.
- You must not remove any tests or test files from the tests directory without approval. These are not temporary or helper files; these are core to the application.

### Running Tests
- Run the minimal number of tests, using an appropriate filter, before finalizing.
- To run all tests: `vendor/bin/sail artisan test --compact`.
- To run all tests in a file: `vendor/bin/sail artisan test --compact tests/Feature/ExampleTest.php`.
- To filter on a particular test name: `vendor/bin/sail artisan test --compact --filter=testName` (recommended after making a change to a related file).

=== inertia-react/core rules ===

## Inertia + React

- Use `router.visit()` or `<Link>` for navigation instead of traditional links.

<code-snippet name="Inertia Client Navigation" lang="react">

import { Link } from '@inertiajs/react'
<Link href="/">Home</Link>

</code-snippet>

=== inertia-react/v2/forms rules ===

## Inertia v2 + React Forms

<code-snippet name="`<Form>` Component Example" lang="react">

import { Form } from '@inertiajs/react'

export default () => (
    <Form action="/users" method="post">
        {({
            errors,
            hasErrors,
            processing,
            wasSuccessful,
            recentlySuccessful,
            clearErrors,
            resetAndClearErrors,
            defaults
        }) => (
        <>
        <input type="text" name="name" />

        {errors.name && <div>{errors.name}</div>}

        <button type="submit" disabled={processing}>
            {processing ? 'Creating...' : 'Create User'}
        </button>

        {wasSuccessful && <div>User created successfully!</div>}
        </>
    )}
    </Form>
)

</code-snippet>

=== tailwindcss/core rules ===

## Tailwind CSS

- Use Tailwind CSS classes to style HTML; check and use existing Tailwind conventions within the project before writing your own.
- Offer to extract repeated patterns into components that match the project's conventions (i.e. Blade, JSX, Vue, etc.).
- Think through class placement, order, priority, and defaults. Remove redundant classes, add classes to parent or child carefully to limit repetition, and group elements logically.
- You can use the `search-docs` tool to get exact examples from the official documentation when needed.

### Spacing
- When listing items, use gap utilities for spacing; don't use margins.

<code-snippet name="Valid Flex Gap Spacing Example" lang="html">
    <div class="flex gap-8">
        <div>Superior</div>
        <div>Michigan</div>
        <div>Erie</div>
    </div>
</code-snippet>

### Dark Mode
- If existing pages and components support dark mode, new pages and components must support dark mode in a similar way, typically using `dark:`.

=== tailwindcss/v4 rules ===

## Tailwind CSS 4

- Always use Tailwind CSS v4; do not use the deprecated utilities.
- `corePlugins` is not supported in Tailwind v4.
- In Tailwind v4, configuration is CSS-first using the `@theme` directive — no separate `tailwind.config.js` file is needed.

<code-snippet name="Extending Theme in CSS" lang="css">
@theme {
  --color-brand: oklch(0.72 0.11 178);
}
</code-snippet>

- In Tailwind v4, you import Tailwind using a regular CSS `@import` statement, not using the `@tailwind` directives used in v3:

<code-snippet name="Tailwind v4 Import Tailwind Diff" lang="diff">
   - @tailwind base;
   - @tailwind components;
   - @tailwind utilities;
   + @import "tailwindcss";
</code-snippet>

### Replaced Utilities
- Tailwind v4 removed deprecated utilities. Do not use the deprecated option; use the replacement.
- Opacity values are still numeric.

| Deprecated |	Replacement |
|------------+--------------|
| bg-opacity-* | bg-black/* |
| text-opacity-* | text-black/* |
| border-opacity-* | border-black/* |
| divide-opacity-* | divide-black/* |
| ring-opacity-* | ring-black/* |
| placeholder-opacity-* | placeholder-black/* |
| flex-shrink-* | shrink-* |
| flex-grow-* | grow-* |
| overflow-ellipsis | text-ellipsis |
| decoration-slice | box-decoration-slice |
| decoration-clone | box-decoration-clone |

=== laravel/fortify rules ===

## Laravel Fortify

Fortify is a headless authentication backend that provides authentication routes and controllers for Laravel applications.

**Before implementing any authentication features, use the `search-docs` tool to get the latest docs for that specific feature.**

### Configuration & Setup
- Check `config/fortify.php` to see what's enabled. Use `search-docs` for detailed information on specific features.
- Enable features by adding them to the `'features' => []` array: `Features::registration()`, `Features::resetPasswords()`, etc.
- To see the all Fortify registered routes, use the `list-routes` tool with the `only_vendor: true` and `action: "Fortify"` parameters.
- Fortify includes view routes by default (login, register). Set `'views' => false` in the configuration file to disable them if you're handling views yourself.

### Customization
- Views can be customized in `FortifyServiceProvider`'s `boot()` method using `Fortify::loginView()`, `Fortify::registerView()`, etc.
- Customize authentication logic with `Fortify::authenticateUsing()` for custom user retrieval / validation.
- Actions in `app/Actions/Fortify/` handle business logic (user creation, password reset, etc.). They're fully customizable, so you can modify them to change feature behavior.

## Available Features
- `Features::registration()` for user registration.
- `Features::emailVerification()` to verify new user emails.
- `Features::twoFactorAuthentication()` for 2FA with QR codes and recovery codes.
  - Add options: `['confirmPassword' => true, 'confirm' => true]` to require password confirmation and OTP confirmation before enabling 2FA.
- `Features::updateProfileInformation()` to let users update their profile.
- `Features::updatePasswords()` to let users change their passwords.
- `Features::resetPasswords()` for password reset via email.
</laravel-boost-guidelines>
