# Panduan uji manual VBAT (web dan HP)

Versi ringkas berupa tabel langkah dan hasil per fitur, sekaligus tempat mencatat temuan: [daftar-uji.md](daftar-uji.md).

Ikuti dari atas ke bawah. Urutannya sengaja: data yang dibuat di satu sesi dipakai sesi berikutnya. Berkas unggahan ada di [kit/](kit/README.md), teks siap tempel di [data-isian.md](data-isian.md), rincian tiap kasus di [uat-web.md](uat-web.md) dan `VBAT-MOBILE/docs/testing/uat-mobile.md`.

Server: `http://157.173.97.6:8088` (staging). Waktu selalu WIB.

Catatan sesi: tanggal ______ · penguji ______ · HP/Android ______ · versi APK ______ · commit web ______

## Tanda pada tiap langkah

| Tanda | Artinya |
|---|---|
| `[AUTO]` | Sudah pernah lulus di jalan otomatis (kolom Status `uat-web.md`). Cek ulang sekilas sudah cukup |
| `[SEBAGIAN]` | Bagian server sudah lulus, sisanya belum. Selesaikan bagian sisanya |
| `[BELUM]` | Belum pernah lulus |
| `[HP]` | Hanya bisa dinilai manusia dengan HP fisik |
| `[DEV]` | Butuh akses server atau dashboard Midtrans. Minta pengembang |

Isi tiap kotak: centang bila lulus. Bila gagal, biarkan kosong dan tulis laporan (lihat bagian akhir). Bila tidak bisa dijalankan, tulis `Dilewati (alasan)`.

## Sesi 0. Persiapan

- [ ] Cek asap: `bash scripts/smoke-staging.sh http://157.173.97.6:8088`. Harus semua lulus. Bila gagal, tunda uji.
- [ ] APK: buka repo GitHub **MOCKUP-VBAT**, Actions, workflow `tests`, **Run workflow** pada `main`, unduh artifact `vbat-debug-apk-...`, pasang di HP (`adb install -r nama.apk` atau salin lalu buka).
- [ ] Buat berkas besar: `powershell -ExecutionPolicy Bypass -File docs\testing\kit\tidak-valid\buat-berkas-besar.ps1`.
- [ ] Salin ke HP: `adb push docs\testing\kit\valid /sdcard/Download/vbat-sah` dan `adb push docs\testing\kit\tidak-valid /sdcard/Download/vbat-salah`.
- [ ] Siapkan kata sandi akun uji. Satu perintah per akun, ganti `admin` dengan kunci akun. Sandinya masuk ke clipboard, jangan ditempel di chat atau dokumen:

```powershell
$a = Import-Clixml "$env:USERPROFILE\.ssh\vbat-staging-uat-accounts.xml" | Where-Object Key -eq 'admin'; $a.Credential.UserName; $a.Credential.GetNetworkCredential().Password | Set-Clipboard
```

| Kunci akun | Peran di UAT | Keadaan sekarang |
|---|---|---|
| `admin` | SA | Super admin |
| `instruktur` | IN | Instruktur |
| `sponsor-a` | SP-A | Digital Ways, Gold |
| `sponsor-b` | SP-B | Bplus Acc, Kontribusi |
| `siswa-a` | S-A | Belum membeli, kelas gratis selesai |
| `pembeli-va` | S-B (sedang belajar) | Android dibeli, ujian akhir menunggu dinilai |
| `pembeli-qris` | S-B (selesai) | Bundle, Android selesai dan bersertifikat, Hardware Solution Android terbuka |
| `pembeli-pending` | Pembeli menunggu bayar | Order iPhone menunggu |
| `pembeli-batal` | Pembeli kedaluwarsa | Order kedaluwarsa |
| `alumni-c` | AL | Sudah memperpanjang |
| `alumni-d` | AL-U | Belum dikonfirmasi admin |

