# 01. Arsitektur & Konvensi Sistem

Dokumen ini menjelaskan struktur arsitektur dasar, standar konvensi teknis, konfigurasi runtime, dan infrastruktur container yang digunakan dalam sistem **EVKIN**.

---

## 1. Fondasi Arsitektur Laravel 12 Streamlined

Aplikasi mengadopsi arsitektur streamlined Laravel 12 tanpa file usang seperti `app/Http/Kernel.php` atau `app/Console/Kernel.php`.

### A. Konfigurasi Aplikasi (`bootstrap/app.php`)
Pusat pendaftaran middleware, routing, dan exception handling terpusat di `bootstrap/app.php`:
```php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->prefix('master')
                ->name('master.')
                ->group(base_path('routes/master.php'));

            Route::middleware('web')
                ->prefix('transaksi')
                ->name('transaksi.')
                ->group(base_path('routes/transaksi.php'));

            Route::middleware('web')
                ->group(base_path('routes/report.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => CheckRole::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Custom exception handling
    })->create();
```

### B. Struktur Rute (Modular Domain Routing)
Pemisahan rute dibagi berdasarkan domain fungsi:
- `routes/web.php`: Rute publik (`/`), dan rute dashboard (`/dashboard` dengan middleware `['auth', 'verified']`).
- `routes/settings.php`: Rute pengaturan pengguna (`profile`, `password` dengan `throttle:6,1`, `appearance`, `two-factor`).
- `routes/master.php`: CRUD referensi dengan middleware `['auth', 'role:'.config('master.allowed_roles')]`.
- `routes/transaksi.php`: Input nilai bulanan (`/transaksi/inputs`) dan penguncian periode (`/transaksi/lock/{year}/{month}`).
- `routes/report.php`: Perhitungan kinerja (`/report/perhitungan-reports/*`), rekap bulanan (`/rekap/bulanan`), dan rekap tahunan (`/rekap/tahunan`), beserta ekspor asinkronnya.
- `routes/console.php`: Definisi command terjadwal (`exports:purge` dieksekusi harian pukul `02:00`).

---

## 2. Standar Konvensi Data: Sqids & CamelCase

Sistem menerapkan prinsip pemisahan ketat antara representasi database internal (integer auto-increment) dan layer API/Frontend.

### A. Integrasi Sqids (`red-explosion/laravel-sqids`)
Setiap model Eloquent yang dapat diakses publik menerapkan trait `HasSqids`.
- **Konfigurasi (`config/sqids.php`):**
  - `min_length`: `10`
  - `alphabet`: Karakter acak aman URL
  - `separator`: `_`
- **Prefix Khusus Model:**
  Untuk memudahkan debugging dan identifikasi jenis entitas, setiap model memiliki prefix unik:
  - `usr_` : `App\Models\User`
  - `rol_` : `App\Models\Master\Roles`
  - `src_` : `App\Models\Master\MasterSources`
  - `as_`  : `App\Models\Master\Aspects`
  - `in_`  : `App\Models\Master\MasterInputs`
  - `ri_`  : `App\Models\Master\RoleInputs`
  - `rt_`  : `App\Models\Master\ReportTypes`
  - `mr_`  : `App\Models\Master\MasterReports`
  - `ti_`  : `App\Models\Transaksi\TransaksiInputs`
  - `lti_` : `App\Models\Transaksi\LockTransaksiInputs`
  - `pr_`  : `App\Models\Report\PerhitunganReports`
  - `rit_` : `App\Models\Report\RekapInputTahunans`

### B. FormRequest Decoding Pattern
Sebelum validasi aturan Eloquent dieksekusi, nilai Sqid dari klien **wajib** didecode menjadi integer ID pada method `prepareForValidation()`:
```php
protected function prepareForValidation(): void
{
    if ($this->has('master_source_id')) {
        $source = MasterSources::whereSqid($this->master_source_id)->first();
        $this->merge([
            'master_source_id' => $source?->id,
        ]);
    }
}
```
Aturan validasi selanjutnya dapat menggunakan rule integer/exists standar:
```php
public function rules(): array
{
    return [
        'master_source_id' => 'required|integer|exists:master_sources,id',
    ];
}
```

### C. Kontrak JsonResource & CamelCase
1. **Unwrapped Response:** Pada `AppServiceProvider::boot()`, wrapping dimatikan:
   ```php
   JsonResource::withoutWrapping();
   ```
2. **Properti CamelCase:** Seluruh kolom snake_case dari database dipetakan ke camelCase agar selaras dengan interface TypeScript:
   ```php
   public function toArray(Request $request): array
   {
       return [
           'id' => $this->sqid,
           'reportTypeId' => $this->report_type_id,
           'descIndicator' => $this->desc_indicator,
           'descFormula' => $this->desc_formula,
           'isLocked' => (bool) $this->is_locked,
       ];
   }
   ```

---

## 3. Infrastruktur & Runtime Environment

### A. Laravel Sail (Development Stack)
File konfigurasi container utama didefinisikan dalam `compose.yaml`:
- **Aplikasi (FrankenPHP / PHP 8.5):** Dijalankan via Laravel Sail pada port default aplikasi.
- **MariaDB 11:** Database relasional utama.
- **Redis (Alpine):** Session storage, cache layer, dan queue worker backend.

Perintah operasional harian:
```bash
# Menjalankan service Sail di background
vendor/bin/sail up -d

# Menjalankan migrasi database
vendor/bin/sail artisan migrate

# Memeriksa linting & formatting kode PHP
vendor/bin/sail bin pint --dirty

# Eksekusi test suite PHPUnit
vendor/bin/sail artisan test --compact
```

### B. Docker Production Architecture
Direktori `docker/production/` menyediakan konfigurasi production-ready:
- Menggunakan base image FrankenPHP multi-stage build.
- Opcache dan JIT diaktifkan untuk performa maksimal.
- Asset Vite di-build pada tahap intermediary container untuk meminimalkan ukuran image final.

---

## 4. Keamanan & Integrity Checks

1. **Mass Assignment Protection:** Dilarang menggunakan `$guarded = []`. Semua Model wajib mendeklarasikan `$fillable` eksplisit dan method `casts(): array`.
2. **Log Sanitation:** Kredensial, secret TOTP, password, dan token sesi dilarang dicatat ke dalam log sistem.
3. **N+1 Query Prevention:** Seluruh pengambilan data dengan relasi wajib menyertakan eager loading via `with([...])` baik pada Controller maupun DataProvider.
