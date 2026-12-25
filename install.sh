#!/usr/bin/env bash
#
# Install the store on an empty VPS (Ubuntu 22.04 or 24.04, or Debian 12).
#
# What it does:
#   - nginx + php-fpm + MySQL + composer + certbot
#   - creates the database and the user
#   - puts the project in /var/www/<domain> and sets the permissions
#   - an nginx vhost with HTTPS and a health check
#   - cron for the scheduler, and a queue worker under systemd
#   - a Let's Encrypt certificate
#   - writes .env with the basics and leaves the rest to the installer
#
# Usage:
#   sudo bash install.sh --domain shop.example.com --email me@example.com
#
# Options:
#   --domain NAME        the domain (DNS must already point at the server)
#   --email MAIL         Let's Encrypt email
#   --path DIR           where the project goes (default /var/www/<domain>)
#   --db-name NAME       database name (default topup)
#   --db-user USER       database user (default topup)
#   --db-pass PASS       database password (default: generated and printed at the end)
#   --proxy MODE         local (default) | cloudflare | none
#   --php VERSION        8.3 (default), 8.2 or 8.4
#   --no-ssl             skip the certificate (DNS has not propagated yet)
#   --dry-run            print the commands without running them
#
# Note: this script has not been run on a real server; it passed bash -n and
# ran in --dry-run mode. See docs/DEPLOY-VPS.md.

set -euo pipefail

DOMAIN=""
EMAIL=""
APP_PATH=""
DB_NAME="topup"
DB_USER="topup"
DB_PASS=""
PROXY="local"
PHP_VERSION="8.3"
SSL=1
DRY_RUN=0

log()  { printf '\033[1;32m==>\033[0m %s\n' "$*"; }
warn() { printf '\033[1;33m[!]\033[0m %s\n' "$*"; }
die()  { printf '\033[1;31m[x]\033[0m %s\n' "$*" >&2; exit 1; }

run() {
    if [ "$DRY_RUN" = "1" ]; then
        printf '    %s\n' "$*"
    else
        eval "$@"
    fi
}

while [ $# -gt 0 ]; do
    case "$1" in
        --domain)   DOMAIN="${2:-}"; shift 2 ;;
        --email)    EMAIL="${2:-}"; shift 2 ;;
        --path)     APP_PATH="${2:-}"; shift 2 ;;
        --db-name)  DB_NAME="${2:-}"; shift 2 ;;
        --db-user)  DB_USER="${2:-}"; shift 2 ;;
        --db-pass)  DB_PASS="${2:-}"; shift 2 ;;
        --proxy)    PROXY="${2:-}"; shift 2 ;;
        --php)      PHP_VERSION="${2:-}"; shift 2 ;;
        --no-ssl)   SSL=0; shift ;;
        --dry-run)  DRY_RUN=1; shift ;;
        -h|--help)  sed -n '2,40p' "$0"; exit 0 ;;
        *) die "unknown option: $1" ;;
    esac
done

[ -n "$DOMAIN" ] || die "--domain is required. Example: sudo bash install.sh --domain shop.example.com --email me@example.com"

case "$PROXY" in
    local|cloudflare|none) ;;
    *) die "--proxy must be local, cloudflare or none" ;;
esac

if [ "$DRY_RUN" != "1" ]; then
    [ "$(id -u)" = "0" ] || die "run the script with sudo."
fi

[ -n "$APP_PATH" ] || APP_PATH="/var/www/$DOMAIN"
SRC_DIR="$(cd "$(dirname "$0")" && pwd)"

log "Domain: $DOMAIN"
log "Project: $APP_PATH"
log "PHP: $PHP_VERSION, database: $DB_NAME"

# ---------------------------------------------------------------------------
# 1. Packages
# ---------------------------------------------------------------------------
log "Installing packages"
run "export DEBIAN_FRONTEND=noninteractive"
run "apt-get update -qq"
run "apt-get install -y -qq nginx mysql-server unzip git cron certbot python3-certbot-nginx \
    php${PHP_VERSION}-fpm php${PHP_VERSION}-cli php${PHP_VERSION}-mysql php${PHP_VERSION}-mbstring \
    php${PHP_VERSION}-xml php${PHP_VERSION}-curl php${PHP_VERSION}-zip php${PHP_VERSION}-gd \
    php${PHP_VERSION}-bcmath php${PHP_VERSION}-intl php${PHP_VERSION}-sqlite3"

