[CmdletBinding()]
param(
    [switch]$Apply,
    [string]$SidebarPath
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path -LiteralPath $PSScriptRoot).Path
$views = Join-Path $root 'resources\views'

if (!(Test-Path -LiteralPath (Join-Path $root 'artisan') -PathType Leaf)) {
    throw 'Jalankan script dari root aplikasi NewDWH (folder yang berisi artisan).'
}
if (!(Test-Path -LiteralPath (Join-Path $views 'newlplpo\bekasi\dashboard\sidebar-menu.blade.php') -PathType Leaf)) {
    throw 'Partial sidebar baru belum terpasang. Extract paket ke root aplikasi dulu.'
}

if ([string]::IsNullOrWhiteSpace($SidebarPath)) {
    $files = @(Get-ChildItem -LiteralPath $views -Recurse -File -Filter 'sidebar-bekasi.blade.php')
    if ($files.Count -ne 1) {
        $files | ForEach-Object { Write-Host $_.FullName }
        throw 'Sidebar Bekasi harus ditemukan tepat satu. Gunakan -SidebarPath untuk memilih file yang benar.'
    }
    $file = $files[0]
} else {
    $candidate = $SidebarPath
    if (![IO.Path]::IsPathRooted($candidate)) {
        $candidate = Join-Path $root $candidate
    }
    $file = Get-Item -LiteralPath $candidate
}
$viewPrefix = (Resolve-Path -LiteralPath $views).Path.TrimEnd('\') + '\'
if ($file.PSIsContainer -or $file.Name -ne 'sidebar-bekasi.blade.php' -or
    !$file.FullName.StartsWith($viewPrefix, [StringComparison]::OrdinalIgnoreCase)) {
    throw 'Target harus file sidebar-bekasi.blade.php di dalam resources\views.'
}

$current = [IO.File]::ReadAllText($file.FullName)
# Known original sidebar: a heading, first HR, navigation region, second HR, logout.
# Preserve the heading and original logout mechanism, including surrounding layout.
$separators = [regex]::Matches($current, '(?i)<hr\b[^>]*>')
if ($separators.Count -ne 2 -or $current -notmatch '(?i)LPLPO\s+BEKASI') {
    throw 'Struktur sidebar berbeda dari contoh (dua pemisah HR). Jangan overwrite otomatis; ikuti petunjuk manual dalam README.'
}
$first = $separators[0]
$last = $separators[1]
$start = $first.Index + $first.Length
$end = $last.Index
$before = $current.Substring(0, $start)
$oldMenu = $current.Substring($start, $end - $start)
$after = $current.Substring($end)
if ($oldMenu -notmatch '(?i)newlplpo\.bekasi\.' -or
    $after -notmatch '(?i)logout' -or
    ($before + $after) -match '(?i)newlplpo\.bekasi\.(dashboard|rekap|monitoring|index|quality|structure-audit)') {
    throw 'Ada menu Bekasi di luar area yang dikenal atau logout berbeda. Periksa file manual; tidak ada perubahan.'
}

$newline = if ($current.Contains("`r`n")) { "`r`n" } else { "`n" }
$newMenu = $newline + $newline + "@include('newlplpo.bekasi.dashboard.sidebar-menu')" + $newline + $newline
$updated = $before + $newMenu + $after

Write-Host "Sidebar aktif yang akan diproses: $($file.FullName)"
if ($current -ceq $updated) {
    Write-Host 'Sidebar sudah menggunakan partial tunggal. Tidak ada perubahan.'
    exit 0
}
Write-Host '--- MENU LAMA YANG AKAN DIGANTI ---'
Write-Host $oldMenu
Write-Host '--- MENU BARU ---'
Write-Host $newMenu
if (!$Apply) {
    Write-Host 'DRY RUN: belum ada file sidebar diubah. Periksa area menu dan pastikan tidak ada menu custom yang diperlukan sebelum memakai -Apply.'
    exit 0
}

$backupDir = Join-Path $root ('storage\app\bekasi-ui-backups\' + (Get-Date -Format 'yyyyMMdd_HHmmss_fff'))
New-Item -ItemType Directory -Path $backupDir -Force | Out-Null
$backup = Join-Path $backupDir ($file.Name + '.bak')
Copy-Item -LiteralPath $file.FullName -Destination $backup
[IO.File]::WriteAllText($file.FullName, $updated, (New-Object System.Text.UTF8Encoding($false)))
Write-Host "Backup: $backup"
Write-Host 'Sidebar diperbarui. Jalankan php artisan view:clear lalu refresh browser.'
