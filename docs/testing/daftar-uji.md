# Daftar uji semua fitur (HP dan web)

Kerjakan dari atas ke bawah. Kode `H` diuji di HP, kode `W` di browser. Kolom **Status** diisi `Lulus`, `Gagal`, atau `Lewati`. Rincian tiap kasus ada di kolom **UAT** (`uat-mobile.md` di repo mobile dan [uat-web.md](uat-web.md)). Teks siap tempel ada di [data-isian.md](data-isian.md), berkas unggahan di [kit/](kit/README.md).

- Server: `http://157.173.97.6:8088` (staging, uang palsu)
- Berkas uji di HP: folder `Download/vbat-sah` (harus diterima) dan `Download/vbat-salah` (harus ditolak)
- Isi email dan sandi akun uji ke HP lewat USB: `powershell -ExecutionPolicy Bypass -File docs\testing\kit\isi-akun-hp.ps1 pembeli-va`
- Salin sandi untuk web: perintah di [panduan-uji-manual.md](panduan-uji-manual.md), Sesi 0

## Bagian A. HP

### Tahap 1. Tamu (belum masuk)

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H01 | Pembuka | Buka aplikasi, geser tiga halaman, tekan "Lanjutkan sebagai tamu", tutup, buka lagi | Tidak macet. Halaman pengenalan hanya muncul sekali | MOB-01 | |
| H02 | Beranda | Gulir sampai bawah, tarik untuk memuat ulang, tekan banner dan satu kartu | Gambar dan teks utuh. Popup muncul sekali. Tiap kartu membuka halaman yang benar | MOB-12 | |
| H03 | Pratinjau kelas berbayar | Di Beranda cari kartu "Melepas dan Memasang Konektor Fleksibel iPhone", tekan | Video berputar 10 detik, berhenti, lalu menawarkan paket | MOB-12 | |
| H04 | Pencarian | Tekan kolom cari, ketik `LCD`, lalu `zzzz` | `LCD` memberi hasil. `zzzz` menampilkan "Tidak ada ... untuk" | MOB-13 | |
| H05 | Belanja | Gulir sampai produk berulang, buka Best Deal, satu brand, satu produk, lalu tombol Shopee. Buka Toko Resmi | Produk terus berulang tanpa tulisan penutup. Halaman produk yang sama terbuka di Shopee. Toko Resmi menampilkan keadaan kosong di tengah (daftar produk asli belum ada) | MOB-15 | |
| H06 | Kelas gratis | Belajar, Free Course, buka satu materi | Terbuka tanpa bayar. Kelas Android dan iPhone terkunci | MOB-13 | |
| H07 | Informasi | Ganti kategori, cari satu kata, buka satu info, buka Direktori konter alumni | Isi sesuai kategori. Direktori hanya berisi konter yang disetujui | MOB-15 | |
| H08 | Bayar sebagai tamu | Pilih paket, tekan "Bayar sekarang", masuk dengan `siswa-a` | Diminta masuk dulu, lalu kembali ke paket yang sama. Keluar lagi sesudahnya | MOB-17 | |

### Tahap 2. Akun sendiri

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H09 | Daftar | Daftar dengan email Anda (pola `nama+uji1@domain`), keluar, daftar lagi dengan email sama | Pertama berhasil masuk. Kedua ditolak: email sudah terdaftar | MOB-02 | |
| H10 | Masuk | Sandi salah, sandi benar, tutup paksa, buka lagi | Sandi salah ditolak dengan pesan jelas. Setelah dibuka lagi tetap masuk | MOB-03 | |
| H11 | Lupa sandi | Minta kode, isi kode salah, lalu tempel kode benar dari email, ganti sandi | Email datang. Kode salah ditolak. Sandi lama tidak berlaku lagi | MOB-05, SYS-21 | |
| H12 | Masuk dengan Google | Tutup pemilih akun, ulangi dan pilih akun, keluar, masuk lagi | Menutup pemilih tidak menimbulkan galat. Pemilih muncul lagi setelah keluar | MOB-04, SYS-20 | |
| H13 | Edit profil | Ganti foto dengan `foto-profil.jpg`, coba `gambar-besar.png` dan `gambar-jenis-salah.gif`, isi wilayah, simpan, hapus foto | Foto berganti langsung. Dua berkas salah ditolak. Data tetap ada setelah dibuka lagi | MOB-10 | |
| H14 | Wishlist | Simpan dua produk, ganti akun, kembali ke akun pertama | Akun lain tidak melihatnya. Akun pertama masih menyimpannya | MOB-14 | |
| H15 | Pengaturan | Ganti tema Terang, Gelap, Sistem; matikan satu notifikasi; buka Syarat, Kebijakan privasi, Tentang | Semua teks terbaca di dua tema. Pilihan tetap tersimpan | - | |
| H16 | Bantuan dan tour | Akun, Bantuan & FAQ: cari satu topik. Akun, Tour aplikasi | Topik ditemukan. Tour menyorot tombol yang benar | - | |

