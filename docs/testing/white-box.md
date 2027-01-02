# Pengujian White Box

Dokumen ini menjelaskan pengujian dari sisi kode: kode dibaca, cabang yang belum diuji dicari dari laporan cakupan, lalu ditulis tes yang memeriksa **hasil** tiap cabang. Tesnya ada di `tests/Feature/WhiteBox`. Strategi umum ada di [README.md](README.md).

## 1. Metode

1. Laporan cakupan baris (Clover, dari GitHub Actions) menunjukkan baris yang tidak pernah dijalankan.
2. Untuk tiap berkas, cabang yang belum diuji dipilah. Yang diutamakan: peran yang salah, data milik orang lain, status dicabut atau berakhir, bentrok versi, nilai kosong, nilai batas, dan uang.
3. Tes dijalankan lewat HTTP, Livewire, atau layanan, lalu memeriksa status, isi jawaban, dan isi database. Tidak ada tes yang hanya menjalankan baris tanpa memeriksa hasil.
4. Untuk fungsi yang menentukan uang, akses, dan nilai dipakai *basis path testing*: gambar alur, hitung kompleksitas siklomatik, lalu petakan tiap jalur ke tes.

Kompleksitas siklomatik dihitung sebagai V(G) = jumlah keputusan + 1. Setiap kondisi dalam `&&` dan `||`, dan setiap lengan `match` selain `default` dihitung satu keputusan. `abort_unless` dan `abort_if` juga satu keputusan.

Menjalankan tes ini saja:

```bash
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/WhiteBox
```

## 2. Cakupan baris

Angka "sebelum" dari CI, sebelum tes di dokumen ini dibuat.

| Area | Baris teruji | Jumlah baris | Cakupan |
|---|---:|---:|---:|
| `Http/Controllers/Api` | 3.824 | 4.713 | 81,1% |
| `Http/Controllers` lain | 273 | 314 | 86,9% |
| `Http/Middleware`, `Requests`, `Responses` | 162 | 169 | 95,9% |
| `Livewire` | 1.112 | 1.423 | 78,1% |
| `Livewire/Admin` dan `Livewire/Actions` | 591 | 722 | 81,9% |
| `Services` | 4.490 | 5.246 | 85,6% |
| `Models` | 541 | 677 | 79,9% |
| `Providers` | 55 | 65 | 84,6% |
| Lainnya (`Actions`, `Concerns`, `Console`, `Jobs`, `Notifications`, `Policies`, `Support`) | 108 | 110 | 98,2% |
| **Total sebelum** | **11.156** | **13.439** | **83,0%** |

**TOTAL SESUDAH: 92,4% baris (12.440 dari 13.468) dan 74,7% metode (873 dari 1.168)**, CI run `53246302820`, 2 Januari 2027. Per bagian: API 93.5%, panel Livewire 90.6%, layanan 93.8%, model 81.1%.

Berkas yang dikerjakan:

| Berkas | Sebelum | Kelas tes baru | Yang diperiksa |
|---|---:|---|---|
| `CertificateController` | 29,8% | `CertificateAndMembershipTest` | Hanya pemilik, dicabut, berakhir tepat sekarang |
| `MembershipController`, `MembershipService` | 56,2% / 56,5% | `CertificateAndMembershipTest` | Kartu tidak ada, ditangguhkan, berakhir, satu kartu per akun |
| `LmsGradeController` | 34,5% | `LmsReviewApiTest` | Lingkup kelas instruktur, filter, halaman, rubrik, bentrok versi |
| `LmsAssignmentController` | 47,9% | `LmsReviewApiTest` | Lingkup kelas, revisi, batas skor, kirim ulang, draf siswa |
| `QuizApiController`, `LmsQuizPlacementService` | 50,0% / 64,7% | `QuizAuthoringApiTest` | Nilai kosong, kelas orang lain, posisi kuis, hapus kuis yang sudah dikerjakan |
| `CourseApiController`, `LessonApiController`, `BookmarkApiController` | 54,3% / 39,6% / 26,6% | `CatalogApiTest` | Draf tersembunyi dari tamu, filter, batas halaman, penanda milik sendiri |
| `LmsBatch11Controller`, `LmsOfflineService` | 57,8% / 75,5% | `OfflineLearningTest` | Kuota, perangkat, pencabutan, setiap alasan penolakan sinkronisasi |
| `LmsGradebookService` | 69,2% | `GradebookTest` | Bobot, bobot nol, kerja terbuka, terbit massal semua-atau-tidak |
| `QuizManager` | 63,1% | `QuizManagerPageTest` | Kunci jawaban kelas lain, tiap jenis soal, posisi jawaban |
| `ContentCms` | 61,9% | `ContentCmsPageTest`, `PublishChecksTest` | Arsip, urutan, sampul, tugas, syarat terbit |
| `GradeReview` | 66,9% | `GradeReviewPageTest` | Dua penilai sekaligus, rubrik, kembalikan tugas |
| `UserManager`, `BulkUpload` | 62,6% / 59,3% | `UserAndImportPageTest` | Buat, ubah, hapus akun; impor basi dan impor salah |
| Daftar admin (5 halaman) | - | `AdminListPagingTest` | Cari atau filter dari halaman kedua |
| `LearningMaterialApiController`, `AdminInfoApiController`, `SponsorApiController::showcase` | 70,7% / 59,5% / 75,6% | `MaterialAndInfoApiTest` | Token aplikasi, berkas sisa, jejak audit |
| `ProductPricingService` | 78,4% | `ProductPricePathsTest` | Lihat 3.6 |
| `WebhookController` | 82,5% | `PaymentPathsTest` | Galat dilaporkan tanpa membocorkan sebab, lalu bisa dikirim ulang |

## 3. Jalur dasar (basis path)

Nama tes tanpa tanda ada sebelumnya. Nama dengan **(baru)** ditambahkan dalam pekerjaan ini.

### 3.1 `PaymentSettlementService::apply`

```
mulai -> [status lunas DAN kode bukan 200?] -ya-> tolak (false)
      -> kunci baris -> [transisi diabaikan?] -ya-> false
      -> [nominal beda?] -ya-> PaymentAmountMismatchException
      -> status: capture [fraud accept?] | settlement | pending | deny, cancel | expire | refund, chargeback | lainnya
      -> simpan jawaban Midtrans -> true
```

Keputusan: 2 (lunas, kode) + 1 (diabaikan) + 1 (nominal) + 6 (lengan `match`) + 1 (fraud) = 11. **V(G) = 12.**

| Jalur | Alur | Tes |
|---|---|---|
| A1 | Lunas dengan kode bukan 200: ditolak | `PaidAccessReviewTest::test_i1_settlement_and_capture_need_status_code_200` |
| A2 | Transisi diabaikan (ulang, terlambat, sesudah refund) | `MidtransWebhookSignatureTest::test_repeated_settlement_and_late_non_reversal_statuses_are_ignored`, `test_refund_is_terminal_and_replays_are_ignored`, `test_chargeback_replay_is_ignored`, `PaymentGrantsTest::test_late_pending_does_not_reopen_a_closed_transaction` |
| A3 | Nominal beda atau kosong | `PaymentGrantsTest::test_amount_mismatch_grants_nothing`, `PaymentPathsTest::test_apply_a_message_without_an_amount_is_a_mismatch` **(baru)** |
| A4 | `capture` diterima | `PaidAccessReviewTest::test_i1_settlement_and_capture_need_status_code_200` |
| A5 | `capture` masih diperiksa (`challenge`) | `PaidAccessReviewTest::test_a_challenged_capture_grants_nothing` |
| A6 | `settlement` | `PaymentGrantsTest::test_settlement_grants_class_premium_and_permanent_kta` |
| A7 | `pending`, kode 200 | `PaymentGrantsTest::test_status_update_keeps_the_payment_link_and_never_stores_the_signature` |
| A8 | `deny`, `cancel` | `PaymentGrantsTest::test_expired_cancelled_or_denied_payment_grants_nothing`, `PaymentPathsTest::test_apply_the_first_cancel_time_stays_and_a_late_payment_still_opens_the_class` **(baru)** |
| A9 | `expire` | `PaymentGrantsTest::test_expired_cancelled_or_denied_payment_grants_nothing` |
| A10 | `refund`, `chargeback` | `PaymentGrantsTest::test_refund_revokes_access_but_keeps_kta`, `MidtransWebhookSignatureTest::test_chargeback_of_settled_transaction_revokes_entitlement` |
| A11 | Status lain | `PaymentGrantsTest::test_partial_refund_is_recorded_without_revoking_access`, `PaymentPathsTest::test_apply_an_unknown_status_changes_neither_status_nor_access` **(baru)** |
| A12 | Belum lunas dengan kode bukan 200 (`pending` 201) tetap diproses | `PaidAccessReviewTest::test_i2_the_open_order_of_the_same_package_is_returned_again` |