- [ ] Akun `@example.com` tidak bisa menerima email. Untuk reset sandi, daftar akun dengan alamat Anda sendiri (`nama+uji1@domain`).
- [ ] Siapkan HP kedua (atau kamera HP lain) untuk memindai QR.

Data yang sengaja menunggu Anda: konter "Surabaya Gadget Clinic", kampanye "Mikroskop trinokuler Digital Ways" dan "Lem gadget Digital Ways 50 ml", satu ujian untuk dinilai, satu alumni belum dikonfirmasi.

Kelas: 1 Android, 2 iPhone, 7 gratis, 8 dan 9 Hardware Solution.

## Sesi 1. Tamu (belum masuk)

- [ ] `[AUTO]` Di browser, buka `/dashboard`, `/admin/classes`, `/sponsor/dashboard`. Ketiganya ke `/login`, tanpa data. (UAT-WEB-02)
- [ ] `[AUTO]` Buka `/`, `/courses/1`, `/courses/999999`, `/student-app`, `/payment/finish`. Beranda dan kelas tampil tanpa materi berbayar; ID palsu 404; `/student-app` ke `/login`; halaman bayar minta buka aplikasi lagi. (UAT-WEB-33)
- [ ] `[AUTO]` Buka `/verify/ACAK123` dan `/membership/verify/ACAK123`: "tidak ditemukan" tanpa nama siapa pun. Kode asli diuji di sesi 4. (UAT-WEB-18)
- [ ] `[HP]` Pasang baru, buka, lewati onboarding, "Masuk sebagai tamu". Splash tidak macet, onboarding sekali, materi berbayar terkunci. (UAT-MOB-01)
- [ ] `[HP]` Beranda: isi sama dengan panel, popup sekali, preview kelas berbayar berhenti di 10 detik lalu menawarkan paket, kartu membuka kelas. (UAT-MOB-12)
- [ ] `[HP]` Katalog: cari kata yang ada dan yang tidak ada; hasil kosong berbeda dengan gagal muat; kelas gratis terbuka. (UAT-MOB-13)
- [ ] `[HP]` Pilih paket, "Bayar sekarang" sebagai tamu: diarahkan masuk tanpa transaksi, sesudah masuk kembali ke checkout yang sama. (UAT-MOB-17)

## Sesi 2. Siswa baru

- [ ] `[HP]` Daftar dengan alamat Anda sendiri; daftar lagi dengan email sama (pesan "sudah terdaftar"); tekan Daftar berulang sampai "Terlalu banyak percobaan...". (UAT-MOB-02)
- [ ] `[HP]` Sandi salah ditolak, sandi benar masuk, tutup lalu buka: tetap masuk. (UAT-MOB-03)
- [ ] `[HP]` Lupa sandi: kode salah ditolak, kode benar mengganti sandi, sandi lama mati. SMTP sudah terpasang di staging, tetapi pengiriman belum pernah dibuktikan; bila email tidak datang (cek juga Spam), catat sebagai bug. (UAT-MOB-05)
- [ ] `[SEBAGIAN]` Web: `/forgot-password`, buka tautan, ganti sandi, tautan bekas ditolak. Pengiriman email nyata belum terbukti. (UAT-WEB-06)
- [ ] `[SEBAGIAN]` Minta kode reset, salah 5 kali (kode hangus), minta baru dan tunggu lebih dari 15 menit (ditolak); sesudah reset semua sesi keluar. (UAT-SYS-21)
- [ ] `[BELUM]` Google: tutup pemilih akun (tanpa error), pilih akun, keluar, masuk lagi. Bila tombol tidak ada, tulis `Dilewati (client ID belum dipasang)`. (UAT-MOB-04)
- [ ] `[BELUM]` Google untuk email baru, email staf (ditolak), dan email terdaftar belum terverifikasi (tidak diambil alih). (UAT-SYS-20)
- [ ] `[HP]` Edit profil: ganti foto dengan `foto-profil.jpg`; coba `gambar-besar.png` dan `gambar-jenis-salah.gif` (ditolak); hapus foto. (UAT-MOB-10)
- [ ] `[HP]` Simpan produk ke wishlist, ganti akun (kosong), kembali (ada lagi). (UAT-MOB-14)
- [ ] `[AUTO]` Di web, masuk sebagai `siswa-a`, buka `/dashboard` dan `/admin/users`: tidak masuk panel. (UAT-WEB-03)

