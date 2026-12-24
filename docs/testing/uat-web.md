# UAT Web Admin dan Alur Sistem VBAT Ponsel

Uji terima yang dijalankan **manusia** di server **staging** (`http://157.173.97.6:8088`, atau URL staging yang berlaku). Strategi tes dan peta regresi ada di [README.md](README.md). Kasus layar HP ditulis di repo mobile, `VBAT-MOBILE/docs/testing/uat-mobile.md` (ID `UAT-MOB-xx`). Kasus di sini merujuk ke sana bila alurnya berlanjut di HP.

## Cara memakai

- Jalankan [cek asap](smoke-staging.md) lebih dulu. Bila cek asap gagal, UAT ditunda.
- Siapkan akun uji di staging, **bukan** akun demo seeder dengan sandi umum:
  - **SA**: super admin.
  - **IN**: instruktur.
  - **SP-A** dan **SP-B**: dua sponsor dengan tier berbeda (mis. Gold dan Kontribusi).
  - **S-A**: siswa baru tanpa paket.
  - **S-B**: siswa dengan paket aktif dan KTA.
  - **AL**: alumni yang emailnya ada di daftar aturan alumni.
  - **AL-U**: alumni yang emailnya ada di daftar tetapi belum terverifikasi.
- Kata sandi akun uji tidak ditulis di dokumen ini, di git, atau di chat.
- Pembayaran memakai **Midtrans sandbox** (simulator VA/QRIS), bukan uang asli.
- Kolom Status diisi `Lulus`, `Gagal (catatan)`, atau `Dilewati (alasan)`. Kasus gagal dilaporkan dengan jam, akun, URL, dan tangkapan layar.
- Waktu selalu WIB (`Asia/Jakarta`).
- Perintah `art ...` dijalankan di server sesuai `deployment-runbook.md` bagian 0 (`art() { sudo -u www php artisan "$@"; }`).

Catatan sesi: tanggal ______ · penguji ______ · URL staging ______ · commit web ______ · versi APK ______

## A. Masuk dan pemisahan peran

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-01 | SA | Akun SA aktif | 1. Buka `/login`, masuk dengan sandi salah. 2. Masuk dengan sandi benar. 3. Buka semua menu sidebar satu per satu. 4. Keluar. | Sandi salah ditolak dengan pesan bahasa Indonesia. Sandi benar membuka `/dashboard`. Setiap menu terbuka tanpa galat dan hanya punya satu judul halaman. Keluar kembali ke halaman masuk. Bila 2FA aktif, halaman kode 2FA muncul sebelum dashboard. | |
| UAT-WEB-02 | Tamu | Belum masuk | 1. Buka `/dashboard`, `/admin/classes`, `/sponsor/dashboard`. | Ketiganya diarahkan ke `/login`. Tidak ada data yang tampil. | |
| UAT-WEB-03 | S-A | Akun siswa | 1. Masuk di `/login`. 2. Buka `/dashboard` dan `/admin/users` lewat bilah alamat. | Siswa tidak masuk panel admin: 403 atau diarahkan ke halaman siswa. Menu admin tidak terlihat. | |
| UAT-WEB-04 | SP-A | Akun sponsor | 1. Masuk. 2. Buka `/admin/users` dan `/admin/transactions` lewat bilah alamat. | Masuk langsung ke `/sponsor/dashboard`. Sidebar hanya berisi menu sponsor. Rute admin memberi 403. | |
| UAT-WEB-05 | IN | Akun instruktur | 1. Masuk. 2. Buka `/admin/content`, `/admin/quizzes`, `/admin/lms/reviews`. 3. Buka `/admin/transactions`, `/admin/users`, `/admin/sales`. | Langkah 2 terbuka. Langkah 3 memberi 403. Sidebar hanya menautkan halaman yang boleh dibuka instruktur. | |
| UAT-WEB-06 | Semua | Kotak email akun uji bisa dibuka (server email nyata, bukan `MAIL_MAILER=log`) | 1. `/forgot-password`, isi email. 2. Buka tautan dari email, isi sandi baru. 3. Masuk dengan sandi lama, lalu sandi baru. 4. Buka tautan reset yang sama sekali lagi. | Email reset diterima. Sandi lama ditolak, sandi baru diterima. Tautan bekas tidak bisa dipakai ulang. | |