Anak fungsi yang menentukan tanggal akhir (`settle`, `expiry`):

| Jalur | Alur | Tes |
|---|---|---|
| A6a | `access_days`, ditambah sisa masa aktif | `ClassSalesTest::test_perpanjangan_kedua_dihitung_dari_akhir_perpanjangan_pertama`, `test_perpanjangan_saat_masa_gratis_aktif_tidak_menghapus_sisa_hari`, `PaymentPathsTest::test_apply_the_end_date_follows_the_terms_of_the_order` **(baru)** |
| A6b | `subscription_months` (paket lama) | `PaymentPathsTest::test_apply_the_end_date_follows_the_terms_of_the_order` **(baru)** |
| A6c | Selamanya | `PaymentPathsTest::test_apply_the_end_date_follows_the_terms_of_the_order` **(baru)** |
| A6d | Sebagian akses dari pesanan ini sudah ada | `PaymentPathsTest::test_apply_adds_only_the_access_that_this_order_did_not_give_yet` **(baru)** |

### 3.2 `MidtransService::checkout`

```
[kunci server ada?] -tidak-> galat
ambil kunci pembeli -[tidak dapat dalam 15 detik]-> galat
untuk tiap pesanan terbuka (kurang dari 24 jam, terbaru dulu):
    [ada tautan DAN tidak minta ganti DAN harga sama?] -ya-> kembalikan pesanan itu
    [batal di Midtrans berhasil?] -ya-> lanjut
    [ada tautan?] -ya-> kembalikan pesanan itu
    tandai failed
buat transaksi baru
```

Keputusan: 1 (kunci server) + 1 (kunci pembeli) + 1 (ulang) + 3 (syarat kembali) + 1 (batal) + 1 (tautan) = 8. **V(G) = 9.**

| Jalur | Alur | Tes |
|---|---|---|
| C1 | Kunci server kosong | `MidtransWebhookSignatureTest::test_snap_transaction_fails_clearly_without_server_key`, `PaymentPathsTest::test_checkout_without_a_server_key_creates_nothing` **(baru)** |
| C2 | Permintaan lain masih berjalan | `PaidAccessReviewTest::test_i2_two_simultaneous_requests_create_one_order` |
| C3 | Tidak ada pesanan terbuka: buat baru | `PaymentFlowSecurityTest::test_create_transaction_enforces_server_price_and_supports_va_and_qris`, `PaidAccessReviewTest::test_i2_an_order_of_24_hours_is_not_returned_again` |
| C4 | Tautan ada dan harga sama: kembalikan | `PaidAccessReviewTest::test_i2_the_open_order_of_the_same_package_is_returned_again` |
| C5 | Minta ganti, batal berhasil | `PaidAccessReviewTest::test_i2_replace_pending_cancels_the_old_order_first` |
| C6 | Minta ganti, Midtrans belum mengenal pesanan | `PaidAccessReviewTest::test_i2_an_order_without_a_chosen_method_is_returned_instead_of_replaced` |
| C7 | Harga berubah | `PaidAccessReviewTest::test_i2_a_changed_price_never_leaves_two_payable_orders` |
| C8 | Tautan tidak pernah diterima: tandai gagal, buat baru | `PaidAccessReviewTest::test_i2_an_order_whose_link_was_never_received_does_not_block_a_new_one` |
| C9 | Dua pesanan terbuka (perulangan dua kali) | `PaymentPathsTest::test_checkout_closes_an_order_without_a_link_and_returns_the_next_open_one` **(baru)** |

