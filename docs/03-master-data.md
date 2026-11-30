# 03. Master Data Management

Dokumen ini mendokumentasikan modul-modul referensi (Master Data) dalam sistem **EVKIN**. Seluruh data evaluasi kinerja mengacu pada master data yang dikonfigurasikan di domain ini.

---

## 1. Hubungan Antar Modul Master

Hierarki dan keterkaitan antar entitas master diilustrasikan dalam diagram berikut:

```mermaid
erDiagram
    Roles ||--o{ User : "memiliki"
    Roles ||--o{ RoleInputs : "diberikan hak"
    MasterSources ||--o{ MasterInputs : "sumber data"
    ReportTypes ||--o{ Aspects : "dikelompokkan ke"
    ReportTypes ||--o{ MasterReports : "memiliki indikator"
    Aspects ||--o{ MasterInputs : "mengelompokkan"
    Aspects ||--o{ MasterReports : "aspek evaluasi"
    MasterInputs ||--o{ RoleInputs : "diberikan ke role"
```

Seluruh rute master berada di `routes/master.php` dengan prefix `/master` dan dilindungi middleware `['auth', 'role:'.config('master.allowed_roles')]`.

---

## 2. Rincian Modul & Model Master

### A. Sumber Data (`App\Models\Master\MasterSources`)
- **Tabel:** `master_sources` (Sqid prefix: `src_`)
- **Kolom Utama:** `name`, `description`.
- **Fungsi:** Mengidentifikasi asal dokumen atau unit sumber data transaksi (misal: "Bagian Keuangan", "Laporan Teknik", "Sistem Billing").
- **Controller & Request:** `MasterSourcesController`, `SourcesRequest`.
- **Resource:** `MasterSourcesResource` -> `{ id, name, description }`.

### B. Tipe Laporan (`App\Models\Master\ReportTypes`)
- **Tabel:** `report_types` (Sqid prefix: `rt_`)
- **Kolom Utama:**
  - `name`: Nama jenis evaluasi (contoh: "Evaluasi Kinerja Kepmendagri No. 47/1999", "Evaluasi Kinerja PUPR").
  - `template_name`: Identifier template (misal `TEMPLATE_KEPMENDAGRI`, `TEMPLATE_PUPR`). Identifier ini memicu pemilihan logika perhitungan dan layout builder Excel.
  - `formula_performance`: String aturan predikat kinerja akhir (misal: `LTE 30 = "TIDAK BAIK"; LTE 50 = "KURANG"; LTE 70 = "CUKUP"; LTE 85 = "BAIK"; GT 85 = "BAIK SEKALI"`).
- **Controller:** `ReportTypesController`.

### C. Aspek Penilaian (`App\Models\Master\Aspects`)
- **Tabel:** `aspects` (Sqid prefix: `as_`)
- **Kolom Utama:**
  - `name`: Nama aspek (contoh: Keuangan, Operasional, Administrasi).
  - `report_type_id`: Relasi ke `ReportTypes`.
  - `max_score`: Nilai skor maksimum aspek (misal: 150 untuk Keuangan pada Kepmendagri).
  - `weight`: Bobot normalisasi aspek dalam penilaian keseluruhan. Digunakan dalam formula normalisasi:
    $$\text{Total Kinerja Aspek} = \left(\frac{\sum \text{Nilai Indikator}}{\text{Max Score}}\right) \times \text{Weight}$$
- **Controller:** `AspectsController`.

### D. Indikator Input (`App\Models\Master\MasterInputs`)
- **Tabel:** `master_inputs` (Sqid prefix: `in_`)
- **Kolom Utama:**
  - `seq`: Urutan tampilan input.
  - `aspect_id`: Relasi ke `Aspects`.
  - `kode`: Kode unik variabel input (contoh: `PAD`, `B_OPS`, `VOL_AIR`). Kode ini akan digunakan sebagai token di formula laporan (`MasterReports`).
  - `description`: Uraian lengkap indikator input.
  - `satuan`: Satuan pengukuran (misal: Rupiah, $m^3$, Orang, %).
  - `master_source_id`: Relasi ke `MasterSources`.
  - `formula`: **Metode Agregasi Tahunan** (Enum/String: `SUM`, `MAX`, `MIN`, `AVG`, `LAST`, `FIRST`, default `SUM`).
