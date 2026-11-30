# Sauvegarde de la base et des photos (poste de developpement), dans un fichier .zip HORS du projet.
#   - la base de web\.env, SANS les sessions, le cache ni la file de taches (le cache peut contenir
#     un jeton d'acces Firebase) ;
#   - les photos des produits et les images des categories ;
#   - verification : la copie est relue, restauree dans la base de TEST, puis comparee a l'original.
# Les fichiers .env et les identifiants Google ne sont jamais copies.
# La copie contient des donnees personnelles : ne la mettez pas sur GitHub, ne la partagez pas.
param(
    [string]$Destination = (Join-Path $env:USERPROFILE 'Sauvegardes-Gaby'),
    [string]$WebDir = (Join-Path (Split-Path -Parent $PSScriptRoot) 'web'),
    [string]$MysqlDir = 'C:\Program Files\MySQL\MySQL Server 8.4\bin',
    [string]$PhpExe = ''
)

$ErrorActionPreference = 'Stop'
$utf8 = New-Object Text.UTF8Encoding($false)

function Read-EnvValue {
    param([string]$File, [string]$Name)
    $match = [regex]::Match([IO.File]::ReadAllText($File, $utf8), "(?m)^$Name=([^\r\n]*)")
    return $match.Groups[1].Value.Trim().Trim('"')
}

