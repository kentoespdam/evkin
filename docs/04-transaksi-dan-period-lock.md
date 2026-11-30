# 04. Transaksi & Period Lock

Dokumen ini menjelaskan alur penginputan data bulanan oleh pengguna, pembatasan hak input berdasarkan peran, mekanisme penguncian periode transaksi (`LockTransaksiInputs`), serta pemicuan kalkulasi otomatis melalui `HitungJob`.

---

## 1. Arsitektur Domain Transaksi

Domain transaksi menjembatani data mentah lapangan dengan sistem evaluasi kinerja:

```mermaid
sequenceDiagram
    autonumber
    actor User as User (Role-based)
    participant UI as React Frontend
    participant TC as TransaksiInputsController
    participant LC as LockTransaksiInputsController
    participant DB as MariaDB (Transaksi & Lock)
    participant Queue as Queue Worker (HitungJob)

    User->>UI: Buka Halaman Input (Tahun, Bulan)
    UI->>TC: GET /transaksi/inputs?year=Y&month=M
    TC->>DB: Query RoleInputs (sesuai user role)
    TC->>DB: Query TransaksiInputs & LockTransaksiInputs
    TC-->>UI: Props (inputs, locks, isLocked)

    alt Periode Terkunci (isLocked = true)
        UI-->>User: Tampilkan input read-only / disable
    else Periode Terbuka (isLocked = false)
        User->>UI: Ubah Nilai & Klik Simpan
        UI->>TC: POST /transaksi/inputs (masterInputIds, nilais, year, month)
        TC->>DB: Cek status LockTransaksiInputs(year, month)
        alt Jika ternyata terkunci
            TC-->>UI: Redirect back dengan Flash Error
        else Jika belum terkunci
            TC->>DB: TransaksiInputs::upsert(...)
            TC->>Queue: HitungJob::dispatch(year, month)
            TC-->>UI: Redirect back dengan Flash Success
        end
    end

    opt Penguncian oleh Admin (isAdmin = true)
        User->>UI: Klik Toggle Lock Bulan
        UI->>LC: PATCH /transaksi/lock/{year}/{month}
        LC->>DB: LockTransaksiInputs::updateOrCreate(...)
        LC->>DB: Sinkronisasi TransaksiInputs.is_locked
        LC-->>UI: Redirect back (status terkunci diupdate)
    end
```

---

## 2. Struktur Model & Database Transaksi

### A. Model `App\Models\Transaksi\TransaksiInputs`
- **Tabel:** `transaksi_inputs` (Sqid prefix: `ti_`)
- **Kolom Utama:**
  - `master_input_id`: Relasi ke `MasterInputs`.
  - `year`: Tahun transaksi (integer, misal `2026`).
  - `month`: Bulan transaksi (integer, `1` s/d `12`).
  - `periode`: Tanggal awal bulan transaksi (`Y-m-01`).
  - `nilai`: Angka riil input transaksi (`double` / `decimal`).
  - `is_locked`: Status kunci spesifik pada baris transaksi (`boolean`).
- **Composite Unique Index:** `['master_input_id', 'year', 'month']`.
- **Relasi:**
  ```php
  public function masterInput(): BelongsTo
  {
      return $this->belongsTo(MasterInputs::class, 'master_input_id');
  }
  ```

### B. Model `App\Models\Transaksi\LockTransaksiInputs`
- **Tabel:** `table_lock_transaksi_inputs` (Sqid prefix: `lti_`)
- **Kolom Utama:**
  - `year`: Tahun periode (integer).
  - `month`: Bulan periode (integer).
  - `is_locked`: Status aktif kunci (`boolean`, default `false`).
- **Composite Unique Index:** `['year', 'month']`.
- **Casts:**
  ```php
  protected function casts(): array
  {
      return [
          'year' => 'integer',
          'month' => 'integer',
          'is_locked' => 'boolean',
      ];
  }
  ```

---

## 3. Komponen Controller & Form Request