## B. Super admin: kelas dan belajar

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-07 | SA | - | 1. `/admin/classes/create`, buat kelas uji. 2. Ganti judulnya. 3. Tekan Publikasi sebelum checklist lengkap. 4. Lengkapi checklist, Publikasi. 5. Tarik ke Draf, lalu Arsipkan. | Kelas baru berstatus draf. Ganti judul tidak mengubah slug/kode. Publikasi ditolak selama checklist belum lengkap, lalu berhasil. Kelas draf/arsip tidak tampil di katalog aplikasi (`UAT-MOB-13`). | |
| UAT-WEB-08 | SA, IN | Kelas uji ada | 1. `/admin/content`: tambah materi video, teks, dan PDF. Tandai satu video sebagai preview. 2. `/admin/quizzes`: buat kuis dengan 3 tipe soal dan pilih mode penilaian. 3. Tambahkan soal studi kasus ke kuis bermode otomatis. | Materi tersimpan dan tampil berurutan di aplikasi. Preview hanya terputar 5-10 detik untuk tamu (`UAT-MOB-12`). Soal studi kasus di kuis otomatis ditolak dengan pesan; mode manual dan hybrid menerimanya. | |
| UAT-WEB-09 | SA, IN | Siswa sudah mengirim tugas (`UAT-MOB-31`) | 1. `/admin/lms/reviews`, buka kiriman. 2. Kembalikan untuk revisi dengan catatan. 3. Setelah siswa kirim ulang, beri nilai. | Status kiriman berubah sesuai langkah. Siswa melihat catatan dan nilai di aplikasi. | |
| UAT-WEB-10 | SA | Kelas Android terbit, akun S-A | 1. `/admin/classes/{id}`, tab Peserta & Akses. 2. Beri akses ke S-A **tanpa** alasan. 3. Beri akses dengan alasan dan tanggal akhir. 4. Perpanjang. 5. Cabut. 6. Buka `/admin/audit`. | Langkah 2 ditolak (alasan wajib). Langkah 3-5 berlaku langsung di aplikasi S-A, termasuk Hardware Solution dengan masa yang sama. Setiap langkah tercatat di log audit dengan alasan dan pelaku. | |

## C. Super admin: paket, aturan akses, transaksi

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-11 | SA | - | 1. `/admin/sales`, tab Paket & Harga, buat paket uji. 2. Isi harga coret lebih rendah dari harga. 3. Simpan tanpa memilih kelas. 4. Coba hapus paket yang sudah punya transaksi. | Langkah 2 dan 3 ditolak dengan pesan. Paket bertransaksi tidak bisa dihapus. Paket aktif tampil di aplikasi dengan harga dari server. | |
| UAT-WEB-12 | SA | Daftar email alumni dari pemilik (K1) | 1. Tab Aturan Akses & Promo, buka aturan "Alumni Free Premium". 2. Tempel daftar email (campur huruf besar dan spasi), tekan Pratinjau. 3. Terapkan ke aturan ini. 4. Lihat status tiap alamat. 5. Tandai alumni untuk satu akun yang belum terverifikasi, lalu Konfirmasi semua. | Pratinjau memisahkan alamat yang sudah punya akun dan yang belum, sebelum disimpan. Alamat disimpan huruf kecil tanpa spasi. Status membedakan "belum punya akun", "belum terverifikasi", dan "terverifikasi". Konfirmasi semua hanya mengenai akun yang ditampilkan. | |
| UAT-WEB-13 | SA | Aturan alumni ada | 1. Pastikan aturan alumni aktif dengan akhir `2027-01-01 23:59:59` dan "tawarkan perpanjangan" menyala. 2. Aktifkan paket "Perpanjangan Tahunan" Rp100.000. 3. Buka daftar paket di aplikasi dengan akun S-A, AL, dan S-B. | Hanya pengguna yang pernah punya akses gratis alumni (AL) melihat paket perpanjangan. S-A (tidak pernah punya akses) dan S-B (pembeli permanen) tidak melihatnya. | |
| UAT-WEB-14 | SA | Ada transaksi berbagai status | 1. `/admin/transactions`, cari dengan email dan dengan nomor order. 2. Filter status. 3. Tekan Detail. | Pencarian dan filter bekerja bersamaan. Detail menampilkan paket, jumlah, metode, dan log webhook **tanpa** `signature_key`. | |
| UAT-WEB-15 | SA | Transaksi sandbox sudah dibayar tetapi masih pending di admin (lihat `UAT-SYS-05`) | 1. Buka Detail, tekan Sinkronkan. | Status menjadi lunas. Kelas, premium, dan KTA terbit. Menekan Sinkronkan lagi tidak membuat akses atau KTA ganda. | |

