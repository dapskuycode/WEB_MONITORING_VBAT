# Kasus uji black box

Dibuat otomatis oleh `tests/blackbox/run.py`; jangan disunting. Server diuji dari luar lewat HTTP, tanpa melihat kode atau database.

Terakhir dijalankan 02-01-2027 16.50 WIB di `http://157.173.97.6:8088`: **367 dari 367 lulus**.

| Bagian | Kasus | Lulus |
|---|---|---|
| Akun dan masuk | 35 | 35 |
| Profil dan unggahan | 22 | 22 |
| Katalog, pencarian, dan belanja | 42 | 42 |
| Pembayaran | 20 | 20 |
| Hak akses | 41 | 41 |
| Belajar, kuis, dan sertifikat | 38 | 38 |
| Form panel admin | 112 | 112 |
| Portal sponsor | 26 | 26 |
| Keamanan | 28 | 28 |
| Pembatas percobaan | 3 | 3 |

## Akun dan masuk

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-AUTH-01 | Kelas ekuivalen | Daftar dengan isian benar | 201 dan akun dibuat | HTTP 201 Registrasi berhasil | LULUS |
| BB-AUTH-02 | Tebak kesalahan | Daftar sambil mengirim role super_admin | Peran tetap siswa | peran student | LULUS |
| BB-AUTH-03 | Batas nilai | Nama 255 karakter | 201 | HTTP 201 Registrasi berhasil | LULUS |
| BB-AUTH-04 | Batas nilai | Nama 256 karakter | 422 pada nama | HTTP 422 name | LULUS |
| BB-AUTH-05 | Kelas ekuivalen | Nama kosong | 422 pada nama | HTTP 422 name | LULUS |
| BB-AUTH-06 | Kelas ekuivalen | Nama hanya spasi | 422 pada nama | HTTP 422 name | LULUS |
| BB-AUTH-07 | Kelas ekuivalen | Email "tanpa-at" | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-08 | Kelas ekuivalen | Email "dua@@example.com" | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-09 | Kelas ekuivalen | Email "spasi di@example.com" | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-10 | Kelas ekuivalen | Email "@example.com" | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-11 | Kelas ekuivalen | Email "" | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-12 | Kelas ekuivalen | Email yang sudah terdaftar | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-13 | Tebak kesalahan | Email terdaftar dengan huruf besar | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-14 | Batas nilai | Email 256 karakter | 422 pada email | HTTP 422 email | LULUS |
| BB-AUTH-15 | Batas nilai | Sandi 5 karakter | 422 pada sandi | HTTP 422 password | LULUS |
| BB-AUTH-16 | Batas nilai | Sandi 6 karakter (batas bawah) | 201 | HTTP 201 Registrasi berhasil | LULUS |
| BB-AUTH-17 | Kelas ekuivalen | Konfirmasi sandi berbeda | 422 pada sandi | HTTP 422 password | LULUS |
| BB-AUTH-18 | Kelas ekuivalen | Semua isian kosong | 422 | HTTP 422 email,name,password | LULUS |
| BB-AUTH-19 | Kelas ekuivalen | Masuk dengan sandi salah | 401 | HTTP 422 email | LULUS |
| BB-AUTH-20 | Tebak kesalahan | Pesan untuk sandi salah dan email tak dikenal | Status dan pesan sama | HTTP 422 dan 422, pesan sama | LULUS |
| BB-AUTH-21 | Tebak kesalahan | Masuk dengan suntikan SQL pada email | 422, bukan 500 | HTTP 422 email | LULUS |
| BB-AUTH-22 | Kelas ekuivalen | Masuk tanpa isian | 422 | HTTP 422 email,password | LULUS |
| BB-AUTH-23 | Kelas ekuivalen | Profil tanpa token | 401 | HTTP 401 Unauthenticated. | LULUS |
| BB-AUTH-24 | Kelas ekuivalen | Profil dengan token karangan | 401 | HTTP 401 Unauthenticated. | LULUS |
| BB-AUTH-25 | Transisi status | Token setelah keluar | Berlaku sebelum, 401 sesudah | sebelum 200, sesudah 401 | LULUS |
| BB-AUTH-26 | Transisi status | Hapus akun: sandi salah, lalu benar, lalu masuk lagi | 422, 200, lalu ditolak | sandi salah 422, benar 200, masuk lagi 422 | LULUS |
| BB-AUTH-27 | Transisi status | Daftar lagi dengan email akun yang sudah dihapus | 201 | HTTP 201 Registrasi berhasil | LULUS |
| BB-AUTH-28 | Tebak kesalahan | Lupa sandi untuk email tak terdaftar | 200 tanpa membocorkan | HTTP 200 Jika email terdaftar, kode verifikasi telah dikirim ke email tersebut. | LULUS |
| BB-AUTH-29 | Batas nilai | Kode reset 5 angka | 422 pada kode | HTTP 422 code | LULUS |
| BB-AUTH-30 | Batas nilai | Kode reset 7 angka | 422 pada kode | HTTP 422 code | LULUS |
| BB-AUTH-31 | Batas nilai | Kode reset huruf | 422 pada kode | HTTP 422 code | LULUS |
| BB-AUTH-32 | Batas nilai | Kode reset kosong | 422 pada kode | HTTP 422 code | LULUS |
| BB-AUTH-33 | Kelas ekuivalen | Kode reset 6 angka tetapi salah | 422 | HTTP 422 Kode verifikasi tidak valid atau sudah kedaluwarsa. | LULUS |
| BB-AUTH-34 | Kelas ekuivalen | Login Google dengan token karangan | 401 atau 422 | HTTP 401 INVALID_ID_TOKEN | LULUS |
| BB-AUTH-35 | Kelas ekuivalen | Login lewat penyedia yang tidak didukung | 422 | HTTP 422 provider | LULUS |

