# Data isian siap tempel

Nilai contoh untuk setiap formulir, dan nilai batas yang layak diketik sendiri. Berkas unggahan ada di [kit/](kit/README.md), urutan uji di [panduan-uji-manual.md](panduan-uji-manual.md).

- Semua nama diawali `[UJI]` supaya mudah dibersihkan.
- Kode (`kode kelas`, `kode materi`, `kode kuis`) harus unik. Bila "sudah dipakai", ganti angka `01` menjadi `02`.
- Kode hanya boleh huruf, angka, `-`, dan `_` (tanpa spasi).
- Kata sandi tidak ditulis di sini. Buat sendiri: minimal 12 karakter, huruf besar dan kecil, angka, simbol, dan bukan sandi yang pernah bocor.

## 1. Kelas baru dengan 2 modul

Panel: `/admin/classes/create`, lalu `/admin/content`.

| Kolom | Isi |
|---|---|
| Judul | `[UJI] Servis Charging dan Baterai` |
| Kode | `UJI-CHG-01` |
| Jenis | Android (`android`) |
| Deskripsi | `Belajar mencari penyebab HP tidak bisa diisi daya, dari konektor sampai IC charging. Untuk teknisi pemula yang sudah bisa membongkar HP.` |
| Sampul | `kit/valid/sampul-kelas-android.jpg` |

| Modul | Kode | Urutan | Deskripsi |
|---|---|---|---|
| `Modul 1: Keselamatan dan Alat Ukur` | `UJI-CHG-M1` | 0 | `Area kerja, alat, dan cara memakai multimeter.` |
| `Modul 2: Jalur Pengisian Daya` | `UJI-CHG-M2` | 1 | `Urutan jalur, gejala, dan penggantian konektor.` |

Impor massal memakai kelas draf berkode `UJI-IMPOR` yang sudah disiapkan di staging (modul `IMP-1` dan `IMP-2`), jadi berkas CSV di paket uji bisa langsung diunggah.

**Batas:** judul 255 karakter, deskripsi 10.000, kode 50. Coba: judul kosong, kode berspasi (`UJI CHG`), kode yang sudah dipakai, tekan Publikasi sebelum checklist lengkap.

## 2. Materi (satu per jenis)

Kode materi dan judul unit wajib. Judul unit boleh sama dengan judul materi.

### Video YouTube

| Judul | Kode | Tautan | Preview |
|---|---|---|---|
| `[UJI] Pengantar Keselamatan Kerja` | `UJI-M1-01` | `https://www.youtube.com/watch?v=8iQYY1_Heus` | Ya |
| `[UJI] Memakai Multimeter` | `UJI-M1-02` | `https://www.youtube.com/watch?v=qPVh-qut-Wk` | Tidak |
| `[UJI] Membaca Jalur Charging` | `UJI-M2-01` | `https://www.youtube.com/watch?v=gKzgSziuCQg` | Tidak |

Pakai video biasa, bukan Shorts: YouTube menempelkan tombol Shorts di atas pratinjau kartu Beranda. Untuk uji "tonton sampai selesai" pakai materi "Video Singkat" (sekitar 3 menit) yang sudah ada.

### Teks (`UJI-M1-03`, `[UJI] Catatan Keselamatan Baterai`)

```text
Baterai lithium adalah komponen paling berisiko di meja servis.

1. Putuskan konektor baterai sebelum melepas konektor lain.
2. Jangan mencongkel baterai dengan logam. Pakai kartu plastik dan sedikit isopropil alkohol.
3. Baterai kembung tidak boleh dipasang kembali. Simpan di wadah berisi pasir.
4. Jangan memanaskan area baterai dengan blower.

Bila baterai berasap, jauhkan orang, tutup dengan pasir, dan jangan disiram air dalam jumlah sedikit.
```

### PDF (`UJI-M1-04`, `UJI-M2-02`)

Judul `[UJI] Modul Multimeter` dengan `kit/valid/modul-multimeter.pdf`, dan `[UJI] Modul Jalur Charging` dengan `kit/valid/materi-reballing.pdf` (`modul-jalur-charging.pdf` disimpan untuk impor massal).

### Tautan luar (`UJI-M2-03`, `[UJI] Rujukan Lembar Data`)

Tautan: `https://www.usb.org/documents`. Deskripsi: `Dokumen resmi spesifikasi USB.`