## D. Super admin: KTA, sertifikat, verifikasi publik

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-16 | SA | Akun S-A tanpa KTA | 1. `/admin/memberships`, terbitkan KTA tanpa alasan. 2. Terbitkan dengan alasan. 3. Cari nomornya, ganti filter status. | Tanpa alasan ditolak. Dengan alasan, KTA terbit dengan nomor `VBAT-YYYYMM-XXXXXX`, tercatat di log audit. Pencarian mempertahankan filter status. | |
| UAT-WEB-17 | SA | Sertifikat publik milik S-B (`UAT-MOB-32`) | 1. `/admin/certificates`, Cabut tanpa alasan. 2. Cabut dengan alasan. 3. Buka `/verify/{kode}` tanpa masuk. | Tanpa alasan ditolak. Setelah dicabut, halaman verifikasi menampilkan "dicabut" dengan tanggal. Aplikasi menampilkan hal yang sama (`UAT-MOB-33`). | |
| UAT-WEB-18 | Tamu | Kode sertifikat publik, kode sertifikat privat, nomor KTA aktif | 1. Buka `/verify/{kode-publik}`, `/verify/{kode-privat}`, `/verify/ACAK123`. 2. Buka `/membership/verify/{nomor}` dan nomor acak. 3. Pindai QR dari HP (`UAT-MOB-37`). | Kode publik tampil dengan nama sertifikat. Kode privat dan acak memberi "tidak ditemukan" yang sama. KTA tampil dengan nama disamarkan dan masa "Seumur Hidup". Tidak perlu masuk. | |

## E. Super admin: pengguna, notifikasi, pengaturan, konten

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-19 | SA | Akun uji yang boleh dihapus | 1. `/admin/users`, cari, ubah peran akun uji ke Instruktur lalu kembali ke Siswa. 2. Hapus akun uji. 3. Coba hapus super admin terakhir. | Perubahan peran berlaku saat akun itu memuat ulang halaman. Akun terhapus tidak bisa masuk dan data pribadinya hilang, transaksinya tetap. Super admin terakhir tidak bisa dihapus. | |
| UAT-WEB-20 | SA | HP uji dengan izin notifikasi (`UAT-MOB-40`) | 1. `/admin/notifications`, Kirim Notifikasi Baru, audiens "Punya akses kelas Android", Kirim Langsung Sekarang. 2. Buat satu lagi dengan Jadwalkan Pengiriman 5 menit ke depan. 3. Setujui satu pengajuan sponsor dan Tolak satu lagi (`UAT-WEB-31`). | Langkah 1 berstatus Terkirim dan sampai hanya ke HP dengan akses Android. Langkah 2 berstatus Terjadwal lalu Terkirim tepat waktu. Pengajuan yang disetujui terkirim; yang ditolak tidak. | |
| UAT-WEB-21 | SA | - | 1. `/admin/rules`, ubah "Versi aplikasi minimum" ke `abc`. 2. Ubah ke versi di atas APK uji (`UAT-MOB-09`), lalu kembalikan. 3. Matikan "Pembayaran di aplikasi" (`UAT-MOB-23`), lalu nyalakan. 4. Ubah "WhatsApp VIP". 5. Buka `/admin/audit`. | Nilai tidak valid ditolak. Perubahan langsung terbaca di `/api/v1/app-config` dan di aplikasi. Nomor VIP hanya terlihat oleh akun dengan akses kelas. Setiap perubahan tercatat di log audit. | |
| UAT-WEB-22 | SA | - | 1. `/admin/events`: buat event "Aktifkan Sekarang", lalu event terjadwal besok. 2. Buat event dengan tanggal selesai sebelum tanggal mulai. 3. Pilih produk event. 4. `/admin/feed`, `/admin/best-deals`: isi banner, popup, best deal. 5. `/admin/campaigns`: setujui satu kampanye sponsor dan tolak satu. | Event pertama berstatus "Sedang Berjalan", yang kedua "Terjadwal" dan tayang otomatis saat waktunya. Tanggal terbalik ditolak. Produk event memakai harga diskon. Kampanye disetujui tayang di Beranda; yang ditolak tidak (`UAT-MOB-12`). | |
| UAT-WEB-23 | SA | - | 1. Isi `/admin/info`, `/admin/legal`, `/admin/faqs`, `/admin/devices` (brand dan model), `/admin/official-store`. 2. Unggah gambar bukan JPG/PNG atau terlalu besar. | Isi tampil di aplikasi (`UAT-MOB-15`). Halaman legal tidak lagi 404. Berkas salah ditolak dengan pesan. | |
| UAT-WEB-24 | SA | Pengajuan konter alumni dari HP (`UAT-MOB-16`) | 1. `/admin/alumni-shops`, setujui satu, tolak satu. | Hanya konter yang disetujui tampil di Direktori konter aplikasi. | |
| UAT-WEB-25 | SA | Ada aktivitas di aplikasi | 1. `/admin/analytics`, ganti rentang tanggal, ekspor. 2. Lihat rasio jenis kelamin. 3. `/admin/audit`, buka beberapa entri. | Angka berubah sesuai rentang (bawaan 30 hari). Rasio jenis kelamin hanya Laki-laki dan Perempuan. Log audit tidak memuat sandi, token, atau tanda tangan. | |
| UAT-WEB-26 | SA | SP-A dan SP-B aktif | 1. `/admin/sponsors`, ganti tier SP-A. 2. Unggah logo PDF, lalu PNG > 2 MB, lalu PNG kecil. 3. Nonaktifkan SP-B. 4. Buka Belanja dan Mitra di aplikasi. | Tier baru langsung berlaku (kuota, slot, bobot tayang). Logo salah ditolak, logo valid tampil. Sponsor nonaktif hilang dari API publik dan kampanyenya berhenti tayang; datanya tetap ada di admin. | |
| UAT-WEB-34 | SA | Nilai awal tier dari `SponsorTierSeeder` (7 tier, 14 kategori benefit) | 1. `/admin/sponsors`, tab matriks benefit tier: ubah kuota produk Gold. 2. Pastikan Diamond tertulis tanpa batas dan Kontribusi tanpa Hero Slider. 3. Reset satu baris, lalu Reset semua. 4. Beri override khusus untuk satu sponsor. | Perubahan tersimpan tanpa memuat ulang dan langsung membatasi sponsor Gold (`UAT-WEB-27`). Reset mengembalikan nilai seeder tanpa memutus sponsor dari tiernya. Override hanya berlaku untuk sponsor itu, nilai tier tidak berubah. | |