### Tahap 3. Pembayaran (akun dari H09)

Pakai Virtual Account BCA atau BNI, bayar di `https://simulator.sandbox.midtrans.com/bca/va/index` (atau `/bni/va/index`). Jangan QRIS: simulatornya menolak akun sandbox ini.

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H17 | Transaksi menunggu | Beli paket Android dengan VA, tutup halaman bayar. Akun, Riwayat transaksi, tekan transaksinya, "Lanjutkan pembayaran" | Status "Menunggu pembayaran". Nomor VA yang sama muncul lagi | MOB-20 | |
| H18 | Pembayaran lunas | Bayar nomor VA itu di simulator, kembali ke aplikasi, tunggu | Status menjadi berhasil sendiri (paling lama 3 menit). Kelas Android terbuka, KTA tampil di Akun, iPhone tetap terkunci | MOB-18, SYS-01 | |
| H19 | Paket sudah dimiliki | Coba beli paket Android lagi | Ditolak dengan pesan "sudah memiliki" | MOB-24, SYS-07 | |
| H20 | Kedaluwarsa | Masuk `pembeli-batal`, buka Riwayat transaksi | Status "Kedaluwarsa", tombol "Mulai lagi", kelas terkunci | MOB-21, MOB-22, SYS-03, SYS-04 | |
| H21 | Riwayat transaksi | Gulir ke bawah, pakai filter, mode pesawat, muat ulang | Tidak ada baris ganda. Tanpa internet muncul pesan dan "Coba lagi" | MOB-27 | |

### Tahap 4. Belajar (akun dari H09 yang sudah membayar)

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H22 | Video | Putar materi "Video Singkat", coba geser maju, keluar di tengah, buka lagi, tonton sampai habis | Tidak bisa dilompati atau dipercepat. Lanjut dari posisi terakhir. Selesai di sekitar 95% | MOB-28 | |
| H23 | Materi teks | Buka materi teks, gulir sampai akhir, tandai selesai | Tombol selesai baru aktif di akhir | MOB-29 | |
| H24 | PDF dan e-book | Buka satu modul PDF. Akun, E-book & modul | PDF terbaca. Rak hanya berisi kelas yang dimiliki | MOB-15 | |
| H25 | Kuis | Jawab sebagian, tutup paksa aplikasi, buka lagi, kumpulkan | Jawaban masih ada. Nilai tampil | MOB-30 | |
| H26 | Tugas | Isi teks, unggah `jawaban-tugas.pdf`, coba `tugas-besar-21mb.pdf` dan `catatan.txt`, kirim | Dua berkas salah ditolak. Tugas terkirim. Nilainya diberikan di W06 | MOB-31 | |
| H27 | Sertifikat | Masuk `pembeli-qris`, buka sertifikat, bagikan, pindai QR dari HP lain | Nama dan kelas benar. QR membuka halaman verifikasi | MOB-32, SYS-15 | |
| H28 | Kartu anggota (KTA) | Akun, kartu KTA, pindai QR dari HP lain | Status aktif, nama tersamar | MOB-37 | |
| H29 | Streak dan badge | Selesaikan satu materi, buka Akun | Angka bertambah | MOB-38, SYS-17 | |
| H30 | Hardware Solution | Buka dengan `siswa-a`, lalu `pembeli-qris`; pakai filter brand | `siswa-a` terkunci dengan alasan. `pembeli-qris` terbuka untuk Android saja | MOB-34, MOB-36, SYS-13 | |

### Tahap 5. Alumni

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H31 | Akses alumni | Masuk `alumni-c`, lalu `alumni-d` | `alumni-c`: semua kelas terbuka. `alumni-d`: belum, sampai dikonfirmasi admin | SYS-10 | |
| H32 | Perpanjangan | Setelah W10 mengakhiri aturan alumni, masuk `alumni-d`, perpanjang Rp100.000 dengan VA | "Akses Berakhir" berubah menjadi aktif sampai tanggal baru. KTA tetap "Berlaku selamanya" | MOB-25, SYS-11, SYS-12 | |
| H33 | Konter alumni | `alumni-c`: isi formulir konter (data-isian bagian 16), kirim | Status menunggu admin. Setelah W15 tampil di Direktori atau ada alasan penolakan | MOB-16 | |
| H34 | Konsultasi Pak Tomi | Buka Bantuan dengan akun premium, lalu `siswa-a` | Tombol hanya ada untuk akun premium | MOB-39 | |