Keluar karena galat di `cancel`: gerbang gagal (`test_i2_a_failed_cancel_keeps_the_old_order`) dan pesanan lunas saat sedang dibatalkan (`PaymentPathsTest::test_checkout_stops_when_the_old_order_is_paid_while_it_is_being_cancelled` **(baru)**). Alamat sandbox dan produksi: `test_checkout_uses_the_live_gateway_only_in_production` **(baru)**.

### 3.3 `AccessRuleService::freeAccess`

```
terbaik = tidak ada
untuk tiap aturan gratis yang aktif, mencakup kelas, dan cocok dengan pengguna:
    [belum mulai atau sudah selesai?] -ya-> lanjut
    [belum ada terbaik ATAU tanpa akhir ATAU (terbaik punya akhir DAN akhir ini lebih lama)?] -ya-> terbaik = aturan ini
kembalikan terbaik
```

Keputusan: 1 (ulang) + 1 (terbuka) + 4 (syarat terbaik) = 6. **V(G) = 7.** Semua jalur ada di `AccessPathsTest::test_free_access_takes_the_longest_open_rule` **(baru)**, satu baris data per jalur.

| Jalur | Alur | Baris data |
|---|---|---|
| F1 | Tidak ada aturan | `F1 no rule` |
| F2 | Aturan di luar masanya, termasuk berakhir tepat detik ini | `F2 not started`, `F2 ends this second` |
| F3 | Satu aturan terbuka, termasuk mulai tepat detik ini | `F3 one open rule` |
| F4 | Aturan kedua tanpa akhir menang | `F4 the second has no end` |
| F5 | Aturan pertama tanpa akhir tetap menang | `F5 the first has no end` |
| F6 | Aturan kedua lebih lama menang | `F6 the second is longer` |
| F7 | Aturan kedua lebih pendek kalah | `F7 the second is shorter` |

Penyaring sebelum perulangan (kelas lain, aturan mati, diskon) diuji di tes yang sama. Sasaran pengguna: `test_free_access_reaches_only_the_audience_of_the_rule` dan `test_free_days_of_an_alumnus_count_from_the_day_the_address_was_added` **(baru)**. Email alumni: `PaidAccessReviewTest::test_b1_an_unverified_account_with_an_alumni_address_gets_nothing_yet` dan `ReviewFixCheckTest::test_alumni_a_look_alike_address_never_matches_the_list`. Harga diskon (`bestPrice`), termasuk batas bawah Rp1.000: `test_a_discount_never_goes_below_the_minimum_nor_above_the_base_price` **(baru)**.

### 3.4 `EntitlementService::accessForType`

```
[kelas gratis?] -> buka
[hardware solution?] -> tutup (keputusan di LmsHardwareGate)
[bukan android atau iphone?] -> tutup
ambil akses aktif (kelas itu atau bundling)
[tidak ada?] -> status dari akses terakhir: dicabut | berakhir | belum mulai | tidak ada
[aturan gratis berlaku DAN (tidak punya akses ATAU lebih lama dari akses beli)?] -> buka karena aturan
[tidak punya akses DAN aturan gratis sudah habis dengan perpanjangan?] -> berakhir, tawarkan perpanjangan
selain itu -> akses beli, atau status di atas, atau "email belum terverifikasi"
```

Bila setiap kondisi dihitung (termasuk `?:` dan `??`), **V(G) = 27**. Banyak kondisi itu hanya memilih tanggal, sehingga jalur disusun menurut hasil: 14 hasil berbeda, dengan baris tambahan agar tiap kondisi pernah benar dan pernah salah. Semuanya ada di `AccessPathsTest::test_the_access_decision_of_every_state` **(baru)**, kecuali E14.

