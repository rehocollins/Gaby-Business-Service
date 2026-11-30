# Prepare les bases MySQL de developpement.
#   - cree les bases gaby_dev et gaby_test
#   - cree le compte gaby_app, limite a ces deux bases, avec un mot de passe genere
#   - ecrit les reglages dans web\.env et web\.env.testing (non suivis par Git)
# Le mot de passe root est demande par MySQL lui-meme : ce script ne le voit pas.
# Le mot de passe de gaby_app n'est jamais affiche.
param(
    [string]$MysqlExe = 'C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe',
    [int]$Port = 3306,
    [string]$WebDir = (Join-Path (Split-Path -Parent $PSScriptRoot) 'web'),
    [string]$RootDefaultsFile = ''   # pour les essais automatiques uniquement
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $MysqlExe)) { throw "Client MySQL introuvable : $MysqlExe" }
$envFile = Join-Path $WebDir '.env'
$testingFile = Join-Path $WebDir '.env.testing'
$example = Join-Path $WebDir '.env.example'
if (-not (Test-Path -LiteralPath $example)) { throw "Fichier introuvable : $example" }

# Mot de passe aleatoire : lettres et chiffres, plus un suffixe pour les regles de complexite.
$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'
$bytes = New-Object byte[] 32
$random = [Security.Cryptography.RandomNumberGenerator]::Create()
$random.GetBytes($bytes)
$password = (-join ($bytes | ForEach-Object { $alphabet[$_ % $alphabet.Length] })) + '-Aa7_'

$statements = @(
    'CREATE DATABASE IF NOT EXISTS gaby_dev CHARACTER SET utf8mb4;'
    'CREATE DATABASE IF NOT EXISTS gaby_test CHARACTER SET utf8mb4;'
)
foreach ($hostName in 'localhost', '127.0.0.1') {
    $statements += "CREATE USER IF NOT EXISTS 'gaby_app'@'$hostName' IDENTIFIED BY '$password';"
    $statements += "ALTER USER 'gaby_app'@'$hostName' IDENTIFIED BY '$password';"
    $statements += "GRANT ALL PRIVILEGES ON gaby_dev.* TO 'gaby_app'@'$hostName';"
    $statements += "GRANT ALL PRIVILEGES ON gaby_test.* TO 'gaby_app'@'$hostName';"
}

# Fichier SQL temporaire (il contient le mot de passe genere) : efface dans tous les cas.
$sqlFile = Join-Path ([IO.Path]::GetTempPath()) ('gaby-' + [Guid]::NewGuid().ToString('N') + '.sql')
try {
    [IO.File]::WriteAllText($sqlFile, ($statements -join "`n"), (New-Object Text.UTF8Encoding($false)))
    $source = 'source ' + $sqlFile.Replace('\', '/')

    if ($RootDefaultsFile) {
        & $MysqlExe "--defaults-extra-file=$RootDefaultsFile" "--execute=$source"
    } else {
        Write-Host 'Saisissez le mot de passe ROOT de MySQL (rien ne s''affiche pendant la saisie).'
        & $MysqlExe --protocol=TCP --host=127.0.0.1 "--port=$Port" --user=root --password "--execute=$source"
    }
    if ($LASTEXITCODE -ne 0) { throw 'MySQL a refuse la preparation. Aucun fichier .env n''a ete modifie.' }
} finally {
    if (Test-Path -LiteralPath $sqlFile) { Remove-Item -LiteralPath $sqlFile -Force }
}

$utf8 = New-Object Text.UTF8Encoding($false)

function Set-EnvFile {
    param([string]$Path, [hashtable]$Values)

    if (Test-Path -LiteralPath $Path) {
        # Copie de secours : le nom commence par .env. et reste donc ignore par Git.
        Copy-Item -LiteralPath $Path -Destination ($Path + '.avant-' + (Get-Date -Format 'yyyyMMdd-HHmmss')) -Force
        $content = [IO.File]::ReadAllLines($Path, $utf8)
    } else {
        $content = [IO.File]::ReadAllLines($example, $utf8)
    }
    $lines = [Collections.Generic.List[string]]$content
    foreach ($name in $Values.Keys) {
        $found = $false
        for ($i = 0; $i -lt $lines.Count; $i++) {
            if ($lines[$i] -match "^\s*#?\s*$name=") {
                $lines[$i] = "$name=" + $Values[$name]
                $found = $true
                break
            }
        }
        if (-not $found) { $lines.Add("$name=" + $Values[$name]) }
    }
    [IO.File]::WriteAllLines($Path, $lines.ToArray(), $utf8)
}

$common = @{
    DB_CONNECTION = 'mysql'; DB_HOST = '127.0.0.1'; DB_PORT = "$Port"
    DB_USERNAME = 'gaby_app'; DB_PASSWORD = $password
}

$dev = $common.Clone(); $dev.DB_DATABASE = 'gaby_dev'
Set-EnvFile -Path $envFile -Values $dev

# La cle de l'application du .env sert aussi aux tests, si .env.testing n'en a pas.
$appKey = ([IO.File]::ReadAllLines($envFile, $utf8) | Where-Object { $_ -match '^APP_KEY=.+' } | Select-Object -First 1)
$test = $common.Clone(); $test.DB_DATABASE = 'gaby_test'; $test.APP_ENV = 'testing'
if ($appKey -and -not (Test-Path -LiteralPath $testingFile)) { $test.APP_KEY = $appKey.Substring(8) }
Set-EnvFile -Path $testingFile -Values $test

Write-Host ''
Write-Host 'Termine : bases gaby_dev et gaby_test, compte gaby_app, fichiers .env et .env.testing.' -ForegroundColor Green
if (-not $appKey) { Write-Host 'Il manque APP_KEY : lancez "php artisan key:generate" dans le dossier web.' }