$envFile = Join-Path $WebDir '.env'
$testingFile = Join-Path $WebDir '.env.testing'
foreach ($file in $envFile, $testingFile) { if (-not (Test-Path -LiteralPath $file)) { throw "Fichier introuvable : $file" } }
$mysql = Join-Path $MysqlDir 'mysql.exe'
$mysqldump = Join-Path $MysqlDir 'mysqldump.exe'
foreach ($file in $mysql, $mysqldump) { if (-not (Test-Path -LiteralPath $file)) { throw "Programme MySQL introuvable : $file" } }
if (-not $PhpExe) {
    $folder = Get-ChildItem (Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages') -Directory -Filter 'PHP.PHP.NTS.8.5*' | Select-Object -First 1
    if (-not $folder) { throw 'PHP introuvable : indiquez -PhpExe.' }
    $PhpExe = Join-Path $folder.FullName 'php.exe'
}

$database = Read-EnvValue $envFile 'DB_DATABASE'
$testDatabase = Read-EnvValue $testingFile 'DB_DATABASE'
if (-not $database -or $testDatabase -notmatch '_test$' -or $testDatabase -eq $database) {
    throw 'Bases inattendues dans .env ou .env.testing. Rien n''a ete fait.'
}

$repo = [IO.Path]::GetFullPath((Split-Path -Parent ([IO.Path]::GetFullPath($WebDir)))).TrimEnd('\') + '\'
$target = [IO.Path]::GetFullPath($Destination).TrimEnd('\') + '\'
if ($target.StartsWith($repo, [StringComparison]::OrdinalIgnoreCase)) { throw 'La destination est dans le projet. Choisissez un autre dossier.' }
if ($env:OneDrive -and $target.StartsWith($env:OneDrive.TrimEnd('\') + '\', [StringComparison]::OrdinalIgnoreCase)) {
    throw 'La destination est synchronisee par OneDrive. Choisissez un autre dossier.'
}

$work = Join-Path ([IO.Path]::GetTempPath()) ('gaby-sauvegarde-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $work | Out-Null
$options = Join-Path $work 'mysql.cnf'
try {
    # Le mot de passe passe par un fichier temporaire, jamais par la ligne de commande ni l'ecran.
    $password = (Read-EnvValue $envFile 'DB_PASSWORD').Replace('\', '\\').Replace('"', '\"')
    $lines = @('[client]', "host=$(Read-EnvValue $envFile 'DB_HOST')", "port=$(Read-EnvValue $envFile 'DB_PORT')",
        "user=$(Read-EnvValue $envFile 'DB_USERNAME')", "password=`"$password`"", 'protocol=TCP')
    [IO.File]::WriteAllLines($options, [string[]]$lines, $utf8)
    $password = $null

    function Invoke-Sql {
        param([string]$Base, [string]$Query)
        $result = & $mysql "--defaults-extra-file=$options" --default-character-set=utf8mb4 -N -B $Base -e $Query
        if ($LASTEXITCODE -ne 0) { throw 'MySQL a refuse une lecture.' }
        # La virgule garde un tableau, meme d'une seule ligne : sinon [0] ne donnerait que son premier caractere.
        return , ([string[]]@($result))
    }

    # Nombre de lignes et somme de controle des donnees d'une table. S'arrete si l'une manque.
    function Get-TableState {
        param([string]$Base, [string]$Table)
        $checksum = ((Invoke-Sql $Base "CHECKSUM TABLE ``$Table``")[0] -split "`t")[1]
        $count = (Invoke-Sql $Base "SELECT COUNT(*) FROM ``$Table``")[0]
        if ($checksum -notmatch '^\d+$' -or $count -notmatch '^\d+$') { throw "Impossible de controler la table $Table." }
        return [pscustomobject]@{ Count = $count; Checksum = $checksum }
    }

    $ephemeral = 'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs'
    $tables = Invoke-Sql $database 'SHOW TABLES'
    $kept = @($tables | Where-Object { $ephemeral -notcontains $_ })
    $emptied = @($tables | Where-Object { $ephemeral -contains $_ })

    $content = Join-Path $work 'contenu'
    New-Item -ItemType Directory -Path $content | Out-Null
    $sql = Join-Path $content 'base.sql'
    $common = @("--defaults-extra-file=$options", '--default-character-set=utf8mb4', '--single-transaction', '--no-tablespaces', '--set-gtid-purged=OFF')

    Write-Host "Copie de la base $database..."
    $ignore = @($emptied | ForEach-Object { "--ignore-table=$database.$_" })
    & $mysqldump @common @ignore "--result-file=$sql" $database
    if ($LASTEXITCODE -ne 0) { throw 'La copie de la base a echoue.' }
    if ($emptied.Count) {
        # Ces tables sont recreees vides.
        $structure = Join-Path $work 'structure.sql'
        & $mysqldump @common --no-data "--result-file=$structure" $database @emptied
        if ($LASTEXITCODE -ne 0) { throw 'La copie de la structure a echoue.' }
        [IO.File]::AppendAllText($sql, "`n" + [IO.File]::ReadAllText($structure, $utf8), $utf8)
    }

    Write-Host 'Copie des photos...'
    $photos = Join-Path $WebDir 'storage\app\public\photos'
    $photoCopy = Join-Path $content 'photos'
    New-Item -ItemType Directory -Path $photoCopy | Out-Null
    if (Test-Path -LiteralPath $photos) { Copy-Item -Path (Join-Path $photos '*') -Destination $photoCopy -Recurse -Force }

    $paths = @()
    if ($kept -contains 'product_images') { $paths += Invoke-Sql $database 'SELECT path FROM product_images' }
    if ($kept -contains 'categories') { $paths += Invoke-Sql $database 'SELECT image_path FROM categories WHERE image_path IS NOT NULL' }
    foreach ($path in $paths) {
        foreach ($suffix in '.webp', '-mini.webp') {
            if (-not (Test-Path -LiteralPath (Join-Path $photoCopy ($path.Replace('/', '\') + $suffix)))) {
                throw "Photo enregistree dans la base mais absente du disque : $path$suffix"
            }
        }
    }

    $files = @(Get-ChildItem -LiteralPath $content -Recurse -File)
    $manifest = $files | ForEach-Object { "$((Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash)  $($_.FullName.Substring($content.Length + 1))" }
    [IO.File]::WriteAllLines((Join-Path $content 'empreintes.txt'), [string[]]$manifest, $utf8)
    $readme = @(
        "Sauvegarde Gaby du $(Get-Date -Format 'dd/MM/yyyy HH:mm').",
        'ATTENTION : donnees personnelles. Fichier a garder prive.',
        '',
        'Contenu : base.sql (sans sessions ni cache) et photos\.',
        'Absents : web\.env, identifiants Google, code (il est sur GitHub).',
        '',
        'Restaurer : dans une base MySQL VIDE, charger base.sql ; puis copier le dossier photos',
        'dans web\storage\app\public\, et lancer "php artisan storage:link".')
    [IO.File]::WriteAllLines((Join-Path $content 'LISEZ-MOI.txt'), [string[]]$readme, $utf8)

    New-Item -ItemType Directory -Force -Path $target | Out-Null
    $zip = Join-Path $target ('gaby-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.zip')
    if (Test-Path -LiteralPath $zip) { throw "Ce fichier existe deja : $zip" }
    Compress-Archive -Path (Join-Path $content '*') -DestinationPath $zip

    Write-Host 'Verification : relecture du fichier...'
    $check = Join-Path $work 'relu'
    Expand-Archive -LiteralPath $zip -DestinationPath $check
    foreach ($line in $manifest) {
        $hash, $relative = $line -split '  ', 2
        $file = Join-Path $check $relative
        if (-not (Test-Path -LiteralPath $file) -or (Get-FileHash -LiteralPath $file -Algorithm SHA256).Hash -ne $hash) {
            throw "Le fichier relu differe de l'original : $relative. Sauvegarde non fiable : $zip"
        }
    }

    Write-Host "Verification : restauration dans la base de test $testDatabase..."
    Push-Location $WebDir
    try {
        & $PhpExe artisan db:wipe --env=testing --force | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'La base de test n''a pas pu etre videe.' }
        try {
            $source = 'source ' + (Join-Path $check 'base.sql').Replace('\', '/')
            & $mysql "--defaults-extra-file=$options" --default-character-set=utf8mb4 $testDatabase "--execute=$source"
            if ($LASTEXITCODE -ne 0) { throw "La restauration a echoue. Sauvegarde non fiable : $zip" }
            $summary = @()
            foreach ($table in $kept) {
                # Somme de controle des donnees, calculee par MySQL, et nombre de lignes.
                $original = Get-TableState $database $table
                $restored = Get-TableState $testDatabase $table
                if ($original.Checksum -ne $restored.Checksum -or $original.Count -ne $restored.Count) {
                    throw "La table $table restauree differe de l'original. Sauvegarde non fiable : $zip"
                }
                if ($table -in 'products', 'product_variants', 'product_images', 'stock_movements', 'users') { $summary += "  $table : $($restored.Count) ligne(s)" }
            }
        } finally {
            # Les donnees personnelles ne restent pas dans la base de test.
            & $PhpExe artisan db:wipe --env=testing --force | Out-Null
        }
    } finally {
        Pop-Location
    }

    Write-Host ''
    Write-Host 'Sauvegarde creee et verifiee.' -ForegroundColor Green
    Write-Host "  Fichier : $zip"
    Write-Host ("  Taille : {0:N1} Mo ; photos : {1} fichier(s) ; tables comparees : {2}" -f ((Get-Item -LiteralPath $zip).Length / 1MB), ($files.Count - 1), $kept.Count)
    $summary | ForEach-Object { Write-Host $_ }
    Write-Host 'Copiez ce fichier sur une cle USB ou un espace prive : sur le meme ordinateur, il ne protege pas d''une panne.'
} finally {
    if (Test-Path -LiteralPath $work) { Remove-Item -LiteralPath $work -Recurse -Force }
}
