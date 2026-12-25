# Deploying on a VPS

From an empty server to a domain on HTTPS. This guide is for Ubuntu 22.04 or
24.04 (Debian 12 is close).

## 1. Before you start

- A VPS on Ubuntu 22.04 or newer, with SSH and sudo.
- A domain whose DNS points at the server's IP (`A record`). If it has not
  propagated yet, wait, or start with `--no-ssl` and add the certificate later.
- An email address (for Let's Encrypt).

Ports 80 and 443 open in the firewall or in the provider's panel (security group
/ firewall).

## 2. The short way: `install.sh`

Put the project on the server (scp or git clone), then:

```bash
sudo bash install.sh --domain shop.example.com --email me@example.com
```

In order, the script:

1. Installs `nginx`, `mysql-server`, `php8.3-fpm` and its extensions, `composer`,
   `certbot`, `cron`.
2. Creates a database called `topup`, a user of the same name, and a random
   password it prints at the end.
3. Puts the project in `/var/www/<domain>`, owned by `www-data`, with `storage`
   and `bootstrap/cache` at 775.
4. Runs `composer install --no-dev` if `vendor` is missing.
5. Writes a first `.env` with `APP_ENV=production`, `APP_URL`, the database
   details and `TRUSTED_PROXIES`.
6. Writes the nginx vhost rooted at `<project>/public`, blocking `app/`,
   `storage/` and `.env`.
7. Adds a per-minute cron for `schedule:run` and a queue worker under systemd
   named `topup-worker`.
8. Gets the Let's Encrypt certificate and redirects HTTP to HTTPS.

The options worth knowing:

| Option | Why |
| --- | --- |
| `--proxy cloudflare` | For a domain behind Cloudflare; writes Cloudflare's ranges into `TRUSTED_PROXIES` |
| `--proxy none` | When nothing sits in front of nginx (rare) |
| `--no-ssl` | When DNS has not propagated yet |
| `--path /var/www/x` | A different place for the project |
| `--dry-run` | Prints the commands without running them |

When it finishes, open `https://shop.example.com/install` and walk the seven
steps.

## 3. The manual way

```bash
# 1 packages
sudo apt update
sudo apt install -y nginx mysql-server php8.3-fpm php8.3-cli php8.3-mysql \
  php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-gd php8.3-bcmath \
  php8.3-intl php8.3-sqlite3 certbot python3-certbot-nginx unzip
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# 2 database
sudo mysql -e "CREATE DATABASE topup CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'topup'@'localhost' IDENTIFIED BY 'a-strong-password-here';"
sudo mysql -e "GRANT ALL ON topup.* TO 'topup'@'localhost'; FLUSH PRIVILEGES;"

# 3 project
sudo mkdir -p /var/www/shop.example.com
sudo cp -a . /var/www/shop.example.com/
cd /var/www/shop.example.com
sudo composer install --no-dev --optimize-autoloader
sudo chown -R www-data:www-data .
sudo chmod -R 775 storage bootstrap/cache

# 4 .env (the installer fills in the rest later)
sudo -u www-data cp .env.example .env
sudo -u www-data php -r '$p=".env";$l=file($p,FILE_IGNORE_NEW_LINES);
foreach(["APP_ENV"=>"production","APP_DEBUG"=>"false","TRUSTED_PROXIES"=>"127.0.0.1"] as $k=>$v){
  foreach($l as $i=>$x){ if(preg_match("/^\s*$k\s*=/",$x)){ $l[$i]="$k=$v"; $f=1; break; } }
  if(empty($f)) $l[]="$k=$v"; $f=0; }
file_put_contents($p,implode("\n",$l)."\n");'
sudo chown www-data:www-data .env && sudo chmod 600 .env
```

### nginx

`/etc/nginx/sites-available/shop.example.com`:

```nginx
server {
    listen 80;
    server_name shop.example.com;
    root /var/www/shop.example.com/public;
    index index.php;
    charset utf-8;
    client_max_body_size 20M;

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;
        include fastcgi_params;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known).* { deny all; }
    location ~ ^/(app|bootstrap|config|database|resources|routes|storage|tests|vendor|docs)/ { deny all; }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/shop.example.com /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d shop.example.com
```

### Cron

```bash
sudo crontab -e
# one line:
* * * * * cd /var/www/shop.example.com && php artisan schedule:run >> /dev/null 2>&1
```

### Queue worker

`/etc/systemd/system/topup-worker.service`:

```ini
[Unit]
Description=Topup store queue worker
After=network.target mysql.service

[Service]
User=www-data
Restart=always
RestartSec=5
WorkingDirectory=/var/www/shop.example.com
ExecStart=/usr/bin/php /var/www/shop.example.com/artisan queue:work --sleep=3 --tries=3 --timeout=60

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now topup-worker
```

## 4. `TRUSTED_PROXIES`, exactly

This value decides who is allowed to send `X-Forwarded-For` and
`X-Forwarded-Proto`. Get it wrong and either the logs and the rate limits lie, or
the password reset links point at the wrong domain.

| Situation | The right value |
| --- | --- |
| nginx on the same server (the usual case) | `127.0.0.1` |
| Behind Cloudflare | `127.0.0.1,` plus Cloudflare's ranges from <https://www.cloudflare.com/ips/> |
| A managed platform (Render / Railway / Fly) | the platform's proxy range, never `*` |
| No proxy at all | leave it empty |

Current Cloudflare ranges (IPv4):

```
173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,103.31.4.0/22,141.101.64.0/18,
108.162.192.0/18,190.93.240.0/20,188.114.96.0/20,197.234.240.0/22,198.41.128.0/17,
162.158.0.0/15,104.16.0.0/13,104.24.0.0/14,172.64.0.0/13,131.0.72.0/22
```

One rule: `*` is never right in production. Any visitor could then forge the
headers and skew the rate limits and the log.

## 5. The installer

Open `https://shop.example.com/install`. Seven steps:

1. Requirements, and each failing line carries the command that fixes it.
2. Database details; the test button returns the engine's own answer.
3. Writing `.env` with a generated `APP_KEY` (or keeping the one already there).
4. Migrations and the catalogue (262 products) with no shell command.
5. The admin account; the password you type is the one you sign in with.
6. Store name, currency, logo.
7. Done, and the installer locks itself.

Then:

```bash
curl -I https://shop.example.com/install   # 404
curl -I https://shop.example.com/healthz   # 200
```

## 6. Updating

```bash
cd /var/www/shop.example.com
sudo -u www-data git pull            # or upload the new files
sudo -u www-data composer install --no-dev --optimize-autoloader
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize:clear
sudo systemctl restart topup-worker
```

A backup:

```bash
mysqldump -u topup -p topup | gzip > /root/backup-$(date +%F).sql.gz
tar czf /root/storage-$(date +%F).tar.gz storage/app
```

## 7. Common problems

| What you see | Cause and fix |
| --- | --- |
| `500` after an upload | `storage/logs/laravel.log`. Usually permissions: `chmod -R 775 storage bootstrap/cache`, owner `www-data`. |
| `419 Page Expired` | `SESSION_SECURE_COOKIE=true` while the site is on http. Set it `false` until SSL works. |
| `/install` returns 404 before you installed anything | A `storage/app/installed.lock` from an earlier install. Delete it. |
| Images do not show | `php artisan storage:link`, then `chmod -R 775 storage/app/public`. |
| The queue is stuck | `systemctl status topup-worker` and `journalctl -u topup-worker -n 50`. |
| `502 Bad Gateway` | php-fpm is down or the socket path is wrong: `systemctl status php8.3-fpm`. |
