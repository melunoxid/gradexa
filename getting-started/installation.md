# Instalasi Gradexa

Halaman ini akan menjadi panduan instalasi resmi Gradexa.

## Sebelum memulai

1. Periksa [persyaratan sistem](requirements.md).
2. Siapkan database khusus untuk Gradexa.
3. Siapkan web server dan domain/subdomain.
4. Unduh paket Gradexa dari sumber rilis resminya.

## Panduan instalasi untuk Server Mandiri

Command Install Gradexa Resmi (Ubuntu)
```bash
curl -fsSL https://raw.githubusercontent.com/melunoxid/gradexa/refs/heads/main/install/installer.sh -o installer.sh && chmod +x installer.sh && bash ./installer.sh
```

Command Uninstall Gradexa Resmi (Ubuntu)
```bash
curl -fsSL https://raw.githubusercontent.com/melunoxid/gradexa/refs/heads/main/install/uninstall.sh -o uninstall.sh && chmod +x uninstall.sh && bash ./uninstall.sh
```

## Panduan instalasi untuk Hosting

# Instalasi Gradexa – Versi Hosting (Siap Pakai)

Panduan ini menjelaskan cara memasang Gradexa pada layanan web hosting menggunakan paket ZIP siap pakai.

Pengguna tidak perlu memasang web server secara manual. Cukup mengunggah ZIP, mengekstrak file, membuat database, mengimpor SQL, menghubungkan aplikasi ke database, dan membuat akun administrator.

## 1. Persyaratan Hosting

Sebelum memulai, pastikan hosting kamu menyediakan:

- PHP dengan versi yang didukung Gradexa.
- MySQL atau MariaDB.
- PHP extensions yang dibutuhkan Gradexa.
- cPanel atau File Manager.
- phpMyAdmin.
- Akses untuk membuat database dan database user.

## 2. Download Gradexa

