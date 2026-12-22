# NewDWH LPLPO Bekasi v1.0.3.3 — Sidebar & tampilan ringkas

Patch incremental untuk v1.0.3.2-preview. Hanya Blade dan script instalasi sidebar.
Tidak mengubah controller, service, middleware, route, database, import, approval, maupun perhitungan.

## Instalasi pada Windows

1. Backup/commit aplikasi terlebih dahulu. Extract paket ke root `D:\www\newdwh`.
   File resources dalam paket mengganti 4 view versi sebelumnya.
2. Dari root aplikasi, jalankan dry run untuk mencari sidebar sebenarnya:
   
   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File .\install-bekasi-sidebar.ps1
   ```

   Script default tidak menulis file sidebar. Pastikan hasil menampilkan tepat satu
   sidebar yang dipakai layout serta area menu lama yang memang ingin dibersihkan.
   Jika ada menu custom lain yang perlu dipertahankan, lakukan perbaikan manual.

3. Jika hasil sesuai, terapkan:

   ```powershell
   powershell -NoProfile -ExecutionPolicy Bypass -File .\install-bekasi-sidebar.ps1 -Apply
   ```

   Script mengganti **seluruh area menu** di antara dua HR dengan satu include.
   Bagian judul dan logout asli dipertahankan. Backup file asli disimpan di
   `storage/app/bekasi-ui-backups/<tanggal>/sidebar-bekasi.blade.php.bak`.
   Tidak mengubah file sidebar modul lain.

   Jika ditemukan lebih dari satu sidebar gunakan -SidebarPath dengan path yang
   telah diperiksa sebagai sidebar aktif. Jika struktur berbeda dari referensi,
   script berhenti tanpa menulis. Jangan paksa mengganti file lain.

   Cara manual: cari sidebar aktif dengan
   `Get-ChildItem resources\views -Recurse -Filter sidebar-bekasi.blade.php`.
   Ganti bagian navigasi lama (Data dari Sipo, Rekap, monitoring, dashboard/audit
   dan include sebelumnya) menjadi tepat satu:

   ```blade
   @include('newlplpo.bekasi.dashboard.sidebar-menu')
   ```

   Jangan append ke menu lama. Pertahankan judul, logout dan pembungkus layout
   yang sudah dipakai. File docs/sidebar-bekasi.example.blade.php adalah contoh,
   bukan file tambahan yang harus dimuat.

4. `php artisan view:clear` lalu refresh Ctrl+F5. Tidak perlu migrate atau Composer.
   CSS/JS tidak berubah dari v1.0.3.2.

## Perubahan

- Administrator (groupid 1): Dashboard LPLPO, Rekap Bulanan LPLPO, Data dari SIPO,
  Monitoring & Audit (semua menu audit sebelumnya jika route tersedia).
- Dinas (2), Faskes (3), Farmasi (5): Dashboard LPLPO dan Rekap Bulanan LPLPO.
  Tidak ada menu Data dari SIPO maupun Monitoring & Audit.
- Group lain: tidak ada menu modul ini. Scope dan wilayah aktual ditentukan
  policy server versi sebelumnya, bukan sidebar.
- Dashboard dan rekap layar: hilangkan banner kuning PREVIEW / NOT APPROVED.
  Label teknis preview di ringkasan/chart dan tabel layar diganti padanan yang
  lebih sederhana. Filter status tetap menggunakan nilai internal PREVIEW/REVIEW.
  Tampilkan cakupan tanggal (termasuk bulan parsial) dan jumlah data yang dapat
  dihitung sebagai informasi kecil, tidak sebagai alert. Baris belum valid tetap
  tidak dihitung dan ditampilkan "Perlu verifikasi"; tanda — bukan nol.
  Pesan kesalahan atau keadaan tidak ada data tetap ditampilkan.
- Cetak dan ekspor tidak diubah: status/provenance tetap ada agar dokumen
  yang dibagikan tidak dianggap laporan resmi yang sudah disahkan.
  Status pada halaman audit dan database tidak berubah.

## Tes lokal

1. Login group 1: Dashboard, Rekap, Data dari SIPO dan grup audit masing-masing
   satu kali. Test logout. Buka dashboard, rekap, filter, Excel, CSV, cetak.
2. Login group 2 dengan penugasan kota 3275, serta group 3 dan 5 dengan kodeFaskes
   valid: hanya Dashboard dan Rekap, logout. Faskes tetap terkunci ke penugasan akun.
3. Dari akun group 3/5 coba akses langsung /newlplpo/bekasi dan
   /newlplpo/bekasi/data; harus 403 jika middleware BekasiReportingLegacyAdmin
   versi 1.0.3.1 telah terpasang, bukan sekadar menu hilang. Group 2 juga 403.
   Periksa `php artisan route:list --path=newlplpo/bekasi -v` untuk memastikan
   raw/audit menggunakan middleware admin versi terdahulu. Jika guard kurang,
   jangan berikan akses sebelum mengikuti patch route 1.0.3.1.
4. Dashboard dan rekap tidak memiliki banner kuning. Periksa angka dan
   kolom/halaman sesuai versi sebelumnya untuk filter sama; data review masih
   tertahan. Uji pilihan sumber dan freeze header yang sudah ada. Print tetap
   menunjukkan bahwa status bukan laporan final.
5. Jika sidebar tidak berubah/masih ganda, pastikan layout memanggil file yang
   diperbarui dan hanya satu partial. Cari include atau menu lama lain pada
   parent layout.

## Batas pengujian

Paket berbasis sumber sidebar yang sebelumnya dikirim pengguna dan patch v1.0.3.2.
Tidak memiliki source layout master maupun file sidebar terakhir di mesin Windows.
Pemeriksaan statis dilakukan; PowerShell/PHP/Laravel/browser aktual belum
dijalankan di workspace pembuatan. Simpan backup dan uji menggunakan akun asli.
