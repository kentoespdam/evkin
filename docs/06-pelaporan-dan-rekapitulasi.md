# 06. Pelaporan & Rekapitulasi (Reports & Analytics)

Dokumen ini mendokumentasikan modul pelaporan evaluasi kinerja dan rekapitulasi data pada sistem **EVKIN**, mencakup controller backend, data retrieval, perbandingan regulasi Kepmendagri vs PUPR, serta arsitektur hook frontend `usePerhitunganData`.

---

## 1. Arsitektur Modul Laporan & Rute

Modul pelaporan terbagi menjadi 3 fitur utama di bawah `routes/report.php`:
1. **Laporan Perhitungan Kinerja (`/report/perhitungan-reports`)**:
   - `GET /report/perhitungan-reports` (`PerhitunganReportsController::index`): Tampilan matriks tahunan (12 bulan + capaian/archivement).
   - `GET /report/perhitungan-reports/detail` (`PerhitunganReportsController::detail`): Tampilan detail per indikator pada bulan tertentu.
2. **Rekapitulasi Bulanan (`/rekap/bulanan`)**:
   - `GET /rekap/bulanan` (`RekapInputController::rekapBulanan`): Matriks 12 bulan untuk seluruh input transaksi lapangan.
3. **Rekapitulasi Tahunan (`/rekap/tahunan`)**:
   - `GET /rekap/tahunan` (`RekapInputController::rekapTahunan`): Matriks perbandingan multi-tahun (default rentang 5 tahun terakhir).

---

## 2. Laporan Perhitungan Kinerja (`PerhitunganReportsController`)

### A. Tampilan Matriks Tahunan (`index`)
- **Query Parameters:** `year` (int, default tahun ini), `report_type_id` (sqid, default tipe laporan pertama).
- **Alur Pengambilan Data:**
  1. Mengambil entitas `ReportTypes` terpilih.
  2. Mengambil seluruh `MasterReports` terurut berdasarkan relasi aspek dan kolom `seq`.
  3. Memanggil method statis:
     ```php
     PerhitunganReports::getPerhitunganReports($year, $reportTypeId, $search, includeLastDecember: true);
     ```
     Method ini mengekstrak data 12 bulan untuk tahun `$year` **ditambah data bulan Desember tahun `$year - 1`** sebagai pembanding perhitungan yang membutuhkan data akhir tahun lalu.
  4. Mengambil daftar `Aspects` untuk header dan grouping tabel.
  5. Mengirimkan seluruh dataset ke view Inertia `pages/report/perhitungan-reports/index.tsx`.

### B. Tampilan Detail Bulanan (`detail`)
- **Query Parameters:** `year`, `month`, `report_type_id`, `aspect_id`, `search`.
- Menggunakan paginasi untuk menampilkan rincian matematis per indikator:
  - Uraian rumus & token yang disubstitusi.
  - Nilai riil transaksi.
  - Skor indikator dan nilai tertimbang.

---

## 3. Logika Agregasi Frontend: `usePerhitunganData`

Hook `resources/js/hooks/use-perhitungan-report.ts` bertindak sebagai engine agregasi di layer presentasi. Hook ini memproses ribuan data poin menjadi metrik kinerja aspek dan predikat total.

### A. Indexing O(1) untuk Performa Tinggi (Optimasi OPT-01)
Alih-alih melakukan pencarian `find()` atau `filter()` berulang kali pada array yang menyebabkan kompleksitas $O(N \times M)$, hook membangun indeks Map $O(1)$:
```typescript
// Lookup Map berdasarkan key: `${masterReportId}|${year}|${month}`
const reportMap = useMemo(() => {
    const map = new Map<string, PerhitunganReport>();
    for (const item of perhitunganReports) {
        map.set(`${item.masterReportId}|${item.year}|${item.month}`, item);
    }
    return map;
}, [perhitunganReports]);
```

### B. Perbedaan Regulasi: `TEMPLATE_KEPMENDAGRI` vs `TEMPLATE_PUPR`

Perhitungan total nilai dan kinerja aspek memiliki rumus berbeda tergantung template laporan:

| Parameter | Kepmendagri No. 47/1999 (`TEMPLATE_KEPMENDAGRI`) | PUPR (`TEMPLATE_PUPR` / Lainnya) |
|:---|:---|:---|
| **Total Nilai Aspek (Bulan M)** | Penjumlahan skor indikator murni:<br>$$\sum \text{nilaiIndicator}$$ | Penjumlahan nilai tertimbang bobot:<br>$$\sum \text{nilaiBobot}$$ |
| **Total Kinerja Aspek** | Dinormalisasi terhadap skor maksimum dan bobot aspek:<br>$$\left(\frac{\text{Total Nilai}}{\text{aspect.maxScore}}\right) \times \text{aspect.weight}$$ | Sama dengan total nilai (karena bobot sudah melekat pada masing-masing indikator):<br>$$\text{Total Kinerja} = \text{Total Nilai}$$ |
| **Capaian / Archivement** | Dihitung dari akumulasi skor indikator pada bulan terakhir terisi (`lastMonth`). | Dihitung dari akumulasi nilai bobot capaian (`nilaiBobotArchivement`) pada bulan terakhir terisi. |

### C. Evaluasi Predikat Kinerja Akhir
Total kinerja gabungan seluruh aspek per bulan dihitung melalui:
$$\text{Total Kinerja Akhir} = \sum_{\text{semua aspek}} \text{Total Kinerja Aspek}$$

Nilai ini kemudian diterjemahkan menjadi teks predikat menggunakan fungsi `totalKinerjaToKinerja()` pada `resources/js/lib/math_parser.ts`, yang mengevaluasi aturan string dari `reportType.formulaPerformance`.

---

## 4. Rekapitulasi Input (`RekapInputController`)

### A. Rekap Bulanan (`/rekap/bulanan`)
Menampilkan data historis seluruh input transaksi selama 12 bulan dalam 1 tahun.
1. Melakukan paginasi terhadap `MasterInputs` yang memiliki `aspect_id != null`.
2. Mengekstrak aspek dan tipe laporan unik dari halaman aktif (`extractAspectsAndReportTypes`).
3. Memuat data relasi:
   - `TransaksiInputs` untuk seluruh bulan di tahun tersebut.
   - `RekapInputTahunans` untuk kolom akumulasi tahunan.
   - `LockTransaksiInputs` untuk indikator visual gembok periode di header tabel.
4. Di frontend, diproses oleh hook `useRekapBulananData` untuk penataan baris matriks.

### B. Rekap Tahunan (`/rekap/tahunan`)
Menampilkan tren perbandingan antar tahun.
1. Menerima rentang tahun: `fromYear` dan `toYear` (default: 5 tahun terakhir).
2. Memuat data dari tabel `rekap_input_tahunans` yang berada di dalam rentang tahun tersebut.
3. Di frontend, diproses oleh hook `useRekapTahunanData` untuk menyusun perbandingan tren antar tahun.

---

## 5. Pertimbangan Integritas & Performa

- **Eager Loading Ekstensif:** Query pada `PerhitunganReportsController` dan `RekapInputController` selalu memuat relasi master yang diperlukan (`with(['aspect', 'masterSource', 'reportType'])`) untuk mencegah query N+1 pada dataset besar.
- **Konsistensi Angka Desimal:** Di seluruh controller dan hook, angka numerik selalu dipastikan berjenis `float` atau `number` sebelum dilakukan kalkulasi guna menghindari error konkatenasi string di JavaScript.
