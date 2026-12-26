# Persyaratan Sistem

Halaman ini akan menjelaskan kebutuhan server dan perangkat lunak untuk menjalankan Gradexa.

## Sebelum instalasi

Pastikan lingkungan server sudah disiapkan sesuai persyaratan pada dokumentasi versi Gradexa yang digunakan.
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

> **Status:** Detail versi PHP, database, ekstensi, dan web server perlu dikonfirmasi dari source code Gradexa sebelum dipublikasikan.