### Tahap 6. Notifikasi (bersama W19)

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H35 | Push | Izinkan notifikasi, kirim dari W19 saat aplikasi terbuka dan tertutup, tekan, tandai semua dibaca | Notifikasi sampai dan membuka halaman tujuan. Status dibaca tersimpan | MOB-40, SYS-16 | |
| H36 | Tautan materi terkunci | Kirim push dengan tautan materi iPhone ke akun yang hanya punya Android, tekan | Materi tetap terkunci dengan penjelasan | MOB-41 | |

### Tahap 7. Offline dan keamanan

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H37 | Baca offline | Simpan satu PDF, mode pesawat, tutup paksa, buka dari Unduhan, baca sampai akhir, online lagi | PDF terbaca tanpa internet, tidak keluar akun, progres terkirim saat online | MOB-08, MOB-42 | |
| H38 | Jam HP diubah | Mode pesawat, majukan tanggal 8 hari, buka PDF, kembalikan tanggal, online | Ditolak selama offline. Terbuka lagi setelah online | MOB-44 | |
| H39 | Ganti akun | Keluar, masuk akun lain, buka Unduhan | Unduhan akun sebelumnya tidak ada | MOB-06, MOB-46 | |
| H40 | Larangan tangkapan layar | Coba tangkapan layar di video berbayar, kuis, PDF, tugas, lalu video gratis; lihat daftar aplikasi terbaru | Yang berbayar hitam atau ditolak. Yang gratis boleh | MOB-47 | |
| H41 | Internet putus | Mode pesawat, buka Beranda, Belanja, Belajar, Riwayat | Pesan gagal muat dan "Coba lagi", bukan halaman kosong atau teks galat mentah | MOB-48 | |

### Tahap 8. Keadaan yang diatur dari panel

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| H42 | Wajib perbarui | W20: versi minimum `99.0.0`, buka aplikasi, kembalikan | Hanya halaman "Perbarui aplikasi". Normal lagi setelah dikembalikan | MOB-09, SYS-22 | |
| H43 | Pembayaran dimatikan | W20: matikan pembayaran, buka checkout, nyalakan lagi | Tombol "Hubungi admin", tanpa transaksi | MOB-23 | |
| H44 | Akses habis | W08: akhiri akses akun uji, buka kelasnya | Materi terkunci. KTA dan sertifikat tetap ada | MOB-26, SYS-14 | |
| H45 | Dikeluarkan admin | W13: ganti sandi akun yang sedang masuk, pindah tab di HP | Satu halaman masuk muncul, data lama hilang | MOB-07 | |
| H46 | Sertifikat dicabut | W12: cabut satu sertifikat uji, pindai QR-nya | "Sertifikat dicabut" beserta tanggal | MOB-33 | |
| H47 | Hapus akun | Terakhir, di akun dari H09: sandi salah, lalu sandi benar | Sandi salah ditolak. Sesudah terhapus kembali menjadi tamu | MOB-11, SYS-18 | |

## Bagian B. Web

