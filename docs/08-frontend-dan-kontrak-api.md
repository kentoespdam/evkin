# 08. Frontend Architecture & Client-Server Contract

Dokumen ini menjelaskan arsitektur antarmuka pengguna berbasis **React 19**, **Inertia.js v2**, **TypeScript**, styling **Tailwind CSS v4**, integrasi routing **Laravel Wayfinder**, serta kontrak komunikasi data antara backend dan frontend.

---

## 1. Struktur Arsitektur Frontend

Aplikasi frontend mengadopsi struktur Single Page Application (SPA) berbasis Inertia v2 dengan dukungan Server-Side Rendering (SSR).

```
resources/
├── css/
│   └── app.css                      # Konfigurasi CSS Tailwind v4 (@import "tailwindcss"; @theme)
├── js/
│   ├── actions/                     # Wayfinder auto-generated form actions
│   ├── components/                  # Reusable UI components (shadcn/ui, dialogs, tables)
│   ├── hooks/                       # Custom React hooks (filtering, aggregasi, toasts)
│   ├── layouts/                     # Master layouts (AppLayout, AuthLayout, SettingsLayout)
│   ├── lib/                         # Utilities (math parser, download polling, cn helper)
│   ├── pages/                       # Inertia Page Components (lowercase pages/)
│   ├── routes/                      # Wayfinder auto-generated routes
│   ├── types/                       # TypeScript interfaces & types (strict mode)
│   ├── app.tsx                      # Client-side entrypoint
│   └── ssr.tsx                      # Server-side rendering entrypoint
└── views/
    └── app.blade.php                # Master HTML template (Inertia root)
```

---

## 2. Resolusi Halaman & Layout Master

### A. Resolusi Inertia Page (`resources/js/app.tsx`)
Inertia menyelesaikan rute halaman dari folder `resources/js/pages/` (seluruhnya lowercase):
```typescript
createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./pages/${name}.tsx`,
            import.meta.glob('./pages/**/*.tsx'),
        ),
    setup({ el, App, props }) {
        hydrateRoot(el, <App {...props} />);
    },
});
```

### B. Layout Master (`AppLayout`)
Komponen `resources/js/layouts/app-layout.tsx` membungkus seluruh halaman aplikasi terproteksi:
- **`AppSidebarLayout`**: Mengatur navigasi samping, avatar pengguna, toggle status buka/tutup sidebar yang tersimpan pada cookie.
- **`Toaster` (`sonner`)**: Sistem notifikasi toast di pojok layar.
- **`useErrorToast`**: Hook otomatis yang memantau properti `props.flash` dan `props.errors` dari Inertia. Jika backend mengirim flash `success` atau `error`, toast akan otomatis muncul tanpa boilerplate manual di setiap halaman.

---

## 3. Type-Safe Routing: Laravel Wayfinder

Sistem menggunakan paket **Laravel Wayfinder** untuk menghilangkan hardcoded URL string di frontend.

### Contoh Pemanggilan Rute:
```typescript
import { report } from '@/routes';
import { master } from '@/routes';
import { router } from '@inertiajs/react';

// Navigasi ke laporan perhitungan
router.visit(report.perhitunganReports.url({ query: { year: 2026, reportTypeId: 'rt_1234567890' } }));

// Mengambil URL aksi hapus master
const deleteUrl = master.users.destroy(user.id).url;
```
Jika terjadi perubahan rute di Laravel, TypeScript akan memunculkan compile error pada file frontend yang menggunakan rute terkait, menjamin konsistensi kontrak rute.

---

## 4. Pola State Filter & URL Synchronizer

Setiap modul laporan dan tabel menggunakan dedicated hook untuk menyinkronkan state filter UI dengan URL browser (mendukung bookmarking dan refresh tanpa kehilangan state):

- `usePerhitunganIndexFilter` (`pages/report/perhitungan-reports/index.tsx`)
- `usePerhitunganDetailFilter` (`pages/report/perhitungan-reports/detail.tsx`)
- `useRekapBulananFilters` (`pages/rekap/bulanan.tsx`)
- `useRekapTahunanFilters` (`pages/rekap/tahunan.tsx`)

### Pola Implementasi Filter:
```typescript
const handleFilterChange = (key: string, value: any) => {
    const params = new URLSearchParams(window.location.search);
    if (value) {
        params.set(key, value);
    } else {
        params.delete(key);
    }

    router.visit(`${window.location.pathname}?${params.toString()}`, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};
```

---

## 5. Mekanisme Download Polling (`useDownloadPolling`)

Proses ekspor asinkron di frontend dikelola melalui hook `useDownloadPolling` pada `resources/js/lib/download_helper.ts`:

1. **Inisialisasi Request:** Mengirimkan `POST` request ke endpoint export disertai parameter filter dan header keamanan CSRF (`X-XSRF-TOKEN` diambil dari cookie).
2. **Penerimaan ID:** Menerima respon `{ export_id: "uuid-string" }`.
3. **Siklus Polling:** Menjalankan interval polling setiap 5 detik ke endpoint `/status`:
   - Jika status `processing`: Mengupdate progress bar di UI modal ekspor.
   - Jika status `failed`: Menampilkan pesan error via `toast.error()`.
   - Jika status `completed`: Menghentikan interval polling, membuat elemen link tersembunyi (`<a download>`), memicu download file dari endpoint `/download`, dan menutup modal.

---

## 6. Parser Formula Frontend (`math_parser.ts`)

Untuk keperluan rendering predikat instan pada halaman laporan tanpa request tambahan ke server, fungsi `totalKinerjaToKinerja(formula, totalKinerja)` di `resources/js/lib/math_parser.ts` mengimplementasikan interpreter aturan string yang kompatibel dengan `FormulaPerformanceHelper` milik backend:

```typescript
// Contoh evaluasi aturan: "LTE 30 = 'TIDAK BAIK'; LTE 50 = 'KURANG'; ..."
export function totalKinerjaToKinerja(formula: string, value: number): string {
    const rules = formula.split(';').map(r => r.trim()).filter(Boolean);
    for (const rule of rules) {
        // Parsing operator LTE, GT, dll. dan mencocokkan nilai
    }
    return '-';
}
```

---

## 7. Standar UI Tailwind CSS v4 & Aksesibilitas

1. **Konfigurasi CSS-First:** Styling dikonfigurasi langsung di `resources/css/app.css` menggunakan sintaks native `@import "tailwindcss";` dan `@theme` tanpa membutuhkan file konfigurasi `tailwind.config.js`.
2. **Desain Komponen:** Menggunakan primitif Radix UI via shadcn/ui (`new-york` style).
3. **Responsivitas & Kontras:** Menghindari warna teks berdaya baca rendah, memastikan state hover/focus/active terlihat jelas pada tombol dan dropdown, serta mendukung navigasi keyboard secara native.
