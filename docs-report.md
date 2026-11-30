# Dokumentasi Hook `usePerhitunganData`

## Overview

Hook `usePerhitunganData` berfungsi untuk memproses dan menghitung metrik kinerja laporan berdasarkan aspek, bulan, dan tahun. Hook ini mengaggregasi data dari berbagai laporan (reports) dan menghitung nilai-nilai yang dibutuhkan untuk menampilkan laporan perhitungan.

---

## Alur Logika High-Level

### 1. Input

| Parameter       | Tipe                        | Deskripsi                                    |
| --------------- | --------------------------- | -------------------------------------------- |
| `masterReports` | `Report[]`                  | Daftar master report yang akan diproses      |
| `aspects`       | `Aspect[]`                  | Daftar aspek untuk pengelompokan             |
| `reports`       | `PerhitunganReportDetail[]` | Detail perhitungan report                    |
| `year`          | `number`                    | Tahun yang sedang dihitung                   |
| `jenisReport`   | `ReportType`                | Jenis report (menentukan template & formula) |

### 2. Proses Utama

```
START
  │
  ▼
[Tentukan Template & Formula]
  - templateName: "TEMPLATE_KEPMENDAGRI" atau custom
  - formulaPerformance: untuk konversi nilai ke predikat
  │
  ▼
[Build Index - OPT-01]
  - reportsByMasterReportId: Map untuk O(1) lookup
  │
  ▼
[Cari lastMonth]
  - Bulan terakhir dengan data pada tahun terpilih
  │
  ▼
[LOOP: Setiap Aspect]
  │
  ├─ Filter & Sort masterReports by aspect
  │
  ├─ Hitung totalNilaiByMonthAndYear
  │   - KEPMENDAGRI: nilaiIndicator
  │   - Lainnya: nilaiBobot
  │
  ├─ Konversi ke totalKinerjaByMonthAndYear
  │   - KEPMENDAGRI: (nilai/maxScore) * weight
  │   - Lainnya: nilai langsung
  │
  ├─ Hitung totalNilaiArchivement (bulan terakhir)
  │
  └─ Konversi ke totalKinerjaArchivement
  │
  ▼
[Build reportsByKey Map]
  - Key: "masterReportId|year|month"
  │
  ▼
[Hitung Total Keseluruhan]
  - Agregasi nilaiKinerjaTotalByMonthAndYear
  - Konversi key: "aspectId|year|month" → "year|month"
  │
  ▼
[Hitung Predikat Kinerja]
  - performanceByMonthAndYear: dari total kumulatif
  - performanceArchivement: dari total archivement
  │
  ▼
RETURN
```

### 3. Output

| Property                          | Tipe                                   | Deskripsi                    |
| --------------------------------- | -------------------------------------- | ---------------------------- |
| `lastMonth`                       | `number`                               | Bulan terakhir dengan data   |
| `groupedData`                     | `GroupedPerhitunganData[]`             | Data dikelompokkan per aspek |
| `reportsByKey`                    | `Map<string, PerhitunganReportDetail>` | Akses cepat ke report detail |
| `nilaiKinerjaTotalByMonthAndYear` | `Map<string, number>`                  | Total kinerja per bulan      |
| `nilaiKinerjaTotalArchivement`    | `number`                               | Total kinerja capaian        |
| `performanceByMonthAndYear`       | `Map<string, string>`                  | Predikat kinerja per bulan   |
| `performanceArchivement`          | `string`                               | Predikat kinerja capaian     |

---

## Struktur GroupedPerhitunganData

```typescript
interface GroupedPerhitunganData {
    aspect: Aspect;
    masterReports: Report[];
    totalNilaiByMonthAndYear: Map<string, number>; // "aspectId-year-month" → nilai
    totalKinerjaByMonthAndYear: Map<string, number>; // "aspectId-year-month" → kinerja
    totalNilaiArchivement: number; // bulan terakhir saja
    totalKinerjaArchivement: number; // bulan terakhir saja
}
```

---

