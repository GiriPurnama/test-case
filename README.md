# TestFlow UAT — Aplikasi Test Case

Aplikasi manajemen test case UAT harian berbasis **Laravel 12** dan **PostgreSQL**, lengkap dengan dashboard, import/export Excel & PDF, dan registrasi user yang hanya bisa dilakukan setelah login.

## Fitur

1. **Halaman Login** — autentikasi email/password dengan pembatasan percobaan login (rate limit).
2. **Registrasi user baru setelah login** — menu *Registrasi User* hanya dapat diakses oleh pengguna yang sudah masuk. Hanya administrator yang dapat membuat akun administrator lain.
3. **Dashboard dengan filter** — filter rentang tanggal, dokumen/proyek UAT, jenis test (Positif/Negatif), hasil, modul, dan kata kunci. Menampilkan total test case, passed, failed, blocked, belum diuji, pass rate, distribusi per modul/jenis, serta test case terbaru.
4. **Test case harian** — buat test case manual atau import dari Excel/CSV. Setiap test case memiliki tanggal uji, sehingga hasilnya langsung terlihat di dashboard. Test case yang sudah ada dapat **dicopy** sebagai dasar test case baru (form terisi otomatis dan bisa diubah sebelum disimpan).
5. **Export hasil ke Excel & PDF** — laporan **harian**, **mingguan** (Senin–Minggu), atau **bulanan**, dengan filter tambahan. File Excel berisi sheet *Hasil Test Case* dan *Ringkasan*; file PDF berisi ringkasan hasil, rekap per modul/jenis test, dan tabel detail siap cetak (A4 landscape, dengan nomor halaman).
6. **Data awal** — 73 test case contoh diambil dari `Test_Case_UAT_AI_Regulation_Search_PT_KAI.xlsx` (aplikasi AI Regulation Search PT KAI), dengan field yang sama seperti dokumen UAT aslinya.
7. **Bulk update hasil** — centang beberapa test case di daftar, lalu ubah hasil, nama tester, dan tanggal uji sekaligus.
8. **Manajemen user (admin)** — daftar user, ubah role, aktif/nonaktifkan akun, dan reset password. Admin tidak dapat menonaktifkan atau menurunkan role akunnya sendiri.
9. **Upload multi evidence** — unggah hingga 10 file sekaligus (gambar/PDF/Word/Excel, maks. 5 MB per file) dan kelola tiap file di halaman detail: pratinjau inline, unduh, dan hapus. File disimpan privat dan diakses melalui route terautentikasi.
10. **CRUD proyek/dokumen UAT** — kelola nama aplikasi, work order, referensi BRD, dan environment. Proyek yang masih memiliki test case tidak dapat dihapus.
11. **Audit trail** — riwayat perubahan test case (siapa, kapan, field apa, nilai lama → baru), termasuk perubahan massal.
12. **Grafik tren harian** — grafik stacked per tanggal uji (Passed/Failed/Blocked/Belum Diuji) mengikuti filter dashboard.
13. **Import mode perbarui (upsert)** — selain menambah test case baru, import dapat mencocokkan **Test ID** pada proyek yang sama untuk memperbarui data yang sudah ada tanpa membuat duplikat. Perubahan import tetap tercatat di audit trail.
14. **Bulk duplikasi & hapus** — centang beberapa test case lalu duplikasi ke tanggal tertentu (hasil/tester/evidence direset) atau hapus sekaligus.
15. **Profil mandiri** — setiap user dapat mengganti nama, email, dan password sendiri. User baru dan akun yang direset admin wajib mengganti password saat pertama login.
16. **Lembar pengesahan & daftar evidence di PDF** — laporan PDF dapat dilengkapi halaman tanda tangan (Disusun/Diuji/Disetujui beserta nama, jabatan, dan tanggal) serta daftar evidence pada periode laporan.
17. **Email rekap harian** — setiap hari pukul 17.00 WIB sistem mengirim rekap (total, passed, failed, blocked, belum diuji, pass rate, dan daftar test case Failed) ke seluruh administrator aktif.
18. **Pratinjau evidence inline** — setiap file gambar dan PDF evidence dapat dilihat langsung di halaman detail test case tanpa mengunduh.
19. **Manual guide otomatis** — kumpulkan screenshot dari test case yang hasilnya OK (default filter *Passed*), lalu susun menjadi manual guide dalam format **PDF** atau **PowerPoint (.pptx)**. Panduan berisi halaman sampul, daftar isi per modul, langkah pengujian, hasil yang diharapkan, catatan, dan screenshot; setiap gambar menjadi satu langkah.