## Sesi 3. Pembeli (Midtrans sandbox)

Bayar Virtual Account di `https://simulator.sandbox.midtrans.com/bca/va/index`. **QRIS dan GoPay jangan dipakai**: simulatornya menolak akun sandbox ini dengan `error=2603`. Pakai akun baru atau `siswa-a`.

- [ ] `[AUTO]` Checkout paket Android dengan VA, bayar di simulator. Dalam 1 menit lunas; kelas Android, premium, KTA terbit; iPhone terkunci; notifikasi "Pembayaran berhasil"; detail di admin tanpa `signature_key`. (UAT-SYS-01)
- [ ] `[HP]` Di HP status berubah sendiri dari "Menunggu pembayaran" ke "Pembayaran berhasil" (paling lama 3 menit), KTA tampil di Profil. (UAT-MOB-18)
- [ ] `[BELUM]` QRIS di HP. Tulis `Dilewati (error 2603)`. (UAT-MOB-19)
- [ ] `[BELUM]` QRIS di server. Tulis `Dilewati (error 2603)`. (UAT-SYS-02)
- [ ] `[HP]` Transaksi pending: tutup Snap, buka dari Riwayat, "Lanjutkan pembayaran" membuka Snap yang sama, "Ganti metode" mengganti pesanan lama. (UAT-MOB-20)
- [ ] `[SEBAGIAN]` Kedaluwarsa: expire order di dashboard sandbox. Status "Kedaluwarsa", tanpa akses dan KTA. Bagian transaksi tanpa metode butuh 25 jam: buat sekarang, cek besok. (UAT-SYS-03)
- [ ] `[HP]` Di HP: "Kedaluwarsa", tombol "Mulai lagi", tanpa tombol lanjut bayar. Bisa dilihat dengan `pembeli-batal`. (UAT-MOB-21)
- [ ] `[AUTO]` Batalkan (simulator/dashboard atau ganti pesanan), cari order di `/admin/transactions`, Detail: "Dibatalkan", checkout baru bisa dimulai. (UAT-SYS-04)
- [ ] `[HP]` Di HP: status "Dibatalkan", akses tertutup, "Mulai lagi". (UAT-MOB-22)
- [ ] `[HP]` `pembeli-va` mencoba membeli paket Android lagi: halaman bayar tidak dibuka, pesan "sudah memiliki". (UAT-MOB-24)
- [ ] `[AUTO]` Server: paket dimiliki ditolak; checkout dua kali memberi order yang sama. `[DEV]` Bila dua order terbayar, refund satu: KTA tetap satu, akses tetap. (UAT-SYS-07)
- [ ] `[HP]` Riwayat transaksi: gulir ke halaman kedua (tanpa baris ganda), filter, lalu mode pesawat dan muat ulang: pesan dan coba lagi. (UAT-MOB-27)
- [ ] `[AUTO]` `[DEV]` Refund penuh dan sebagian dari dashboard sandbox, cek kelas dan KTA di HP. (UAT-SYS-08)
- [ ] `[AUTO]` `[DEV]` Kosongkan URL notifikasi, bayar, tutup aplikasi, tunggu 5 menit: tetap lunas lewat sinkronisasi. Kembalikan URL. (UAT-SYS-05)
- [ ] `[AUTO]` `[DEV]` Pada transaksi lunas di Midtrans tetapi pending di admin, Detail lalu Sinkronkan dua kali: lunas, KTA tidak ganda. (UAT-WEB-15)
- [ ] `[AUTO]` `[DEV]` Webhook dengan nominal salah (422), tanda tangan salah (400), `status_code` selain 200 (diabaikan). (UAT-SYS-06)
- [ ] `[BELUM]` `[DEV]` `payments:backfill-grants` hanya dengan persetujuan pemilik. Tanpa itu tulis `Dilewati`. (UAT-SYS-09)

