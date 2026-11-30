# Limite le MySQL de developpement a cet ordinateur.
#   1. my.ini : MySQL n'ecoute plus que sur 127.0.0.1 (une copie de secours est faite)
#   2. pare-feu : DESACTIVE (sans les supprimer) les regles "Port 3306" et "Port 33060"
#   3. redemarre le service ; en cas d'echec, my.ini est restaure
# A lancer dans PowerShell en tant qu'administrateur. Aucun mot de passe n'est demande.
param(
    [string]$IniPath = 'C:\ProgramData\MySQL\MySQL Server 8.4\my.ini',
    [string]$ServiceName = 'MySQL84',
    [switch]$IniOnly   # pour essayer la modification sur une copie, sans toucher au systeme
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $IniPath)) { throw "Fichier introuvable : $IniPath" }

if (-not $IniOnly) {
    $principal = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
    if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Lancez ce script en tant qu''administrateur.'
    }
}

# Latin-1 conserve chaque octet tel quel ; aucun BOM ajoute (MySQL ne l'accepte pas).
$encoding = [Text.Encoding]::GetEncoding(28591)
$text = [IO.File]::ReadAllText($IniPath, $encoding)
$newline = if ($text.Contains("`r`n")) { "`r`n" } else { "`n" }
$lines = [Collections.Generic.List[string]]($text -split "`r?`n")

# Retire les anciens reglages actifs d'adresse d'ecoute, puis les ajoute sous [mysqld].
for ($i = $lines.Count - 1; $i -ge 0; $i--) {
    if ($lines[$i] -match '^\s*(mysqlx[-_])?bind[-_]address\s*=') { $lines.RemoveAt($i) }
}
$section = -1
for ($i = 0; $i -lt $lines.Count; $i++) {
    if ($lines[$i] -match '^\s*\[mysqld\]\s*$') { $section = $i; break }
}
if ($section -lt 0) { throw 'Section [mysqld] introuvable : rien n''a ete modifie.' }
$lines.Insert($section + 1, 'bind-address=127.0.0.1')
$lines.Insert($section + 2, 'mysqlx-bind-address=127.0.0.1')

$backup = "$IniPath.avant-gaby-" + (Get-Date -Format 'yyyyMMdd-HHmmss')
Copy-Item -LiteralPath $IniPath -Destination $backup
[IO.File]::WriteAllText($IniPath, ($lines -join $newline), $encoding)
Write-Host "my.ini modifie. Copie de secours : $backup"

if ($IniOnly) { return }

foreach ($name in 'Port 3306', 'Port 33060') {
    $rules = Get-NetFirewallRule -DisplayName $name -ErrorAction SilentlyContinue
    if ($rules) {
        $rules | Disable-NetFirewallRule
        Write-Host "Regle de pare-feu desactivee : $name"
    } else {
        Write-Host "Regle de pare-feu absente : $name"
    }
}

try {
    Restart-Service -Name $ServiceName
    (Get-Service -Name $ServiceName).WaitForStatus('Running', [TimeSpan]::FromSeconds(60))
} catch {
    Write-Host 'Le service n''a pas redemarre : restauration de my.ini.' -ForegroundColor Red
    Copy-Item -LiteralPath $backup -Destination $IniPath -Force
    Start-Service -Name $ServiceName
    throw
}

Start-Sleep -Seconds 3
Write-Host ''
Write-Host 'Adresses d''ecoute actuelles :'
Get-NetTCPConnection -State Listen | Where-Object { $_.LocalPort -in 3306, 33060 } |
    ForEach-Object { Write-Host ("  {0}  port {1}" -f $_.LocalAddress, $_.LocalPort) }
Write-Host ''
Write-Host 'Termine. Seule l''adresse 127.0.0.1 doit apparaitre ci-dessus.' -ForegroundColor Green