| Jalur | Hasil | Baris data |
|---|---|---|
| E1 | Kelas gratis | `E1 free class` |
| E2 | Hardware ditanya langsung | `E2 hardware asked directly` |
| E3 | Jenis tidak dikenal | `E3 unknown kind` |
| E4 | Akses selamanya | `E4 permanent` |
| E5 | Akses berjangka, yang terlama dihitung | `E5 timed, the longest counts` |
| E6 | Dicabut | `E6 revoked` |
| E7 | Berakhir menurut tanggal, menurut status, atau tanpa tanggal | tiga baris `E7` |
| E8 | Belum mulai, dengan dan tanpa tanggal akhir | dua baris `E8` |
| E9 | Tidak punya apa-apa, atau hanya kelas lain | dua baris `E9` |
| E10 | Aturan gratis tanpa pembelian, atau sesudah refund | dua baris `E10` |
| E11 | Aturan gratis lebih lama dari pembelian, atau tanpa akhir | dua baris `E11` |
| E12 | Pembelian lebih lama dari aturan gratis, atau selamanya | dua baris `E12` |
| E13 | Aturan habis dengan perpanjangan; tanggal diambil dari yang paling akhir | tiga baris `E13` |
| E14 | Email belum terverifikasi | `test_an_unverified_address_is_named_as_the_reason` **(baru)** |

Satu sisi kondisi tidak diuji: akses dengan status di luar `active`, `expired`, dan `revoked`. Kode tidak pernah menulis status lain. Kelas yang tidak terbit: `test_an_unpublished_class_is_closed_even_for_an_owner` **(baru)**. Gerbang hardware: `LmsAdvancedGradingTest::test_hardware_needs_related_completion_package_and_premium` dan `PaymentGrantsTest::test_hardware_solution_opens_only_after_course_is_complete`.

### 3.5 `QuizAttemptService::mutate` (simpan dan kirim) dan penilaian

```
attempt milik sendiri? -> kelas masih terbuka? -> lewat tenggat? nilai sebagai expired
[sumber materi berubah DAN masih aktif?] -> invalidated
[kirim atau simpan?] -> periksa jawaban dan tanda soal [tanda asing?]
[request_id pernah dipakai?] -> [isi sama?] -ya-> jawab ulang, -tidak-> 409
[sudah tidak aktif?] -> kembalikan apa adanya
[versi cocok?] -tidak-> 409
[kirim?] -ya-> nilai, -tidak-> simpan
```

Keputusan: 2 (sumber) + 3 (kirim atau simpan, diperiksa tiga kali) + 1 (tanda asing) + 1 (ulang) + 1 (isi sama) + 1 (tidak aktif) + 1 (versi) = 10. **V(G) = 11.** Tiga pemeriksaan "kirim atau simpan" memakai nilai yang sama, jadi jalur yang mungkin lebih sedikit. Dua pintu masuk (Q1, Q2) dan pemeriksaan jawaban (Q5) ada di fungsi anak dan ikut dipetakan.

| Jalur | Alur | Tes |
|---|---|---|
| Q1 | Attempt milik orang lain | `StudentQuizTest::test_resume_autosave_retries_version_conflict_and_ownership`, `QuizPathsTest::test_an_attempt_is_closed_for_others_and_after_the_access_ended` **(baru)** |
| Q2 | Akses kelas sudah berakhir atau dicabut | `StudentQuizTest::test_invalid_options_foreign_questions_and_revoked_access_cannot_write`, `QuizPathsTest::test_an_attempt_is_closed_for_others_and_after_the_access_ended` **(baru)** |
| Q3 | Materi berubah saat attempt aktif | `QuizPathsTest::test_submit_after_the_source_changed_invalidates_the_attempt_without_a_grade` **(baru)** |
| Q4 | Tepat pada tenggat: jawaban tersimpan dinilai, jawaban baru tidak | `StudentQuizTest::test_deadline_finalizes_saved_answers_and_late_answers_cannot_change_grade`, `QuizPathsTest::test_submit_at_the_deadline_grades_what_was_saved_before_it` **(baru)** |
| Q5 | Opsi atau soal asing | `StudentQuizTest::test_invalid_options_foreign_questions_and_revoked_access_cannot_write` |
| Q6 | Tanda pada soal asing | `StudentQuizTest::test_review_flags_are_saved_and_validated_with_the_attempt_version` |
| Q7 | Permintaan sama diulang | `QuizPathsTest::test_a_request_id_is_bound_to_its_content_and_an_old_version_is_refused` **(baru)** |
| Q8 | `request_id` sama, isi beda | tes yang sama dengan Q7 |
| Q9 | Sudah dikirim, kirim lagi | tes yang sama dengan Q7 |
| Q10 | Versi lama | `StudentQuizTest::test_resume_autosave_retries_version_conflict_and_ownership`, dan Q7 |
| Q11 | Kirim, termasuk satu detik sebelum tenggat | `StudentQuizTest::test_snapshot_grading_is_server_only_immutable_and_submit_idempotent`, `QuizPathsTest::test_submit_one_second_before_the_deadline_counts_as_submitted` **(baru)** |
| Q12 | Simpan jawaban | `StudentQuizTest::test_resume_autosave_retries_version_conflict_and_ownership` |

