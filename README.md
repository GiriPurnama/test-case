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
20. **Narasi AI MiniMax M3 (opsional)** — manual guide dapat memakai narasi langkah standar atau dibuat ulang oleh model **MiniMax-M3**. Cukup isi `MINIMAX_API_KEY` di `.env`; tanpa key, opsi AI otomatis ditandai belum siap.
21. **Editor langkah manual guide** — atur urutan screenshot dan tulis caption/judul langkah. Urutan dan caption dipakai pada slide PPTX serta daftar langkah PDF.
22. **Unduh semua evidence (ZIP)** — satu klik di halaman detail test case untuk mengunduh seluruh file evidence dalam arsip ZIP, dengan nama file yang aman terhadap duplikasi.
23. **Backup terjadwal** — command `uat:backup` membuat ZIP berisi dump PostgreSQL dan seluruh file evidence, dijadwalkan setiap hari pukul 02.30, dengan retensi otomatis (default 14 hari).
24. **Docker & CI** — `Dockerfile` multi-stage, `docker-compose.yml` (app + nginx + PostgreSQL), serta workflow GitHub Actions yang menjalankan seluruh test pada setiap push/pull request.
25. **2FA & riwayat login** — autentikasi dua faktor berbasis TOTP (Google Authenticator/Authy) dapat diaktifkan sendiri dari halaman profil; administrator dapat memantau seluruh percobaan login berhasil/gagal beserta IP dan user agent.
26. **Pengaturan laporan per proyek** — warna sampul, logo, dan nama/jabatan penanda tangan (Disusun/Diuji/Disetujui) disimpan per proyek dan otomatis dipakai pada PDF laporan serta manual guide (nilai masih dapat ditimpa saat export).
27. **Pratinjau import (dry-run)** — sebelum menyimpan, import menampilkan klasifikasi tiap baris: **Baru**, **Diperbarui** (mode upsert berdasarkan Test ID), atau **Tidak berubah**, beserta jumlah baris yang dilewati.
28. **Riwayat eksekusi (test run)** — setiap perubahan status/tanggal/catatan dicatat sebagai *run* bernomor (attempt). Halaman detail menampilkan panel **Riwayat Eksekusi** beserta form **Catat Uji Ulang**, sehingga jejak retest tidak hilang.
29. **Langkah eksekusi terstruktur** — tiap test case dapat memiliki checklist langkah (urutan, langkah, hasil yang diharapkan, status, catatan) yang dikelola di halaman **Langkah Eksekusi**. Checklist ikut ditampilkan pada manual guide PDF.
30. **Modul Temuan (defect)** — temuan hasil pengujian dicatat terpisah dengan severity, PIC, target penyelesaian, dan status (Terbuka/Proses/Selesai/Ditutup), tertaut ke test case. Dashboard menampilkan jumlah temuan terbuka, yang melewati target, dan temua tertua.
31. **Traceability requirement** — requirement (kode, judul, sumber) dapat ditautkan ke test case. Halaman **Requirement** menampilkan matriks coverage: berapa requirement yang sudah punya test case dan mana yang belum teruji.
32. **Ronde UAT (test cycle)** — test case dikelompokkan per ronde pengujian (aktif/draft/ditutup) dengan progres, jumlah passed/failed, dan tombol memasukkan test case terpilih ke ronde.
33. **Penugasan tester** — test case dapat ditugaskan ke pengguna aktif (bukan teks bebas). Tester menerima email penugasan, dan dashboard menampilkan beban kerja per tester.
34. **Filter tersimpan & tag** — kombinasi filter dapat disimpan sebagai nama (per pengguna) dan ditautkan langsung; test case dapat diberi tag (mis. `regression`) dan difilter berdasarkan tag.
35. **Persetujuan modul** — status persetujuan tiap modul (Menunggu/Disetujui/Ditolak) beserta nama & jabatan penyetuju, dan tampil sebagai tabel tersendiri pada laporan PDF.
36. **Dashboard lanjutan** — widget temuan terbuka (severity & umur), beban kerja per tester, progres ronde aktif, serta cache statistik (default 5 menit) agar halaman tetap cepat.
37. **Kartu test case siap cetak** — halaman cetak per test case berisi skenario, checklist langkah, kolom tanda tangan tester/reviewer/approver.
38. **Periode export "Semua Periode"** — laporan Excel/PDF dapat mencakup seluruh data tanpa batas tanggal; tombol **Pratinjau Data** menampilkan tabel data yang akan diekspor dan **Pratinjau PDF** membuka PDF di tab baru.
39. **Laporan terjadwal** — command `uat:weekly-report` menyusun laporan Excel mingguan, menyimpannya di `storage/app/reports`, dan mengirimkannya ke administrator (dijadwalkan tiap Senin pagi).
40. **REST API** — endpoint `/api/test-cases` (list, detail, create, update hasil) dilindungi token `UAT_API_TOKEN` pada header `X-Api-Token`.
41. **Webhook** — bila `UAT_WEBHOOK_URL` diisi, setiap perubahan test case mengirim payload JSON ke URL tersebut (dikirim lewat queue).
42. **E2E test (Playwright)** — spesifikasi end-to-end untuk login, urutan daftar, select all, quick update detail, dan pembuatan temuan (`npm run test:e2e`).

