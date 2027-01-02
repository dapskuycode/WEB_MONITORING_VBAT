# Kit unggah untuk uji manual

Berkas di folder ini dipakai mengisi semua kolom unggah di panel admin, panel sponsor, dan aplikasi. Teks yang ditempel ada di [data-isian.md](../data-isian.md), urutan uji di [panduan-uji-manual.md](../panduan-uji-manual.md).

- `valid/`: harus **diterima**.
- `tidak-valid/`: harus **ditolak** dengan pesan (kecuali `pdf-sah-9mb.pdf`, lihat catatan).
- Berkas besar tidak disimpan di git. Buat dulu:

```powershell
cd D:\Projects\VBAT-PONSEL\VBAT-WEBSITE\docs\testing\kit\tidak-valid
powershell -ExecutionPolicy Bypass -File buat-berkas-besar.ps1
```

- Untuk uji di HP, salin berkas jawaban tugas dan foto profil ke folder Download HP (`adb push valid/jawaban-tugas.pdf /sdcard/Download/`).

## Batas per kolom unggah (dari kode)

| Kolom unggah | Halaman | Jenis diterima | Ukuran maksimal |
|---|---|---|---|
| Sampul kelas | `/admin/classes/{id}`, `/admin/content` | JPG, PNG, WEBP | 4 MB |
| PDF materi | `/admin/content`, `/admin/bulk-upload` | PDF tidak terkunci, 1 sampai 1000 halaman, lolos pemindai | 10 MB |
| Berkas impor massal | `/admin/bulk-upload` | CSV atau XLSX (1 sheet, tanpa rumus), maksimal 1000 baris | 5 MB |
| Daftar email alumni | `/admin/sales`, tab Aturan Akses & Promo | CSV atau TXT | 1 MB |
| Media kampanye | `/admin/campaigns`, `/admin/feed`, menu kampanye sponsor | JPG, PNG, WEBP, MP4, WEBM | 20 MB |
| Thumbnail kampanye, banner best deal | Menu kampanye sponsor, `/admin/feed` | JPG, PNG, WEBP | 5 MB |
| Gambar info | `/admin/info` | JPG, PNG, WEBP | 2 MB |
| Gambar produk toko resmi | `/admin/official-store` | JPG, PNG, WEBP | 2 MB |
| Logo brand perangkat | `/admin/devices` | JPG, PNG, WEBP | 2 MB |
| Logo sponsor | `/admin/sponsors`, `/sponsor/dashboard` | JPG, PNG, WEBP | 2 MB |
| Header sponsor | `/admin/sponsors`, `/sponsor/dashboard` | JPG, PNG, WEBP | 4 MB |
| Foto produk sponsor | `/admin/products`, `/sponsor/products` | Gambar apa pun selain SVG (termasuk GIF) | 3 MB |
| Foto profil | Aplikasi, Edit Profil | JPG, PNG, WEBP | 2 MB |
| Jawaban tugas | Aplikasi, layar Tugas | PDF, JPG, PNG (bisa dipersempit per tugas), maksimal 5 berkas | 20 MB per berkas (bisa diperkecil per tugas) |

## Berkas sah (`valid/`)

| Berkas | Unggah di | Hasil yang diharapkan |
|---|---|---|
| `sampul-kelas.jpg`, `sampul-kelas-android.jpg`, `sampul-kelas-iphone.jpg` | Sampul kelas | Tersimpan dan tampil di katalog |
| `materi-reballing.pdf`, `modul-keselamatan-alat.pdf`, `modul-multimeter.pdf`, `modul-ganti-lcd.pdf`, `modul-jalur-charging.pdf`, `modul-flashing.pdf`, `modul-kena-air.pdf` | PDF materi | Status karantina lalu siap; bisa dipasang ke materi |
| `impor-materi.csv` | Impor massal | 2 baris lolos pratinjau. Ganti dulu `GANTI_KODE_KELAS`; modul `IMP-1` berjudul `Modul Impor 1` urutan 20 harus sudah ada |
| `impor-materi-pdf.csv` | Impor massal | 3 baris lolos pratinjau. Ganti `GANTI_KODE_KELAS`; buat modul `IMP-2` berjudul `Modul Impor 2` urutan 21; unggah dulu `modul-jalur-charging.pdf` dan `modul-kena-air.pdf` (masing-masing sekali saja) sampai siap |
| `alumni-valid.csv` | Daftar email alumni | Pratinjau menampilkan 5 alamat |
| `produk.jpg`, `produk-obeng-set.jpg`, `produk-blower-uap.png`, `produk-flux.webp` | Foto produk sponsor | Tersimpan |
| `produk-kaos-vbat.jpg`, `produk-ebook-jalur.jpg` | Toko resmi | Tersimpan |
| `logo-brand.png` | Logo brand | Tersimpan |
| `logo-sponsor.jpg`, `logo-sponsor-2.png` | Logo sponsor | Tersimpan |
| `header-sponsor-1600x400.jpg` | Header sponsor | Tersimpan |
| `banner-hero-1080x608.jpg`, `banner-kartu-800x1000.jpg`, `banner-toko-1200x400.jpg`, `popup-1080x1080.jpg` | Media kampanye hero, kartu, toko, popup | Tersimpan, menunggu review |
| `video-kampanye.mp4` | Media kampanye | Tersimpan sebagai video |
| `thumbnail-kampanye.jpg` | Thumbnail kampanye | Tersimpan |
| `gambar-info.jpg`, `info-lowongan.jpg` | Gambar info | Tersimpan |
| `foto-profil.jpg` | Foto profil (HP) | Foto langsung berganti |
| `jawaban-tugas.pdf`, `jawaban-tugas.jpg`, `laporan-tugas.pdf`, `foto-tugas.jpg` | Jawaban tugas (HP) | Terunggah dan bisa dikirim |