## Perbedaan Template KEPMENDAGRI vs Lainnya

| Aspek              | KEPMENDAGRI                   | Template Lain               |
| ------------------ | ----------------------------- | --------------------------- |
| Source nilai       | `nilaiIndicator`              | `nilaiBobot`                |
| Source archivement | `nilaiIndicator`              | `nilaiBobotArchivement`     |
| Formula kinerja    | `(nilai / maxScore) * weight` | `nilai` (tanpa normalisasi) |

---

## Optimasi yang Sudah Diterapkan

### OPT-01: Index-Based Lookup (O(1))

**Masalah Awal:** Nested loop O(n\*m)

```typescript
// Sebelum: O(n*m)
groupedMasterReports.forEach((mr) => {
  reports.forEach((report) => {
    if (report.masterReport.id === mr.id) { ... }
  });
});
```

**Solusi:** Build index untuk O(1) lookup

```typescript
// Sesudah: O(n) build + O(1) lookup
const reportsByMasterReportId = new Map<string, PerhitunganReportDetail[]>();
reports.forEach((report) => {
    /* build index */
});
const mrReports = reportsByMasterReportId.get(mr.id) || [];
```

---

## Bug yang Ditemukan dan Saran Perbaikan

### BUG-01: Redundan Filter di Archivement (Line 125-136)

Filter ulang padahal `groupedMasterReports` sudah difilter. Gunakan index `reportsByMasterReportId`.

**Saran Perbaikan:**

```typescript
const totalNilaiArchivement = groupedMasterReports.reduce((sum, mr) => {
    const mrReports = reportsByMasterReportId.get(mr.id) || [];
    const lastMonthReports = mrReports.filter(
        (r) => r.year === year && r.month === lastMonth,
    );
    return (
        sum +
        lastMonthReports.reduce(
            (s, r) =>
                s +
                (templateName === 'TEMPLATE_KEPMENDAGRI'
                    ? Number(r.nilaiIndicator)
                    : Number(r.nilaiBobotArchivement)),
            0,
        )
    );
}, 0);
```

### BUG-02: Key Collision Risk (Line 114-120)

Jika `aspectKey` mengandung karakter separator `|`, parsing akan gagal karena `split("|")` akan menghasilkan lebih dari 3 parts.

**Saran Perbaikan:**

```typescript
// Gunakan separator unik atau encode
const SEP = '|||';
// Atau: const safeKey = encodeURIComponent(aspectKey);
```

### BUG-03: Missing Zero-Check (Line 189-193)

Jika `totalKinerja = 0` dan formula tidak handle 0, hasilnya "-" tidak informatif.

**Saran Perbaikan:**

```typescript
if (totalKinerja === 0 || totalKinerja === undefined) {
    performanceByMonthAndYear.set(key, 'BELUM ADA DATA');
    return;
}
const penilaian = totalKinerjaToKinerja(
    Number(totalKinerja),
    formulaPerformance,
);
performanceByMonthAndYear.set(key, penilaian);
```

---

## Saran Optimasi Tambahan

1. **Memoisasi Granular** - Pecah `useMemo` dengan dependencies lebih spesifik untuk menghindari recompute seluruh logika saat satu dependency berubah
2. **Web Worker** - Untuk dataset >1000 reports, offload ke worker untuk avoid blocking UI thread
3. **Typed Keys** - Gunakan factory function untuk membuat dan parse key agar menghindari typo dan mudah di-debug
4. **Lazy Loading** - Jika reports di-paginate, gunakan virtual scrolling untuk menghindari me-load semua data sekaligus

---

## Catatan Penting

1. **Memoization:** Semua dependencies harus lengkap untuk avoid stale data
2. **Template Switching:** `groupedData` berubah saat switching template karena formula perhitungan berbeda
3. **Year Filter:** Perhitungan hanya untuk reports pada tahun terpilih
4. **Separator:** Karakter `|` harus dicek tidak ada di dalam aspectId/masterReportId, jika ada akan menyebabkan parsing error (BUG-02)
