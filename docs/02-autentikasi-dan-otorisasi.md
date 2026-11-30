# 02. Autentikasi & Otorisasi (Auth & Role Management)

Dokumen ini mendokumentasikan implementasi autentikasi, otorisasi berbasis peran (RBAC), otentikasi dua faktor (2FA), perlindungan rate limiting, dan pembagian konteks sesi pengguna ke frontend Inertia.

---

## 1. Arsitektur Autentikasi (Laravel Fortify)

Sistem menggunakan **Laravel Fortify** v1 tanpa dependency frontend Blade tambahan (seluruh tampilan dialihkan ke halaman Inertia/React).

### A. Konfigurasi Fortify (`config/fortify.php`)
- **Guard:** `web`
- **Home URL:** `/dashboard`
- **Fitur Aktif:**
  - `Features::registration()`
  - `Features::resetPasswords()`
  - `Features::emailVerification()`
  - `Features::updateProfileInformation()`
  - `Features::updatePasswords()`
  - `Features::twoFactorAuthentication([
      'confirm' => true,
      'confirmPassword' => true,
  ])`
- **Views Integration (`app/Providers/FortifyServiceProvider.php`):**
  Mengikat rute Fortify ke komponen Inertia:
  - Login view: `Inertia::render('auth/login')`
  - Register view: `Inertia::render('auth/register')`
  - Two-factor challenge view: `Inertia::render('auth/two-factor-challenge')`
  - Forgot password & reset password views: `Inertia::render('auth/forgot-password')` & `Inertia::render('auth/reset-password')`

### B. Rate Limiting Keamanan
Diatur di dalam `FortifyServiceProvider::boot()`:
1. **Login Throttle:**
   ```php
   RateLimiter::for('login', function (Request $request) {
       $email = (string) $request->email;
       return Limit::perMinute(5)->by($email.$request->ip());
   });
   ```
   Mencegah serangan brute-force dengan membatasi percobaan login maksimal 5 kali per menit untuk kombinasi alamat email dan IP client.
2. **Two-Factor Challenge Throttle:**
   ```php
   RateLimiter::for('two-factor', function (Request $request) {
       return Limit::perMinute(5)->by($request->session()->get('login.id'));
   });
   ```

---

## 2. Struktur Model Pengguna & Role

### A. Model `App\Models\User`
- Menggunakan trait: `HasFactory`, `Notifiable`, `TwoFactorAuthenticatable`, dan `HasSqids` (prefix `usr`).
- Kolom fillable: `name`, `role_id`, `email`, `password`.
- Hidden fields: `password`, `remember_token`, `two_factor_secret`, `two_factor_recovery_codes`.
- Relasi:
  ```php
  public function role(): BelongsTo
  {
      return $this->belongsTo(Roles::class, 'role_id');
  }
  ```

### B. Model `App\Models\Master\Roles`
- Menggunakan trait `HasSqids` (prefix `rol`).
- Kolom fillable: `name`.
- Peran default pada seeder sistem (`Database\Seeders\InitialData`):
  1. `1: Developer` (Super Administrator / Akses Penuh)
  2. `2: Keuangan` (Departemen Keuangan)
  3. `3: Renbang` (Perencanaan dan Pengembangan)
  4. `4: Daltek` (Pengendalian Teknis / Administrator)
  5. `5: Pelayanan` (Hubungan Pelanggan & Pelayanan)
  6. `6: SDM` (Sumber Daya Manusia & Umum)

---

## 3. Otorisasi Rute & Helper Peran

### A. Konfigurasi Role Administrator (`config/master.php`)
Konfigurasi peran yang berhak mengelola data master tersimpan di `config/master.php`:
```php
return [
    'allowed_roles' => env('MASTER_ALLOWED_ROLES', '1,4'),
];
```
Secara default, peran `1` (Developer) dan `4` (Daltek) diizinkan mengakses menu `/master/*`.

### B. Middleware `App\Http\Middleware\CheckRole`
Middleware ini bertugas memvalidasi otorisasi pengguna saat mengakses grup rute tertentu:
```php
namespace App\Http\Middleware;

use App\Helpers\RoleHelper;
use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles)
    {
        // $roles menerima argumen dari rute
        if (! RoleHelper::hasRole($roles)) {
            abort(403, 'Unauthorized access.');
        }

        return $next($request);
    }
}
```

### C. Helper `App\Helpers\RoleHelper`
Menyediakan method statis untuk verifikasi peran di seluruh controller dan blade/inertia:
- `RoleHelper::hasRole(int|string|array $roleIds): bool`
  Memeriksa apakah `auth()->user()->role_id` termasuk dalam daftar peran yang diizinkan. Jika parameter berupa string yang mengandung koma (seperti `'1,4'`), method otomatis memecahnya menjadi array integer.
- `RoleHelper::isAdmin(): bool`
  Memeriksa secara spesifik apakah user memiliki `role_id == 1` atau memenuhi kriteria admin.
- `RoleHelper::authorizeRole(int|string|array $roleIds): void`
  Memanggil `abort(403)` jika user tidak memiliki role yang sesuai.

---

## 4. Shared State Inertia (`HandleInertiaRequests`)

Data autentikasi dibagikan secara global ke semua komponen React melalui `app/Http/Middleware/HandleInertiaRequests.php`:

```php
public function share(Request $request): array
{
    $user = $request->user();
    $allowedRoles = explode(',', (string) config('master.allowed_roles', '1,4'));

    return [
        ...parent::share($request),
        'auth' => [
            'user' => $user ? new UserResource($user->load('role')) : null,
            'isAdmin' => $user ? in_array((string) $user->role_id, $allowedRoles, true) : false,
        ],
        'flash' => [
            'message' => fn () => $request->session()->get('message'),
            'success' => fn () => $request->session()->get('success'),
            'error' => fn () => $request->session()->get('error'),
        ],
        'sidebarOpen' => ! $request->cookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
    ];
}
```
Properti `auth.isAdmin` di frontend mengontrol visibilitas menu navigasi master dan tombol aksi seperti penguncian periode transaksi.

---

## 5. Dashboard Controller & Filter Peran (`DashboardController`)

Alur kerja pada `App\Http\Controllers\DashboardController::index()`:
1. Membaca user yang sedang login.
2. Jika user adalah **Non-Admin** (`isAdmin == false`), sistem memfilter metrik pengisian transaksi hanya untuk indikator yang dipetakan pada perannya (`RoleInputs::where('role_id', $user->role_id)`).
3. Mengembalikan payload statistik ke halaman `pages/dashboard.tsx`:
   - `stats`: Total indikator, pengisian bulan berjalan, periode terkunci, capaian evaluasi.
   - `trends`: Grafik pengisian dan capaian kinerja 12 bulan terakhir.
   - `recentActivities`: 10 riwayat transaksi/aktivitas terkini.
   - `pendingPeriods`: Daftar bulan yang belum dikunci (`is_locked == false`).
   - `inputCompletion`: Persentase kelengkapan pengisian data transaksi per indikator.