## Stack

- PHP 8.2 / Laravel 12
- PostgreSQL 16
- `maatwebsite/excel` (PhpSpreadsheet) untuk import & export Excel
- `barryvdh/laravel-dompdf` untuk export laporan PDF
- `phpoffice/phppresentation` untuk membuat manual guide PowerPoint (.pptx)
- `pragmarx/google2fa` untuk autentikasi dua faktor (TOTP)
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

### Konfigurasi opsional

Narasi AI manual guide (MiniMax-M3):

```env
MINIMAX_API_KEY=isi-key-anda
MINIMAX_BASE_URL=https://api.minimax.io/v1
MINIMAX_MODEL=MiniMax-M3
```

Backup database + evidence:

```env
# BACKUP_PATH=/path/alternatif/backup
BACKUP_RETENTION_DAYS=14
BACKUP_PG_DUMP=pg_dump
```

Integrasi eksternal (REST API & webhook):

```env
# Token untuk /api/test-cases (header X-Api-Token). Kosongkan untuk menonaktifkan API.
UAT_API_TOKEN=
# URL webhook tujuan notifikasi perubahan test case
UAT_WEBHOOK_URL=
# Cache statistik dashboard (menit)
UAT_DASHBOARD_CACHE_MINUTES=5
```

## REST API

```bash
curl -H "X-Api-Token: token-anda" http://127.0.0.1:8000/api/test-cases
curl -H "X-Api-Token: token-anda" -X PATCH \
     -H "Content-Type: application/json" \
     -d '{"result":"Passed","test_date":"2026-12-09"}' \
     http://127.0.0.1:8000/api/test-cases/1
```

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
10. Buka **Manual Guide**, pilih test case ber-screenshot (default hasil *Passed*), tentukan judul, format **PDF/PPTX**, dan pilihan narasi **Standar/AI MiniMax**, lalu unduh panduan siap pakai. Atur urutan dan caption screenshot lewat tombol **Atur Langkah Guide** pada detail test case.
11. Gunakan **Pratinjau Dulu** saat import untuk memeriksa baris baru/diperbarui sebelum menyimpan.
12. Aktifkan **2FA** dari **Profil Saya**; administrator dapat melihat **Riwayat Login** (berhasil/gagal, IP, user agent) di menu admin.
13. Atur warna sampul, logo, dan penanda tangan per proyek di **Proyek UAT**; nilai tersebut menjadi default laporan PDF dan manual guide.

## Struktur Data