**Batas:** judul 255, kode 50, teks 100.000, tautan 500. Coba: kode materi ganda; tautan YouTube `https://example.com/video`; tautan luar dengan `http://` (ditolak, harus `https`); terbitkan materi PDF yang berkasnya belum siap.

## 3. Kuis (10 soal, 3 jenis)

Panel: `/admin/quizzes`. Pasang pada materi `UJI-M2-01`.

| Kolom | Isi |
|---|---|
| Judul | `[UJI] Ujian Jalur Charging` |
| Deskripsi | `10 soal. Baca soal dengan teliti.` |
| Mode penilaian | Campuran (`hybrid`). Soal studi kasus **ditolak** di mode otomatis |
| Nilai lulus | 70 |
| Percobaan maksimal | 3 (0 berarti tanpa batas) |
| Batas waktu | 15 menit |
| Penempatan | Setelah materi |

### Soal 1 sampai 6: pilihan ganda (10 poin)

Kunci ditandai `*`.

1. `Berapa tegangan VBUS normal dari charger USB biasa?` — `1,8 V` / `3,8 V` / `5 V *` / `12 V`
2. `Mode multimeter apa untuk mencari jalur short pada papan tanpa daya?` — `Tegangan AC` / `Dioda atau buzzer *` / `Frekuensi` / `Arus 10 A`
3. `Apa yang dilakukan pertama kali sebelum melepas konektor layar?` — `Memutus konektor baterai *` / `Memanaskan papan` / `Melepas speaker` / `Flashing`
4. `Komponen mana yang melindungi HP dari tegangan berlebih di jalur charging?` — `OVP *` / `Codec audio` / `eMMC` / `Antena`
5. `HP kena air sebaiknya pertama kali...` — `Diisi daya` / `Dinyalakan untuk dites` / `Tidak dinyalakan dan baterainya diputus *` / `Direndam beras seminggu`
6. `Rentang tegangan baterai lithium 1 sel yang lazim?` — `0 sampai 1 V` / `3,7 sampai 4,4 V *` / `5,5 sampai 7 V` / `9 sampai 12 V`

### Soal 7 sampai 9: jawaban singkat (10 poin)

Isi kelompok alias dipisah koma, satu kelompok dengan bobot 10.

| No | Soal | Alias diterima |
|---|---|---|
| 7 | `Sebutkan alat untuk melihat komponen yang sangat kecil di papan.` | `mikroskop, microscope` |
| 8 | `Cairan apa yang dipakai membersihkan papan dari sisa flux atau korosi?` | `ipa, isopropil alkohol, isopropyl alcohol` |
| 9 | `Apa nama bahan berbentuk anyaman tembaga untuk mengangkat timah?` | `wick, solder wick, desoldering wick` |

### Soal 10: studi kasus (20 poin)

`Sebuah HP tidak bisa diisi daya. VBUS di konektor 5,02 V, setelah OVP 0 V, VBAT 3,81 V. Jelaskan kesimpulan, langkah perbaikan, dan cara memastikan hasilnya.`

| ID rubrik | Label | Poin |
|---|---|---|
| `diagnosa` | `Menyimpulkan OVP atau jalur setelahnya bermasalah` | 8 |
| `langkah` | `Urutan perbaikan aman dan benar` | 7 |
| `uji` | `Cara memverifikasi hasil` | 5 |

Jumlah poin rubrik harus **sama persis** dengan poin soal.

Jawaban contoh untuk siswa: `OVP rusak karena tegangan masuk ada tetapi tidak diteruskan. Putus baterai, ganti OVP, periksa tidak ada short, lalu ukur lagi 5 V setelah OVP dan arus pengisian.`

**Batas:** percobaan 0 sampai 10, nilai lulus 0 sampai 100, waktu 1 sampai 240 atau kosong, poin 1 sampai 1000, opsi 2 sampai 6 (500 karakter). Coba: percobaan 11, nilai lulus 101, waktu 241, rubrik berjumlah 19, jawaban singkat tanpa alias.

## 4. Tugas

Panel: `/admin/content`, modul 2, bagian tugas.

