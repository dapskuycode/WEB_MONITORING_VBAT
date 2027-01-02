# Mengetik email dan sandi akun uji ke HP yang tersambung USB, tanpa menampilkannya.
# Jalankan: powershell -ExecutionPolicy Bypass -File docs\testing\kit\isi-akun-hp.ps1 pembeli-va
param([Parameter(Mandatory)][string]$Kunci)

$akun = Import-Clixml "$env:USERPROFILE\.ssh\vbat-staging-uat-accounts.xml"
$a = $akun | Where-Object Key -eq $Kunci
if (-not $a) { throw "Kunci '$Kunci' tidak ada. Pilihan: $($akun.Key -join ', ')" }

$adb = (Get-Command adb -ErrorAction SilentlyContinue).Source
if (-not $adb) { $adb = 'D:\Dev\Android\Sdk\platform-tools\adb.exe' }

function Ketik($Teks) {
    & $adb shell input text "'$Teks'"
    if ($LASTEXITCODE -ne 0) { throw 'HP tidak menerima ketikan. Cek kabel dan "USB debugging (Security settings)".' }
}

Read-Host 'Ketuk kolom Email di HP, lalu tekan Enter di sini' | Out-Null
Ketik $a.Credential.UserName
Read-Host 'Ketuk kolom Kata sandi di HP, lalu tekan Enter di sini' | Out-Null
Ketik $a.Credential.GetNetworkCredential().Password
'Selesai. Tekan Masuk di HP.'
