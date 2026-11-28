#!/usr/bin/env bash
# Builds an upload-ready package for Namecheap shared hosting (cPanel).
#
# Output (in ./dist):
#   ojo-app.zip          -> extract into  /home/<cpanel-user>/ojo
#   ojo-public_html.zip  -> extract into  /home/<cpanel-user>/public_html
#   database.sql         -> import via cPanel > phpMyAdmin (optional, first deploy)
#
# Usage: bash scripts/build-deploy.sh [--with-db]
#        STAGE_ONLY=1 bash scripts/build-deploy.sh   (CI: leaves dist/stage/{app,public_html}, no zips)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DIST="$ROOT/dist"
STAGE="$DIST/stage"
# Path of the app folder relative to the web root (where index.php lives), e.g.
#   "../ojo"        app next to public_html (outside the web root)
#   "mainwebsite"   app in a subfolder of the web root (protected by .htaccess)
APP_PATH="${APP_PATH:-../ojo}"

rm -rf "$DIST"
mkdir -p "$STAGE/app" "$STAGE/public_html"

echo "==> Building front-end assets"
(cd "$ROOT" && npm ci && npm run build)

echo "==> Copying application files"
rsync -a "$ROOT/" "$STAGE/app/" \
  --exclude='.git' --exclude='node_modules' --exclude='vendor' --exclude='dist' \
  --exclude='scripts' --exclude='tests' --exclude='.env' --exclude='.env.*' \
  --exclude='.idea' --exclude='.vscode' --exclude='.DS_Store' \
  --exclude='public/hot' --exclude='public/storage' \
  --exclude='storage/logs/*.log' --exclude='storage/framework/cache/data/*' \
  --exclude='storage/framework/sessions/*' --exclude='storage/framework/views/*' \
  --exclude='bootstrap/cache/*.php'
cp "$ROOT/.env.example" "$STAGE/app/.env.example"

echo "==> Installing production composer dependencies"
(cd "$STAGE/app" && composer install --no-dev --optimize-autoloader --no-interaction --no-scripts)
(cd "$STAGE/app" && php artisan package:discover --ansi >/dev/null)
rm -f "$STAGE/app/bootstrap/cache/"{config,routes-*,events}.php

echo "==> Preparing public_html"
cp -R "$STAGE/app/public/." "$STAGE/public_html/"
rm -rf "$STAGE/app/public"/*   # keep the app's public/ dir but empty; web root is public_html

cat > "$STAGE/public_html/index.php" <<PHP
<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

\$base = __DIR__.'/${APP_PATH}';

if (file_exists(\$maintenance = \$base.'/storage/framework/maintenance.php')) {
    require \$maintenance;
}

require \$base.'/vendor/autoload.php';

/** @var Application \$app */
\$app = require_once \$base.'/bootstrap/app.php';
\$app->usePublicPath(__DIR__);

\$app->handleRequest(Request::capture());
PHP

# Block all web access to the app folder (matters when it sits inside the web root)
cat > "$STAGE/app/.htaccess" <<'HTACCESS'
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order deny,allow
    Deny from all
</IfModule>
HTACCESS

# Force HTTPS + standard Laravel rewrites
cat > "$STAGE/public_html/.htaccess" <<'HTACCESS'
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Redirect to HTTPS
    RewriteCond %{HTTPS} !=on
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

    # Block dotfiles (.env, .git, FTP deploy state files) except .well-known
    RewriteRule (^|/)\.(?!well-known/) - [F,L]

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
HTACCESS

# One-time helper: creates public_html/storage symlink (no SSH needed). Delete after use.
cat > "$STAGE/public_html/link-storage.php" <<PHP
<?php
\$target = realpath(__DIR__.'/${APP_PATH}/storage/app/public');
\$link = __DIR__.'/storage';
if (is_link(\$link) || file_exists(\$link)) { exit('storage already exists'); }
echo symlink(\$target, \$link) ? "Linked storage -> \$target. DELETE THIS FILE NOW." : 'symlink() failed';
PHP

if [[ -n "${STAGE_ONLY:-}" ]]; then
  echo "==> Staged in $STAGE"
  exit 0
fi

echo "==> Zipping"
(cd "$STAGE/app" && zip -qr "$DIST/ojo-app.zip" . )
(cd "$STAGE/public_html" && zip -qr "$DIST/ojo-public_html.zip" . )

if [[ "${1:-}" == "--with-db" ]]; then
  echo "==> Dumping local database"
  set -a; source "$ROOT/.env"; set +a
  MYSQL_PWD="$DB_PASSWORD" mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
    --no-tablespaces --single-transaction --set-gtid-purged=OFF "$DB_DATABASE" > "$DIST/database.sql"
  # Strip statements shared hosting rejects (need SUPER privilege)
  sed -i.bak -E '/SQL_LOG_BIN/d; /GTID_PURGED/d' "$DIST/database.sql" && rm -f "$DIST/database.sql.bak"
fi

rm -rf "$STAGE"
echo "==> Done:"
ls -lh "$DIST"
