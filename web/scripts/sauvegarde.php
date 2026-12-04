<?php

use Illuminate\Contracts\Console\Kernel;

/*
 * Sauvegarde chiffrée de la boutique : la base et storage/app/public (photos, vidéos, bannières).
 *
 *   php scripts/sauvegarde.php --mdp=/chemin/du/fichier-mot-de-passe [--dossier=…] [--garder=14] [--dump=mariadb-dump]
 *   php scripts/sauvegarde.php dechiffrer FICHIER.gaby --mdp=/chemin/du/fichier-mot-de-passe
 *
 * Le mot de passe n'est jamais sur la ligne de commande : il est lu dans un fichier (droits 600).
 * Sans lui, une sauvegarde est illisible, aussi pour vous : gardez-le dans un gestionnaire de mots de passe.
 * Format : "GABYSV1\n", sel (16 o), en-tête secretstream (24 o), puis blocs [longueur 4 o][bloc chiffré].
 * Le dernier bloc porte la marque de fin : un fichier coupé est refusé au déchiffrement.
 */

const MAGIC = "GABYSV1\n";
const CHUNK = 1048576;

$args = array_slice($argv, 1);
$opt = fn (string $name, ?string $default = null) => array_values(array_filter(array_map(
    fn ($a) => str_starts_with($a, "--$name=") ? substr($a, strlen($name) + 3) : null, $args)))[0] ?? $default;
$fail = function (string $message): never {
    fwrite(STDERR, '['.date('Y-m-d H:i').'] Sauvegarde : ÉCHEC — '.$message.PHP_EOL);
    exit(1);
};

$passFile = $opt('mdp') ?? $fail('indiquez --mdp=fichier contenant le mot de passe.');
$pass = is_readable($passFile) ? rtrim((string) file_get_contents($passFile), "\r\n") : $fail("fichier du mot de passe illisible : $passFile");
if (mb_strlen($pass) < 12) {
    $fail('mot de passe trop court (12 caractères au moins).');
}

function deriveKey(string $pass, string $salt): string
{
    return sodium_crypto_pwhash(SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES, $pass, $salt,
        SODIUM_CRYPTO_PWHASH_OPSLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_MEMLIMIT_INTERACTIVE, SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
}

if (($args[0] ?? '') === 'dechiffrer') {
    $in = $args[1] ?? $fail('indiquez le fichier .gaby à déchiffrer.');
    $out = preg_replace('/\.gaby$/', '', $in).'.tar.gz';
    $src = (is_file($in) ? fopen($in, 'rb') : false) ?: $fail("lecture impossible : $in");
    if (fread($src, strlen(MAGIC)) !== MAGIC) {
        $fail("ce n'est pas une sauvegarde de la boutique : $in");
    }
    $key = deriveKey($pass, fread($src, SODIUM_CRYPTO_PWHASH_SALTBYTES));
    $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
    $dst = fopen("$out.part", 'wb');
    $ended = false;
    while (! $ended && ($len = fread($src, 4)) !== '' && $len !== false) {
        $piece = sodium_crypto_secretstream_xchacha20poly1305_pull($state, fread($src, unpack('N', $len)[1]));
        if ($piece === false) {
            fclose($dst);
            unlink("$out.part");
            $fail('mauvais mot de passe, ou fichier abîmé.');
        }
        fwrite($dst, $piece[0]);
        $ended = $piece[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
    }
    fclose($dst);
    if (! $ended) {
        unlink("$out.part");
        $fail('fichier incomplet (coupé pendant la copie ?).');
    }
    rename("$out.part", $out);
    echo "Déchiffré : $out (contient base.sql et le dossier public/)".PHP_EOL;
    exit(0);
}

// La configuration de la base vient de Laravel (.env), sans la recopier ailleurs.
$root = dirname(__DIR__);
require "$root/vendor/autoload.php";
$app = require "$root/bootstrap/app.php";
$app->make(Kernel::class)->bootstrap();
$db = config('database.connections.'.config('database.default'));
if (! in_array($db['driver'] ?? '', ['mysql', 'mariadb'], true)) {
    $fail('seules MySQL et MariaDB sont prises en charge.');
}

$dir = $opt('dossier', storage_path('app/sauvegardes'));
$keep = max(1, (int) $opt('garder', '14'));
$dump = $opt('dump') ?? (trim((string) shell_exec('command -v mariadb-dump')) ?: 'mysqldump');
is_dir($dir) || mkdir($dir, 0700, true) || $fail("dossier impossible à créer : $dir");
$stamp = now('Africa/Douala')->format('Y-m-d-Hi');
$work = "$dir/.en-cours-$stamp";
mkdir($work, 0700) || $fail("dossier de travail impossible : $work");
// Aussi après un échec ($fail appelle exit, qui saute les « finally ») : aucune copie en clair ne reste.
register_shutdown_function(function () use ($work) {
    foreach (['base.sql', 'client.cnf', 'archive.tar.gz'] as $f) {
        @unlink("$work/$f");
    }
    chdir(dirname($work)); // Windows refuse de supprimer le dossier courant
    @rmdir($work);
});

// Identifiants dans un fichier temporaire (600) : jamais visibles dans la liste des processus.
$quote = fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v).'"';
file_put_contents("$work/client.cnf", "[client]\nhost={$quote($db['host'])}\nport={$quote($db['port'])}\nuser={$quote($db['username'])}\npassword={$quote($db['password'])}\n");
chmod("$work/client.cnf", 0600);
$cmd = escapeshellarg($dump).' --defaults-extra-file='.escapeshellarg("$work/client.cnf")
    .' --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 '
    .escapeshellarg($db['database']).' --result-file='.escapeshellarg("$work/base.sql").' 2>&1';
exec($cmd, $output, $code);
@unlink("$work/client.cnf");
if ($code !== 0 || ! filesize("$work/base.sql")) {
    $fail('export de la base : '.implode(' ', array_slice($output, 0, 3)));
}

// Nom d'archive relatif : un « C: » dans le chemin ferait croire à tar qu'il s'agit d'un serveur distant.
chdir($work);
exec('tar -czf archive.tar.gz base.sql -C '.escapeshellarg(storage_path('app')).' public 2>&1', $output, $code);
$code === 0 || $fail('archive : '.implode(' ', array_slice($output, -3)));

$target = "$dir/gaby-$stamp.gaby";
$salt = random_bytes(SODIUM_CRYPTO_PWHASH_SALTBYTES);
[$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push(deriveKey($pass, $salt));
$src = fopen("$work/archive.tar.gz", 'rb');
$dst = fopen("$target.part", 'wb');
fwrite($dst, MAGIC.$salt.$header);
$size = filesize("$work/archive.tar.gz");
$read = 0;
do {
    $piece = (string) fread($src, CHUNK);
    $read += strlen($piece);
    $tag = $read >= $size ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
    $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $piece, '', $tag);
    fwrite($dst, pack('N', strlen($cipher)).$cipher);
} while ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
fclose($src);
fclose($dst);
rename("$target.part", $target);
chmod($target, 0600);

// Ne garde que les plus récentes (le nom porte la date : l'ordre alphabétique est chronologique).
$all = glob("$dir/gaby-*.gaby");
sort($all);
foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
    unlink($old);
}
echo '['.date('Y-m-d H:i').'] Sauvegarde : '.basename($target).' ('.round(filesize($target) / 1048576, 1).' Mo), '.min(count($all), $keep).' gardée(s).'.PHP_EOL;