if ! command -v composer >/dev/null 2>&1 && [ "$DRY_RUN" != "1" ]; then
    log "Installing composer"
    curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
    php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer --quiet
    rm -f /tmp/composer-setup.php
fi

# ---------------------------------------------------------------------------
# 2. Database
# ---------------------------------------------------------------------------
if [ -z "$DB_PASS" ]; then
    DB_PASS="$(head -c 32 /dev/urandom | base64 | tr -d '/+=' | head -c 24)"
fi

log "Preparing database $DB_NAME and user $DB_USER"
run "mysql -e \"CREATE DATABASE IF NOT EXISTS \\\`$DB_NAME\\\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\""
run "mysql -e \"CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';\""
run "mysql -e \"GRANT ALL PRIVILEGES ON \\\`$DB_NAME\\\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;\""

# ---------------------------------------------------------------------------
# 3. Project
# ---------------------------------------------------------------------------
log "Moving the project"
run "mkdir -p '$APP_PATH'"
run "cp -a '$SRC_DIR/.' '$APP_PATH/'"
run "rm -rf '$APP_PATH/.git' '$APP_PATH/node_modules'"
run "chown -R www-data:www-data '$APP_PATH'"
run "find '$APP_PATH' -type d -exec chmod 775 {} +"
run "find '$APP_PATH' -type f -exec chmod 664 {} +"
run "chmod -R 775 '$APP_PATH/storage' '$APP_PATH/bootstrap/cache'"

if [ ! -d "$APP_PATH/vendor" ] && [ "$DRY_RUN" != "1" ]; then
    log "Installing PHP dependencies (composer)"
    (cd "$APP_PATH" && sudo -u www-data composer install --no-dev --no-interaction --no-progress --optimize-autoloader)
fi

# ---------------------------------------------------------------------------
# 4. .env
# ---------------------------------------------------------------------------
TRUSTED="127.0.0.1"

if [ "$PROXY" = "cloudflare" ]; then
    TRUSTED="127.0.0.1,173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22"
elif [ "$PROXY" = "none" ]; then
    TRUSTED=""
fi

if [ ! -f "$APP_PATH/.env" ]; then
    log "Writing the first .env (the installer completes it)"
    run "cp '$APP_PATH/.env.example' '$APP_PATH/.env'"
fi

if [ "$DRY_RUN" != "1" ]; then
    php -r '
        $path = $argv[1];
        $set = [
            "APP_ENV" => "production",
            "APP_DEBUG" => "false",
            "APP_URL" => $argv[2],
            "TRUSTED_PROXIES" => $argv[3],
            "SESSION_SECURE_COOKIE" => $argv[4],
            "DB_CONNECTION" => "mysql",
            "DB_HOST" => "127.0.0.1",
            "DB_PORT" => "3306",
            "DB_DATABASE" => $argv[5],
            "DB_USERNAME" => $argv[6],
            "DB_PASSWORD" => $argv[7],
            "QUEUE_CONNECTION" => "database",
            "CACHE_STORE" => "file",
            "SESSION_DRIVER" => "file",
            "FILESYSTEM_DISK" => "public",
        ];
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        foreach ($set as $key => $value) {
            $done = false;
            foreach ($lines as $i => $line) {
                if (preg_match("/^\s*".$key."\s*=/", $line)) { $lines[$i] = $key."=".$value; $done = true; break; }
            }
            if (! $done) { $lines[] = $key."=".$value; }
        }
        file_put_contents($path, implode("\n", $lines)."\n");
        chmod($path, 0600);
    ' "$APP_PATH/.env" "https://$DOMAIN" "$TRUSTED" "$([ "$SSL" = "1" ] && echo true || echo false)" "$DB_NAME" "$DB_USER" "$DB_PASS"
    chown www-data:www-data "$APP_PATH/.env"
fi

# ---------------------------------------------------------------------------
# 5. nginx
# ---------------------------------------------------------------------------
log "Writing the nginx vhost"
SOCK="/run/php/php${PHP_VERSION}-fpm.sock"

