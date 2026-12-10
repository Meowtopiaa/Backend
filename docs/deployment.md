# Deploy Meowtopia Backend ke VPS

Server: Ubuntu, Docker + Docker Compose, Nginx di host sebagai reverse proxy ke port localhost.
Server hanya bisa diakses lewat VPN, jadi deploy dijalankan oleh **GitHub self-hosted runner** di VPS
(runner hanya butuh koneksi keluar ke github.com, tidak perlu port masuk).

| Environment | Branch / pemicu | Direktori di server | Port lokal | Domain |
|---|---|---|---|---|
| production | push tag `v*` dari `main` | `/var/www/meowtopia_production` | 8080 | meowtopia.virtualfri.id |
| development | PR di-merge ke `development` | `/var/www/meowtopia_development` | 8081 | dev-meowtopia.virtualfri.id |

Setiap environment punya container sendiri: `app` (web), `scheduler` (cron Laravel), `queue` (worker),
`db` (PostgreSQL + PostGIS), dan `redis`, dengan volume terpisah untuk database dan file upload.

## Alur CI/CD (`.github/workflows/ci.yml`)

1. **PR ke `development` atau `main`**: test (PHPUnit + PostGIS) dan uji build Docker. Tidak deploy.
2. **PR di-merge ke `development`**: test, lalu runner di VPS menarik `development` dan me-recreate container dev.
3. **Release production**: merge `development` ke `main` lewat PR, lalu buat tag/release `vX.Y.Z` dari `main`.
   Runner mengecek tag berasal dari `main`, backup database, checkout tag, lalu me-recreate container prod.
4. **Manual** (tab Actions > Run workflow): kosongkan input untuk deploy ulang development, atau isi tag untuk
   deploy/rollback production ke tag tersebut.

Migrasi database (`php artisan migrate --force`) jalan otomatis saat container `app` start.

## Setup server (sekali saja)

### 1. Self-hosted runner
GitHub repo > Settings > Actions > Runners > New self-hosted runner > Linux. Jalankan perintah yang ditampilkan
di VPS (sebagai user non-root yang masuk grup `docker`), lalu pasang sebagai service:
```bash
sudo ./svc.sh install && sudo ./svc.sh start
```
Label default `self-hosted, Linux` sudah cukup. Kalau runner yang sama dipakai repo lain, pastikan runner
terdaftar di repo ini (atau di level organisasi).

### 2. Akses git dari server
Server perlu bisa `git fetch` repo ini. Buat deploy key (read-only):
```bash
ssh-keygen -t ed25519 -f ~/.ssh/meowtopia_deploy -N ""
```
Tambahkan isi `~/.ssh/meowtopia_deploy.pub` di repo > Settings > Deploy keys, lalu di `~/.ssh/config`:
```
Host github-meowtopia
  HostName github.com
  User git
  IdentityFile ~/.ssh/meowtopia_deploy
```

### 3. Clone ke dua direktori
```bash
sudo mkdir -p /var/www && sudo chown $USER /var/www
git clone -b main        git@github-meowtopia:Meowtopiaa/Backend.git /var/www/meowtopia_production
git clone -b development git@github-meowtopia:Meowtopiaa/Backend.git /var/www/meowtopia_development
```
Direktori bisa diganti lewat repo Variables `PROD_APP_DIR` dan `DEV_APP_DIR`.

### 4. File `.env` per environment
```bash
cp .env.server.example /var/www/meowtopia_production/.env
cp .env.server.example /var/www/meowtopia_development/.env
```
Isi minimal: `APP_KEY`, `DB_PASSWORD`, `MAIL_*`, `GOOGLE_OAUTH_CLIENT_IDS`. Untuk development ubah:
`COMPOSE_PROJECT_NAME=meowtopia-dev`, `CONTAINER_PREFIX=meowtopia-dev`, `APP_HOST_PORT=8081`,
`APP_ENV=development`, `APP_URL=http://dev-meowtopia.virtualfri.id`,
`SANCTUM_STATEFUL_DOMAINS=dev-meowtopia.virtualfri.id`.

### 5. Deploy pertama (manual)
```bash
cd /var/www/meowtopia_development
docker compose --env-file .env -f docker-compose.server.yml up -d --build
curl -fsS http://127.0.0.1:8081/up
```
Seeder (`php artisan db:seed`) membuat role/permission **dan akun demo dengan password `password`**.
Jalankan di development saja. Di production, jalankan sekali lalu segera ganti password atau hapus akun demo:
```bash
docker exec -it meowtopia-app php artisan db:seed --force
```

### 6. Nginx host
`/etc/nginx/sites-available/meowtopia` (salin dan ganti nama server + port untuk dev):
```nginx
server {
    listen 80;
    server_name meowtopia.virtualfri.id;
    client_max_body_size 25M;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 60s;
    }
}
```
```bash
sudo ln -s /etc/nginx/sites-available/meowtopia /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```
Untuk HTTPS: `sudo certbot --nginx -d meowtopia.virtualfri.id`, lalu ubah `APP_URL` ke `https://...` dan
`SESSION_SECURE_COOKIE=true` di `.env`.

### 7. GitHub Environments (opsional, disarankan)
Repo > Settings > Environments > `production`: tambahkan required reviewers supaya deploy production
menunggu persetujuan.

## Operasional

- Log: `docker logs -f meowtopia-app` (atau `-scheduler`, `-queue`).
- Artisan: `docker exec -it meowtopia-app php artisan <perintah>`.
- Backup DB: `bash scripts/backup-db.sh` dari direktori deploy (otomatis sebelum setiap deploy production),
  hasil di `backups/`.
- Restore: `gunzip -c backups/<file>.sql.gz | docker exec -i meowtopia-db psql -U meowtopia -d meowtopia`.
- Rollback production: Actions > Run workflow > isi tag versi sebelumnya.
