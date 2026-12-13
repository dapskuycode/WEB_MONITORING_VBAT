---
id: BUG-037
judul: Endpoint analytics materi (GET /learning-materials/{id}/analytics) tidak dibatasi ke kelas milik instruktur, sehingga instruktur mana pun bisa membaca statistik materi kelas lain
severity: rendah
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: backend-api
lingkungan: fix/uat-bugs-2026-12 af901a4
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, otorisasi, lms]
---

# BUG-037 · Analytics materi tanpa cek kepemilikan kelas

## Ringkasan
`LearningMaterialApiController::analytics` hanya dilindungi middleware `role:super_admin,instructor`. Tidak ada cek bahwa instruktur mengelola kelas materi tersebut, padahal endpoint LMS lain memakai `canManageCourse(...)`. Instruktur bisa membaca statistik tontonan materi kelas instruktur lain.

## Langkah reproduksi (lokal)
1. Instruktur A mengelola kelas X; instruktur B tidak.
2. Login sebagai B, `GET /api/v1/learning-materials/{materi kelas X}/analytics`.

## Hasil yang diharapkan
403 untuk B; 200 untuk A dan super_admin.

## Hasil aktual
200 untuk B.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/LearningMaterialApiController.php:300`
- Pola pembanding: `QuizApiController.php:96` (`canManageCourse($material->lesson?->course_id)`)

## Dampak & alasan severity
Rendah: data yang bocor hanya statistik agregat (jumlah tontonan, rata-rata progres), tanpa data pribadi.

## Usulan perbaikan
`abort_unless($request->user()?->canManageCourse($material->lesson?->course_id), 403)`. Tes: instruktur lain 403, instruktur pengelola 200.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit 9a025d5 (dengan tes regresi).
