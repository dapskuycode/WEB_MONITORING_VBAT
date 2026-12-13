---
id: BUG-004
judul: Kuis berisi soal studi kasus tetap bisa disimpan dengan penilaian otomatis
severity: sedang
status: fixed
sumber: UAT 9 Des 2026 (kasus Q03 FAIL)
area: admin-web, backend-api
lingkungan: lokal progress-lms 3c0be12
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, lms, kuis, validasi]
---

# BUG-004 · Kuis studi kasus dinilai otomatis

## Ringkasan
Soal studi kasus butuh review manual (atau minimal keyword matching yang dikonfigurasi). Form kuis membolehkan menyimpan kuis yang berisi soal studi kasus dengan mode penilaian otomatis penuh, sehingga nilai siswa bisa keluar tanpa dinilai.

## Langkah reproduksi
1. Admin → LMS → buat kuis, mode penilaian "otomatis".
2. Tambah soal tipe studi kasus tanpa kunci kata.
3. Simpan.

## Hasil yang diharapkan
Validasi menolak: "Kuis dengan soal studi kasus harus memakai penilaian manual/campuran" atau wajib isi kata kunci.

## Hasil aktual
Tersimpan tanpa error (Q03 FAIL).

## Dampak & alasan severity
Sedang: nilai sertifikat bisa tidak valid; tidak memblokir alur.

## Usulan perbaikan
Validasi Form Request + indikator di UI siswa "Menunggu penilaian instruktur" untuk soal manual (lihat [[30 Design System]] komponen StatusPill).

## Riwayat status
- 2026-12-09 · open
- 2026-12-13 · fixed · 5d6a8ef (web) · tes: QuizGradingModeValidationTest · merged ke main
