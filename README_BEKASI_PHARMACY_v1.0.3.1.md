# NewDWH LPLPO Bekasi — Farmasi Dashboard & Rekap Bulanan v1.0.3.1-preview

Patch lanjutan khusus Kota Bekasi. **Prasyarat:** paket ReportingDashboard v1.0.3-preview.1, tabel snapshot/effective v1.0.2.2B.1 dan module audit existing. Laravel 10 + PHP 8.2. Tidak ada migration baru. Tidak mengubah import, data mentah, mapping, hasil effective, keputusan review, atau scheduler.

## Hasil

Dashboard utama `/newlplpo/bekasi/dashboard` sekarang berorientasi farmasi:
- Filter effective dataset, bulan (berdasarkan tanggal LPLPO), Jawa Barat / Kota Bekasi dan Puskesmas, satuan dan sumber persediaan.
- KPI pemakaian, penerimaan, sisa stok terhitung, permintaan, jenis obat dengan penggunaan positif, jumlah baris bersisa nol/negatif.
- Chart horizontal 10 besar pemakaian, permintaan, penerimaan, sisa persediaan; perbandingan pemakaian Rutin/Program/JKN; daftar perhatian stok.
- Grafik menggunakan satuan yang sama untuk membandingkan kuantitas. Pemakaian antarjenis obat berbeda satuan tidak boleh dijumlahkan menjadi satu KPI. Permintaan tetap seluruh sumber karena API tidak memberi rinciannya.
- Rekap bulanan LPLPO `/newlplpo/bekasi/dashboard/monthly`: satu baris per Puskesmas–identitas obat/satuan–bulan. Semua Puskesmas atau satu faskes, kolom stok awal/penerimaan/persediaan/pemakaian/sisa terhitung per Rutin/Program/JKN, stok optimum, permintaan, ED, sumber laporan, status. Pencarian, filter satuan/status, pagination, CSV semua baris sesuai filter, dan format cetak A3 landscape semua baris untuk satu Puskesmas (browser print / Save PDF).
- Dashboard teknis lama dipindah ke `/newlplpo/bekasi/dashboard/technical`. Audit snapshot/effective, monitoring, mapping, review kualitas, variasi dan keputusan permintaan, alias duplicate tetap di menu admin.
- URL rekap lama `/newlplpo/bekasi/rekap` dan `/newlplpo/bekasi/rekap/data` **harus** diarahkan ke controller baru; JSON baru menggunakan struktur/pagination scoped, bukan format JSON mentah lama. Tidak ada permintaan live API dari dashboard/rekap baru.

## Otorisasi (wajib)

| Grup | Akses dashboard, rekap, export, print | Akses data raw/audit |
|---|---|---|
| 1 Administrator | Semua master Puskesmas Kota Bekasi / satu faskes | Ya |
| 2 Dinas Kesehatan | Semua master Puskesmas Kota Bekasi / satu faskes, jika akun ditugaskan ke kode kabupaten 3275 | Tidak |
| 3 Faskes | Hanya kode master faskes dari akun autentikasi | Tidak |
| 5 Farmasi faskes | Hanya kode master faskes dari akun autentikasi | Tidak |
| Lainnya | 403 | Tidak |

Provinsi 32 dan Kota Bekasi 3275 dikunci di server. Grup 2 dengan wilayah lain atau kode kota kosong ditolak. Jika field provinsi/kota tersedia di akun grup 3/5, harus konsisten dengan master; bila kosong, kode master Puskesmas valid di Bekasi cukup. Query parameter faskes tidak dapat memperluas scope atau mengganti penugasan grup 3/5; menebak kode faskes lain menghasilkan 403. Query daftar pill/dropdown, chart, CSV, print dan JSON menggunakan scope yang sama. Penugasan hanya diambil dari authenticated User, bukan dari request.

**Nama field User belum diverifikasi di source saat paket ini dibuat.** Default config menggunakan `kodeFaskes`, `kodePropinsi`, `kodeKabupaten`. Periksa model User/tabel users (misalnya DESCRIBE users; jangan membagikan password atau data login). Bila berbeda, set di .env:

    BEKASI_REPORT_USER_FASKES_FIELD=kodeFaskes
    BEKASI_REPORT_USER_PROVINCE_FIELD=kodePropinsi
    BEKASI_REPORT_USER_CITY_FIELD=kodeKabupaten

