#!/usr/bin/env bash
set -euo pipefail
umask 0002

deployment=/var/www/thera2026.com
if [[ ${SSH_ORIGINAL_COMMAND:-} =~ ^deploy\ ([0-9a-f]{40}-[0-9]+-[0-9]+)$ ]]; then
    release_id=${BASH_REMATCH[1]}
elif [[ -z ${SSH_ORIGINAL_COMMAND:-} && $# -eq 1 ]]; then
    release_id=$1
else
    echo 'Invalid deployment command.' >&2
    exit 1
fi
[[ $release_id =~ ^[0-9a-f]{40}-[0-9]+-[0-9]+$ ]]
release="$deployment/releases/$release_id"
[[ -r "$deployment/.env" ]] || { echo 'Production .env is missing or unreadable.' >&2; exit 1; }

exec 9>"$deployment/.deploy.lock"
flock -x 9

mkdir -p "$deployment/releases"
mkdir "$release"
tar -xzf - -C "$release"
cd "$release"
ln -s "$deployment/.env" .env

mkdir -p "$deployment/storage/app/"{private,public} "$deployment/storage/framework/"{cache/data,cache/locks,sessions,testing,views} "$deployment/storage/logs"
mv storage "$release/storage-skeleton"
ln -s "$deployment/storage" storage
ln -s "$deployment/storage/app/public" public/storage
chmod g+w bootstrap/cache

composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
(umask 0027; php artisan config:cache --no-interaction)
chmod 640 bootstrap/cache/config.php
php artisan migrate --force --no-interaction

next_public="$deployment/.public-$release_id"
ln -s "$release/public" "$next_public"
previous_public=
if [[ -L "$deployment/public" ]]; then
    previous_public=$(readlink "$deployment/public")
else
    rmdir "$deployment/public"
fi

mv -Tf "$next_public" "$deployment/public"

if ! curl --fail --silent --show-error --max-time 15 --resolve thera2026.com:443:127.0.0.1 https://thera2026.com/up >/dev/null; then
    if [[ -n "$previous_public" ]]; then
        ln -s "$previous_public" "$next_public"
        mv -Tf "$next_public" "$deployment/public"
    else
        unlink "$deployment/public"
        mkdir "$deployment/public"
    fi
    exit 1
fi

php artisan queue:restart --no-interaction