Penilaian otomatis (`LmsGradingService::automated`): keputusan 1 (tiap soal) + 2 (mode manual, studi kasus) + 1 (dinilai otomatis) + 1 (pilihan ganda) + 1 (jawaban benar) + 1 (tiap kelompok) + 1 (tiap alias) + 1 (cocok) + 1 (ada bobot) + 1 (menunggu) = 11. `??` untuk nilai bawaan tidak dihitung. **V(G) = 12.** Semua baris ada di `QuizPathsTest::test_automatic_grading` **(baru)**.

| Jalur | Alur | Baris data |
|---|---|---|
| G1, G2 | Opsi benar; opsi salah atau tidak dijawab | `G1`, dua baris `G2` |
| G3, G4, G5 | Semua, sebagian, atau tidak ada kelompok kata kunci; potongan kata tidak dihitung | `G3`, `G4`, dua baris `G5` |
| G6 | Tidak ada kelompok kata kunci: 0, tanpa pembagian nol | `G6` |
| G7, G8 | Studi kasus atau mode manual menunggu penilai | `G7`, `G8` |
| G9 | Tepat di nilai lulus dan tepat di bawahnya | dua baris `G9` |

Alias pertama dan alias kedua dalam satu kelompok sama-sama teruji di `G3` dan `G4`.

### 3.6 `ProductPricingService`

| Fungsi | V(G) | Jalur | Tes di `ProductPricePathsTest` **(baru)** |
|---|---:|---|---|
| `eventPrice` | 3 | H1 persen (0, 20, 100); H2 nominal, juga bila lebih besar dari harga; H3 harga dasar nol | `test_the_event_price` |
| `activeEventFor`, `activeEvents` | 2 | Ada program untuk produk; tidak ada. Program lain, belum mulai, selesai, dan mati tidak dihitung | `test_the_newest_running_event_of_the_product_decides` |
| `resolvePublicUrl` | 7 | Kosong, spasi, alamat penuh, aset aplikasi, `/storage/`, jalur tersimpan | `test_the_partner_logo_is_always_a_usable_address` |

Dua program berjalan sekaligus: `ProductEventPriceTest::test_latest_active_event_wins_and_nominal_discount_is_applied`. Program boleh tampil sampai satu menit lebih awal; itu disengaja di `DiscountEvent::scopeActive`.

## 4. Kesalahan yang ditemukan dan diperbaiki