## Profil dan unggahan

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-PROF-01 | Kelas ekuivalen | Ubah nama dan telepon | Tersimpan dan terbaca lagi | nama Nama Baru | LULUS |
| BB-PROF-02 | Batas nilai | Nama 256 karakter | 422 | HTTP 422 name | LULUS |
| BB-PROF-03 | Batas nilai | Tanggal lahir besok | 422 | HTTP 422 birth_date | LULUS |
| BB-PROF-04 | Batas nilai | Tanggal lahir kemarin | 200 | HTTP 200 Data profil berhasil diperbarui ke database | LULUS |
| BB-PROF-05 | Kelas ekuivalen | Tanggal lahir bukan tanggal | 422 | HTTP 422 birth_date | LULUS |
| BB-PROF-06 | Kelas ekuivalen | Jenis kelamin di luar pilihan | 422 | HTTP 422 gender | LULUS |
| BB-PROF-07 | Kelas ekuivalen | Provinsi yang tidak ada | 422 | HTTP 422 province_id | LULUS |
| BB-PROF-08 | Batas nilai | Telepon 51 karakter | 422 | HTTP 422 phone | LULUS |
| BB-PROF-09 | Tebak kesalahan | Mengirim user_id dan email milik orang lain | Diabaikan atau ditolak | HTTP 422 email,user_id | LULUS |
| BB-PROF-10 | Transisi status | Matikan notifikasi promo lalu baca lagi | Tetap mati | promo False | LULUS |
| BB-PROF-11 | Transisi status | Unggah foto PNG lalu hapus | 200 dan 200 | unggah 200, hapus 200 | LULUS |
| BB-PROF-12 | Kelas ekuivalen | Foto berupa PDF | 422 | HTTP 422 avatar | LULUS |
| BB-PROF-13 | Tebak kesalahan | HTML yang diberi nama .jpg | 422 | HTTP 422 avatar | LULUS |
| BB-PROF-14 | Tebak kesalahan | SVG berisi skrip | 422 | HTTP 422 avatar | LULUS |
| BB-PROF-15 | Batas nilai | Foto lebih dari 2 MB | 422 | HTTP 422 avatar | LULUS |
| BB-PROF-16 | Batas nilai | Berkas 0 byte | 422 | HTTP 422 avatar | LULUS |
| BB-PROF-17 | Batas nilai | Nama konter 2 karakter | 422 | HTTP 422 shop_name | LULUS |
| BB-PROF-18 | Batas nilai | Alamat konter 4 karakter | 422 | HTTP 422 address | LULUS |
| BB-PROF-19 | Batas nilai | Keahlian konter 9 buah (maksimum 8) | 422 | HTTP 422 specialties | LULUS |
| BB-PROF-20 | Kelas ekuivalen | WhatsApp konter berisi huruf | 422 | HTTP 422 whatsapp_number | LULUS |
| BB-PROF-21 | Tabel keputusan | Kota yang bukan bagian dari provinsinya | 422 | HTTP 422 city_id | LULUS |
| BB-PROF-22 | Transisi status | Konter baru sebelum disetujui admin | Tidak tampil di direktori | tidak tampil | LULUS |

## Katalog, pencarian, dan belanja

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-CATA-01 | Kelas ekuivalen | Cari "LCD" | Ada produk | HTTP 200 {'products': 1, 'courses': 1, 'partners': 3, 'info': 2} | LULUS |
| BB-CATA-02 | Kelas ekuivalen | Cari huruf kecil "lcd" | Sama seperti huruf besar | {'products': 1, 'courses': 1, 'partners': 3, 'info': 2} | LULUS |
| BB-CATA-03 | Kelas ekuivalen | Cari kata yang tidak ada | Semua kosong, 200 | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-04 | Batas nilai | Cari teks kosong | Semua kosong, 200 | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-05 | Batas nilai | Cari 100 karakter | 200 | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-06 | Batas nilai | Cari 5.000 karakter | 200, tidak error | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-07 | Tebak kesalahan | Cari "L%D" (tanda persen di tengah kata) | Tidak dianggap pengganti huruf | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-08 | Tebak kesalahan | Cari tanda "_" | Tidak cocok dengan semua data | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-09 | Tebak kesalahan | Cari kutip dan suntikan SQL | 200, kosong | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-10 | Tebak kesalahan | Cari emoji | 200 | HTTP 200 {'products': 0, 'courses': 0, 'partners': 0, 'info': 0} | LULUS |
| BB-CATA-11 | Batas nilai | Batas hasil 0, 1, 30, dan 31 | Paling banyak 30 per jenis | paling banyak 11 | LULUS |
| BB-CATA-12 | Kelas ekuivalen | Kelas yang tidak ada | 404 | HTTP 404 No query results for model [App\Models\Course] 999999 | LULUS |
| BB-CATA-13 | Kelas ekuivalen | ID kelas berupa huruf | 404 | HTTP 404 No query results for model [App\Models\Course] abc | LULUS |
| BB-CATA-14 | Transisi status | Kelas yang diarsipkan | 404 | HTTP 404 No query results for model [App\Models\Course] 3 | LULUS |
| BB-CATA-15 | Transisi status | Kelas arsip di daftar katalog | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-16 | Tabel keputusan | Detail kelas berbayar sebagai tamu | Tanpa ID video, PDF, atau isi materi | bocor: tidak ada | LULUS |
| BB-CATA-17 | Batas nilai | Kelas per halaman 0 | 200 atau 422, tidak error | HTTP 422  | LULUS |
| BB-CATA-18 | Batas nilai | Kelas per halaman 1000 | 200 atau 422, tidak error | HTTP 422  | LULUS |
| BB-CATA-19 | Kelas ekuivalen | Produk yang sudah dihapus | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-20 | Kelas ekuivalen | Mitra nonaktif di daftar mitra | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-21 | Tabel keputusan | Harga produk tanpa event yang berjalan | Sama dengan harga dasar | 0 produk berubah harga | LULUS |
| BB-CATA-22 | Kelas ekuivalen | Tautan Shopee tiap produk | Menuju halaman produk, bukan beranda toko | 11 produk, 0 tanpa tautan produk | LULUS |
| BB-CATA-23 | Kelas ekuivalen | Produk yang tidak ada | 404 | HTTP 404 No query results for model [App\Models\SponsorProduct] 999999 | LULUS |
| BB-CATA-24 | Transisi status | Event yang dinonaktifkan | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-25 | Transisi status | Banner yang sudah lewat tanggalnya | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-26 | Transisi status | Banner yang menunggu persetujuan | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-27 | Kelas ekuivalen | Banner beranda, kartu, toko, dan popup | Masing-masing ada isinya | semua terisi | LULUS |
| BB-CATA-28 | Transisi status | Konter yang menunggu persetujuan | Tidak tampil | tidak tampil | LULUS |
| BB-CATA-29 | Transisi status | Simpan lalu batalkan wishlist | Status berganti | True lalu False | LULUS |
| BB-CATA-30 | Kelas ekuivalen | Wishlist produk yang tidak ada | 404 atau 422 | HTTP 422 product_id | LULUS |
| BB-CATA-31 | Kelas ekuivalen | Wishlist tanpa masuk | 401 | HTTP 401 Unauthenticated. | LULUS |
| BB-CATA-32 | Kelas ekuivalen | Jenis bookmark di luar pilihan | 422 | HTTP 422 bookmarkable_type | LULUS |
| BB-CATA-33 | Kelas ekuivalen | Model HP untuk merek yang ada | 200 dan ada model | ada model | LULUS |
| BB-CATA-34 | Kelas ekuivalen | Model HP untuk merek yang tidak ada | 404 | HTTP 404 Brand tidak ditemukan. | LULUS |
| BB-CATA-35 | Kelas ekuivalen | Kota di Jawa Barat | 27 kabupaten/kota | 27 | LULUS |
| BB-CATA-36 | Kelas ekuivalen | Info yang tidak ada | 404 | HTTP 404 Not found | LULUS |
| BB-CATA-37 | Kelas ekuivalen | Syarat, privasi, tentang, persetujuan | Semua 200 | HTTP 200 x4 | LULUS |
| BB-CATA-38 | Tabel keputusan | Inbox tamu | Tanpa pengumuman khusus pemilik Android | tidak tampil | LULUS |
| BB-CATA-39 | Kelas ekuivalen | Verifikasi nomor sertifikat acak | 404 tanpa nama | HTTP 404 Certificate not found or not publicly verifiable | LULUS |
| BB-CATA-40 | Transisi status | Halaman sertifikat yang dicabut | Tertulis dicabut | HTTP 200 | LULUS |
| BB-CATA-41 | Kelas ekuivalen | Verifikasi KTA yang sah | Aktif, nama disamarkan | nama [UAT] B. | LULUS |
| BB-CATA-42 | Kelas ekuivalen | Verifikasi KTA karangan | 404 | HTTP 404 Membership not found | LULUS |