Pemeriksaan PDF membutuhkan `pdfinfo` dan pemindai virus di server. Bila status tetap karantina dengan alasan `scanner_or_parser_unavailable`, laporkan sebagai masalah server.

## Berkas yang harus ditolak (`tidak-valid/`)

| Berkas | Coba di | Hasil yang diharapkan |
|---|---|---|
| `gambar-jenis-salah.gif` | Sampul, logo, gambar info, media kampanye, foto profil | Ditolak: jenis tidak diizinkan. **Foto produk sponsor menerimanya** |
| `catatan.txt` | PDF materi, jawaban tugas, media kampanye | Ditolak: jenis salah |
| `gambar-palsu.jpg` (teks bernama .jpg) | Semua kolom gambar | Ditolak |
| `pdf-palsu.pdf` (teks bernama .pdf) | PDF materi, jawaban tugas | Ditolak ("Isi berkas harus PDF" atau format tidak valid) |
| `video-palsu.mp4` | Media kampanye | Ditolak: format media |
| `berkas-kosong.jpg` (0 byte) | Semua kolom gambar | Ditolak |
| `logo-berisi-skrip.svg` | Logo sponsor, media kampanye, foto produk | Ditolak; tidak pernah muncul kotak "1" |
| `pdf-terkunci.pdf` | PDF materi | Terunggah ke karantina lalu **ditolak** (`invalid_or_encrypted_pdf`) |
| `gambar-besar.png` (sekitar 7 MB) | Semua kolom gambar | Ditolak: lewat 2, 3, 4, atau 5 MB |
| `pdf-besar-11mb.pdf` | PDF materi | Ditolak: lewat 10 MB |
| `tugas-besar-21mb.pdf` | Jawaban tugas | Ditolak: lewat 20 MB |
| `video-besar-21mb.mp4` | Media kampanye | Ditolak: lewat 20 MB |
| `alumni-besar.csv` | Daftar email alumni | Ditolak: lewat 1 MB |
| `impor-besar.csv` | Impor massal | Ditolak: lewat 5 MB |
| `impor-materi-salah.csv` | Impor massal | 2 baris gagal: kode kelas tidak ada; baris kedua gagal pada tautan YouTube (atau modul bila `IMP-2` berbeda) |
| `impor-kolom-salah.csv` | Impor massal | Ditolak: "Header harus mengikuti template FSD..." |
| `impor-kode-ganda.csv` | Impor massal | "Kode materi duplikat di berkas." dan "Urutan materi duplikat dalam modul." |
| `impor-formula.csv` | Impor massal | Ditolak: "CSV mengandung ekspresi/formula..." |
| `impor-hanya-header.csv` | Impor massal | Ditolak: "Template kosong..." |
| `alumni-campuran.csv` | Daftar email alumni | Alamat sah diterima (huruf kecil, tanpa ganda); `bukan-email`, `salah@`, `@example.com` ditandai tidak valid |

Catatan: `pdf-sah-9mb.pdf` **bukan** berkas salah. Ukurannya di bawah 10 MB, dipakai untuk mengisi kuota unduhan offline 100 MiB di HP (`UAT-MOB-45`).

Semua kode materi dan kode kuis di CSV impor hanya bisa diimpor **sekali**. Untuk mengulang, ganti kodenya.