if [ "$DRY_RUN" = "1" ]; then
    echo "    /etc/nginx/sites-available/$DOMAIN (root $APP_PATH/public, fastcgi $SOCK)"
else
    cat > "/etc/nginx/sites-available/$DOMAIN" <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN;
    root $APP_PATH/public;

    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    # The server that terminates the site: nginx unwraps TLS and the app reads
    # the signal from the headers; TRUSTED_PROXIES in .env is what allows that.
    add_header X-Frame-Options "DENY" always;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    location ~ \.php\$ {
        fastcgi_pass unix:$SOCK;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param HTTP_X_FORWARDED_PROTO \$scheme;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 120;
    }

    # internal project files are never served to a browser
    location ~ /\.(?!well-known).* { deny all; }
    location ~ ^/(app|bootstrap|config|database|resources|routes|storage|tests|vendor|docs)/ { deny all; }

    location ~* \.(jpg|jpeg|png|webp|svg|gif|ico|css|js|woff2?)\$ {
        expires 30d;
        access_log off;
    }
}
NGINX
    ln -sf "/etc/nginx/sites-available/$DOMAIN" "/etc/nginx/sites-enabled/$DOMAIN"
    rm -f /etc/nginx/sites-enabled/default
    nginx -t
    systemctl reload nginx
fi

# ---------------------------------------------------------------------------
# 6. Cron and the queue
# ---------------------------------------------------------------------------
log "Setting up cron (schedule:run every minute)"
CRON_LINE="* * * * * cd $APP_PATH && php artisan schedule:run >> /dev/null 2>&1"
if [ "$DRY_RUN" = "1" ]; then
    echo "    $CRON_LINE"
else
    ( crontab -l 2>/dev/null | grep -vF "$APP_PATH && php artisan schedule:run" ; echo "$CRON_LINE" ) | crontab -
fi

log "Setting up the queue worker under systemd"
if [ "$DRY_RUN" = "1" ]; then
    echo "    /etc/systemd/system/topup-worker.service"
else
    cat > /etc/systemd/system/topup-worker.service <<UNIT
[Unit]
Description=Topup store queue worker
After=network.target mysql.service

[Service]
User=www-data
Group=www-data
Restart=always
RestartSec=5
WorkingDirectory=$APP_PATH
ExecStart=/usr/bin/php $APP_PATH/artisan queue:work --sleep=3 --tries=3 --timeout=60
StandardOutput=append:/var/log/topup-worker.log
StandardError=append:/var/log/topup-worker.log

[Install]
WantedBy=multi-user.target
UNIT
    systemctl daemon-reload
    systemctl enable --now topup-worker
fi

# ---------------------------------------------------------------------------
# 7. SSL
# ---------------------------------------------------------------------------
if [ "$SSL" = "1" ]; then
    log "Fetching the SSL certificate"
    if [ -n "$EMAIL" ]; then
        run "certbot --nginx -d '$DOMAIN' --non-interactive --agree-tos -m '$EMAIL' --redirect"
    else
        warn "no --email, the certificate will need interaction: certbot --nginx -d $DOMAIN"
        run "certbot --nginx -d '$DOMAIN'"
    fi
else
    warn "no SSL. Once DNS resolves: certbot --nginx -d $DOMAIN"
fi

# ---------------------------------------------------------------------------
# 8. Summary
# ---------------------------------------------------------------------------
SCHEME="http"
[ "$SSL" = "1" ] && SCHEME="https"

cat <<DONE

Done. Open:

    $SCHEME://$DOMAIN/install

The installer asks for the database details. Enter them as:

    Type:       MySQL
    Host:       127.0.0.1
    Port:       3306
    Database:   $DB_NAME
    User:       $DB_USER
    Password:   $DB_PASS

When you finish, the installer locks itself. To confirm:

    curl -I $SCHEME://$DOMAIN/install        # expect 404
    curl -I $SCHEME://$DOMAIN/healthz        # expect 200
    systemctl status topup-worker            # expect active

TRUSTED_PROXIES in .env = "${TRUSTED:-empty}"
(if you add Cloudflare later, change it to Cloudflare's ranges from cloudflare.com/ips)

DONE