- `users` — akun pengguna, role (`admin`/`tester`), status aktif, flag `must_change_password`, dan secret 2FA terenkripsi.
- `login_histories` — percobaan login (email, status, alasan, IP, user agent, waktu).
- `test_projects` — dokumen/proyek UAT: aplikasi, work order, referensi BRD, environment, serta warna sampul, logo, dan data penanda tangan laporan.
- `test_cases` — seluruh field test case: modul, kode fitur, fungsi, Test ID, referensi, jenis test, script, procedure, expected result, result, actual result, tester (relasi user), tanggal uji, evidence.
- `test_case_evidence` — file evidence per test case (path, nama asli, mime, ukuran, pengunggah, urutan & caption manual guide). File tunggal dari versi sebelumnya dimigrasikan otomatis ke tabel ini.
- `test_case_runs` — riwayat eksekusi per test case (attempt, hasil, tanggal, tester, catatan aktual).
- `test_case_steps` — checklist langkah eksekusi per test case (urutan, langkah, expected, status, catatan).
- `uat_findings` — temuan hasil pengujian (judul, severity, status, PIC, target, tertaut ke test case).
- `requirements` + `requirement_test_case` — requirement dan keterlacakannya terhadap test case.
- `uat_cycles` + `cycle_test_case` — ronde UAT dan test case di dalamnya.
- `tags` + `test_case_tag` — label test case.
- `saved_filters` — filter tersimpan per pengguna.
- `module_approvals` — status persetujuan per modul/proyek.

## Pengujian

Import test case menggunakan parser tersendiri (`app/Imports/TestCaseSpreadsheetParser.php`) yang mendeteksi baris header secara otomatis, sehingga file UAT dengan baris judul/metadata di atas tabel tetap dapat diimpor.

Automated test (PHPUnit, database SQLite in-memory):

```bash
php artisan test
```

Mencakup login & hak akses registrasi, manajemen user, import CSV/Excel (termasuk mode upsert dan pratinjau dry-run), export harian, copy test case, bulk update/duplikasi/hapus + audit, upload multi-evidence (pratinjau/unduh/hapus per file, ZIP), profil mandiri, 2FA & riwayat login, pengaturan laporan per proyek, backup, PDF dengan pengesahan/evidence, email rekap harian, manual guide PDF/PPTX (termasuk narasi AI dengan HTTP fake dan editor langkah), dan perhitungan periode harian/mingguan/bulanan.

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

## Backup

Backup dijadwalkan setiap hari pukul 02.30 melalui `routes/console.php` (butuh cron scheduler yang sama seperti email rekap). Arsip ZIP berisi `database.sql` (via `pg_dump`) dan folder `evidence/`, disimpan di `BACKUP_PATH` (default `storage/app/backups`) dan dipangkas otomatis setelah `BACKUP_RETENTION_DAYS` hari.

```bash
php artisan uat:backup
php artisan uat:backup --skip-database   # hanya file evidence
php artisan uat:backup --skip-files      # hanya dump database
```

## 2FA

Buka **Profil Saya → Autentikasi Dua Faktor**, klik **Aktifkan 2FA**, masukkan kode rahasia ke aplikasi authenticator, lalu verifikasi kode 6 digit. Saat login, sistem meminta kode tersebut sebelum memberi akses. Nonaktifkan 2FA dengan mengonfirmasi password.

## Docker & CI

```bash
docker compose up --build
```

Aplikasi tersedia di `http://localhost:8080`. Compose menjalankan tiga layanan: `app` (PHP-FPM), `web` (nginx), dan `db` (PostgreSQL 16). Isi `APP_KEY` dan variabel `DB_*` pada `.env` sebelum menjalankan; migrasi dijalankan otomatis oleh entrypoint (matikan dengan `RUN_MIGRATIONS=false`).

Workflow `.github/workflows/ci.yml` menjalankan `composer validate`, instalasi dependensi, dan `php artisan test` (SQLite in-memory) pada setiap push/pull request.

## E2E Test (Playwright)

```bash
npm install
npm run test:e2e:install   # unduh browser Chromium
npm run test:e2e
```

Playwright menjalankan server `php artisan serve` secara otomatis. Akun login default mengikuti seeder (`admin@testcase.test` / `password`) dan dapat dioverride lewat `E2E_EMAIL`, `E2E_PASSWORD`, atau `E2E_BASE_URL` (untuk memakai server yang sudah berjalan).