Set nilai ke nama ATTRIBUTE yang menyimpan kode, bukan ID internal atau nama Puskesmas. Jika hubungan User ke master faskes berupa ID/relasi, **jangan** memakai field ID sebagai kode dan jangan meniadakan validasi. Kirim definisi model/relasi agar adapter disesuaikan. Konfigurasi gagal harus menghasilkan 403. Akses group 2 tidak memberi akses ke kabupaten/kota lain. Audit tetap admin only.

## Instalasi bertahap

1. Backup/commit; extract ZIP ke D:\www\newdwh. Paket berisi tambahan dan perubahan terhadap file versi preview.1. Pastikan prerequisite terpasang.
2. Patch routes/web.php. Jangan overwrite secara keseluruhan. Karena rekap lama dan raw belum didesain untuk scope faskes, ini **wajib**, bukan sekadar perubahan menu.

    powershell -NoProfile -ExecutionPolicy Bypass -File .\route-upgrade.ps1

   Jika dry run sesuai:

    powershell -NoProfile -ExecutionPolicy Bypass -File .\route-upgrade.ps1 -Apply

   Script mencocokkan action tepat satu kali dan pola monitoring dari source yang pernah dikirim. Jika beda, script berhenti tanpa menulis. Ikuti docs/route-patch-manual.txt atau kirim routes/web.php terbaru. Backup dibuat sebelum menulis. Pastikan require routes/bekasi_reporting_dashboard.php tepat satu.

3. Sidebar aktif: cari `Get-ChildItem resources\views -Recurse -Filter sidebar-bekasi.blade.php`. Partial lama sudah diganti, sehingga pertahankan include ini tepat sekali:

    @include('newlplpo.bekasi.dashboard.sidebar-menu')

   Hapus link Rekap Bulanan duplikat, link Dashboard lama, link monitoring/audit lama yang tidak memiliki guard. Bila mempertahankan Data dari SIPO, bungkus link raw dengan @if((int) auth()->user()?->groupid === 1) ... @endif. Contoh lengkap docs/sidebar-bekasi.example.blade.php (sesuaikan logout dan kustomisasi). Route guard, bukan visibilitas menu, yang menentukan keamanan.
4. Verifikasi nama attribute penugasan User, atur .env bila perlu. Kemudian:

    php artisan config:clear
    php artisan route:clear
    php artisan view:clear
    php artisan route:list --path=newlplpo/bekasi -v

   Pastikan action baru BekasiPharmacyController pada dashboard, monthly/print/export dan rekap lama. Route raw index/data/monitoring serta technical/export-preview admin only. Tidak boleh tersisa route LplpoBekasiController::rekap atau ::rekapData. Pastikan tidak ada alias route raw tak dijaga.
5. Buka dengan group 1:
    http://newdwh.local/newlplpo/bekasi/dashboard?run=1&month=2026-12
    http://newdwh.local/newlplpo/bekasi/dashboard/monthly?run=1&month=2026-12&faskes=32750200019

6. Test aplikasi:

    php artisan test --filter=BekasiQuantityMathTest
    php artisan test --filter=BekasiMonthlyQuantityTest
    php artisan test --filter=BekasiReportingAccessTest

   Login group 2 dengan kota 3275: semua Puskesmas kota tersedia; kota lain/tidak valid ditolak.
   Login group 3/5: otomatis terkunci ke penugasan akun. Coba tamper ?faskes=kode-lain pada dashboard, monthly, monthly/export, monthly/print dan rekap/data: semua wajib 403.
   Coba URL raw /newlplpo/bekasi/data, monitoring, technical dan audit dari group 3/5: 403. Group lain: 403.
   Uji ID akun tanpa penugasan atau master tidak valid: 403.
   Uji monthly tanpa unit (semua unit), dengan pencarian dan filter status, export CSV sesuai jumlah terpilih, cetak satu faskes (semua halaman, bukan hanya pagination saat ini).
   Uji chart unit Tablet dan Vial, angka sum/ranking mengikuti satuan dan sumber. Bandingkan satu item aman dengan audit effective.
   Periksa no data untuk bulan di luar scope, data parsial, nilai NULL, saldo negatif, dan baris berflag. Gunakan network tab untuk menguji response actual, bukan hanya UI.