### Tahap 9. Tamu dan admin

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| W01 | Halaman publik | Tanpa masuk, buka `/`, `/courses/1`, `/dashboard`, `/verify/ACAK123`, `/membership/verify/ACAK123` | Panel meminta masuk. Kode acak "tidak ditemukan" | WEB-02, WEB-18, WEB-33 | |
| W02 | Masuk dan menu | Masuk `admin` (sandi salah dulu), buka semua menu | Tidak ada halaman galat atau teks Inggris | WEB-01 | |
| W03 | Kelas | `/admin/classes`: buat kelas uji (bagian 1), Publikasi sebelum lengkap, lalu Arsip | Publikasi ditolak dengan daftar kekurangan | WEB-07 | |
| W04 | Materi | `/admin/content`: tambah video, teks, PDF `materi-reballing.pdf`, tautan (bagian 2); coba `pdf-palsu.pdf` | Semua tersimpan. PDF palsu ditolak | WEB-08 | |
| W05 | Kuis | `/admin/quizzes`: buat 10 soal (bagian 3), hapus satu pilihan, simpan | Jawaban benar tidak bergeser | WEB-08 | |
| W06 | Penilaian | `/admin/lms/reviews`: nilai ujian `pembeli-va`; kembalikan tugas H26, tunggu dikirim ulang, nilai | Catatan dan nilai tampil di HP | WEB-09 | |
| W07 | Unggah massal | `/admin/bulk-upload`: `impor-materi.csv`, lalu semua `impor-*` dari `tidak-valid` | Dua baris masuk. Yang salah ditolak dengan alasan | - | |
| W08 | Peserta dan akses | Kelas, Peserta & Akses: beri, perpanjang, cabut akses `siswa-a` | Tanpa alasan ditolak. HP ikut berubah | WEB-10 | |
| W09 | Paket | `/admin/sales`: buat paket uji (bagian 5), harga coret lebih rendah, tanpa kelas | Dua isian salah ditolak. Paket aktif tampil di HP | WEB-11 | |
| W10 | Aturan dan alumni | `/admin/sales`, Aturan Akses & Promo: tempel `alumni-campuran.csv`, konfirmasi `alumni-d`, akhiri aturan kemarin (untuk H32), lalu kembalikan ke **31-01-2027** | Pratinjau memisahkan yang punya akun. Paket perpanjangan hanya untuk alumni | WEB-12, WEB-13 | |
| W11 | Transaksi | `/admin/transactions`: cari email H09, saring status, buka Detail | Transaksi H18 lunas. Tidak ada `signature_key` | WEB-14 | |
| W12 | KTA dan sertifikat | `/admin/memberships`: terbitkan dengan alasan. `/admin/certificates`: cabut satu sertifikat uji | Tanpa alasan ditolak. `/verify/{kode}` menampilkan dicabut | WEB-16, WEB-17 | |
| W13 | Pengguna | `/admin/users`: tambah, ubah peran, ganti sandi, hapus akun uji | Akun dikeluarkan dari HP. Admin tidak bisa menghapus dirinya | WEB-19, WEB-35 | |
| W14 | Informasi dan isi lain | `/admin/info`, `/admin/legal`, `/admin/faqs`, `/admin/devices`, `/admin/official-store` (bagian 8-11) | Tersimpan dan tampil di HP. `gambar-besar.png` ditolak | WEB-23 | |
| W15 | Konter alumni | `/admin/alumni-shops`: setujui "Surabaya Gadget Clinic", tolak konter H33 dengan alasan | Hanya yang disetujui ada di Direktori | WEB-24 | |
| W16 | Event, Best Deal, banner | `/admin/events`, `/admin/best-deals`, `/admin/feed` (bagian 7) | Tampil di HP. Tanggal selesai sebelum mulai ditolak | WEB-22, WEB-29 | |
| W17 | Persetujuan kampanye | `/admin/campaigns`: setujui "Mikroskop trinokuler Digital Ways", tolak "Lem gadget Digital Ways 50 ml" | Yang disetujui tampil di HP | WEB-22 | |
| W18 | Sponsor dan tier | `/admin/sponsors`: ganti tier `sponsor-a`, nonaktifkan `sponsor-b`, lalu kembalikan keduanya; ubah kuota benefit | Sponsor nonaktif hilang dari HP | WEB-26, WEB-34, SYS-23 | |
| W19 | Kirim notifikasi | `/admin/notifications` (bagian 15): satu langsung, satu 5 menit lagi | Keduanya terkirim pada waktunya | WEB-20 | |
| W20 | Pengaturan aplikasi | `/admin/rules`: versi minimum, pembayaran, WhatsApp VIP (bagian 18). **Kembalikan semuanya** | `abc` ditolak. Perubahan berlaku di HP | WEB-21 | |
| W21 | Analitik dan audit | `/admin/analytics`: ganti rentang, ekspor. `/admin/audit`: cari perubahan tadi | Berkas Excel terbuka. Audit tanpa sandi | WEB-25 | |

### Tahap 10. Instruktur, sponsor, siswa