## Pembayaran

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-PAYM-01 | Tabel keputusan | Tamu membeli paket | 401 | HTTP 401 Unauthenticated. | LULUS |
| BB-PAYM-02 | Kelas ekuivalen | Tanpa paket | 422 | HTTP 422 package_id | LULUS |
| BB-PAYM-03 | Kelas ekuivalen | Paket berupa huruf | 422 | HTTP 422 package_id | LULUS |
| BB-PAYM-04 | Batas nilai | Paket nomor 0 | 422 | HTTP 422 package_id | LULUS |
| BB-PAYM-05 | Batas nilai | Paket yang tidak ada | 422 | HTTP 422 package_id | LULUS |
| BB-PAYM-06 | Kelas ekuivalen | Metode pembayaran karangan | 422 | HTTP 422 payment_method | LULUS |
| BB-PAYM-07 | Tebak kesalahan | Mengirim harga Rp1 dari aplikasi | Tetap harga server Rp2.000.000 | Rp2000000 | LULUS |
| BB-PAYM-08 | Transisi status | Checkout paket yang sama dua kali | Pesanan yang sama | pesanan sama | LULUS |
| BB-PAYM-09 | Tabel keputusan | Pembeli permanen membeli paket yang dimiliki | PACKAGE_ALREADY_OWNED | HTTP 422 PACKAGE_ALREADY_OWNED | LULUS |
| BB-PAYM-10 | Tabel keputusan | Bukan alumni membeli perpanjangan | RENEWAL_NOT_ELIGIBLE | HTTP 422 RENEWAL_NOT_ELIGIBLE | LULUS |
| BB-PAYM-11 | Tabel keputusan | Paket perpanjangan untuk alumni | Tampil | tampil | LULUS |
| BB-PAYM-12 | Tabel keputusan | Paket perpanjangan untuk siswa biasa | Tidak tampil | tidak tampil | LULUS |
| BB-PAYM-13 | Tabel keputusan | Paket perpanjangan untuk tamu | Tidak tampil | tidak tampil | LULUS |
| BB-PAYM-14 | Kelas ekuivalen | Riwayat transaksi | Hanya milik sendiri | 0 transaksi, semua miliknya | LULUS |
| BB-PAYM-15 | Tebak kesalahan | Membuka transaksi orang lain | 403 atau 404 | HTTP 404 No query results for model [App\Models\PaymentTransaction] 4 | LULUS |
| BB-PAYM-16 | Tebak kesalahan | Webhook lunas dengan tanda tangan palsu | Ditolak, pesanan tetap menunggu | HTTP 400, pesanan pending | LULUS |
| BB-PAYM-17 | Tebak kesalahan | Webhook tanpa tanda tangan | Ditolak, pesanan tetap menunggu | HTTP 400, pesanan pending | LULUS |
| BB-PAYM-18 | Kelas ekuivalen | Webhook kosong | 400 atau 422 | HTTP 400 | LULUS |
| BB-PAYM-19 | Transisi status | Transaksi kedaluwarsa | Status kedaluwarsa, tanpa akses | expired, Android terkunci | LULUS |
| BB-PAYM-20 | Kelas ekuivalen | Halaman kembali setelah bayar | 200 | HTTP 200 | LULUS |

