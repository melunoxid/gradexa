# Menyiapkan Gradexa Docs

Template ini mempertahankan fondasi dari `index.html` Docsify v5 Core Theme yang diberikan, lalu menambahkan konfigurasi dan branding Gradexa.

## Menjalankan secara lokal

Docsify memuat halaman melalui HTTP. Jalankan server lokal dari folder ini, misalnya:

```bash
python -m http.server 3000
```

Lalu buka `http://localhost:3000`.

## Publikasi GitHub Pages

1. Buat/pilih branch `docs`.
2. Letakkan seluruh isi folder template ini di root branch `docs`.
3. Buka repository → Settings → Pages.
4. Pilih **Deploy from a branch**.
5. Pilih branch `docs` dan folder `/(root)`.
6. Simpan.

Tidak ada proses build. GitHub Pages menyajikan `index.html` dan file statis secara langsung.

## Sebelum publikasi

- Ganti atau konfirmasi URL repository di `index.html` dan `_navbar.md` jika berbeda.
- Tambahkan logo Gradexa ke `assets/images/`, lalu atur `logo` jika nanti menggunakan konfigurasi logo.
- Verifikasi semua petunjuk instalasi berdasarkan source code Gradexa.
- Jangan publikasikan secret, password, API key, atau data pengguna.