## Sesi 4. Belajar sampai sertifikat

Pakai akun yang baru membeli di sesi 3 atau `pembeli-va`.

- [ ] `[HP]` Video: tidak bisa melompat atau mempercepat, lanjut dari posisi terakhir, selesai setelah sekitar 95%. Pakai materi "Video Singkat". (UAT-MOB-28)
- [ ] `[HP]` Materi teks: tombol selesai aktif hanya setelah gulir sampai akhir. (UAT-MOB-29)
- [ ] `[HP]` Kuis: jawab sebagian, tutup aplikasi, lanjutkan (jawaban dan tanda ragu ada), kirim. (UAT-MOB-30)
- [ ] `[HP]` Tugas: simpan draf, unggah `jawaban-tugas.pdf`, coba `tugas-besar-21mb.pdf` dan `catatan.txt` (ditolak), kirim. Nilai menyusul di sesi 9 (dikembalikan, kirim ulang, dinilai). (UAT-MOB-31)
- [ ] `[AUTO]` Selesaikan satu materi: streak dan badge bertambah. Pengingat streak baru bisa dinilai besok malam (19.00-23.00). (UAT-SYS-17)
- [ ] `[HP]` Profil: badge dan streak sama dengan server, tanpa angka contoh. (UAT-MOB-38)
- [ ] `[HP]` Kelulusan (`pembeli-qris`): terbitkan sertifikat, bagikan, atur publik, pindai QR dari HP lain. Sertifikat privat tidak membagikan tautan. (UAT-MOB-32)
- [ ] `[SEBAGIAN]` QR membuka `/verify/{kode}` di alamat staging. Pindai dari HP belum pernah dicoba. (UAT-SYS-15)
- [ ] `[HP]` Profil, kartu KTA: pindai QR dari HP lain, nama tersamar, status aktif. Langkah menonaktifkan KTA: `Dilewati`, panel tidak punya tombolnya. (UAT-MOB-37)
- [ ] `[BELUM]` `assetlinks.json` masih 404, jadi QR membuka browser, bukan aplikasi. Tulis `Dilewati (domain belum diisi)`. (UAT-SYS-24)

## Sesi 5. Hardware Solution

- [ ] `[HP]` `siswa-a` atau akun kelas belum 100%: kasus terkunci dengan progres dan tombol lanjutkan. (UAT-MOB-34)
- [ ] `[HP]` Kelas 100% tetapi premium dicabut admin: tetap terkunci, lembar menyebut premium perlu diaktifkan, tombol membuka Langganan. (UAT-MOB-35)
- [ ] `[HP]` `pembeli-qris`: kasus Android terbuka, filter brand dan kategori bekerja; iPhone tetap terkunci. (UAT-MOB-36)
- [ ] `[AUTO]` Cocokkan tiga keadaan di atas dengan panel. (UAT-SYS-13)

## Sesi 6. Alumni

Aturan alumni di staging berakhir **31-01-2027**. Catat nilai ini; setiap kali mengubahnya, kembalikan ke sini (bukan ke `2027-01-01` seperti teks UAT, yang sudah lewat).