- **Pembersihan Kode Input (`InputsRequest::prepareForValidation`):**
  Spasi pada kolom `kode` otomatis dihapus agar tidak merusak tokenisasi parser formula:
  ```php
  protected function prepareForValidation(): void
  {
      if ($this->has('kode')) {
          $this->merge([
              'kode' => str_replace(' ', '', (string) $this->kode),
          ]);
      }
      // Decode sqids aspect_id dan master_source_id
  }
  ```

### E. Hak Input Role (`App\Models\Master\RoleInputs`)
- **Tabel:** `role_inputs` (Sqid prefix: `ri_`)
- **Kolom:** `role_id`, `master_input_id`.
- **Fungsi:** Mengatur indikator transaksi mana saja yang dapat diisi oleh masing-masing peran pengguna (`Role`). Saat user bagian Keuangan membuka menu transaksi, mereka hanya melihat daftar `MasterInputs` yang terdaftar pada peran mereka.
- **Sinkronisasi Massal (`RoleInputsController::syncRoleInputs`):**
  ```php
  public function syncRoleInputs(int $roleId, array $inputIds): void
  {
      RoleInputs::where('role_id', $roleId)->delete();

      $payload = array_map(fn ($inputId) => [
          'role_id' => $roleId,
          'master_input_id' => $inputId,
          'created_at' => now(),
          'updated_at' => now(),
      ], $inputIds);

      RoleInputs::insert($payload);
  }
  ```

### F. Indikator Laporan Kinerja (`App\Models\Master\MasterReports`)
- **Tabel:** `master_reports` (Sqid prefix: `mr_`)
- **Kolom Utama:**
  - `seq` & `urut`: Urutan indikator dalam tabel laporan.
  - `report_type_id`: Relasi ke `ReportTypes`.
  - `aspect_id`: Relasi ke `Aspects`.
  - `desc_indicator`: Uraian nama rasio atau indikator kinerja (misal: "Rasio Kas", "Efektivitas Penagihan").
  - `desc_formula`: Deskripsi matematis dalam bahasa manusia (misal: "Kas & Setara Kas / Utang Lancar x 100%").
  - `unit`: Satuan rasio (contoh: `%`, `Rasio`, `Hari`).
  - `weight`: Bobot indikator untuk kalkulasi (khususnya PUPR).
  - `formula`: Ekspresi rumus matematika berbasis kode `MasterInputs` (contoh: `(KAS / UTANG_LANCAR) * 100`). Mendukung token suffix `_Prev` untuk mengambil nilai bulan/tahun lalu (contoh: `(JML_PLG - JML_PLG_Prev) / JML_PLG_Prev`).
  - `formula_indicator`: Aturan penentuan nilai skor (1 sampai 5) berdasarkan rentang hasil evaluasi `formula`.
  - `formula_archivement`: Rumus capaian tahunan/archivement (opsional jika berbeda dengan formula bulanan).
  - `with_rules`: Boolean flag. Jika `true`, laporan menampilkan label kualitatif dari kolom `rules`.
  - `rules`: Pilihan label aturan kualitatif (misal: baris teks `1 = Sangat Buruk; 2 = Buruk; ...`).
- **Controller:** `MasterReportsController`.

---

## 3. Standar Penghapusan Data Master (`CommonDeleteRequest`)

Untuk mencegah penghapusan data secara tidak disengaja, seluruh operasi `destroy` pada controller master mewajibkan konfirmasi eksplisit dari klien melalui `CommonDeleteRequest`:

```php
namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

class CommonDeleteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'confirmation' => 'required|string|in:DELETE',
        ];
    }

    public function messages(): array
    {
        return [
            'confirmation.in' => 'Ketik kata DELETE untuk mengonfirmasi penghapusan data.',
        ];
    }
}
```
Di frontend, komponen modal `DeleteDialog` mengharuskan pengguna mengetik kata `"DELETE"` sebelum tombol submit aktif.
