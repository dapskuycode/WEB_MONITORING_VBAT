# Membuat gambar-besar.png (sekitar 6 MB) di folder ini untuk menguji batas ukuran unggahan.
Add-Type -AssemblyName System.Drawing
$b = New-Object Drawing.Bitmap 1500, 1400; $r = New-Object Random 1
$d = $b.LockBits((New-Object Drawing.Rectangle 0, 0, 1500, 1400), 'WriteOnly', 'Format24bppRgb')
$x = New-Object byte[] ($d.Stride * 1400); $r.NextBytes($x)
[Runtime.InteropServices.Marshal]::Copy($x, 0, $d.Scan0, $x.Length); $b.UnlockBits($d)
$b.Save((Join-Path $PSScriptRoot 'gambar-besar.png'), [Drawing.Imaging.ImageFormat]::Png)
