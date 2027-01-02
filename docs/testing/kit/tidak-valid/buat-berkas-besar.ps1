# Membuat berkas di atas batas ukuran. Hasilnya tidak masuk git (lihat .gitignore di folder ini).
# Jalankan: powershell -ExecutionPolicy Bypass -File buat-berkas-besar.ps1

# PDF satu halaman yang tetap sah, diperbesar dengan objek data yang tidak dipakai.
function New-Pdf($Name, $Bytes) {
    $fs = [IO.File]::Create((Join-Path $PSScriptRoot $Name))
    $off = @()
    function w($s) { $b = [Text.Encoding]::ASCII.GetBytes($s); $fs.Write($b, 0, $b.Length) }
    w "%PDF-1.4`n"
    $off += $fs.Position; w "1 0 obj`n<< /Type /Catalog /Pages 2 0 R >>`nendobj`n"
    $off += $fs.Position; w "2 0 obj`n<< /Type /Pages /Kids [3 0 R] /Count 1 >>`nendobj`n"
    $off += $fs.Position; w "3 0 obj`n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>`nendobj`n"
    $off += $fs.Position; w "4 0 obj`n<< /Length $Bytes >>`nstream`n"
    $z = New-Object byte[] $Bytes; $fs.Write($z, 0, $Bytes)
    w "`nendstream`nendobj`n"
    $x = $fs.Position
    w "xref`n0 5`n0000000000 65535 f `n"
    foreach ($o in $off) { w ("{0:D10} 00000 n `n" -f $o) }
    w "trailer`n<< /Size 5 /Root 1 0 R >>`nstartxref`n$x`n%%EOF`n"
    $fs.Close()
}
New-Pdf 'pdf-besar-11mb.pdf' 11MB        # di atas 10 MB: materi PDF
New-Pdf 'tugas-besar-21mb.pdf' 21MB      # di atas 20 MB: jawaban tugas
New-Pdf 'pdf-sah-9mb.pdf' 9MB            # SAH (di bawah 10 MB): uji kuota unduhan offline

# Video: tanda MP4 di awal, sisanya nol. Di atas 20 MB: media kampanye.
$mp4 = New-Object byte[] (21MB)
[byte[]](0,0,0,24,102,116,121,112,105,115,111,109) | ForEach-Object -Begin { $i = 0 } -Process { $mp4[$i] = $_; $i++ }
[IO.File]::WriteAllBytes((Join-Path $PSScriptRoot 'video-besar-21mb.mp4'), $mp4)

# CSV daftar email di atas 1 MB.
$csv = "email`r`n" + (("alumni.contoh.besar@example.com`r`n") * 36000)
[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'alumni-besar.csv'), $csv)

# CSV impor materi di atas 5 MB.
[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'impor-besar.csv'), "course_code`r`n" + (("x" * 100 + "`r`n") * 55000))

# Gambar PNG sekitar 6 MB (lewat batas gambar 2, 3, 4, dan 5 MB).
& (Join-Path $PSScriptRoot 'buat-gambar-besar.ps1')
Get-ChildItem $PSScriptRoot | Where-Object Length -gt 1MB | Select-Object Name, Length
