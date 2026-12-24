# Cek Asap Sesudah Deploy (staging dan produksi)

Cek ini memastikan server hidup dan tidak membocorkan detail galat, **sebelum** UAT atau sebelum pengguna dibuka. Semuanya permintaan `GET` tanpa login dan tanpa rahasia, jadi aman dijalankan kapan saja, juga di produksi. Cek ini melengkapi tabel A5/B8 di `deployment-runbook.md`, bukan menggantinya.

## Cara menjalankan

Dari komputer mana pun yang punya `bash` dan `curl` (Git Bash di Windows juga bisa), di folder repo:

```bash
bash -n scripts/smoke-staging.sh                       # cek sendiri: skrip dapat diurai, tanpa keluaran berarti lulus
scripts/smoke-staging.sh http://157.173.97.6:8088      # staging
scripts/smoke-staging.sh https://<domain-produksi>     # produksi
echo $?                                                # 0 = lulus, 1 = ada cek gagal, 2 = argumen salah / curl tidak ada
```

Skrip menulis satu baris `LULUS` atau `GAGAL` per cek, lalu ringkasan. Kode keluar bukan nol bila satu cek saja gagal, jadi skrip bisa dipakai di pipeline deploy.

## Daftar cek

Setiap jawaban, termasuk 500 yang tidak terduga, juga diperiksa dari teks bocoran: `Stack trace`, `Whoops`, `Illuminate\`, `vendor/laravel`, `Symfony\Component`, `SQLSTATE`, `"exception":`, `"trace":`, `APP_DEBUG`, `APP_KEY`. Satu saja ditemukan berarti gagal.

| ID | Cek | Permintaan | Lulus bila |
|---|---|---|---|
| SMK-01 | Hidup | `GET /up` | HTTP 200 |
| SMK-02 | Kesehatan API | `GET /api/v1/health` | HTTP 200, berisi `"success": true` dan `"status": "ok"` (database, storage, cache sehat) |
| SMK-03 | Halaman publik | `GET /` | HTTP 200 |
| SMK-04 | Konfigurasi aplikasi | `GET /api/v1/app-config` | HTTP 200, berisi `min_app_version` |
| SMK-05 | Mitra sponsor | `GET /api/v1/sponsors/partners` | HTTP 200, `"status": "success"` (dulu 500 karena rute tertimpa, T01) |
| SMK-06 | Tautan aplikasi Android | `GET /.well-known/assetlinks.json` | HTTP 200, atau 404 selama `VBAT_ANDROID_SHA256` belum diisi |
| SMK-07 | 404 web | `GET /smoke-halaman-tidak-ada-<pid>` | HTTP 404 tanpa bocoran |
| SMK-08 | 404 API | `GET /api/v1/smoke-tidak-ada-<pid>` | HTTP 404 tanpa bocoran (`APP_DEBUG=false`) |

## Bila gagal

| Gejala | Kemungkinan | Tindakan |
|---|---|---|
| SMK-01 atau SMK-02 bukan 200 | PHP-FPM/nginx mati, database atau storage bermasalah | Lihat `checks` di `/api/v1/health`, log nginx, dan `storage/logs`. Jangan buka akses pengguna. |
| SMK-05 memberi 500 | Kode lama masih terpasang, atau cache rute lama | Pastikan commit terbaru terpasang, lalu `art route:cache`. |
| SMK-07/SMK-08 membocorkan `Illuminate\` atau `trace` | `APP_DEBUG=true` | Setel `APP_DEBUG=false` di `.env` server, lalu `art config:cache`. Wajib sebelum staging dibagikan dan selalu di produksi. |
| Semua 000 | URL salah, port tertutup, atau server mati | Periksa URL (staging memakai port `:8088`) dan firewall. |

## Hasil terakhir

| Tanggal | Server | Hasil | Catatan |
|---|---|---|---|
| 24 Des 2026 | staging `157.173.97.6:8088` | GAGAL | SMK-05 memberi 500 dengan stack trace, dan SMK-08 membocorkan trace: staging masih memakai kode lama dan `APP_DEBUG=true` (task T04, butuh akses server pemilik). Cek lain lulus. |

## Cek manual sesudahnya (tidak diotomatiskan karena butuh login, rahasia, atau HP)

Lanjutkan dengan tabel A5 (staging) atau B8 (produksi) di `deployment-runbook.md`: cron dan antrean (`art lms:ops-status`), email reset sandi sampai ke kotak masuk nyata, QR sertifikat dan KTA, lalu UAT di [uat-web.md](uat-web.md) dan `VBAT-MOBILE/docs/testing/uat-mobile.md`.