## Stack

- PHP 8.2 / Laravel 12
- PostgreSQL 16
- `maatwebsite/excel` (PhpSpreadsheet) untuk import & export Excel
- `barryvdh/laravel-dompdf` untuk export laporan PDF
- `phpoffice/phppresentation` untuk membuat manual guide PowerPoint (.pptx)
- Blade + CSS kustom (tanpa build tool / CDN)

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi database di `.env`:

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=testcase_db
DB_USERNAME=postgres
DB_PASSWORD=postgres
```

Buat database lalu jalankan migrasi dan seeder:

```bash
createdb -U postgres testcase_db
php artisan migrate:fresh --seed
```

Jalankan aplikasi:

```bash
php artisan serve
```

Buka `http://127.0.0.1:8000`.

## Akun Demo

| Role | Email | Password |
| --- | --- | --- |
| Administrator | `admin@testcase.test` | `password` |
| Tester | `tester@testcase.test` | `password` |

## Alur Penggunaan

1. Login menggunakan akun demo.
2. Lihat ringkasan di **Dashboard**, gunakan filter tanggal/jenis/hasil/modul sesuai kebutuhan.
3. Tambahkan test case lewat **Test Case → Test Case Baru**, atau unggah file Excel/CSV lewat **Import Test Case** (template tersedia di halaman import).
4. Perbarui hasil eksekusi (Passed/Failed/Blocked/Belum Diuji), tester, tanggal uji, dan evidence pada halaman detail test case. Untuk banyak test case sekaligus, centang baris di daftar lalu gunakan toolbar **bulk update**.
5. Buka halaman detail test case untuk mengunggah beberapa file evidence sekaligus; setiap file dapat dipratinjau, diunduh, atau dihapus. Setiap perubahan tercatat di **Riwayat Perubahan**.
6. Gunakan **Profil Saya** untuk mengganti nama, email, atau password sendiri.
7. Kelola dokumen UAT di menu **Proyek UAT** dan akun tim di **Manajemen User** (khusus administrator) atau **Registrasi User**.
8. Buka **Export Hasil** untuk mengunduh laporan harian, mingguan, atau bulanan dalam format Excel atau PDF; centang lembar pengesahan/daftar evidence bila diperlukan.
9. Pantau tren hasil harian pada grafik di dashboard.
10. Buka **Manual Guide**, pilih test case ber-screenshot (default hasil *Passed*), tentukan judul dan format **PDF/PPTX**, lalu unduh panduan siap pakai.

## Struktur Data

- `users` — akun pengguna, role (`admin`/`tester`), status aktif, dan flag `must_change_password`.
- `test_projects` — dokumen/proyek UAT: aplikasi, work order, referensi BRD, environment.
- `test_cases` — seluruh field test case: modul, kode fitur, fungsi, Test ID, referensi, jenis test, script, procedure, expected result, result, actual result, tester, tanggal uji, evidence.
- `test_case_evidence` — file evidence per test case (path, nama asli, mime, ukuran, pengunggah). File tunggal dari versi sebelumnya dimigrasikan otomatis ke tabel ini.

## Pengujian

Import test case menggunakan parser tersendiri (`app/Imports/TestCaseSpreadsheetParser.php`) yang mendeteksi baris header secara otomatis, sehingga file UAT dengan baris judul/metadata di atas tabel tetap dapat diimpor.

Automated test (PHPUnit, database SQLite in-memory):

```bash
php artisan test
```

Mencakup login & hak akses registrasi, manajemen user, import CSV/Excel (termasuk mode upsert), export harian, copy test case, bulk update/duplikasi/hapus + audit, upload multi-evidence (pratinjau/unduh/hapus per file), profil mandiri, PDF dengan pengesahan/evidence, email rekap harian, manual guide PDF/PPTX dari screenshot, dan perhitungan periode harian/mingguan/bulanan.

## Penjadwalan Email Rekap

Rekap harian dijadwalkan melalui `routes/console.php` (setiap hari pukul 17.00, zona waktu `Asia/Jakarta`). Agar berjalan otomatis di server, tambahkan cron Laravel scheduler:

```cron
* * * * * cd /path/ke/proyek && php artisan schedule:run >> /dev/null 2>&1
```

Kirim manual untuk tanggal tertentu:

```bash
php artisan uat:daily-recap 2026-12-09
```

Konfigurasi SMTP melalui variabel `MAIL_*` di `.env` (default `MAIL_MAILER=log`, sehingga email tercatat di `storage/logs/laravel.log`).
