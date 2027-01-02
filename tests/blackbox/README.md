# Rangkaian black box

Menguji server yang sedang berjalan dari luar lewat HTTP: form panel (Livewire) dan API aplikasi. Hasil lengkapnya ditulis ke `docs/testing/black-box.md`.

```powershell
powershell -ExecutionPolicy Bypass -File tests\blackbox\run.ps1            # semua bagian, lalu laporan
powershell -ExecutionPolicy Bypass -File tests\blackbox\run.ps1 payment    # satu bagian: auth profile catalog payment access learning forms sponsor security lockout
```

- Butuh Python 3 dan berkas akun uji milik pengguna Windows ini (`~/.ssh/vbat-staging-uat-accounts.xml`). Alamat lain: isi `BB_BASE`. Jangan dijalankan ke produksi.
- Bergantung pada data uji staging di `docs/testing/runs/2027-01-02-staging.md`.
- Nilai yang seharusnya diterima diuji dengan satu isian lain yang sengaja salah, jadi tidak ada yang tersimpan. Siswa sementara dihapus lagi di akhir.
- Sesi masuk disimpan di `~/.vbat-blackbox` supaya tes tidak menghabiskan jatah 10 kali masuk per menit.
