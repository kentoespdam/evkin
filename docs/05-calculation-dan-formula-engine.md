# 05. Calculation & Engine Formula

Dokumen ini menjelaskan arsitektur **Engine Perhitungan** dalam sistem **EVKIN**. Engine ini bertanggung jawab mengubah data transaksi mentah menjadi metrik evaluasi kinerja, rasio keuangan/operasional, skor indikator, dan capaian tahunan secara otomatis di server.

> [!IMPORTANT]
> **Standar Keamanan Tertinggi:** Seluruh evaluasi formula matematika, rentang indikator, dan predikat kinerja wajib menggunakan parser berbasis whitelist dan regex tokenizer. **Dilarang keras menggunakan fungsi bawaan `eval()`** demi mencegah celah Remote Code Execution (RCE).

---

## 1. Arsitektur Pipeline Kalkulasi (`HitungJob`)

Ketika transaksi baru disimpan, `App\Jobs\HitungJob` di-dispatch ke antrean queue dengan parameter `$year` dan `$month`.

```mermaid
flowchart TD
    A["HitungJob::handle(year, month)"] --> B["Tahap 1: HitungInputTahunanHelper::calculate(year)"]

    subgraph S1["Tahap 1: Agregasi Tahunan"]
        B --> B1["Ambil MasterInputs & TransaksiInputs(year)"]
        B1 --> B2["Kelompokkan per master_input_id"]
        B2 --> B3{"Evaluasi tipe agregasi master_input.formula"}
        B3 -- "SUM" --> B4["Jumlahkan 12 bulan"]
        B3 -- "AVG" --> B5["Rata-rata bulan terisi"]
        B3 -- "MAX / MIN" --> B6["Nilai tertinggi / terendah"]
        B3 -- "LAST / FIRST" --> B7["Bulan terakhir / pertama terisi"]
        B4 & B5 & B6 & B7 --> B8["Upsert ke RekapInputTahunans"]
    end

    S1 --> C["Tahap 2: HitungPerhitunganReportsHelper::calculate(year, month)"]

    subgraph S2["Tahap 2: Evaluasi Laporan Kinerja"]
        C --> C1["Siapkan 4 Sumber Input (current, previous, yearly, lastYearDec)"]
        C1 --> C2["Looping setiap MasterReports"]
        C2 --> C3["Substitusi Token Kode Input & Token _Prev"]
        C3 --> C4["FormulaHelper::evaluateFormula() -> Nilai Rasio"]
        C4 --> C5["FormulaIndicatorHelper::evaluateFormula() -> Skor (1-5)"]
        C5 --> C6["Hitung Nilai Bobot = Skor x Bobot Indikator"]
        C6 --> C7["Hitung Nilai Capaian / Archivement (Yearly Rekap)"]
        C7 --> C8["Upsert ke PerhitunganReports"]
    end
```

---

## 2. Tahap 1: Agregasi Input Tahunan (`HitungInputTahunanHelper`)

Helper `App\Helpers\HitungInputTahunanHelper` menghitung akumulasi tahunan seluruh input transaksi:
- **Signature:** `HitungInputTahunanHelper::calculate(int $year): void`
- **Tabel Sasaran:** `rekap_input_tahunans` (Model `App\Models\Report\RekapInputTahunans`, Sqid prefix `rit_`).

### Tipe Agregasi Indikator (`MasterInputs.formula`):
Sistem mendukung 6 metode agregasi melalui konstruksi `match`:
```php
$formula = strtoupper(trim($masterInput->formula ?? 'SUM'));

$total = match ($formula) {
    'SUM' => (float) $transaksis->sum('nilai'),
    'MAX' => (float) $transaksis->max('nilai'),
    'MIN' => (float) $transaksis->min('nilai'),
    'AVG' => $transaksis->count() > 0 ? (float) $transaksis->avg('nilai') : 0.0,
    'LAST' => (float) ($transaksis->sortBy('month')->last()?->nilai ?? 0.0),
    'FIRST' => (float) ($transaksis->sortBy('month')->first()?->nilai ?? 0.0),
    default => (float) $transaksis->sum('nilai'),
};
```
Hasil agregasi disimpan menggunakan `RekapInputTahunans::upsert(..., ['master_input_id', 'year'], ['total', 'updated_at'])`.

---

## 3. Tahap 2: Evaluasi Laporan Kinerja (`HitungPerhitunganReportsHelper`)

Helper `App\Helpers\HitungPerhitunganReportsHelper` melakukan evaluasi terhadap seluruh indikator `MasterReports`:
- **Signature:** `HitungPerhitunganReportsHelper::calculate(int $year, int $month): void`
- **Tabel Sasaran:** `perhitungan_reports` (Model `App\Models\Report\PerhitunganReports`, Sqid prefix `pr_`).

### A. Persiapan Sumber Variabel
Sistem membangun 4 kamus variabel `[kode_input => nilai]`:
1. `$currentInputs`: Nilai transaksi bulan berjalan `(year, month)`.
2. `$previousInputs`: Nilai transaksi bulan sebelumnya. Jika `month == 1`, diambil dari Desember tahun `$year - 1`.
3. `$yearlyInputs`: Nilai agregasi tahunan dari tabel `rekap_input_tahunans` tahun `$year`.
4. `$decemberLastYearInputs`: Nilai transaksi bulan Desember tahun `$year - 1` (digunakan sebagai pembanding tahunan untuk formula ber-suffix `_Prev`).