- [ ] `[AUTO]` `/admin/sales`, Aturan Akses & Promo, buat aturan uji, tempel isi `alumni-campuran.csv`, Pratinjau (yang punya akun dan belum terpisah), Terapkan, Konfirmasi semua hanya untuk yang tampil. (UAT-WEB-12)
- [ ] `[SEBAGIAN]` `alumni-c`: semua kelas terbuka, Hardware Solution setelah 100%, nomor VIP tampil. `alumni-d` belum mendapat apa pun sampai email terbukti atau dikonfirmasi admin. (UAT-SYS-10)
- [ ] `[AUTO]` Hanya alumni melihat paket "Perpanjangan Tahunan" Rp100.000; `siswa-a` dan pembeli tidak. (UAT-WEB-13)
- [ ] `[AUTO]` Ubah akhir aturan alumni ke kemarin: `alumni-d` (sudah dikonfirmasi, belum memperpanjang) terkunci, perpanjangan ditawarkan, KTA tetap aktif. (UAT-SYS-11)
- [ ] `[HP]` Di HP: "Akses Berakhir", KTA "Berlaku selamanya", tombol Perpanjang membuka paketnya, bayar VA, kelas terbuka sampai tanggal baru. (UAT-MOB-25)
- [ ] `[AUTO]` 365 hari dari sisa masa atau dari sekarang, KTA tetap satu; bukan alumni ditolak `RENEWAL_NOT_ELIGIBLE`. Sesudah itu kembalikan akhir aturan ke 31-01-2027. (UAT-SYS-12)
- [ ] `[HP]` Profil, daftar konter alumni (data-isian bagian 16): status "menunggu admin". Disetujui di sesi 9. (UAT-MOB-16)
- [ ] `[HP]` Bantuan: tombol Pak Tomi hanya untuk premium; setelah keluar nomornya tidak tersisa. (UAT-MOB-39)

## Sesi 7. Sponsor

- [ ] `[AUTO]` Masuk `sponsor-a`: ke `/sponsor/dashboard`; `/admin/users` dan `/admin/transactions` 403; sidebar hanya menu sponsor. (UAT-WEB-04)
- [ ] `[AUTO]` `sponsor-b`, `/sponsor/products`: isi sampai kuota penuh, tambah satu lagi (ditolak), coba tautan `https://evilshopee.co.id/`, `http://`, domain lain; unggah `logo-berisi-skrip.svg` (ditolak). (UAT-WEB-27)
- [ ] `[AUTO]` `sponsor-b` tidak bisa membuat popup/hero di luar tier; `sponsor-a` ajukan hero dengan gambar. Setelah disetujui (sesi 9), ubah: kembali menunggu review. (UAT-WEB-28)
- [ ] `[AUTO]` Ganti ID di alamat ke produk/kampanye sponsor lain: 403/404; analitik hanya data sendiri. (UAT-WEB-30)
- [ ] `[AUTO]` `/sponsor/notifications`: ajukan push, lalu lebih dari jatah bulanan. Catat hasilnya (saat ini jatah tidak ditegakkan). (UAT-WEB-31)

## Sesi 8. Instruktur

- [ ] `[AUTO]` Masuk `instruktur`: `/admin/content`, `/admin/quizzes`, `/admin/lms/reviews` terbuka; `/admin/transactions`, `/admin/users`, `/admin/sales` 403. (UAT-WEB-05)
- [ ] `[AUTO]` Materi video, teks, PDF pada modul uji (data-isian bagian 2), satu video preview; kuis 10 soal (bagian 3); studi kasus di mode otomatis ditolak. (UAT-WEB-08)
- [ ] `[AUTO]` `/admin/lms/reviews`: nilai ujian `pembeli-va` yang menunggu; kembalikan tugas dengan catatan, siswa kirim ulang, beri nilai. Di HP catatan dan nilai tampil. (UAT-WEB-09)

## Sesi 9. Super admin

Masuk dan kelas:

- [ ] `[AUTO]` Sandi salah ditolak bahasa Indonesia; sandi benar ke `/dashboard`; buka semua menu sidebar (satu judul per halaman, tanpa galat); keluar. (UAT-WEB-01)
- [ ] `[AUTO]` Kelas baru (data-isian bagian 1): draf, ganti judul (kode tetap), Publikasi ditolak sebelum lengkap, lalu Draf dan Arsip. (UAT-WEB-07)
- [ ] `[AUTO]` Tab Peserta & Akses: tanpa alasan ditolak; beri, perpanjang, cabut akses `siswa-a`; cek HP dan `/admin/audit`. (UAT-WEB-10)
- [ ] `[AUTO]` Akses berakhir hari ini: setelah 23.59 materi terkunci dan notifikasi "Masa akses telah berakhir". Cek besok. (UAT-SYS-14)
- [ ] `[HP]` Akses berbatas waktu yang lewat: materi terkunci, juga lewat tautan notifikasi; KTA dan sertifikat tetap. (UAT-MOB-26)
- [ ] `[AUTO]` Unggah massal di `/admin/bulk-upload`: `impor-materi.csv`, `impor-materi-pdf.csv`, lalu semua berkas salah (lihat tabel di kit). Kelas draf `UJI-IMPOR` sudah siap menerimanya. Tidak punya ID UAT.

Paket, transaksi, KTA, sertifikat:

- [ ] `[AUTO]` Paket uji (bagian 5): harga coret lebih rendah dan tanpa kelas ditolak; paket bertransaksi tidak bisa dihapus; aktif tampil di HP. (UAT-WEB-11)
- [ ] `[AUTO]` `/admin/transactions`: cari email dan nomor order, filter status, Detail tanpa `signature_key`. (UAT-WEB-14)
- [ ] `[AUTO]` `/admin/memberships`: terbit tanpa alasan ditolak, dengan alasan berhasil (`VBAT-YYYYMM-XXXXXX`), cari nama/email/nomor. (UAT-WEB-16)
- [ ] `[AUTO]` `/admin/certificates`: cabut tanpa alasan ditolak, dengan alasan; `/verify/{kode}` menampilkan "dicabut". Gunakan sertifikat akun uji. (UAT-WEB-17)
- [ ] `[HP]` Verifikasi nomor yang dicabut di HP: "Sertifikat dicabut" dengan tanggal dan jam; nomor acak "tidak ditemukan". (UAT-MOB-33)

Pengguna:

- [ ] `[AUTO]` `/admin/users`: ubah peran akun uji ke Instruktur lalu kembali (HP diminta masuk lagi), hapus, super admin tidak bisa menghapus diri sendiri. (UAT-WEB-19)
- [ ] `[AUTO]` Edit pengguna, ganti sandinya: sesi HP dan web dicabut, sandi lama ditolak, audit tanpa sandi. (UAT-WEB-35)
- [ ] `[HP]` Setelah sesi dicabut: satu halaman masuk, tidak bertumpuk, tanpa data lama; masuk lagi kembali ke halaman semula. (UAT-MOB-07)
- [ ] `[AUTO]` Siswa di web: `/settings/profile` berakhir di `/student-app`; di HP ubah profil, hapus akun, daftar ulang; transaksi tetap di admin. Pakai akun yang punya transaksi. (UAT-WEB-32)
- [ ] `[HP]` Hapus akun di HP: sandi salah ditolak, sandi benar menjadi tamu; akun Google: tutup pemilih tidak menghapus. Pakai akun khusus. (UAT-MOB-11)
- [ ] `[AUTO]` Akun terhapus tidak bisa masuk, data pribadi hilang, transaksi tercatat, email bebas dipakai. (UAT-SYS-18)

Konten dan persetujuan:

