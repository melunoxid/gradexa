<p align="center">
  <a href="https://gradexa.my.id">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset=".github/assets/logo-dark.svg">
      <img alt="Gradexa" src="app/assets/photo/logo.png" height="144">
    </picture>
  </a>
</p>

# Gradexa™

**Sistem Manajemen Pengumuman Kelulusan Sekolah**

Gradexa™ adalah aplikasi web untuk membantu sekolah dalam mengelola dan memublikasikan pengumuman hasil kelulusan siswa secara mudah, terstruktur, dan efisien.

Dibangun menggunakan PHP dan MySQL, Gradexa menyediakan berbagai fitur untuk membantu administrator dan guru dalam mengelola data serta menyampaikan informasi kelulusan kepada siswa melalui satu platform terpusat.

Gradexa hadir untuk menjadikan proses pengumuman kelulusan sekolah lebih sederhana, terorganisasi, dan mudah diakses.

## Fitur Utama

- **Pengumuman Kelulusan** — mengelola dan memublikasikan hasil kelulusan siswa melalui satu platform.
- **Manajemen Data Siswa** — mengelola informasi siswa yang berkaitan dengan pengumuman kelulusan.
- **Dasbor Administrator** — mengelola pengaturan aplikasi dan data pengumuman kelulusan.
- **Akses Guru** — menyediakan hak akses khusus bagi guru.
- **Identitas Sekolah** — menyesuaikan informasi dan identitas sekolah.
- **Manajemen Basis Data** — menyimpan dan mengelola data aplikasi menggunakan MySQL atau MariaDB.
- **Antarmuka Sederhana** — dirancang agar mudah digunakan oleh administrator maupun guru.

## Teknologi yang Digunakan

Gradexa dikembangkan menggunakan teknologi berikut:

- **PHP** — sebagai bahasa pemrograman sisi server.
- **MySQL / MariaDB** — sebagai sistem manajemen basis data.
- **HTML, CSS, dan JavaScript** — untuk membangun antarmuka aplikasi.

## Dokumentasi

Panduan penggunaan, instalasi, konfigurasi, dan informasi lainnya tersedia melalui situs dokumentasi resmi Gradexa.

- [Dokumentasi Gradexa](https://docs.gradexa.web.id)
- [Situs Resmi Gradexa](https://gradexa.web.id)

## Memulai

Untuk menggunakan Gradexa, siapkan server web yang mendukung PHP serta MySQL atau MariaDB.

Petunjuk instalasi, persyaratan sistem, dan konfigurasi aplikasi akan tersedia melalui dokumentasi resmi Gradexa.

Command Install Gradexa Resmi (Ubuntu/Debian Server)
```bash
curl -fsSL https://raw.githubusercontent.com/melunoxid/gradexa/refs/heads/main/install/installer.sh -o installer.sh && chmod +x installer.sh && bash ./installer.sh
```

| Komponen | Minimum |
|---|---|
| CPU | 1 vCPU |
| RAM | 1 GB |
| Penyimpanan | 20 GB SSD |
| Sistem operasi | Ubuntu Server 24.04 LTS |
| Web server | Nginx |
| PHP | PHP-FPM |
| Database | MariaDB |

### Spesifikasi rekomendasi

| Komponen | Rekomendasi |
|---|---|
| CPU | 2 vCPU |
| RAM | 2 GB |
| Penyimpanan | 30 GB SSD |

Untuk penggunaan dengan trafik lebih tinggi, disarankan menggunakan 4 vCPU, RAM 4 GB, dan penyimpanan SSD 50 GB atau lebih.

> Catatan: Kebutuhan sumber daya bergantung pada jumlah pengguna, trafik, dan ukuran database.

### Sistem Operasi

- Ubuntu Server 24.04 LTS — didukung oleh installer saat ini.
- Debian 12 — dukungan installer direncanakan.
- Debian 13 — dukungan installer direncanakan.

## Keamanan

Gradexa dikembangkan dengan memperhatikan aspek keamanan aplikasi. Meskipun demikian, administrator tetap bertanggung jawab untuk memastikan konfigurasi server dilakukan dengan benar, menjaga kerahasiaan kredensial basis data, serta melakukan pencadangan data secara berkala.

**Penting:** Gunakan lingkungan hosting yang aman dan hindari menyimpan informasi sensitif tanpa perlindungan yang memadai.

## Kontribusi

Kami terbuka terhadap saran, masukan, dan laporan masalah untuk membantu pengembangan Gradexa.

Jika menemukan kesalahan atau memiliki ide untuk meningkatkan Gradexa, silakan sampaikan melalui repositori GitHub proyek ini.

## Lisensi

Informasi mengenai lisensi Gradexa™ tersedia dalam berkas lisensi yang disertakan pada repositori proyek.

---

**Gradexa™**

*Mempermudah Pengumuman Kelulusan Sekolah.*