| Kolom | Isi |
|---|---|
| Judul | `[UJI] Laporan Diagnosa Charging` |
| Kode | `UJI-TGS-01` |
| Instruksi | `Ukur VBUS, tegangan setelah OVP, dan VBAT pada satu HP latihan. Tulis hasil dan kesimpulan, lalu unggah foto pengukuran atau laporan PDF.` |
| Nilai maksimal / lulus / bobot | 100 / 70 / 20 |
| Wajib teks dan lampiran | Ya |
| Tenggat | 7 hari dari sekarang, boleh terlambat 3 hari |

Teks jawaban siswa: `VBUS 5,02 V, setelah OVP 0 V, VBAT 3,81 V. Kesimpulan OVP rusak.` Lampiran: `kit/valid/jawaban-tugas.pdf`.

Catatan revisi (pengajar): `Foto titik ukurnya belum terlihat jelas. Tambahkan foto probe di titik VBUS.` Alasan: `Lampiran kurang lengkap.` Umpan balik akhir: `Diagnosa tepat dan urutan kerja aman. Lain kali catat arus pengisian.`

**Batas:** judul 160, instruksi 20.000, nilai maksimal 1 sampai 1000, lulus dan bobot 0 sampai 100, berkas 1 sampai 5, teks jawaban 50.000, umpan balik 5 sampai 10.000, alasan 5 sampai 2000. Coba: umpan balik `ok` (terlalu pendek), 6 lampiran.

## 5. Paket

Panel: `/admin/sales`, tab Paket & Harga.

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Paket Android 30 Hari` |
| Kode | `UJI_ANDROID_30` |
| Deskripsi | `Akses kelas Android selama 30 hari. Khusus uji.` |
| Harga / harga coret | `150000` / `200000` |
| Kelas | Android |
| Masa akses | Dalam hari: `30` |
| Urutan | `90` |

Nonaktifkan lagi setelah uji. **Batas:** harga 1.000 sampai 999.999.999, harga coret harus **lebih besar** dari harga, hari 1 sampai 3650. Coba: harga `999`, coret `100000`, tanpa kelas.

## 6. Aturan akses

Panel: `/admin/sales`, tab Aturan Akses & Promo. Buat aturan baru, **jangan** ubah "Alumni Free Premium" asli.

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Diskon Pendaftar Baru` |
| Sasaran | Pengguna baru |
| Manfaat | Diskon 10 persen |
| Periode | Durasi 14 hari sejak pendaftaran |

Aturan kedua: `[UJI] Aturan Email`, sasaran Daftar email, akses gratis, periode tetap sampai minggu depan, unggah `kit/valid/alumni-valid.csv`.

**Batas:** diskon 1 sampai 99 persen, potongan minimal Rp1.000, durasi 1 sampai 3650, tanggal akhir tidak sebelum tanggal mulai. Matikan aturan uji setelah selesai.

Beri akses manual (`/admin/classes/{id}`, tab Peserta & Akses): alasan `Uji akses manual oleh penguji` (3 sampai 500), tanggal akhir besok. Coba tanpa alasan dan tanggal kemarin.

KTA manual (`/admin/memberships`): jenis `Android`, alasan `Uji penerbitan KTA manual` (5 sampai 2000). Cabut sertifikat: alasan `Uji pencabutan, bukan pelanggaran` (5 sampai 2000).

## 7. Event diskon

Panel: `/admin/events`.

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Pekan Alat Servis` |
| Jenis / nilai | Persentase `15` |
| Terbit | Aktifkan Sekarang, berakhir 3 hari lagi |
| Teks banner | `Diskon 15% alat servis pilihan` |

Event kedua: `[UJI] Potongan Besok`, nominal `10000`, terjadwal besok 09.00 sampai lusa. **Batas:** persentase 1 sampai 100, nominal minimal 1. Coba: `101`, akhir sebelum mulai.

## 8. Pusat Informasi

Panel: `/admin/info`.

| Kolom | Isi |
|---|---|
| Judul | `[UJI] Lowongan Teknisi HP di Semarang` |
| Kategori | Lowongan |
| Isi | `Konter servis di Semarang mencari teknisi yang bisa ganti LCD dan menangani jalur charging. Kirim pengalaman kerja dan foto hasil servis lewat WhatsApp. Lowongan ini contoh untuk uji.` |
| Gambar | `kit/valid/info-lowongan.jpg` |
| WhatsApp | `+62 812-0000-0000` |
| Label tombol | `Hubungi konter` |
| Tautan luar | `https://www.youtube.com/watch?v=8iQYY1_Heus` |

