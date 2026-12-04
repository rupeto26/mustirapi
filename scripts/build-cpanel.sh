#!/usr/bin/env bash
set -euo pipefail
project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$project_root"
release="${MUSTIRAPI_RELEASE:-1.1.0-mvp}"
mkdir -p "$project_root/.runtime"
stage="$(mktemp -d "$project_root/.runtime/package.XXXXXX")"
trap 'rm -rf "$stage"' EXIT
npm ci
npm run build
mkdir -p "$stage/mustirapi" "$stage/public_html" "$project_root/dist"
for path in app bootstrap config database resources routes artisan composer.json composer.lock package.json package-lock.json vite.config.js .env.example; do
    cp -a "$path" "$stage/mustirapi/"
done
rm -f "$stage/mustirapi/database/database.sqlite"
find "$stage/mustirapi/bootstrap/cache" -type f ! -name '.gitignore' -delete
mkdir -p "$stage/mustirapi/storage/app/private" "$stage/mustirapi/storage/framework/cache/data" "$stage/mustirapi/storage/framework/sessions" "$stage/mustirapi/storage/framework/views" "$stage/mustirapi/storage/logs"
cp -a public/build public/favicon.png public/robots.txt public/.htaccess "$stage/public_html/"
cp deploy/index.php "$stage/public_html/index.php"
cp -a docs deploy "$stage/mustirapi/"
mkdir -p "$stage/mustirapi/scripts"
cp scripts/verify-backup.php "$stage/mustirapi/scripts/"
cp README.md "$stage/README.md"
# Install production dependencies in staging; never alter the development vendor directory.
composer install --working-dir="$stage/mustirapi" --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts
find "$stage/mustirapi/bootstrap/cache" -type f ! -name '.gitignore' -delete
if [[ -e "$stage/public_html/hot" || -e "$stage/mustirapi/.env" ]]; then echo 'Unexpected development state in staging.' >&2; exit 1; fi
printf '%s\n' "$release" > "$stage/RELEASE"
python3 - "$stage" "$project_root/dist/mustirapi-$release-cpanel.zip" <<'PY'
import sys,pathlib,zipfile
root=pathlib.Path(sys.argv[1])
with zipfile.ZipFile(sys.argv[2],'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(root.rglob('*')):
        if p.is_file(): z.write(p,p.relative_to(root))
        elif p.is_dir() and not any(p.iterdir()): z.write(p,p.relative_to(root))
PY
sha256sum "dist/mustirapi-$release-cpanel.zip" > "dist/mustirapi-$release-cpanel.zip.sha256"
echo "Paket: dist/mustirapi-$release-cpanel.zip"
