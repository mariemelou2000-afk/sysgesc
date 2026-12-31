#!/usr/bin/env bash
# Construit l'archive à envoyer sur l'hébergement (docs/exploitation) : build/production/sysgesc-prod-<version>.zip
#
#   bash bin/build-prod.sh
#
# Contenu, à extraire directement dans le dossier du site : le code VERSIONNÉ du commit courant, les dépendances PHP sans
# les outils de développement, l'interface compilée, un modèle de configuration. Ni Composer ni Node en ligne.
# Seul ce qui sert en ligne est pris (liste « utiles » ci-dessous) : un nouveau dossier n'est jamais livré par oubli.
# Jamais dans l'archive : .env.local et var/storage. L'extraire sur un site existant ne touche donc ni à sa configuration
# ni à ses fichiers.
#
# Variables facultatives : REF [HEAD] commit à livrer ; PHP [cherché] ; COMPOSER [composer] ; NPM [npm]
set -euo pipefail

racine="$(cd "$(dirname "$0")/.." && pwd)"
cd "$racine"
REF="${REF:-HEAD}"
COMPOSER="${COMPOSER:-composer}"
NPM="${NPM:-npm}"
sortie="$racine/build/production"
utiles=(
    .htaccess .env.production.exemple bin/console composer.json composer.lock config migrations public
    referentiels ':!referentiels/tests' ':!referentiels/README.md' ressources src templates translations
)

arreter() {
    echo "ARRÊT : $1" >&2
    exit 1
}

# Sous WAMP, le « php » du terminal est parfois plus ancien que celui du site.
convient() { "$1" -r 'exit(PHP_VERSION_ID >= 80300 && extension_loaded("zip") && extension_loaded("intl") ? 0 : 1);' > /dev/null 2>&1; }
if [ -z "${PHP:-}" ]; then
    for candidat in php /c/wamp64/bin/php/php8.3*/php.exe; do
        if convient "$candidat"; then PHP="$candidat"; break; fi
    done
fi
[ -n "${PHP:-}" ] && convient "$PHP" || arreter "il faut PHP 8.3 ou plus, avec zip et intl. Indiquez-le : PHP=/chemin/php bash bin/build-prod.sh"
PHP="$(command -v "$PHP")"
# Composer doit utiliser le même.
export PATH="$(dirname "$PHP"):$PATH"
export XDEBUG_MODE=off
command -v "$COMPOSER" > /dev/null || arreter "Composer est introuvable."
command -v "$NPM" > /dev/null || arreter "npm est introuvable."

commit="$(git rev-parse --short "$REF^{commit}")"
if [ -n "$(git status --porcelain)" ]; then
    echo "Attention : des fichiers modifiés ou nouveaux ne sont pas dans un commit. Ils ne seront PAS livrés (seul $REF l'est)." >&2
fi
version="$(date +%Y%m%d)-$commit"
archive="$sortie/sysgesc-prod-$version.zip"

# Hors du projet : rien ne peut venir par erreur du vendor/ ou du node_modules/ de ce poste.
etape="$(mktemp -d "${TMPDIR:-/tmp}/sysgesc-build.XXXXXX")"
trap 'rm -rf "$etape"' EXIT
source="$etape/source"
app="$etape/app"
mkdir -p "$source" "$app" "$sortie"

echo "1/5 Code du commit $commit"
# Fins de ligne Unix, même depuis Windows.
git -c core.autocrlf=false archive "$REF" | tar -x -C "$source"
git -c core.autocrlf=false archive "$REF" -- "${utiles[@]}" | tar -x -C "$app"

echo "2/5 Dépendances PHP et interface, en même temps (quelques minutes)"
(
    cd "$app"
    "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist --no-scripts
) > "$etape/composer.log" 2>&1 &
dependances=$!
(
    cd "$source"
    "$NPM" ci --include=dev --no-audit --no-fund --loglevel=error
    "$NPM" run build
) > "$etape/npm.log" 2>&1 &
interface=$!
echecs=0
wait "$dependances" || { echecs=1; echo "--- Composer" >&2; tail -40 "$etape/composer.log" >&2; }
wait "$interface" || { echecs=1; echo "--- npm" >&2; tail -40 "$etape/npm.log" >&2; }
[ "$echecs" = 0 ] || arreter "une des deux constructions a échoué (messages ci-dessus)."
cp -R "$source/public/." "$app/public/"