### B. Mekanisme Substitusi Token
Formula pada `MasterReports` tersusun dari kode-kode variabel (contoh: `(KAS + BANK) / UTANG_LANCAR`).
Fungsi `replaceKodeWithNilai(string $formula, array $inputs, array $prevInputs): string`:
1. Mengidentifikasi seluruh kata kunci menggunakan ekspresi reguler `\b[A-Za-z0-9_]+\b`.
2. Jika token berakhiran `_Prev` (misal `JML_PLG_Prev`):
   - Mencari nilai tanpa suffix `_Prev` di dalam kamus `$prevInputs`.
   - Menggantikan token dengan nilai riil numerik (atau `0` jika tidak ditemukan).
3. Jika token reguler:
   - Mencari nilai di dalam kamus `$inputs`.
   - Menggantikan token dengan nilai riil numerik.

### C. Alur Perhitungan per Indikator
Untuk setiap `MasterReports`:
1. **Evaluasi Rasio Bulanan:**
   $$\text{Ekspresi Riil} = \text{replaceKodeWithNilai}(\text{formula}, \$currentInputs, \$previousInputs)$$
   $$\$nilai = \text{FormulaHelper::evaluateFormula}(\text{Ekspresi Riil})$$
2. **Evaluasi Skor Indikator:**
   $$\$nilaiIndicator = \text{FormulaIndicatorHelper::evaluateFormula}(\text{formula\_indicator}, \$nilai)$$
   Hasil berupa integer rentang 1 s/d 5.
3. **Evaluasi Nilai Bobot:**
   $$\$nilaiBobot = \$nilaiIndicator \times \text{bobot\_indikator}$$
4. **Evaluasi Capaian / Archivement:**
   $$\text{Ekspresi Riil Tahunan} = \text{replaceKodeWithNilai}(\text{formula}, \$yearlyInputs, \$decemberLastYearInputs)$$
   $$\$nilaiArchivement = \text{FormulaHelper::evaluateFormula}(\text{Ekspresi Riil Tahunan})$$
   $$\$nilaiArchivementIndicator = \text{FormulaIndicatorHelper::evaluateFormula}(\text{formula\_indicator}, \$nilaiArchivement)$$
   $$\$nilaiBobotArchivement = \$nilaiArchivementIndicator \times \text{bobot\_indikator}$$
5. **Penyimpanan:**
   Menggunakan `PerhitunganReports::upsert(..., ['master_report_id', 'year', 'month'], [...])`.

---

## 4. Spesifikasi Parser Rumus & Helper Keamanan

### A. Parser Aritmetika (`App\Helpers\FormulaHelper`)
Mengevaluasi ekspresi aritmetika murni tanpa `eval()`.
- **Method Utama:** `FormulaHelper::evaluateFormula(string $formula): float`
- **Langkah Keamanan:**
  1. Menolak jika masih terdapat huruf alfabet (`/[a-zA-Z]/`).
  2. Whitelist karakter yang diizinkan: angka `0-9`, spasi, titik, koma, kurung `()`, dan operator `+`, `-`, `*`, `/`.
  3. Validasi struktur kurung buka dan tutup yang seimbang.
  4. Deteksi eksplisit pembagian dengan nol (`/ 0`).
  5. Penyelesaian kurung terdalam secara rekursif via regex tokenizer.
  6. Eksekusi operasi berbobot tinggi (`*`, `/`) terlebih dahulu, kemudian operasi berbobot rendah (`+`, `-`).
  7. Menangkap exception `\DivisionByZeroError` serta nilai `is_infinite()` atau `is_nan()`, dan secara aman mengembalikan `0.0`.

### B. Parser Skor Indikator (`App\Helpers\FormulaIndicatorHelper`)
Mengonversi hasil rasio menjadi skor nilai 1 sampai 5.
- **Method Utama:** `FormulaIndicatorHelper::evaluateFormula(string $formula, float $value): int`
- **Sintaks Aturan:** Baris kondisi dipisahkan titik koma (`;`) dan mendukung perbandingan:
  - `GT` ($>$), `GTE` ($\ge$), `LT` ($<$), `LTE` ($\le$), `EQ` ($=$)
  - Operator rentang ganda: `AND`
  - Contoh: `GT 1.5 = 5; GT 1.2 AND LTE 1.5 = 4; GT 0.9 AND LTE 1.2 = 3; GT 0.6 AND LTE 0.9 = 2; LTE 0.6 = 1`
- Parser mengevaluasi klausa secara sekuensial dari kiri ke kanan dan mengembalikan skor angka bulat pertama yang memenuhi syarat.

### C. Parser Predikat Kinerja (`App\Helpers\FormulaPerformanceHelper`)
Mengonversi nilai kinerja total menjadi predikat teks resmi (misal: "BAIK", "CUKUP", "TIDAK SEHAT").
- **Method Utama:** `FormulaPerformanceHelper::evaluateFormulaWithVariables(string $formula, ?float $value = null): ?string`
- Format aturan serupa dengan `FormulaIndicatorHelper`, namun nilai kembalian berupa string predikat yang diapit tanda petik.

### D. Parser Aturan Kualitatif (`App\Helpers\EvaluateRulesHelper`)
Digunakan jika `MasterReports.with_rules == true`.
- **Method Utama:** `EvaluateRulesHelper::evaluateRulesOptions(?string $formula, ?int $value = null): ?string`
- Memetakan skor integer ke deskripsi pilihan (misal: `1 = Sesuai Ketentuan; 2 = Tidak Sesuai`).