**Batas:** judul 4 sampai 200, isi 10 sampai 10.000, label 80, tautan harus `https`. Coba: judul `abc`, tautan `http://`.

## 9. FAQ dan halaman legal

`/admin/faqs`: kategori `Pembayaran`, pertanyaan `[UJI] Berapa lama status pembayaran berubah?`, jawaban `Biasanya kurang dari satu menit setelah Anda membayar. Bila lebih dari lima menit, buka Riwayat Transaksi lalu muat ulang.`, urutan `50`. **Batas:** pertanyaan 5 sampai 300, jawaban 10 sampai 5000, kategori 60.

`/admin/legal` menerbitkan versi baru ke semua pengguna. Jangan menerbitkan teks uji di staging yang dipakai pemilik untuk menilai dokumen asli, kecuali sudah disetujui. **Batas:** versi 20 karakter dan unik, isi 10 sampai 20.000. Cukup uji penolakannya: isi `pendek`.

## 10. Toko resmi

Panel: `/admin/official-store`.

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Kaos Teknisi VBAT` |
| Kategori | Kaos & Apparel |
| Harga | `95000` |
| Label (badge) | `Baru` |
| Deskripsi | `Kaos katun 24s warna biru, ukuran M sampai XL.` |
| Tautan marketplace | `https://shopee.co.id/brader_parts` |
| Gambar | `kit/valid/produk-kaos-vbat.jpg` |
| Urutan | `10` |

**Batas:** nama 200, harga 0 sampai 999.999.999, label 40 (wajib), deskripsi 2000. Tautan wajib `https` ke `shopee.co.id` atau `tokopedia.com`. Coba: `https://evilshopee.co.id/x`, `http://shopee.co.id/x`.

## 11. Brand dan model perangkat

Panel: `/admin/devices`.

- Brand: nama `[UJI] Nusaphone`, slug `uji-nusaphone`, urutan `99`, logo `kit/valid/logo-brand.png`.
- Model: seri `N Series`, model `[UJI] Nusaphone N7 5G`.

**Batas:** nama brand 2 sampai 100, slug unik, seri 100, model 160.

## 12. Sponsor

Panel: `/admin/sponsors`, tambah sponsor.

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Mitra Flux Nusantara` |
| Tier | Bronze |
| Logo | `kit/valid/logo-sponsor-2.png` |
| Header | `kit/valid/header-sponsor-1600x400.jpg` |
| Tautan marketplace | `https://shopee.co.id/brader_parts` |
| Email kontak | `kontak.uji@example.com` |
| Email akun login | `sponsor.uji01@example.com` |

Profil di `/sponsor/dashboard`: deskripsi `Penyedia flux dan timah untuk teknisi HP.` (maksimal 1000), website `https://shopee.co.id/brader_parts`.

## 13. Produk sponsor

`/sponsor/products` (atau `/admin/products`).

| Kolom | Isi |
|---|---|
| Nama | `[UJI] Flux Pasta 10 cc` |
| Deskripsi | `Flux no-clean untuk reballing dan jumper. Sisa tipis, mudah dibersihkan.` |
| Harga / harga diskon | `35000` / `29000` |
| Gambar | `kit/valid/produk-flux.webp` |
| Shopee | `https://shopee.co.id/brader_parts` |
| Tokopedia | `https://www.tokopedia.com/vbat-uji/flux` |

**Batas:** nama 255, harga 0 ke atas, diskon harus lebih kecil dari harga. Coba: diskon sama dengan harga, tautan `https://evilshopee.co.id/`, tambah produk melebihi kuota tier.

## 14. Kampanye per penempatan

Panel sponsor: `/sponsor/campaigns/hero`, `/horizontal`, `/card`, `/popup`. Target URL semua: `https://shopee.co.id/brader_parts`. Tanggal: hari ini sampai 14 hari lagi. Thumbnail: `kit/valid/thumbnail-kampanye.jpg`.

| Penempatan | Judul | Media | Deskripsi |
|---|---|---|---|
| Hero slider | `[UJI] Hero Promo Flux` | `banner-hero-1080x608.jpg` | `Flux pasta untuk reballing rapi.` |
| Banner toko (horizontal) | `[UJI] Toko Alat Servis` | `banner-toko-1200x400.jpg` | `Lengkapi meja servis Anda.` |
| Kartu | `[UJI] Kartu Blower Uap` | `banner-kartu-800x1000.jpg` | `Blower 858D bergaransi.` |
| Popup | `[UJI] Popup Akhir Pekan` | `popup-1080x1080.jpg` | `Hemat khusus akhir pekan.` |
| Video (hero) | `[UJI] Video Demo Alat` | `video-kampanye.mp4` | `Demo singkat.` |

