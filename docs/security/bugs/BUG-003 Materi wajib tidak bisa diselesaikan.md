---
id: BUG-003
judul: Materi wajib bertipe teks/link eksternal tidak bisa diselesaikan siswa
severity: tinggi
status: fixed
sumber: UAT 9 Des 2026
area: backend-api, mobile, admin-web
lingkungan: lokal progress-lms (web 3c0be12, mobile c672f06)
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, lms, progres, kuis]
---

# BUG-003 · Materi wajib tidak bisa diselesaikan

## Ringkasan
Admin/instruktur bisa menerbitkan materi bertipe teks dan link eksternal sebagai materi wajib, tapi siswa tidak punya aksi untuk menandainya selesai. Kelas tidak pernah tuntas (progres < 100%), kuis yang ditempel ke materi itu selalu terkunci, dan Hardware Solution yang butuh 100% juga tidak terbuka.

## Langkah reproduksi
1. Di admin, buat modul dengan materi tipe `text` (atau `external_link`), centang wajib, terbitkan.
2. Tempel kuis ke materi tersebut.
3. Login siswa yang punya entitlement kelas, buka materi.
4. Cari aksi "Tandai selesai" / cek progres.

## Hasil yang diharapkan
Ada kriteria selesai per tipe: teks = scroll sampai akhir + tombol "Tandai selesai"; link eksternal = tombol buka link + konfirmasi kembali. Progres naik, kuis terbuka.

## Hasil aktual
Tidak ada aksi selesai; progres macet, kuis terkunci permanen.

## Dampak & alasan severity
Tinggi: memblokir syarat e-sertifikat dan Hardware Solution, inti nilai jual kelas.

## Usulan perbaikan
- Backend: endpoint `POST .../materials/{id}/complete` dengan aturan per tipe; validasi di admin agar tipe tanpa kriteria selesai tidak bisa jadi wajib (atau beri kriteria default).
- UI: komponen `MaterialCompletionBar` (lihat [[50 Rencana Implementasi Flutter]] tiket LMS-05).

## Riwayat status
- 2026-12-09 · open
- 2026-12-13 · fixed · a934053 (web), a512f08 (mobile) · tes: LmsMaterialCompletionTest; material_text_page_test.dart, student_courses_test.dart · merged ke main