## F. Sponsor

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-27 | SP-B (Kontribusi) | Kuota produk tier diketahui | 1. `/sponsor/products`, tambah produk sampai kuota penuh. 2. Tambah satu lagi. 3. Isi tautan marketplace dari domain lain, dengan `http://`, atau tiruan seperti `https://evilshopee.co.id/`. | Indikator "Terpakai N dari N" tampil. Produk berikutnya ditolak. Tautan tidak valid ditolak. | |
| UAT-WEB-28 | SP-A, SP-B | - | 1. SP-B (tier rendah) membuka form kampanye popup/hero. 2. SP-A mengajukan kampanye hero dengan gambar. 3. SA menyetujui (`UAT-WEB-22`). 4. SP-A mengubah kampanye yang sudah tayang. | SP-B tidak bisa membuat jenis yang tidak termasuk tiernya. Kampanye SP-A tayang setelah disetujui. Perubahan sesudah tayang membuatnya kembali menunggu review. | |
| UAT-WEB-29 | SP-A, SP-B | Produk aktif | 1. SP-A tekan "+ Ajukan Best Deal" lalu "Tarik". 2. SP-B (slot 0) mencoba Best Deal. | SP-A: produk masuk dan keluar dari Best Deal aplikasi. SP-B: tombol nonaktif, pengajuan ditolak. | |
| UAT-WEB-30 | SP-A | ID produk dan kampanye milik SP-B diketahui | 1. Ganti ID di URL atau di permintaan API ke milik SP-B, untuk melihat, mengubah, dan menghapus. 2. Buka analitik sponsor. | Semua langkah 1 ditolak (403/404) dan data SP-B tidak berubah. Analitik hanya menampilkan data SP-A sesuai haknya. | |
| UAT-WEB-31 | SP-A (tier dengan kuota broadcast) | - | 1. `/sponsor/notifications`, ajukan push. 2. Ajukan lagi melebihi jatah bulanan tiernya. | Pengajuan berstatus Menunggu Approval sampai SA memutuskan (`UAT-WEB-20`). Langkah 2: catat apakah jatah bulanan ditegakkan; belum ada tes otomatis untuk jatah ini. | |