- [ ] `[AUTO]` `/admin/info`, `/admin/legal`, `/admin/faqs`, `/admin/devices`, `/admin/official-store` (bagian 8-11); unggah `gambar-jenis-salah.gif` dan `gambar-besar.png` (ditolak). (UAT-WEB-23)
- [ ] `[HP]` Toko Resmi membuka marketplace setelah konfirmasi, E-book hanya PDF kelas yang dimiliki, Pusat Informasi bisa dicari. (UAT-MOB-15)
- [ ] `[AUTO]` `/admin/alumni-shops`: setujui "Surabaya Gadget Clinic", tolak konter uji Anda dengan alasan. Hanya yang disetujui ada di Direktori. (UAT-WEB-24)
- [ ] `[AUTO]` `/admin/events` (bagian 7), `/admin/feed`, `/admin/best-deals`, `/admin/campaigns`: setujui "Mikroskop trinokuler Digital Ways", tolak "Lem gadget Digital Ways 50 ml". (UAT-WEB-22)
- [ ] `[AUTO]` `/admin/best-deals`: tambah lalu keluarkan produk `sponsor-a`. (Penolakan lewat API untuk `sponsor-b` sudah lulus.) (UAT-WEB-29)
- [ ] `[AUTO]` `/admin/sponsors`: ganti tier `sponsor-a` lalu kembalikan, logo PDF dan PNG besar ditolak, nonaktifkan `sponsor-b` (hilang dari aplikasi) lalu aktifkan. (UAT-WEB-26)
- [ ] `[AUTO]` Beranda dan Belanja di HP, `/api/v1/sponsors/partners` 200, sponsor nonaktif berhenti tayang. (UAT-SYS-23)
- [ ] `[AUTO]` Matriks benefit tier: ubah kuota Gold, Diamond tanpa batas, Kontribusi tanpa Hero, reset baris dan semua. Override per sponsor hanya lewat API `[DEV]`. (UAT-WEB-34)
- [ ] `[AUTO]` `/admin/analytics` ganti rentang dan ekspor Excel; `/admin/audit` tanpa sandi atau token. (UAT-WEB-25)
- [ ] `[AUTO]` `/admin/rules` (bagian 18): `abc` ditolak, ubah versi minimum, matikan lalu nyalakan pembayaran, ubah WhatsApp VIP; semua tercatat. (UAT-WEB-21)
- [ ] `[HP]` Saat versi minimum tinggi: hanya halaman "Perbarui aplikasi", tombol ke Play Store; setelah dikembalikan normal. (UAT-MOB-09)
- [ ] `[HP]` Saat pembayaran dimatikan: tombol "Hubungi admin" ke WhatsApp, tanpa transaksi. Nyalakan lagi. (UAT-MOB-23)
- [ ] `[SEBAGIAN]` Dua langkah di atas sambil aplikasi terbuka; server menolak transaksi saat pembayaran mati. (UAT-SYS-22)

## Sesi 10. Notifikasi

Kredensial FCM sudah terpasang di staging (`lms:ops-status`: `push_authenticated` true), tetapi push belum pernah dibuktikan sampai di HP. Bila tidak sampai, catat sebagai bug.

- [ ] `[SEBAGIAN]` Broadcast ke "Punya akses kelas Android" (bagian 15), satu langsung dan satu 5 menit lagi; setujui satu pengajuan sponsor, tolak satu. (UAT-WEB-20)
- [ ] `[HP]` Push saat aplikasi tertutup dan terbuka, tap menuju halaman tujuan, kotak masuk, tandai semua dibaca. (UAT-MOB-40)
- [ ] `[HP]` Tap notifikasi materi kelas yang tidak dimiliki: tetap terkunci dengan penjelasan. (UAT-MOB-41)
- [ ] `[SEBAGIAN]` `[DEV]` `art lms:ops-status` tanpa `problems`, `art schedule:list` memuat jadwal, push sampai. (UAT-SYS-16)

## Sesi 11. Offline dan keamanan di HP

