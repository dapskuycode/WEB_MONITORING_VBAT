---
id: BUG-039
judul: Build release Android ditandatangani debug key
severity: sedang
status: in-progress
sumber: Review kode 13 Des 2026
area: mobile
lingkungan: MOCKUP-VBAT main 8a78678 (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, rilis, android]
---

# BUG-039 · Build release Android ditandatangani debug key

## Ringkasan
Konfigurasi `release` memakai `signingConfigs.debug` dan tidak mengaktifkan minify/obfuscate. APK tidak bisa diunggah ke Play Store dan pembaruan sideload bentrok bila dibangun di laptop lain.

## Langkah reproduksi
1. Buka `android/app/build.gradle.kts`.
2. Lihat blok `buildTypes.release`.

## Hasil yang diharapkan
Kunci rilis sendiri (upload keystore) yang disimpan di luar repo, minify aktif.

## Hasil aktual
`signingConfig = signingConfigs.getByName("debug")`.

## Bukti / lokasi kode
- `android/app/build.gradle.kts:37`

## Dampak & alasan severity
Sedang: penghambat rilis dan memudahkan pembongkaran APK; bukan celah langsung bagi pengguna.

## Usulan perbaikan
Buat keystore, `key.properties` di luar git, `signingConfigs.release`, `isMinifyEnabled = true`, build dengan `--obfuscate --split-debug-info`.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · in-progress · 23f25ed, 3f858bf (mobile) · signing dari key.properties + R8 · sisa: pemilik membuat keystore rilis