## G. Siswa di web dan halaman publik

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-WEB-32 | S-A (akun uji yang boleh dihapus) | Akun punya transaksi | 1. Masuk web, Pengaturan, ubah profil. 2. Hapus akun dengan sandi salah. 3. Hapus dengan sandi benar. 4. Daftar lagi dengan email yang sama dari aplikasi. | Sandi salah ditolak. Setelah dihapus, data pribadi hilang, transaksi tetap terlihat di `/admin/transactions`, email bisa didaftarkan lagi. Dialog menyebut data yang dihapus dan yang disimpan. Sama dengan `UAT-MOB-11`. | |
| UAT-WEB-33 | Tamu | Satu kelas terbit | 1. Buka `/`, `/student-app`, `/courses/{slug}`. 2. Buka `/payment/finish`. | Halaman tampil tanpa galat dan tanpa materi berbayar. `/payment/finish` mengarahkan kembali ke aplikasi. | |

## H. Alur sistem lintas aplikasi (UAT-SYS)

Kasus ini mulai atau berakhir di HP. Penguji HP mengikuti `UAT-MOB-xx` yang disebut. Penguji web memeriksa `/admin/transactions`, `/admin/memberships`, dan log server.

| ID | Peran | Prasyarat | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|---|
| UAT-SYS-01 | S-A, SA | Midtrans sandbox aktif, URL notifikasi Midtrans menunjuk ke `{staging}/api/v1/webhooks/midtrans` | 1. S-A checkout paket Android dengan Virtual Account dan membayar di simulator (`UAT-MOB-18`). 2. SA membuka transaksi itu. | Dalam 1 menit status lunas. S-A mendapat kelas Android, premium, dan KTA aktif tanpa tanggal akhir. Notifikasi "Pembayaran berhasil" masuk. Detail webhook tanpa `signature_key`. Kelas iPhone tetap terkunci. | |
| UAT-SYS-02 | Siswa baru, SA | Sandbox | 1. Checkout dengan QRIS dan bayar di simulator QRIS (`UAT-MOB-19`). | Sama dengan `UAT-SYS-01`. Harga yang ditagih sama dengan harga paket di server walau aplikasi mengirim harga lain. | |
| UAT-SYS-03 | S-A, SA | Transaksi VA pending | 1. Biarkan VA kedaluwarsa (atau ubah status jadi expire di dashboard sandbox) (`UAT-MOB-21`). 2. Buat transaksi tanpa memilih metode dan biarkan lebih dari 25 jam. | Status "Kedaluwarsa", tidak ada akses, tidak ada KTA. Transaksi tanpa metode ditutup sebagai kedaluwarsa oleh `payments:sync-pending` setelah 25 jam. Notifikasi pending yang datang terlambat tidak membuka lagi transaksi itu. | |
| UAT-SYS-04 | S-A, SA | Transaksi pending | 1. Batalkan dari simulator/dashboard sandbox (`UAT-MOB-22`). | Status "Dibatalkan", tidak ada akses. Checkout baru untuk paket yang sama bisa dimulai. | |
| UAT-SYS-05 | S-A, SA | Akses SSH staging | 1. Kosongkan sementara URL notifikasi di dashboard sandbox. 2. S-A membayar VA. 3. Tunggu sampai 5 menit, atau jalankan `art payments:sync-pending`. 4. Kembalikan URL notifikasi. | Tanpa webhook, transaksi tetap menjadi lunas lewat sinkronisasi (atau tombol Sinkronkan, `UAT-WEB-15`). Akses dan KTA terbit sekali. Bila Midtrans tidak terjangkau, transaksi tetap pending, bukan gagal. | |
| UAT-SYS-06 | Pengembang | Server key **sandbox** di mesin pengembang sendiri (tidak ditulis di dokumen) | 1. Kirim notifikasi settlement bertanda tangan sah untuk order pending, tetapi `gross_amount` berbeda dari harga order. 2. Kirim notifikasi dengan `signature_key` salah. 3. Kirim settlement dengan `status_code` selain 200. | Langkah 1: HTTP 422, transaksi tetap pending, log webhook "failed", tidak ada akses. Langkah 2: HTTP 400, log hanya menyimpan `order_id`. Langkah 3: diabaikan, tidak ada akses. | |
| UAT-SYS-07 | S-B, SA | S-B sudah memiliki paket permanen; S-A punya order pending | 1. S-B checkout paket yang sama (`UAT-MOB-24`). 2. S-A menekan checkout paket yang sama dua kali. 3. Bila dua order S-A sama-sama terbayar (VA lama dibayar), refund salah satunya di dashboard sandbox. | S-B ditolak sebelum halaman bayar. S-A mendapat order yang sama kembali, bukan order kedua yang bisa dibayar. Bila dua order terbayar: tetap satu KTA, dan refund satu order tidak mencabut akses dari order lainnya. | |
| UAT-SYS-08 | S-B, SA | Transaksi lunas di sandbox | 1. Refund penuh dari dashboard sandbox. 2. Di transaksi lain, refund sebagian. | Refund penuh: kelas dan premium dicabut, KTA tetap aktif, admin melihat penjelasan langkah manual. Refund sebagian: tercatat, akses tidak dicabut. | |
| UAT-SYS-09 | SA | Ada pembeli lama tanpa premium/KTA, persetujuan pemilik | 1. `art payments:backfill-grants` (uji kering). 2. `art payments:backfill-grants --apply`. 3. Jalankan langkah 2 sekali lagi. | Uji kering hanya melaporkan jumlah. Apply melengkapi premium dan KTA sekali; jalan kedua "Completed: 0". Transaksi refund dilewati. | |
| UAT-SYS-10 | AL, AL-U | Aturan alumni aktif (`UAT-WEB-12`) | 1. AL masuk aplikasi, buka semua kelas, selesaikan satu kelas, buka Hardware Solution dan Bantuan. 2. AL-U masuk dan membuka kelas. 3. AL-U memakai Lupa sandi untuk membuktikan email (`UAT-MOB-05`), lalu membuka kelas lagi. | AL: semua kelas terbuka, Hardware Solution terbuka setelah 100%, nomor VIP tampil. AL-U: tidak mendapat akses gratis sebelum email terbukti atau dikonfirmasi admin, lalu terbuka. Akun yang mendaftar dengan alamat alumni tetapi belum membuktikannya tidak mendapat apa pun. | |
| UAT-SYS-11 | AL, SA | AL punya akses gratis alumni dan KTA | 1. SA memajukan "berakhir" aturan alumni ke 5 menit dari sekarang. 2. Setelah lewat, AL membuka kelas, Hardware Solution, dan Langganan (`UAT-MOB-26`). 3. SA mengembalikan "berakhir" ke `2027-01-01 23:59:59`. | Setelah lewat: kelas dan Hardware Solution terkunci, paket Perpanjangan Rp100.000 ditawarkan, KTA tetap aktif. Setelah dikembalikan, akses AL terbuka lagi. Catatan: akhir aturan adalah detik akses berakhir, jadi akses berlaku sampai 23.59.58 WIB. | |
| UAT-SYS-12 | AL, SA | Kondisi akhir langkah 2 `UAT-SYS-11` (akses alumni habis) | 1. AL membeli Perpanjangan Rp100.000 di sandbox (`UAT-MOB-25`). 2. S-A (tidak pernah alumni) mencoba membeli paket perpanjangan lewat ID paket. | AL: semua kelas dan premium terbuka 365 hari dari sisa masa gratis atau dari sekarang, KTA tetap satu. S-A ditolak (`RENEWAL_NOT_ELIGIBLE`). | |
| UAT-SYS-13 | S-A, S-B, SA | Kelas dengan kasus Hardware Solution | 1. S-A (kelas < 100%) buka Hardware Solution (`UAT-MOB-34`). 2. SA mencabut premium akun yang kelasnya sudah 100%, akun itu membuka HS (`UAT-MOB-35`). 3. S-B (100% dan premium aktif) membuka HS (`UAT-MOB-36`). | Langkah 1: terkunci karena kelas belum selesai. Langkah 2: tetap terkunci karena premium tidak aktif. Langkah 3: kasus terbuka. | |
| UAT-SYS-14 | S-B, SA | Akses kelas berbatas waktu | 1. SA mengatur tanggal akhir akses S-B ke beberapa menit lagi (`UAT-WEB-10`). 2. Setelah lewat, S-B membuka materi dan tautan notifikasi (`UAT-MOB-26`). | Materi terkunci, notifikasi "Masa akses telah berakhir" masuk, aplikasi menawarkan perpanjangan atau beli. | |
| UAT-SYS-15 | S-B | Semua materi kelas selesai | 1. Terbitkan sertifikat di aplikasi (`UAT-MOB-32`). 2. Buka QR di browser HP lain. | Sertifikat terbit dengan nama sertifikat. QR membuka `/verify/{kode}` di domain publik yang berlaku, bukan `vbat.id` yang belum aktif. | |
| UAT-SYS-16 | SA | Akses SSH | 1. `art lms:ops-status`. 2. `art schedule:list`. 3. Kirim broadcast (`UAT-WEB-20`) dan pantau HP (`UAT-MOB-40`, `UAT-MOB-41`). | `problems` kosong. Jadwal memuat `payments:sync-pending` (5 menit), `notifications:send-scheduled`, `notifications:access-expiry`, `notifications:streak-reminder`, dan worker antrean. Push sampai; tap membuka halaman yang benar dan materi yang tidak dimiliki tetap terkunci. | |
| UAT-SYS-17 | S-B | - | 1. Selesaikan satu materi hari ini (`UAT-MOB-38`). 2. Jangan belajar keesokan harinya sampai malam. | Streak dan badge bertambah dari server. Pengingat streak terkirim malam hari (19.00-23.00 WIB) bila preferensinya menyala. | |
| UAT-SYS-18 | Akun uji, SA | Akun boleh dihapus | 1. Hapus akun dari aplikasi (`UAT-MOB-11`). 2. SA mencari akun itu dan transaksinya. | Akun tidak bisa masuk lagi. Data pribadi hilang. Transaksi tetap tercatat. Email bebas didaftarkan lagi. | |
| UAT-SYS-19 | S-B | PDF modul bisa diunduh, 3 HP | 1. Unduh PDF di 2 HP, lalu di HP ketiga (`UAT-MOB-45`). 2. Cabut satu perangkat dari aplikasi (`UAT-MOB-43`). | HP ketiga ditolak karena batas 2 perangkat. Perangkat yang dicabut kehilangan lisensi offline, lalu slotnya bisa dipakai HP ketiga. | |
| UAT-SYS-20 | Akun Google | `google_login_enabled` menyala dan client ID Google terpasang | 1. Masuk dengan Google untuk email baru (`UAT-MOB-04`). 2. Masuk dengan Google untuk email akun staf. 3. Masuk dengan Google untuk email yang sudah terdaftar tetapi belum terverifikasi. | Langkah 1 membuat akun siswa terverifikasi. Akun staf ditolak. Akun belum terverifikasi tidak diambil alih. Tanpa client ID, tombol Google tidak tampil di aplikasi. | |
| UAT-SYS-21 | S-A | Server email nyata | 1. Lupa sandi di aplikasi (`UAT-MOB-05`). 2. Masukkan kode salah 5 kali. 3. Minta kode baru, tunggu lebih dari 15 menit, pakai kode itu. | Kode 6 digit masuk ke email. Setelah 5 salah, kode hangus. Kode lewat 15 menit ditolak. Setelah reset, semua sesi lama keluar. | |
| UAT-SYS-22 | SA, HP | - | 1. `UAT-WEB-21` langkah 2 dan 3 sambil HP membuka aplikasi (`UAT-MOB-09`, `UAT-MOB-23`). | Wajib update muncul untuk versi di bawah minimum. Pembayaran mati menampilkan "Hubungi admin" dan server menolak membuat transaksi. | |
| UAT-SYS-23 | SA, HP | Kampanye aktif dari sponsor aktif | 1. Buka Beranda dan Belanja di HP. 2. Buka `/api/v1/sponsors/partners` di browser. 3. Nonaktifkan sponsornya (`UAT-WEB-26`). | Kampanye tayang sesuai tempatnya dan batas harian. Daftar mitra memberi 200. Sponsor nonaktif berhenti tayang. | |
| UAT-SYS-24 | SA, HP | `VBAT_ANDROID_SHA256` dan domain publik terisi | 1. Buka `/.well-known/assetlinks.json`. 2. Pindai QR sertifikat/KTA dari HP yang terpasang aplikasi. | JSON berisi nama paket dan sidik jari. QR membuka aplikasi; di HP tanpa aplikasi membuka halaman web. | |