1. Buka halaman [Download resmi Gradexa.](https://github.com/melunoxid/gradexa/releases)
2. Cari versi yang terbaru.
3. Klik Nama ZIP. (Jangan yang "Source Code (zip)")
4. Simpan file ZIP di komputer.

Pastikan kamu mengunduh paket resmi Gradexa dan bukan source code repository.

## 3. Upload ZIP ke Hosting

1. Login ke cPanel hosting anda.
2. Buka **File Manager**.
3. Masuk ke direktori website.

Contoh:
- `public_html/` untuk domain utama.
- `public_html/gradexa/` untuk subdirektori.

4. Klik **Upload**.
5. Pilih ZIP Gradexa.
6. Tunggu sampai upload selesai.

## 4. Ekstrak ZIP

1. Kembali ke File Manager.
2. Cari ZIP Gradexa.
3. Klik kanan file tersebut.
4. Pilih **Extract**.
5. Tentukan direktori tujuan.
6. Tunggu hingga proses ekstraksi selesai.

Pastikan file utama Gradexa berada di document root website.

Contoh struktur:

```text
public_html/
├── index.php
├── admin/
├── assets/
├── .env
└── file-aplikasi-lainnya
```

Struktur aktual mengikuti paket Gradexa yang kamu unduh.

## 5. Membuat Database

Gradexa membutuhkan database MySQL/MariaDB.

### 5.1 Membuat database

1. Buka cPanel.
2. Pilih **MySQL Database Wizard** atau **MySQL Databases**.
3. Masukkan nama database.
4. Klik **Create Database**.

Contoh:

```text
akunhosting_gradexa
```

Perhatikan bahwa cPanel biasanya menambahkan prefix username hosting secara otomatis.

### 5.2 Membuat database user

1. Buat username database.
2. Buat password yang kuat.
3. Simpan informasi database tersebut.

Contoh:

```text
Database : akunhosting_gradexa
Username : akunhosting_admin
Password : PASSWORD_DATABASE_KAMU
```

### 5.3 Menghubungkan user ke database

1. Pilih database yang telah dibuat.
2. Tambahkan database user.
3. Berikan hak akses yang diperlukan Gradexa.
4. Simpan perubahan.

## 6. Import Database Gradexa

Paket Gradexa menyediakan dua file SQL:

- `schema.sql` — membuat struktur tabel database.
- `seed.sql` — memasukkan konfigurasi awal Gradexa.

### 6.1 Import schema.sql

1. Buka phpMyAdmin.
2. Pilih database Gradexa.
3. Buka tab **Import**.
4. Pilih file `schema.sql`.
5. Klik **Import** atau **Go**.
6. Tunggu sampai proses selesai.

File ini akan membuat tabel seperti:

- `admin_users`
- `admin_activity_logs`
- `graduation_periods`
- `students`
- `student_enrollments`
- `graduation_results`
- `settings`

### 6.2 Import seed.sql

Setelah `schema.sql` berhasil diimpor:

1. Tetap pilih database Gradexa.
2. Buka tab **Import**.
3. Pilih file `seed.sql`.
4. Klik **Import** atau **Go**.
5. Tunggu sampai proses selesai.

File ini mengisi konfigurasi awal, termasuk:

- Nama sekolah.
- Website sekolah.
- Background halaman.
- Gambar sekolah.
- Pengaturan reCAPTCHA.
- Mode maintenance.
- Judul pengumuman.
- Pesan pengumuman.
- Periode aktif.
- Status pengumuman.

**Penting:** `seed.sql` tidak membuat akun administrator. Akun administrator dibuat secara terpisah pada tahap berikutnya.

## 7. Konfigurasi Database Gradexa

Setelah database berhasil diimpor, buka File Manager dan cari file `.env` Gradexa.

Sesuaikan konfigurasi database:

```env
DB_HOST=localhost
DB_NAME=akunhosting_gradexa
DB_USER=akunhosting_admin
DB_PASS=PASSWORD_DATABASE_KAMU
```

Ganti seluruh nilai contoh dengan informasi database milikmu.

Perhatian:

- `DB_HOST` mengikuti hostname database dari penyedia hosting.
- `DB_NAME` harus sesuai nama database lengkap.
- `DB_USER` harus sesuai username database lengkap.
- `DB_PASS` harus sesuai password database.

Simpan perubahan.

Pastikan file `.env` tidak dapat diakses secara langsung melalui browser.

## 8. Membuat Akun Administrator

Setelah database berhasil dihubungkan, buat akun administrator untuk mengelola Gradexa.

Tabel `admin_users` digunakan untuk menyimpan akun pengguna dengan dua jenis role:

- `admin` — administrator.
- `guru` — pengguna dengan role guru.

### 8.1 Membuat password hash

Gradexa harus menyimpan password dalam bentuk hash, bukan teks biasa.

Jika memiliki akses PHP CLI, jalankan:

```bash
php -r "echo password_hash('PASSWORD_KAMU', PASSWORD_DEFAULT), PHP_EOL;"
```

Ganti `PASSWORD_KAMU` dengan password yang ingin digunakan.

Salin hasil hash yang muncul.

### 8.2 Memasukkan akun administrator

1. Buka phpMyAdmin.
2. Pilih database Gradexa.
3. Buka tab **SQL**.
4. Jalankan query berikut:

```sql
INSERT INTO admin_users
    (username, password, nama, role, is_active)
VALUES
    (
        'admin',
        'TEMPEL_HASH_PASSWORD_DI_SINI',
        'Administrator',
        'admin',
        1
    );
```

Ganti `TEMPEL_HASH_PASSWORD_DI_SINI` dengan password hash yang sudah dibuat.

Kamu juga dapat mengganti username dan nama administrator sesuai kebutuhan.

**Penting:**
- Jangan memasukkan password dalam bentuk teks biasa.
- Gunakan password yang kuat dan unik.
- Jangan membagikan password administrator kepada orang lain.
- Pastikan kode login Gradexa menggunakan `password_verify()` untuk memverifikasi password.

## 9. Mengakses Gradexa

Jika seluruh konfigurasi sudah selesai:

1. Buka browser.
2. Masukkan alamat domain Gradexa.

Contoh:

```text
https://domainkamu.com/
```

Untuk halaman administrator, buka:

```text
https://domainkamu.com/admin/
```

Masukkan username dan password administrator yang telah dibuat.

Jika berhasil, kamu akan diarahkan ke halaman administrator Gradexa.

## 10. Troubleshooting

### Error koneksi database

Periksa kembali:
- Nama database.
- Username database.
- Password database.
- Host database.
- Hak akses user database.

### HTTP 500 Internal Server Error

Kemungkinan penyebab:
- Versi PHP tidak sesuai.
- PHP extension belum tersedia.
- Kesalahan konfigurasi.
- File aplikasi tidak lengkap.

Periksa error log hosting.

### Error saat import SQL

Pastikan:
- Database yang dipilih benar.
- `schema.sql` diimpor sebelum `seed.sql`.
- File SQL sesuai dengan versi Gradexa.
- Database memiliki kapasitas yang cukup.

### Tidak bisa login administrator

Periksa:
- Username dan password.
- Apakah akun sudah masuk ke tabel `admin_users`.
- Apakah `is_active` bernilai `1`.
- Apakah password disimpan menggunakan hash yang sesuai.
- Apakah proses login menggunakan `password_verify()`.

## 11. Instalasi Selesai!

Selamat! Gradexa Hosting Edition telah berhasil dipasang.

Kamu dapat mulai melakukan konfigurasi sekolah, mengelola data siswa, mengatur periode kelulusan, dan menggunakan fitur administrasi Gradexa.

---

**Gradexa Documentation**

Dokumentasi resmi instalasi dan penggunaan Gradexa.

*Catatan: Tutorial ini mengikuti struktur database `schema.sql` dan konfigurasi awal `seed.sql`. Detail direktori dan konfigurasi teknis dapat berubah mengikuti versi paket Gradexa.*