## Aturan business preview

Data SIPO memiliki 4.506 kandidat dan 974 kandidat berflag pada effective run #1; status NOT_APPROVED. Hasil audit struktur PASSED dan canonical membership YES **tidak** berarti dataset telah disahkan. Patch ini tidak memberikan persetujuan final dan tidak otomatis memilih permintaan positif, menggabungkan alias, menghapus ED, menjumlahkan beberapa laporan ambigu, ataupun mengisi angka NULL menjadi nol.

- Semua data berasal dari satu effective run terverifikasi. Hanya tanggal dalam satu bulan dan scope capture. Bulan 2026-11 dan 2026-12 pada run #1 parsial; tidak menyatakan bulan pelayanan tanpa field periode dari SIPO.
- Menggunakan kebijakan preview.1, kandidat harus clean, mapping master terkini valid, lineage singleton, membership stabil. Kemudian, satu kelompok Puskesmas/obat (satuan melekat pada obat_id)/bulan harus hanya punya satu kandidat. Bila ada lebih dari satu report/ED/varian/mapping berubah dalam kelompok yang sama, seluruh kuantitas kelompok ditahan. Tidak memilih first/last atau menjumlahkan stok snapshot; perlu aturan bisnis regular/susulan dan penjelasan dari SIPO.
- Identitas tanpa master valid tidak masuk rekap per Puskesmas. Untuk akun faskes, tidak mengungkap data dari mapping yang tidak lagi valid. Baris dengan minimal satu anggota mapping valid tetapi grup konflik terlihat REVIEW tanpa kuantitas. Audit admin dapat menelusuri yang belum termapping.
- Chart hanya satu satuan, nilai penggunaan dalam satu obat/satuan dapat dijumlahkan lintas Puskesmas yang valid dalam bulan terpilih. KPI agregat seluruh jenis dalam satu satuan menggambarkan volume unit, bukan ukuran klinis. Setiap grafik menunjukkan banyak baris bernilai vs jumlah baris kandidat monthly yang visible. Ranking hanya untuk nilai positif, urut desimal eksak. Sisa negatif tetap tampak pada perhatian persediaan. Total preview merupakan jumlah nilai yang diketahui; bukan estimasi untuk Puskesmas tanpa data atau baris ditahan.
- Penerimaan tetap sumber PKD/Program/JKN dari API; persediaan = stok awal + penerimaan; sisa terhitung = stok awal + penerimaan - pemakaian. Jika salah satu operand NULL, turunan NULL. Tidak mengasumsikan kuantitas ED/obat rusak/retur, tidak ada konversi unit, tidak membangun saldo antarbulan.
- Angka laporan dan agregasi menggunakan string desimal exact scale 4, tanpa bcmath dan tanpa float; float hanya untuk lebar bar visual. CSV memisahkan NULL dari nilai ditahan (blank), status NOT_APPROVED. Cetak bukan laporan resmi.
- Penggunaan dari seluruh sumber hanya jika ketiga nilai penggunaan tersedia; chart komposisi sumber memakai subset denominator sama. Permintaan dan stok optimum tidak ikut filter sumber karena payload tidak membaginya.
- Tidak mengubah rekap stok final, tidak ada migrasi atau penulisan DB. Pengembangan final perlu aturan periode SIPO, keputusan variasi/alias/batch, mapping dan approval.

## Batas verifikasi

PHP interpreter, Laravel vendor, server MySQL dan aplikasi Windows pengguna tidak tersedia di workspace pembuat. Pemeriksaan statis dan simulasi aturan dilakukan; unit test PHP, route script PowerShell, query live, Blade, tampilan, authorization HTTP dan print belum dijalankan. Lihat STATIC_CHECK_RESULT; lakukan pengujian di lokal sebelum memberi akses Dinas/faskes atau production.