| Kesalahan | Akibat bagi pengguna | Tes |
|---|---|---|
| Instruktur dapat membuka soal dan kunci jawaban kelas lain | Kunci jawaban bocor antar-instruktur | `QuizManagerPageTest::test_an_instructor_cannot_read_or_change_the_answer_key_of_another_class` |
| Menghapus satu opsi menggeser jawaban benar | Kunci jawaban salah tersimpan, siswa dinilai salah | `QuizManagerPageTest::test_removing_an_option_keeps_the_marked_answer` |
| Lisensi offline tetap aktif sesudah admin mengganti kata sandi atau peran lewat API | Dokumen masih bisa diunduh dengan lisensi lama | `OfflineLearningTest::test_a_password_or_role_change_by_the_admin_really_revokes_the_licences` |
| Draf tugas yang dikosongkan kembali berisi teks lama | Siswa melihat jawaban yang sudah dihapus | `LmsReviewApiTest::test_a_draft_is_saved_exactly_as_the_student_left_it` |
| Cari, filter, atau pindah tab dari halaman kedua menampilkan daftar kosong (Pengguna, Kuis, Feed, Review Tugas) | Admin mengira datanya tidak ada | `AdminListPagingTest` |
| Kelas baru memakai instruktur dari kelas yang tadi dibuka | Instruktur yang salah mendapat hak atas kelas baru | `ContentCmsPageTest::test_an_admin_sets_the_instructor_and_a_new_class_starts_without_one` |
| Pembeli dengan token aplikasi ditolak 401 di `GET /learning-materials/{id}` | Materi berbayar tidak terbuka lewat alamat itu | `MaterialAndInfoApiTest::test_a_paid_material_opens_for_its_buyer_only_and_never_carries_the_source` |
| `per_page` negatif memberi galat 500 pada beberapa daftar | Halaman gagal dimuat | `CatalogApiTest::test_an_out_of_range_page_size_never_breaks_a_list` |
| `%` dan `_` dianggap pengganti huruf pada pencarian kelas, materi, sponsor, dan produk | Hasil pencarian salah | `CatalogApiTest::test_a_wildcard_is_an_ordinary_character_in_every_public_list` |
| Penanda bisa dibuat untuk kelas, modul, atau materi yang tidak ada | Penanda kosong di daftar | `CatalogApiTest::test_something_that_does_not_exist_cannot_be_bookmarked_but_an_old_bookmark_can_be_removed` |
| Judul, nilai lulus, status, atau urutan kuis yang dikosongkan memberi galat 500 | Instruktur tidak tahu isian mana yang salah | `QuizAuthoringApiTest::test_an_emptied_field_is_refused_with_a_message` |
| Perpanjangan lisensi offline memberi galat 500 bila dokumen sudah diganti menjadi materi lain | Aplikasi gagal tanpa penjelasan | `OfflineLearningTest::test_a_licence_is_not_renewed_after_the_document_became_a_reading_text` |

## 5. Yang menunggu keputusan pemilik

1. **Lisensi offline dan panel web.** Mengganti kata sandi atau peran lewat API admin mencabut lisensi offline. Lewat halaman Pengguna di panel web tidak. Perlu disamakan atau tidak?
2. **Kuis tanpa posisi.** Kuis yang dibuat lewat `POST /quizzes` tanpa `placement` tidak pernah tampil bagi siswa, tetapi muncul sebagai kolom di buku nilai. Panel web selalu mengisi posisi. Apakah API harus memakai `after_material` sebagai bawaan?
3. **Perangkat yang dicabut.** Perangkat yang dicabut dari akses offline tidak bisa didaftarkan lagi, juga oleh pemiliknya. Apakah itu yang diinginkan?

## 6. Berkas yang tetap rendah dan alasannya

Kode yang tidak dipakai. Tidak ada rute, tampilan, atau pemanggil; sudah dicari di `app`, `routes`, `resources`, `config`, `bootstrap`, seeder, dan tes. Tidak dihapus dan tidak diuji:

| Berkas | Keterangan |
|---|---|
| `Services/CertificateService` | Digantikan `LmsCredentialService` |
| `Livewire/Admin/GamificationManager` | Hanya merender tampilannya sendiri; tidak ada halaman yang memuatnya |
| `Livewire/Admin/ProfileFieldManager` | Sama seperti di atas |
| `Services/ProfileCompletenessService`, `Services/InfoContentService`, `Models/LmsConfig` | Tidak ada pemanggil |
| `MembershipService::isMembershipValid` dan `generateKTANumber`, `Certificate::generateQrData` dan `generateCertificateNumber`, `MediaAuthorizationService::checkHardwareSolutionThreshold` | Metode tanpa pemanggil |

Kode yang dipakai tetapi sengaja tidak dikejar:

| Berkas | Alasan |
|---|---|
| `Services/ToastService` | Sebagian besar metode pesan siap pakai tidak dipanggil; isinya hanya teks |
| `Services/VideoThumbnailService`, `Services/LmsDocumentInspection`, `Services/FcmAccessToken` | Memerlukan program atau layanan luar (ffmpeg, clamscan, pdfinfo, Google). Diuji di staging; di sini dipalsukan |
| Blok `catch (\Throwable)` di `SponsorApiController` | Hanya berjalan bila database gagal; semuanya membatalkan transaksi dan memberi pesan umum |
| `EntitlementService::issueKtaCertificate` | Sengaja dimatikan; rutenya selalu menolak |