- [ ] `[HP]` Simpan PDF modul, mode pesawat, baca sampai akhir, online lagi: progres terkirim sekali. (UAT-MOB-42)
- [ ] `[HP]` Mode pesawat, tutup paksa, buka: tanpa error, PDF terbaca, halaman online menawarkan coba lagi, tidak keluar akun. (UAT-MOB-08)
- [ ] `[HP]` `[DEV]` Perangkat dicabut lewat API, buka Unduhan online, lalu mode pesawat: PDF itu hilang, yang lain tetap. (UAT-MOB-43)
- [ ] `[HP]` Mode pesawat, majukan jam lebih dari 7 hari (ditolak), kembalikan (ditolak karena jam mundur), online (terbuka lagi). (UAT-MOB-44)
- [ ] `[HP]` Batas: HP ketiga ditolak, kuota 100 MiB (pakai `pdf-sah-9mb.pdf` sebagai beberapa materi). Langkah PDF lebih dari 10 MB: `Dilewati`, panel sudah menolak unggahnya. (UAT-MOB-45)
- [ ] `[SEBAGIAN]` `[DEV]` 2 perangkat, ketiga ditolak, cabut satu lewat `POST /api/v1/lms/offline/devices/{device_id}/revoke`, slot terpakai lagi. (UAT-SYS-19)
- [ ] `[HP]` Keluar, masuk akun lain: unduhan akun sebelumnya tidak terlihat. (UAT-MOB-46)
- [ ] `[HP]` Keluar: kembali ke tamu, unduhan dan notifikasi pribadi terhapus. (UAT-MOB-06)
- [ ] `[HP]` Screenshot dan rekam layar di video berbayar, kuis, teks, tugas, e-book, Hardware Solution, Unduhan: hitam atau ditolak; video gratis boleh; layar aman tidak tampil di aplikasi terbaru. (UAT-MOB-47)
- [ ] `[HP]` Koneksi lambat atau putus di Beranda, katalog, Kelas Saya, Riwayat: "gagal muat" berbeda dari "kosong", tanpa exception mentah. (UAT-MOB-48)

## Sesi 12. Pemeriksaan visual dan teks

Tanpa ID UAT. Lakukan di HP (mode terang dan gelap bila ada, ukuran huruf terbesar) dan di browser lebar serta sempit (360 px).

- [ ] Semua teks bahasa Indonesia; tidak ada teks Inggris, `lorem`, atau data contoh. Panel admin masih punya beberapa pesan Inggris (mis. "Question added."): catat di mana.
- [ ] Tidak ada teks terpotong, tumpang tindih, atau gulir ke samping.
- [ ] Gambar tidak gepeng atau pecah; rasio banner sesuai.
- [ ] Harga `Rp` dengan titik ribuan; tanggal dan jam WIB.
- [ ] Kalimat galat menjelaskan apa yang salah dan apa yang harus dilakukan.
- [ ] Setiap daftar punya keadaan kosong yang jelas.
- [ ] Tombol ditekan dua kali cepat tidak membuat data ganda.
- [ ] Ketik teks karakter khusus dari data-isian bagian 19: tampil apa adanya.

## Setelah selesai

- [ ] Kembalikan: aturan alumni 31-01-2027, pembayaran nyala, versi minimum dan nomor VIP lama, tier dan status sponsor.
- [ ] Nonaktifkan paket, aturan, event, dan kampanye `[UJI]`.
- [ ] Isi kolom Status di `uat-web.md` dan `uat-mobile.md`.

## Cara melaporkan bug

Satu laporan per masalah. Jangan menyertakan kata sandi, token, atau `signature_key`.

```markdown
### [Tingkat: Tinggi | Sedang | Rendah] Judul singkat

- ID UAT: UAT-XXX-00 (atau "di luar UAT")
- Waktu: 02-01-2027 14.35 WIB
- Akun (kunci): pembeli-va
- Tempat: URL atau nama layar
- Perangkat: HP/Android ___, versi aplikasi ___ / browser ___
- Langkah:
  1.
  2.
- Yang diharapkan:
- Yang terjadi (salin pesan persis):
- Terulang: selalu / kadang / sekali
- Lampiran: tangkapan layar atau video (layar aman tidak bisa difoto, tulis saja)
```

Tingkat **Tinggi**: uang, akses, data hilang, data orang lain terlihat, aplikasi tertutup sendiri. **Sedang**: fitur tidak berjalan tetapi ada jalan lain. **Rendah**: tampilan dan teks.