## Hak akses

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-ACCE-01 | Tabel keputusan | tamu membuka materi kelas gratis | Harus masuk (401) | HTTP 401 Unauthenticated. | LULUS |
| BB-ACCE-02 | Tabel keputusan | tamu membuka materi kelas Android | Harus masuk (401) | HTTP 401 Unauthenticated. | LULUS |
| BB-ACCE-03 | Tabel keputusan | tamu membuka materi kelas iPhone | Harus masuk (401) | HTTP 401 Unauthenticated. | LULUS |
| BB-ACCE-04 | Tabel keputusan | tamu membuka kasus Hardware Solution Android | Harus masuk (401) | HTTP 401 Unauthenticated. | LULUS |
| BB-ACCE-05 | Tabel keputusan | tamu membuka kasus Hardware Solution iPhone | Harus masuk (401) | HTTP 401 Unauthenticated. | LULUS |
| BB-ACCE-06 | Tabel keputusan | siswa biasa membuka materi kelas gratis | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-07 | Tabel keputusan | siswa biasa membuka materi kelas Android | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-08 | Tabel keputusan | siswa biasa membuka materi kelas iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-09 | Tabel keputusan | siswa biasa membuka kasus Hardware Solution Android | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-10 | Tabel keputusan | siswa biasa membuka kasus Hardware Solution iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-11 | Tabel keputusan | pembeli belum bayar membuka materi kelas gratis | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-12 | Tabel keputusan | pembeli belum bayar membuka materi kelas Android | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-13 | Tabel keputusan | pembeli belum bayar membuka materi kelas iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-14 | Tabel keputusan | pembeli belum bayar membuka kasus Hardware Solution Android | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-15 | Tabel keputusan | pembeli belum bayar membuka kasus Hardware Solution iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-16 | Tabel keputusan | alumni aktif membuka materi kelas gratis | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-17 | Tabel keputusan | alumni aktif membuka materi kelas Android | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-18 | Tabel keputusan | alumni aktif membuka materi kelas iPhone | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-19 | Tabel keputusan | alumni aktif membuka kasus Hardware Solution Android | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-20 | Tabel keputusan | alumni aktif membuka kasus Hardware Solution iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-21 | Tabel keputusan | pembeli bundle (Android tuntas) membuka materi kelas gratis | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-22 | Tabel keputusan | pembeli bundle (Android tuntas) membuka materi kelas Android | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-23 | Tabel keputusan | pembeli bundle (Android tuntas) membuka materi kelas iPhone | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-24 | Tabel keputusan | pembeli bundle (Android tuntas) membuka kasus Hardware Solution Android | Terbuka (200) | HTTP 200 | LULUS |
| BB-ACCE-25 | Tabel keputusan | pembeli bundle (Android tuntas) membuka kasus Hardware Solution iPhone | Terkunci (403) | HTTP 403 | LULUS |
| BB-ACCE-26 | Tabel keputusan | Tamu membuka 36 halaman yang bukan haknya | Semua ditolak | 36 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-27 | Tabel keputusan | Siswa membuka 36 halaman yang bukan haknya | Semua ditolak | 36 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-28 | Tabel keputusan | Sponsor membuka 29 halaman yang bukan haknya | Semua ditolak | 29 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-29 | Tabel keputusan | Sponsor membuka 7 halaman miliknya | Semua 200 | 7 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-30 | Tabel keputusan | Instruktur membuka 33 halaman yang bukan haknya | Semua ditolak | 33 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-31 | Tabel keputusan | Instruktur membuka 3 halaman miliknya | Semua 200 | 3 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-32 | Tabel keputusan | Admin membuka 29 halaman miliknya | Semua 200 | 29 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-33 | Tabel keputusan | Siswa menyetujui kampanye yang benar-benar ada | 403 | HTTP 403 Akses ditolak: Peran Anda tidak memiliki izin untuk mengakses modul ini. | LULUS |
| BB-ACCE-34 | Tabel keputusan | Sponsor mengubah tiernya sendiri | 403 | HTTP 403 Akses ditolak: Peran Anda tidak memiliki izin untuk mengakses modul ini. | LULUS |
| BB-ACCE-35 | Tabel keputusan | API baca admin tanpa token | Semua 401 | 13 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-36 | Tabel keputusan | API baca admin sebagai siswa | Semua 403 | 13 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-37 | Tabel keputusan | API baca admin sebagai sponsor | Semua 403 | 13 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-38 | Tabel keputusan | API baca admin sebagai admin | Semua 200 | 13 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-39 | Tabel keputusan | API tulis admin tanpa token | Semua 401 | 20 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-40 | Tabel keputusan | API tulis admin sebagai siswa | Semua ditolak (403, atau 404 untuk ID karangan) | 20 diperiksa, menyimpang: tidak ada | LULUS |
| BB-ACCE-41 | Tabel keputusan | API tulis admin sebagai sponsor | Semua ditolak (403, atau 404 untuk ID karangan) | 20 diperiksa, menyimpang: tidak ada | LULUS |

## Belajar, kuis, dan sertifikat

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-LEAR-01 | Tabel keputusan | Membuka kuis sebelum materi wajib selesai | 403 | HTTP 403 Tuntaskan aktivitas wajib sebelum kuis. | LULUS |
| BB-LEAR-02 | Tabel keputusan | Klaim sertifikat sebelum kelas selesai | Ditolak | HTTP 409 Kelas belum tuntas. | LULUS |
| BB-LEAR-03 | Transisi status | Tandai selesai tanpa membaca sampai akhir | 422 | HTTP 422 Baca sampai akhir atau buka tautan sebelum menandai selesai. | LULUS |
| BB-LEAR-04 | Tebak kesalahan | Tandai selesai memakai sidik isi yang salah | 409 atau 422 | HTTP 409 Materi sudah diperbarui, muat ulang. | LULUS |
| BB-LEAR-05 | Transisi status | Baca sampai akhir lalu tandai selesai | 200 | HTTP 200 | LULUS |
| BB-LEAR-06 | Transisi status | Tandai selesai sekali lagi | 200 tanpa efek ganda | HTTP 200 | LULUS |
| BB-LEAR-07 | Tebak kesalahan | Lompat ke akhir video 60 detik | Tidak dihitung selesai | selesai False, 0% | LULUS |
| BB-LEAR-08 | Batas nilai | Posisi video 86.401 detik | 422 | HTTP 422 position_seconds | LULUS |
| BB-LEAR-09 | Transisi status | Mulai kuis dua kali karena tombol tertekan dua kali | Satu percobaan | percobaan sama | LULUS |
| BB-LEAR-10 | Transisi status | Mulai percobaan baru saat masih ada yang berjalan | Tidak menambah percobaan | HTTP 200 percobaan sama | LULUS |
| BB-LEAR-11 | Tebak kesalahan | Kunci jawaban di data kuis | Tidak dikirim | kunci jawaban bocor: tidak | LULUS |
| BB-LEAR-12 | Tebak kesalahan | Simpan jawaban dengan versi lama | 409 | HTTP 409 Jawaban sudah berubah di sesi lain. Muat ulang attempt. | LULUS |
| BB-LEAR-13 | Tebak kesalahan | Jawab soal milik kuis lain | 422 | HTTP 422 answers | LULUS |
| BB-LEAR-14 | Batas nilai | Jawaban 5.001 karakter | 422 | HTTP 422 answers.0.value | LULUS |
| BB-LEAR-15 | Tebak kesalahan | Mengirim nilai sendiri | 422 | HTTP 422 score | LULUS |
| BB-LEAR-16 | Kelas ekuivalen | Kirim kuis dengan semua jawaban salah | Nilai 0 | HTTP 200, nilai 0 | LULUS |
| BB-LEAR-17 | Transisi status | Kirim ulang kuis yang sudah dikirim | Nilai tidak berubah | HTTP 200, nilai tetap | LULUS |
| BB-LEAR-18 | Transisi status | Ubah jawaban setelah dikirim | Jawaban dan nilai tidak berubah | jawaban dan nilai tetap | LULUS |
| BB-LEAR-19 | Tabel keputusan | Klaim sertifikat setelah kuis gagal | Ditolak | HTTP 409 Kelas belum tuntas. | LULUS |
| BB-LEAR-20 | Batas nilai | Percobaan kuis ke-5 dan ke-6 (maksimum 5) | Ke-5 boleh, ke-6 ditolak | percobaan 2 sampai 5 diterima, ke-6 HTTP 409 | LULUS |
| BB-LEAR-21 | Kelas ekuivalen | Semua jawaban benar | Nilai 100, kelas 100% | nilai 100, progres 100% | LULUS |
| BB-LEAR-22 | Transisi status | Klaim sertifikat dua kali | Satu nomor sertifikat | nomor sama | LULUS |
| BB-LEAR-23 | Transisi status | Sertifikat privat lalu publik | Nama hanya tampil setelah publik | nama tersembunyi, lalu tampil setelah dipublikasikan | LULUS |
| BB-LEAR-24 | Tebak kesalahan | Tandai PDF selesai langsung dari halaman terakhir | 422 | HTTP 422 Buka halaman terakhir sebelum mengonfirmasi selesai. | LULUS |
| BB-LEAR-25 | Batas nilai | PDF halaman 0 | 422 | HTTP 422 page | LULUS |
| BB-LEAR-26 | Batas nilai | PDF halaman 1.001 | 422 | HTTP 422 page | LULUS |
| BB-LEAR-27 | Kelas ekuivalen | Unggah bukti tugas PNG | Diterima untuk dipindai (202) | HTTP 202 | LULUS |
| BB-LEAR-28 | Kelas ekuivalen | Unggah bukti tugas berupa program | 422 | HTTP 422 file | LULUS |
| BB-LEAR-29 | Tebak kesalahan | Unggah HTML bernama .pdf | 422 | HTTP 422 file | LULUS |
| BB-LEAR-30 | Batas nilai | Unggah berkas 0 byte | 422 | HTTP 422 file | LULUS |
| BB-LEAR-31 | Tabel keputusan | Kirim tugas kelas yang tidak dimiliki | 403 | HTTP 403 Kelas belum terbuka untuk akun Anda. | LULUS |
| BB-LEAR-32 | Tabel keputusan | Simpan offline PDF kelas yang tidak dimiliki | 403 | HTTP 403 Anda tidak memiliki akses aktif ke materi ini. | LULUS |
| BB-LEAR-33 | Kelas ekuivalen | Simpan offline materi teks | 422 | HTTP 422 Materi video YouTube hanya dapat diputar secara online dan tidak mendukung unduhan offline. | LULUS |
| BB-LEAR-34 | Batas nilai | Simpan offline di 3 HP (maksimum 2) | Dua diterima, ketiga 409 | HTTP [201, 201, 409] | LULUS |
| BB-LEAR-35 | Tabel keputusan | Unduh PDF offline dari HP terdaftar dan HP lain | 200 dan 403 | HTTP (200, 403) | LULUS |
| BB-LEAR-36 | Transisi status | Unduh setelah perangkat dicabut | Ditolak | HTTP 403 | LULUS |
| BB-LEAR-37 | Tabel keputusan | Tautan notifikasi ke tugas yang tidak dimiliki | 403 | HTTP 403 Hak akses ke kelas tugas ini telah berakhir atau tidak tersedia. | LULUS |
| BB-LEAR-38 | Tebak kesalahan | Tautan notifikasi ke situs luar | Ditolak | HTTP 422 Tautan tujuan tidak dikenali oleh LMS. | LULUS |