### A. Pengambilan Data (`TransaksiInputsController::index`)
- Menerima query parameter `year` (default tahun berjalan) dan `month` (default bulan berjalan).
- Membaca user yang sedang terautentikasi dan mengambil daftar indikator yang diizinkan:
  ```php
  $user = $request->user();
  $roleInputIds = RoleInputs::where('role_id', $user->role_id)->pluck('master_input_id');

  $masterInputs = MasterInputs::whereIn('id', $roleInputIds)
      ->with('aspect', 'masterSource')
      ->orderBy('seq')
      ->get();
  ```
- Memuat seluruh transaksi yang cocok untuk periode tersebut beserta rekap status lock untuk 12 bulan dalam tahun berjalan (`LockTransaksiInputs::where('year', $year)->get()`).
- Mengembalikan Inertia props ke halaman `pages/transaksi/inputs.tsx`.

### B. Penyimpanan Transaksi (`TransaksiInputsController::store`)
- Divalidasi oleh `App\Http\Requests\Transaksi\TransaksiInputsRequest`.
- **Decoding Sqids & Format Angka (`prepareForValidation`):**
  ```php
  protected function prepareForValidation(): void
  {
      if ($this->has('inputs') && is_array($this->inputs)) {
          $decodedInputs = [];
          foreach ($this->inputs as $item) {
              $inputModel = MasterInputs::whereSqid($item['master_input_id'])->first();
              if ($inputModel) {
                  $decodedInputs[] = [
                      'master_input_id' => $inputModel->id,
                      'nilai' => (float) str_replace(',', '.', (string) $item['nilai']),
                  ];
              }
          }
          $this->merge(['inputs' => $decodedInputs]);
      }
  }
  ```
- **Pengecekan Lock Guard:**
  Sebelum mutasi database dijalankan, controller memeriksa status kunci periode:
  ```php
  $isLocked = LockTransaksiInputs::where('year', $year)
      ->where('month', $month)
      ->value('is_locked');

  if ($isLocked) {
      return back()->with('error', 'Periode transaksi telah dikunci dan tidak dapat diubah.');
  }
  ```
- **Upsert Massal:**
  Data disimpan menggunakan `TransaksiInputs::upsert()` dengan unique key `['master_input_id', 'year', 'month']`:
  ```php
  TransaksiInputs::upsert(
      $records,
      ['master_input_id', 'year', 'month'],
      ['periode', 'nilai', 'updated_at']
  );
  ```
- **Pemicuan Kalkulasi:**
  Segera setelah penyimpanan berhasil, sistem mendispatch background job perhitungan:
  ```php
  HitungJob::dispatch($year, $month);
  ```

---

## 4. Penguncian Periode (`LockTransaksiInputsController`)

Rute penguncian diakses melalui:
`PATCH /transaksi/lock/{year}/{month}`

Alur kerja pada method `update(LockTransaksiInputsRequest $request, int $year, int $month)`:
1. Mengambil atau membuat entri `LockTransaksiInputs` untuk kombinasi `(year, month)`.
2. Menentukan nilai baru `$newLockState` (toggle dari kondisi sekarang atau nilai eksplisit dari request).
3. Menyimpan status baru di `table_lock_transaksi_inputs`.
4. Melakukan sinkronisasi massal pada tabel `transaksi_inputs` agar kolom `is_locked` selalu konsisten:
   ```php
   TransaksiInputs::where('year', $year)
       ->where('month', $month)
       ->update(['is_locked' => $newLockState]);
   ```
5. Mengembalikan respon kembali (`redirect back`) disertai flash message sukses.

---

## 5. Pertimbangan Integritas Data

- **Pemisahan Validasi Server & Client:** Meskipun frontend menyembunyikan input atau menonaktifkan tombol simpan saat `is_locked == true`, `TransaksiInputsController` tetap mewajibkan verifikasi status lock di server database untuk mencegah manipulasi request langsung.
- **Konsistensi Formula:** Pemicuan `HitungJob` secara asinkron memastikan beban evaluasi ratusan rumus matematika tidak memperlambat respon HTTP request pengguna.