Sponsor tier rendah tidak boleh membuat jenis di luar tiernya. Kampanye dari admin (`/admin/campaigns`): judul `[UJI] Kampanye Admin`, batas harian `100` (0 ke atas), bobot `10` (1 sampai 100). Coba: bobot `101`, tanggal akhir sebelum mulai, media `logo-berisi-skrip.svg`.

## 15. Push broadcast

`/admin/notifications`:

| Kolom | Isi |
|---|---|
| Judul | `[UJI] Materi baru sudah tayang` |
| Pesan | `Modul Jalur Pengisian Daya sudah bisa dipelajari. Buka kelas Anda sekarang.` |
| Audiens | Punya akses kelas Android |
| Jenis | Pengumuman |
| Tautan tujuan | `/shop` |
| Jadwal | Kirim langsung; yang kedua 5 menit ke depan |

Pengajuan sponsor (`/sponsor/notifications`): judul `[UJI] Promo Flux Hari Ini`, pesan `Flux pasta 10 cc Rp29.000 sampai pukul 23.59.`, audiens Semua.

**Batas:** judul 255, pesan 1000 (sponsor 500), tautan 255, jadwal harus di masa depan.

## 16. Konter alumni (aplikasi)

| Kolom | Isi |
|---|---|
| Nama konter | `[UJI] Solo Gadget Care` |
| Alamat | `Jl. Contoh Raya No. 12, Laweyan, Surakarta` |
| Provinsi / kota | Jawa Tengah / Surakarta |
| WhatsApp | `0812-0000-0001` |
| Keahlian | `Ganti LCD`, `Jalur charging`, `Software` |
| Tampil publik | Ya |

Alasan tolak: `Alamat belum lengkap, mohon tambahkan nomor rumah.` (maksimal 500).

**Batas:** nama 3 sampai 160, alamat 5 sampai 500, WhatsApp hanya angka, `+`, `-`, spasi, keahlian maksimal 8 (masing-masing 40). Coba: nama `ab`, WhatsApp `halo`.

## 17. Profil, daftar, dan pengguna

Daftar di aplikasi: nama `[UJI] Rani Pratiwi`, email **alamat Anda sendiri** dengan tambahan `+uji1` (contoh pola `nama+uji1@domain`), supaya reset sandi bisa diterima.

Edit profil: tanggal lahir `14/03/2001`, jenis kelamin Perempuan, provinsi Jawa Tengah, kota Semarang, kecamatan `Tembalang`, kelurahan `Bulusan`, WhatsApp `081200000002`, alamat `Jl. Contoh No. 5`, Instagram `vbat.uji`, foto `kit/valid/foto-profil.jpg`.

**Batas:** nama 255, tanggal lahir sebelum hari ini, telepon 50, foto 2 MB.

`/admin/users`, tambah pengguna: nama `[UJI] Staf Instruktur`, email `staf.uji01@example.com`, peran Instruktur, telepon `+62 812 0000 0003`. Sandi di sini minimal 8 karakter berisi huruf dan angka. Coba: nama `A`, telepon `abc`, email yang sudah ada.

## 18. Pengaturan aplikasi

`/admin/rules`. Catat nilai lama sebelum mengubah, lalu kembalikan.

| Pengaturan | Nilai uji | Kembalikan |
|---|---|---|
| Versi aplikasi minimum | `abc` (harus ditolak), lalu `99.0.0` | Nilai lama |
| Pembayaran di aplikasi | Mati | Nyala |
| WhatsApp VIP | `6281200000004` | Nilai lama |

Nilai teks maksimal 2000 karakter.

## 19. Karakter khusus untuk dicoba di mana saja

```text
Ganti LCD 100% original_teknisi "A" & <b>tebal</b> 🔧
```

Harus tersimpan dan tampil sebagai teks biasa: tidak menjadi tebal, tidak merusak halaman, dan pencarian dengan `%` atau `_` hanya menemukan yang memang memuatnya.