## Form panel admin

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-FORM-01 | Batas nilai | Harga paket: 1000 | Diterima | galat hanya: name,code | LULUS |
| BB-FORM-02 | Batas nilai | Harga paket: 999999999 | Diterima | galat hanya: name,code | LULUS |
| BB-FORM-03 | Batas nilai | Harga paket: 999 | Ditolak | galat: name,code,price (HTTP 200) | LULUS |
| BB-FORM-04 | Batas nilai | Harga paket: 1000000000 | Ditolak | galat: name,code,price (HTTP 200) | LULUS |
| BB-FORM-05 | Batas nilai | Harga paket: abc | Ditolak | galat: name,code,price (HTTP 200) | LULUS |
| BB-FORM-06 | Batas nilai | Harga paket: '' | Ditolak | galat: name,code,price (HTTP 200) | LULUS |
| BB-FORM-07 | Batas nilai | Harga coret (harga Rp50.000): 50001 | Diterima | galat hanya: name,code | LULUS |
| BB-FORM-08 | Batas nilai | Harga coret (harga Rp50.000): 50000 | Ditolak | galat: name,code,originalPrice (HTTP 200) | LULUS |
| BB-FORM-09 | Batas nilai | Harga coret (harga Rp50.000): 49999 | Ditolak | galat: name,code,originalPrice (HTTP 200) | LULUS |
| BB-FORM-10 | Kelas ekuivalen | Kelas dalam paket: [] | Ditolak | galat: name,code,courseTypes (HTTP 200) | LULUS |
| BB-FORM-11 | Batas nilai | Lama akses paket (hari): 1 | Diterima | galat hanya: name,code | LULUS |
| BB-FORM-12 | Batas nilai | Lama akses paket (hari): 3650 | Diterima | galat hanya: name,code | LULUS |
| BB-FORM-13 | Batas nilai | Lama akses paket (hari): 0 | Ditolak | galat: name,code,accessDays (HTTP 200) | LULUS |
| BB-FORM-14 | Batas nilai | Lama akses paket (hari): 3651 | Ditolak | galat: name,code,accessDays (HTTP 200) | LULUS |
| BB-FORM-15 | Batas nilai | Diskon aturan (%): 1 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-16 | Batas nilai | Diskon aturan (%): 99 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-17 | Batas nilai | Diskon aturan (%): 0 | Ditolak | galat: ruleName,benefitValue (HTTP 200) | LULUS |
| BB-FORM-18 | Batas nilai | Diskon aturan (%): 100 | Ditolak | galat: ruleName,benefitValue (HTTP 200) | LULUS |
| BB-FORM-19 | Batas nilai | Potongan aturan (Rp): 1000 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-20 | Batas nilai | Potongan aturan (Rp): 999 | Ditolak | galat: ruleName,benefitValue (HTTP 200) | LULUS |
| BB-FORM-21 | Batas nilai | Lama akses gratis (hari): 1 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-22 | Batas nilai | Lama akses gratis (hari): 3650 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-23 | Batas nilai | Lama akses gratis (hari): 0 | Ditolak | galat: ruleName,durationDays (HTTP 200) | LULUS |
| BB-FORM-24 | Batas nilai | Lama akses gratis (hari): 3651 | Ditolak | galat: ruleName,durationDays (HTTP 200) | LULUS |
| BB-FORM-25 | Batas nilai | Akhir aturan (mulai hari ini): 2027-01-02 | Diterima | galat hanya: ruleName | LULUS |
| BB-FORM-26 | Batas nilai | Akhir aturan (mulai hari ini): 2027-01-01 | Ditolak | galat: ruleName,endsAt (HTTP 200) | LULUS |
| BB-FORM-27 | Batas nilai | Diskon event (%): 1 | Diterima | galat hanya: name | LULUS |
| BB-FORM-28 | Batas nilai | Diskon event (%): 100 | Diterima | galat hanya: name | LULUS |
| BB-FORM-29 | Batas nilai | Diskon event (%): 0 | Ditolak | galat: name,discount_value (HTTP 200) | LULUS |
| BB-FORM-30 | Batas nilai | Diskon event (%): 101 | Ditolak | galat: name,discount_value (HTTP 200) | LULUS |
| BB-FORM-31 | Batas nilai | Diskon event (%): abc | Ditolak | galat: name,discount_value (HTTP 200) | LULUS |
| BB-FORM-32 | Batas nilai | Judul info: Abcd | Diterima | galat hanya: body | LULUS |
| BB-FORM-33 | Batas nilai | Judul info: 200 karakter | Diterima | galat hanya: body | LULUS |
| BB-FORM-34 | Batas nilai | Judul info: Abc | Ditolak | galat: title,body (HTTP 200) | LULUS |
| BB-FORM-35 | Batas nilai | Judul info: 201 karakter | Ditolak | galat: title,body (HTTP 200) | LULUS |
| BB-FORM-36 | Kelas ekuivalen | Tautan info: https://contoh.com | Diterima | galat hanya: body | LULUS |
| BB-FORM-37 | Kelas ekuivalen | Tautan info: http://contoh.com | Ditolak | galat: body,external_url (HTTP 200) | LULUS |
| BB-FORM-38 | Kelas ekuivalen | Tautan info: javascript:alert(1) | Ditolak | galat: body,external_url (HTTP 200) | LULUS |
| BB-FORM-39 | Batas nilai | Isi info: iiiiiiiiii | Diterima | galat hanya: title | LULUS |
| BB-FORM-40 | Batas nilai | Isi info: iiiiiiiii | Ditolak | galat: title,body (HTTP 200) | LULUS |
| BB-FORM-41 | Batas nilai | Isi info: 10001 karakter | Ditolak | galat: title,body (HTTP 200) | LULUS |
| BB-FORM-42 | Batas nilai | Harga toko resmi: 0 | Diterima | galat hanya: name | LULUS |
| BB-FORM-43 | Batas nilai | Harga toko resmi: 999999999 | Diterima | galat hanya: name | LULUS |
| BB-FORM-44 | Batas nilai | Harga toko resmi: -1 | Ditolak | galat: name,price (HTTP 200) | LULUS |
| BB-FORM-45 | Batas nilai | Harga toko resmi: 1000000000 | Ditolak | galat: name,price (HTTP 200) | LULUS |
| BB-FORM-46 | Kelas ekuivalen | Tautan toko resmi: https://tokopedia.com/x | Diterima | galat hanya: name | LULUS |
| BB-FORM-47 | Kelas ekuivalen | Tautan toko resmi: https://contoh.com/x | Ditolak | galat: name,marketplace_url (HTTP 200) | LULUS |
| BB-FORM-48 | Kelas ekuivalen | Tautan toko resmi: '' | Ditolak | galat: name,marketplace_url (HTTP 200) | LULUS |
| BB-FORM-49 | Batas nilai | Nama merek HP: AB | Diterima | galat hanya: sort_order | LULUS |
| BB-FORM-50 | Batas nilai | Nama merek HP: 100 karakter | Diterima | galat hanya: sort_order | LULUS |
| BB-FORM-51 | Batas nilai | Nama merek HP: A | Ditolak | galat: name,sort_order (HTTP 200) | LULUS |
| BB-FORM-52 | Batas nilai | Nama merek HP: 101 karakter | Ditolak | galat: name,sort_order (HTTP 200) | LULUS |
| BB-FORM-53 | Batas nilai | Judul siaran: 255 karakter | Diterima | galat hanya: message | LULUS |
| BB-FORM-54 | Batas nilai | Judul siaran: '' | Ditolak | galat: title,message (HTTP 200) | LULUS |
| BB-FORM-55 | Batas nilai | Judul siaran: 256 karakter | Ditolak | galat: title,message (HTTP 200) | LULUS |
| BB-FORM-56 | Batas nilai | Isi siaran: 1000 karakter | Diterima | galat hanya: title | LULUS |
| BB-FORM-57 | Batas nilai | Isi siaran: 1001 karakter | Ditolak | galat: title,message (HTTP 200) | LULUS |
| BB-FORM-58 | Batas nilai | Jadwal siaran: 2026-01-01T10:00 | Ditolak | galat: title,scheduled_at (HTTP 200) | LULUS |
| BB-FORM-59 | Kelas ekuivalen | Sasaran siaran: semua-orang | Ditolak | galat: title,target_audience (HTTP 200) | LULUS |
| BB-FORM-60 | Kelas ekuivalen | Email pengguna baru: baru@example.com | Diterima | galat hanya: name | LULUS |
| BB-FORM-61 | Kelas ekuivalen | Email pengguna baru: bukan-email | Ditolak | galat: name,email (HTTP 200) | LULUS |
| BB-FORM-62 | Kelas ekuivalen | Email pengguna baru: uat-siswa-a@example.com | Ditolak | galat: name,email (HTTP 200) | LULUS |
| BB-FORM-63 | Kelas ekuivalen | Peran pengguna: raja | Ditolak | galat: name,role (HTTP 200) | LULUS |
| BB-FORM-64 | Batas nilai | Telepon pengguna: +62 812-3456 | Diterima | galat hanya: name | LULUS |
| BB-FORM-65 | Batas nilai | Telepon pengguna: telepon | Ditolak | galat: name,phone (HTTP 200) | LULUS |
| BB-FORM-66 | Batas nilai | Telepon pengguna: 0000000000000000000000000000000 | Ditolak | galat: name,phone (HTTP 200) | LULUS |
| BB-FORM-67 | Batas nilai | Sandi pengguna baru: 7 karakter | Ditolak | galat: name,password (HTTP 200) | LULUS |
| BB-FORM-68 | Batas nilai | Sandi pengguna baru: 8 karakter | Diterima | galat hanya: name | LULUS |
| BB-FORM-69 | Kelas ekuivalen | Sandi pengguna baru: tanpa angka | Ditolak | galat: name,password (HTTP 200) | LULUS |
| BB-FORM-70 | Kelas ekuivalen | Sandi pengguna baru: tanpa huruf | Ditolak | galat: name,password (HTTP 200) | LULUS |
| BB-FORM-71 | Batas nilai | Nilai lulus kuis: 0 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-72 | Batas nilai | Nilai lulus kuis: 100 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-73 | Batas nilai | Nilai lulus kuis: -1 | Ditolak | galat: quizTitle,quizPassingScore (HTTP 200) | LULUS |
| BB-FORM-74 | Batas nilai | Nilai lulus kuis: 101 | Ditolak | galat: quizTitle,quizPassingScore (HTTP 200) | LULUS |
| BB-FORM-75 | Batas nilai | Percobaan kuis: 0 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-76 | Batas nilai | Percobaan kuis: 10 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-77 | Batas nilai | Percobaan kuis: -1 | Ditolak | galat: quizTitle,quizMaxAttempts (HTTP 200) | LULUS |
| BB-FORM-78 | Batas nilai | Percobaan kuis: 11 | Ditolak | galat: quizTitle,quizMaxAttempts (HTTP 200) | LULUS |
| BB-FORM-79 | Batas nilai | Batas waktu kuis (menit): 1 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-80 | Batas nilai | Batas waktu kuis (menit): 240 | Diterima | galat hanya: quizTitle | LULUS |
| BB-FORM-81 | Batas nilai | Batas waktu kuis (menit): 0 | Ditolak | galat: quizTitle,quizTimeLimit (HTTP 200) | LULUS |
| BB-FORM-82 | Batas nilai | Batas waktu kuis (menit): 241 | Ditolak | galat: quizTitle,quizTimeLimit (HTTP 200) | LULUS |
| BB-FORM-83 | Batas nilai | Alasan memberi akses: abc | Diterima | galat hanya: grantEmail | LULUS |
| BB-FORM-84 | Batas nilai | Alasan memberi akses: '' | Ditolak | galat: grantEmail,grantReason (HTTP 200) | LULUS |
| BB-FORM-85 | Batas nilai | Alasan memberi akses: ab | Ditolak | galat: grantEmail,grantReason (HTTP 200) | LULUS |
| BB-FORM-86 | Batas nilai | Alasan memberi akses: 501 karakter | Ditolak | galat: grantEmail,grantReason (HTTP 200) | LULUS |
| BB-FORM-87 | Batas nilai | Akses sampai tanggal: 2027-01-02 | Diterima | galat hanya: grantEmail | LULUS |
| BB-FORM-88 | Batas nilai | Akses sampai tanggal: 2027-01-01 | Ditolak | galat: grantEmail,grantUntil (HTTP 200) | LULUS |
| BB-FORM-89 | Batas nilai | Alasan menerbitkan KTA: 4 karakter | Ditolak | galat: purchaseType,reason (HTTP 200) | LULUS |
| BB-FORM-90 | Batas nilai | Alasan menerbitkan KTA: 5 karakter | Diterima | galat hanya: purchaseType | LULUS |
| BB-FORM-91 | Batas nilai | Alasan menerbitkan KTA: 2000 karakter | Diterima | galat hanya: purchaseType | LULUS |
| BB-FORM-92 | Batas nilai | Alasan menerbitkan KTA: 2001 karakter | Ditolak | galat: purchaseType,reason (HTTP 200) | LULUS |
| BB-FORM-93 | Kelas ekuivalen | Logo merek: JPG | Diterima | galat hanya: name,slug | LULUS |
| BB-FORM-94 | Tebak kesalahan | Logo merek: SVG berisi skrip | Ditolak | galat: name,slug,logo (HTTP 200) | LULUS |
| BB-FORM-95 | Tebak kesalahan | Logo merek: HTML bernama .jpg | Ditolak | galat: name,slug,logo (HTTP 200) | LULUS |
| BB-FORM-96 | Tebak kesalahan | Logo merek: berkas kosong | Ditolak | galat: name,slug,logo (HTTP 200) | LULUS |
| BB-FORM-97 | Tebak kesalahan | Logo merek: PNG lebih dari 2 MB | Ditolak | galat: name,slug,logo (HTTP 200) | LULUS |
| BB-FORM-98 | Kelas ekuivalen | Impor materi: impor-materi.csv | Pratinjau lolos | HTTP 200 lolos, 2 baris siap | LULUS |
| BB-FORM-99 | Tebak kesalahan | Impor materi: impor-materi-salah.csv | Pratinjau ditolak | HTTP 200 ditolak, 0 baris siap | LULUS |
| BB-FORM-100 | Tebak kesalahan | Impor materi: impor-kolom-salah.csv | Pratinjau ditolak | HTTP 422 ditolak, 0 baris siap | LULUS |
| BB-FORM-101 | Tebak kesalahan | Impor materi: impor-kode-ganda.csv | Pratinjau ditolak | HTTP 200 ditolak, 1 baris siap | LULUS |
| BB-FORM-102 | Tebak kesalahan | Impor materi: impor-hanya-header.csv | Pratinjau ditolak | HTTP 422 ditolak, 0 baris siap | LULUS |
| BB-FORM-103 | Tebak kesalahan | Impor materi: impor-formula.csv | Pratinjau ditolak | HTTP 422 ditolak, 0 baris siap | LULUS |
| BB-FORM-104 | Kelas ekuivalen | Unggah PDF materi: materi-reballing.pdf | Diterima untuk dipindai | HTTP 202  | LULUS |
| BB-FORM-105 | Tebak kesalahan | Unggah PDF materi: pdf-palsu.pdf | Ditolak | HTTP 422 file | LULUS |
| BB-FORM-106 | Tebak kesalahan | Unggah PDF materi: berkas-kosong.jpg | Ditolak | HTTP 422 file | LULUS |
| BB-FORM-107 | Batas nilai | Akhir event sehari sebelum mulai | Ditolak | galat: end_at (HTTP 200) | LULUS |
| BB-FORM-108 | Batas nilai | Akhir event sama dengan mulai | Ditolak | galat: end_at (HTTP 200) | LULUS |
| BB-FORM-109 | Kelas ekuivalen | Daftar alumni campuran dari paket uji | Dipisah: cocok, belum terdaftar, tidak sah | {'matched': 1, 'unmatched': 2, 'invalid': 2} | LULUS |
| BB-FORM-110 | Kelas ekuivalen | Menolak konter tanpa alasan | Ditolak | galat: reason (HTTP 200) | LULUS |
| BB-FORM-111 | Kelas ekuivalen | Mencabut sertifikat tanpa alasan | Ditolak | galat: revokeReason (HTTP 200) | LULUS |
| BB-FORM-112 | Transisi status | Akses kelas: belum punya, diberi, dicabut tanpa alasan, dicabut | Terkunci, terbuka, tetap terbuka, terkunci | terkunci, terbuka, tetap terbuka tanpa alasan, terkunci: [False, True, True, False] | LULUS |

