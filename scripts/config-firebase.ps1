# Reporte la configuration de l'application WEB Firebase dans web\.env (developpement).
#   - lit le bloc firebaseConfig copie depuis la console Firebase (presse-papiers)
#   - verifie qu'il appartient au projet FIREBASE_PROJECT_ID de web\.env
#   - n'ecrit que les lignes VITE_FIREBASE_* et n'affiche aucune valeur
# Une cle privee de compte de service est refusee.
param(
    [string]$WebDir = (Join-Path (Split-Path -Parent $PSScriptRoot) 'web'),
    [string]$ConfigFile = ''   # pour les essais automatiques uniquement
)

$ErrorActionPreference = 'Stop'

$envFile = Join-Path $WebDir '.env'
if (-not (Test-Path -LiteralPath $envFile)) { throw "Fichier introuvable : $envFile" }
$utf8 = New-Object Text.UTF8Encoding($false)
$content = [IO.File]::ReadAllText($envFile, $utf8)

$expected = [regex]::Match($content, '(?m)^FIREBASE_PROJECT_ID=([a-z0-9-]+)[ \t]*(?=\r?$)').Groups[1].Value
if (-not $expected) { throw 'FIREBASE_PROJECT_ID est vide dans web\.env.' }

if ($ConfigFile) {
    $text = [IO.File]::ReadAllText($ConfigFile, $utf8)
} else {
    Write-Host "Projet attendu : $expected"
    Write-Host 'Dans la console Firebase : Parametres du projet > Vos applications > application Web.'
    Write-Host 'Copiez le bloc "const firebaseConfig = { ... };" (selection puis Ctrl+C).'
    [void](Read-Host 'Revenez ici, puis appuyez sur Entree')
    $text = Get-Clipboard -Raw
}

if (-not $text) { throw 'Rien a lire : copiez d''abord le bloc firebaseConfig.' }
if ($text -match 'PRIVATE KEY|private_key|service_account') {
    throw 'Ceci est une cle PRIVEE de compte de service, pas la configuration web. Rien n''a ete ecrit. Ne la collez nulle part.'
}

$names = [ordered]@{
    apiKey            = 'VITE_FIREBASE_API_KEY'
    authDomain        = 'VITE_FIREBASE_AUTH_DOMAIN'
    projectId         = 'VITE_FIREBASE_PROJECT_ID'
    storageBucket     = 'VITE_FIREBASE_STORAGE_BUCKET'
    messagingSenderId = 'VITE_FIREBASE_MESSAGING_SENDER_ID'
    appId             = 'VITE_FIREBASE_APP_ID'
}
$required = 'apiKey', 'authDomain', 'projectId', 'appId'

$config = @{}
foreach ($key in $names.Keys) {
    $found = [regex]::Matches($text, "(?<![A-Za-z0-9_])[`"']?$key[`"']?\s*:\s*[`"']([^`"'\r\n]*)[`"']")
    if ($found.Count -gt 1) { throw "Plusieurs valeurs pour $key : copiez un seul bloc. Rien n'a ete ecrit." }
    $value = ''
    if ($found.Count -eq 1) { $value = $found[0].Groups[1].Value }
    if (-not $value -and $required -contains $key) {
        throw "Valeur absente : $key. Copiez tout le bloc firebaseConfig. Rien n'a ete ecrit."
    }
    # Liste fermee de caracteres : aucune valeur ne peut ajouter une ligne ou une variable au .env.
    if ($value -and $value -cnotmatch '\A[A-Za-z0-9._:-]+\z') { throw "Caractere inattendu dans $key. Rien n'a ete ecrit." }
    $config[$key] = $value
}

if ($config.projectId -cne $expected) {
    throw "Ce bloc est celui d'un autre projet que '$expected'. Rien n'a ete ecrit."
}

# Toutes les lignes sont preparees avant la moindre ecriture.
$newline = "`n"
if ($content.Contains("`r`n")) { $newline = "`r`n" }
foreach ($key in $names.Keys) {
    $name = $names[$key]
    $line = "$name=" + $config[$key]
    $pattern = "(?m)^$name=[^\r\n]*"
    $count = [regex]::Matches($content, $pattern).Count
    if ($count -gt 1) { throw "La ligne $name est en double dans web\.env. Rien n'a ete ecrit." }
    if ($count -eq 1) {
        $content = [regex]::Replace($content, $pattern, $line)
    } else {
        $content = $content.TrimEnd("`r", "`n") + $newline + $line + $newline
    }
}

# Copie de secours : le nom commence par .env. et reste donc ignore par Git.
Copy-Item -LiteralPath $envFile -Destination ($envFile + '.avant-' + (Get-Date -Format 'yyyyMMdd-HHmmss')) -Force
[IO.File]::WriteAllText($envFile, $content, $utf8)

Write-Host ''
Write-Host 'Termine : configuration web Firebase enregistree dans web\.env.' -ForegroundColor Green
foreach ($key in $names.Keys) {
    $state = 'renseigne'
    if (-not $config[$key]) { $state = 'absent du bloc, laisse vide' }
    Write-Host "  $($names[$key]) : $state"
}
if ($text -match 'measurementId') {
    Write-Host 'Note : le bloc contient measurementId, signe que Google Analytics est lie. Il n''est pas utilise.'
}