| Kode | Fitur | Langkah | Hasil yang benar | UAT | Status |
|---|---|---|---|---|---|
| W22 | Instruktur | Masuk `instruktur`, buka materi, kuis, penilaian, lalu `/admin/users` dan `/admin/transactions` | Tiga pertama terbuka. Dua terakhir ditolak (403) | WEB-05 | |
| W23 | Dashboard sponsor | Masuk `sponsor-a`, ganti logo dan header, buka `/admin/users` | Gambar berganti. Panel admin ditolak (403) | WEB-04 | |
| W24 | Produk sponsor | `sponsor-b`, `/sponsor/products`: tambah sampai kuota habis, tambah satu lagi, coba tautan `https://evilshopee.co.id/` | Kelebihan dan tautan palsu ditolak | WEB-27 | |
| W25 | Kampanye sponsor | `sponsor-a`: ajukan hero dengan `banner-hero-1080x608.jpg`; `sponsor-b`: coba hero | `sponsor-a` menunggu review. `sponsor-b` ditolak karena tier | WEB-28, WEB-30 | |
| W26 | Push sponsor | `/sponsor/notifications`: ajukan satu | Menunggu persetujuan admin | WEB-31 | |
| W27 | Lupa sandi web | `/forgot-password` dengan email H09, buka tautannya, pakai tautan itu dua kali | Email datang. Tautan kedua kali ditolak | WEB-06 | |
| W28 | Siswa di web | Masuk `siswa-a`, buka `/dashboard` dan `/settings/profile` | Diarahkan ke halaman "pakai aplikasi", bukan panel | WEB-03, WEB-32 | |

## Tidak perlu Anda uji sekarang

| UAT | Alasan |
|---|---|
| MOB-19, SYS-02 | QRIS: simulator Midtrans menolak akun sandbox ini (`error=2603`) |
| MOB-43, MOB-45, SYS-19 | Cabut perangkat dan HP ketiga: butuh beberapa HP dan pengembang |
| WEB-15, SYS-05, SYS-06, SYS-08 | Sinkronisasi, webhook, dan refund: sudah lulus otomatis di server |
| MOB-35 | Hardware Solution saat kelas 100% tetapi premium dicabut: opsional, langkahnya di [panduan-uji-manual.md](panduan-uji-manual.md) Sesi 5 |
| SYS-09 | Hanya dengan persetujuan pemilik |
| SYS-24 | Tautan langsung ke aplikasi: menunggu domain resmi |

## Setelah selesai

- [ ] Aturan alumni kembali ke 31-01-2027
- [ ] Pembayaran menyala, versi minimum `1.0.0`, WhatsApp VIP seperti semula
- [ ] Tier dan status sponsor seperti semula
- [ ] Tanggal dan jam HP otomatis lagi

## Temuan

Satu baris per masalah. Tingkat: **Tinggi** (uang, akses, data hilang, aplikasi tertutup sendiri), **Sedang** (fitur tidak jalan), **Rendah** (tampilan, teks).

| No | Kode | Tingkat | Masalah | Status |
|---|---|---|---|---|
| 1 | H02 | Rendah | Kartu kelas di Beranda tidak memutar pratinjau otomatis | Diperbaiki: klip 10 detik tanpa suara berputar sendiri |
| 2 | H01 | Rendah | Gambar pengenalan berisi teks acak dan berbentuk bulat | Diperbaiki: gambar baru tanpa teks, kotak bersudut membulat |
| 3 | H02 | Sedang | Tombol X iklan pop-up ada di bawah kartu | Diperbaiki: pojok kanan atas |
| 4 | H05 | Tinggi | Produk contoh dan tautan Shopee 404 | Diperbaiki: 11 produk, 8 sponsor, dan banner asli dari vbatponsel.id |
| 5 | H02, H05 | Sedang | Tulisan "Kamu sudah lihat semuanya" dan "Kembali ke atas" | Diperbaiki: produk berulang tanpa ujung |
| 6 | H07 | Rendah | Halaman Informasi kurang layak dipresentasikan | Diperbaiki: kartu unggulan dan gambar ilustrasi baru |
| 7 | H02 | Rendah | Titik kuning di tab Akun | Diperbaiki: dihapus |
| 8 | H17 | Rendah | Halaman Pilih Paket Belajar polos | Diperbaiki: kartu bergambar, manfaat, dan lencana hemat |
| 9 | H41 | Rendah | Keadaan kosong tidak di tengah | Diperbaiki di semua halaman |
| 10 | H02, H07 | Rendah | Kartu tampak abu-abu dan gambar kelas hitam | Diperbaiki |
| 11 | H05, H07 | - | Isi contoh di Pusat Informasi, toko BT-ACC kosong, Toko Resmi dan event diskon kosong | Diisi dari quantumtelecom.id dan toko resmi BT-ACC. Toko Resmi dan event diskon tetap kosong: tidak ada sumber asli |
| 12 | H22 | Sedang | Sampul kelas tidak pernah tampil di tab Belajar karena alamatnya dikirim tanpa nama server | Diperbaiki |
| 13 | H15 | Sedang | Pilihan video "Mati" tidak dibaca saat aplikasi dibuka, dan "Wi-Fi saja" tetap memutar lewat data seluler | Diperbaiki |