## Portal sponsor

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-SPON-01 | Tabel keputusan | Tautan produk https://shopee.co.id/produk | Diterima | galat hanya: name | LULUS |
| BB-SPON-02 | Tabel keputusan | Tautan produk https://www.tokopedia.com/toko/produk | Diterima | galat hanya: name | LULUS |
| BB-SPON-03 | Tabel keputusan | Tautan produk http://shopee.co.id/produk | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-04 | Tabel keputusan | Tautan produk https://contoh.com/produk | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-05 | Tabel keputusan | Tautan produk https://palsushopee.co.id/ | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-06 | Tabel keputusan | Tautan produk https://shopee.co.id.contoh.com/ | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-07 | Tabel keputusan | Tautan produk https://shopee.co.id@contoh.com/ | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-08 | Tabel keputusan | Tautan produk javascript:alert(1) | Ditolak | galat: name,shopee_url (HTTP 200) | LULUS |
| BB-SPON-09 | Batas nilai | Harga -1 | Ditolak | galat: name,price (HTTP 200) | LULUS |
| BB-SPON-10 | Kelas ekuivalen | Harga berupa huruf | Ditolak | galat: name,price (HTTP 200) | LULUS |
| BB-SPON-11 | Batas nilai | Harga diskon sama dengan harga | Ditolak | galat: name,discount_price (HTTP 200) | LULUS |
| BB-SPON-12 | Batas nilai | Harga diskon Rp1 di bawah harga | Diterima | galat hanya: name | LULUS |
| BB-SPON-13 | Batas nilai | Nama produk 256 karakter | Ditolak | galat: name (HTTP 200) | LULUS |
| BB-SPON-14 | Kelas ekuivalen | Gambar produk berupa PDF | Ditolak | galat: name,imageFile (HTTP 200) | LULUS |
| BB-SPON-15 | Batas nilai | Gambar produk lebih dari 3 MB | Ditolak | galat: name,imageFile (HTTP 200) | LULUS |
| BB-SPON-16 | Batas nilai | Kuota tier Kontribusi: 5 produk baru per bulan | Yang ke-6 ditolak dengan penjelasan | 5 diterima, lalu: Batas kuota produk bulanan Anda (5 produk) telah tercapai. K | LULUS |
| BB-SPON-17 | Tabel keputusan | Tier Kontribusi mengajukan Hero Slider | Ditolak | galat: title (HTTP 200) | LULUS |
| BB-SPON-18 | Kelas ekuivalen | Kampanye tanpa gambar | Ditolak | galat: mediaFile (HTTP 200) | LULUS |
| BB-SPON-19 | Batas nilai | Tanggal selesai sebelum mulai | Ditolak | galat: title,end_date (HTTP 200) | LULUS |
| BB-SPON-20 | Kelas ekuivalen | Tautan kampanye bukan URL | Ditolak | galat: title,target_url (HTTP 200) | LULUS |
| BB-SPON-21 | Tebak kesalahan | Tautan kampanye javascript: | Ditolak | galat: title,target_url (HTTP 200) | LULUS |
| BB-SPON-22 | Tebak kesalahan | Gambar kampanye berupa HTML | Ditolak | galat: title,mediaFile (HTTP 200) | LULUS |
| BB-SPON-23 | Tebak kesalahan | Sponsor B mengubah produk sponsor A lewat API | 403 | HTTP 403 authorization | LULUS |
| BB-SPON-24 | Tebak kesalahan | Sponsor B menghapus produk sponsor A lewat API | 403 | HTTP 403 authorization | LULUS |
| BB-SPON-25 | Tebak kesalahan | Sponsor B membuka produk sponsor A di panel | 404 | HTTP 404 | LULUS |
| BB-SPON-26 | Tebak kesalahan | Sponsor B mengubah profil sponsor A | 403 | HTTP 403 This action is unauthorized. | LULUS |

