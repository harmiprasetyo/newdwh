param(
    [string]$Root = (Get-Location).Path,
    [switch]$Apply
)

$ErrorActionPreference = 'Stop'
$path = Join-Path $Root 'routes\web.php'
if (!(Test-Path $path)) { throw "Tidak ditemukan: $path" }
$text = [IO.File]::ReadAllText($path)

# Only recognized legacy definitions are edited. Stop rather than guess a customized route block.
$mapping = @(
    @{Action='index'; NewAction='index'; Name='index'; Controller='LplpoBekasiController'; NewController='LplpoBekasiController'; Admin=$true},
    @{Action='data'; NewAction='data'; Name='data'; Controller='LplpoBekasiController'; NewController='LplpoBekasiController'; Admin=$true},
    @{Action='rekap'; NewAction='monthly'; Name='index'; Controller='LplpoBekasiController'; NewController='\App\Http\Controllers\NewLplpo\BekasiPharmacyController'; Admin=$false},
    @{Action='rekapData'; NewAction='monthlyData'; Name='data'; Controller='LplpoBekasiController'; NewController='\App\Http\Controllers\NewLplpo\BekasiPharmacyController'; Admin=$false}
)
foreach ($m in $mapping) {
    $c = [regex]::Escape($m.Controller)
    $a = [regex]::Escape($m.Action)
    $n = [regex]::Escape($m.Name)
    $pattern = "\[\s*${c}::class\s*,\s*'${a}'\s*\]\s*\)\s*->name\(\s*'${n}'\s*\)"
    $matches = [regex]::Matches($text,$pattern)
    if ($matches.Count -ne 1) {
        throw "Pola legacy untuk $($m.Action) ditemukan $($matches.Count) kali. Tidak ada file diubah. Gunakan docs/route-patch-manual.txt dan cek route:list."
    }
    $guard = if ($m.Admin) { "['auth', \App\Http\Middleware\BekasiReportingLegacyAdmin::class]" } else { "'auth'" }
    $replacement = "[$($m.NewController)::class, '$($m.NewAction)']`r`n        )->middleware($guard)->name('$($m.Name)')"
    $start = $matches[0].Index
    $text = $text.Substring(0,$start) + $replacement + $text.Substring($start+$matches[0].Length)
}

$monitor = "(Route::prefix\(\s*'monitoring'\s*\)\s*->name\(\s*'monitoring\.'\s*\)\s*)->middleware\(\s*'auth'\s*\)"
$matches = [regex]::Matches($text,$monitor)
if ($matches.Count -ne 1) { throw "Pola monitoring tidak unik. Tidak ada perubahan. Lihat docs/route-patch-manual.txt." }
$replacement = $matches[0].Groups[1].Value + "->middleware(['auth', \App\Http\Middleware\BekasiReportingLegacyAdmin::class])"
$i = $matches[0].Index
$text = $text.Substring(0,$i) + $replacement + $text.Substring($i + $matches[0].Length)

$include = "require __DIR__ . '/bekasi_reporting_dashboard.php';"
$count = [regex]::Matches($text,[regex]::Escape($include)).Count
if ($count -ne 1) { throw "Baris require dashboard harus ada tepat satu (versi preview.1 wajib terpasang). Tidak ada perubahan." }

Write-Host "Pola route sesuai. Empat action legacy diganti/dilindungi, satu group monitoring diberi guard."
if (!$Apply) {
    Write-Host "DRY RUN: tidak ada perubahan. Jalankan -Apply setelah memeriksa hasil."
    exit 0
}
$backup = $path + '.bekasi-pharmacy-' + (Get-Date -Format 'yyyyMMddHHmmss') + '.bak'
Copy-Item -LiteralPath $path -Destination $backup
[IO.File]::WriteAllText($path,$text,[Text.UTF8Encoding]::new($false))
Write-Host "Route diupdate. Backup: $backup"
Write-Host "Periksa: php artisan route:clear; php artisan route:list --path=newlplpo/bekasi -v"