echo "3/5 Protections"
mkdir -p "$app/var"
# Le .htaccess de la racine suffit ; ceci protège encore si l'envoi oublie les fichiers cachés.
for dossier in bin config migrations referentiels ressources src templates translations var vendor; do
    echo 'Require all denied' > "$app/$dossier/.htaccess"
done
echo "$version" > "$app/VERSION"

echo "4/5 Contrôles"
for attendu in .htaccess public/.htaccess public/.user.ini public/index.php public/index.html public/sw.js public/assets \
    public/pwa/fr.webmanifest vendor/autoload.php referentiels/arrondissements.csv ressources/attestation/gabarit-provisoire.docx; do
    [ -e "$app/$attendu" ] || arreter "$attendu manque dans l'archive."
done
# L'application démarre en production, sans base ni outils de développement. Valeurs fictives.
(
    cd "$app"
    export APP_ENV=prod APP_DEBUG=0 APP_SECRET=controle APP_URL=https://controle.invalid MAILER_DSN=null://null \
        MAILER_FROM=controle@controle.invalid DATABASE_URL='mysql://controle:controle@localhost/controle?serverVersion=11.4.9-MariaDB'
    "$PHP" bin/console cache:warmup --no-interaction && "$PHP" bin/console lint:container --no-interaction
) > "$etape/controle.log" 2>&1 || { tail -40 "$etape/controle.log" >&2; arreter "l'application ne démarre pas en production."; }
find "$app/var" -mindepth 1 ! -name .htaccess -delete

[ -z "$(find "$app" -path "$app/vendor" -prune -o \( -name '.env*' ! -name .env.production.exemple -o -name '*.sql' -o -name '*.sql.gz' -o -name '*.log' \) -print)" ] \
    || arreter "un fichier de configuration, une base ou un journal est dans l'archive."
if grep -rlE --exclude-dir=vendor -e '-----BEGIN ([A-Z]+ )*PRIVATE KEY-----' "$app"; then
    arreter "une clé privée est dans l'archive."
fi
# Aucune valeur secrète de ce poste, ni entière, ni réduite au mot de passe d'une adresse. La valeur n'est jamais affichée.
for fichier in .env.local .env.test.local; do
    [ -f "$fichier" ] || continue
    while IFS='=' read -r cle valeur; do
        valeur="${valeur#[\"\']}"
        valeur="${valeur%[\"\']}"
        mot_de_passe="$(printf '%s' "$valeur" | sed -nE 's#^[a-z+]+://[^:@/]*:([^@]+)@.*#\1#p')"
        for secret in "$valeur" "$mot_de_passe"; do
            [ "${#secret}" -ge 8 ] || continue
            if grep -rqF --exclude-dir=vendor -f <(printf '%s\n' "$secret") "$app"; then
                arreter "la valeur de $cle ($fichier) est dans l'archive."
            fi
        done
    done < <(grep -E '^(APP_SECRET|DATABASE_URL|MAILER_DSN)=' "$fichier" | tr -d '\r')
done

echo "5/5 Archive"
rm -f "$archive"
# PHP plutôt que « zip », absent de Git Bash.
(
    cd "$app"
    "$PHP" -r '
        $zip = new ZipArchive();
        $zip->open($argv[1], ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || exit(1);
        $fichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(".", FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            $zip->addFile($fichier->getPathname(), str_replace("\\", "/", substr($fichier->getPathname(), 2))) || exit(1);
        }
        $nombre = $zip->numFiles;
        $zip->close() || exit(1);
        // Relue : une archive tronquée ne doit pas partir.
        $zip->open($argv[1], ZipArchive::CHECKCONS) === true && $zip->numFiles === $nombre || exit(1);
        printf("Archive prête : %d fichiers, %.1f Mo\n", $nombre, filesize($argv[1]) / 1048576);
    ' "$(command -v cygpath > /dev/null && cygpath -m "$archive" || echo "$archive")"
) || { rm -f "$archive"; arreter "l'archive n'a pas pu être écrite."; }

echo "$archive"
echo "Suite : docs/exploitation/1-installation.md (premier envoi) ou 2-mise-a-jour.md."