## Keamanan

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-SECU-01 | Tebak kesalahan | Membuka /.env | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-02 | Tebak kesalahan | Membuka /.git/config | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-03 | Tebak kesalahan | Membuka /storage/logs/laravel.log | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-04 | Tebak kesalahan | Membuka /composer.json | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-05 | Tebak kesalahan | Membuka /phpinfo.php | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-06 | Tebak kesalahan | Membuka /telescope | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-07 | Tebak kesalahan | Membuka /horizon | 403 atau 404 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-08 | Tebak kesalahan | Media dengan path "../.env" | Tidak dilayani | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-09 | Tebak kesalahan | Media dengan path "..%2f..%2f.env" | Tidak dilayani | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-10 | Tebak kesalahan | Media dengan path "learning/pdfs/x.pdf" | Tidak dilayani | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-11 | Tebak kesalahan | Media dengan path "/etc/passwd" | Tidak dilayani | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-12 | Tebak kesalahan | Media dengan path "storage/app/private/fcm.json" | Tidak dilayani | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-13 | Tebak kesalahan | JSON rusak pada pendaftaran | 4xx tanpa jejak galat | HTTP 422, bocor: tidak ada | LULUS |
| BB-SECU-14 | Tebak kesalahan | Larik sebagai email | 422, bukan 500 | HTTP 422, bocor: tidak ada | LULUS |
| BB-SECU-15 | Tebak kesalahan | Metode yang salah | 405 tanpa jejak galat | HTTP 405, bocor: tidak ada | LULUS |
| BB-SECU-16 | Tebak kesalahan | Alamat API yang tidak ada | 404 tanpa jejak galat | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-17 | Tebak kesalahan | ID sangat besar | 404, bukan 500 | HTTP 404, bocor: tidak ada | LULUS |
| BB-SECU-18 | Tebak kesalahan | Form panel tanpa token CSRF | 419 | HTTP 419 | LULUS |
| BB-SECU-19 | Tebak kesalahan | Mengubah data terkunci di form panel | Ditolak | HTTP 419 | LULUS |
| BB-SECU-20 | Tebak kesalahan | Skrip pada pencarian pengguna | Dinetralkan | dinetralkan | LULUS |
| BB-SECU-21 | Tebak kesalahan | Skrip sebagai nama siswa, dilihat admin | Dinetralkan | dinetralkan | LULUS |
| BB-SECU-22 | Tebak kesalahan | Mengunduh sertifikat orang lain | 403 atau 404 | HTTP 404 | LULUS |
| BB-SECU-23 | Tebak kesalahan | Membaca percobaan kuis orang lain | 403 atau 404 | HTTP 404 No query results for model [App\Models\QuizAttempt] 9 | LULUS |
| BB-SECU-24 | Tebak kesalahan | Menandai notifikasi yang bukan miliknya | 403 atau 404 | HTTP 404 Notification not found | LULUS |
| BB-SECU-25 | Tebak kesalahan | Siswa mengubah produk sponsor | 403 | HTTP 403 authorization | LULUS |
| BB-SECU-26 | Tebak kesalahan | Siswa mengubah kelas | 403 | HTTP 403 Akses ditolak: Peran Anda tidak memiliki izin untuk mengakses modul ini. | LULUS |
| BB-SECU-27 | Kelas ekuivalen | Tajuk keamanan halaman masuk | Lengkap | kurang: tidak ada | LULUS |
| BB-SECU-28 | Kelas ekuivalen | Kuki sesi | HttpOnly dan SameSite | HttpOnly dan SameSite | LULUS |

## Pembatas percobaan

| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |
|---|---|---|---|---|---|
| BB-LOCK-01 | Batas nilai | 12 kali masuk dengan sandi salah dalam satu menit | 429 dengan Retry-After | HTTP [422, 429, 429] Terlalu banyak percobaan. Coba lagi dalam 57 detik. | LULUS |
| BB-LOCK-02 | Tebak kesalahan | Pesan saat diblokir | Bahasa Indonesia | Terlalu banyak percobaan. Coba lagi dalam 56 detik. | LULUS |
| BB-LOCK-03 | Tebak kesalahan | Halaman publik saat login diblokir | Tetap terbuka | HTTP 404 | LULUS |
