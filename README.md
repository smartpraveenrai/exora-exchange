# CryptoTech Exchange - Deployment Guide

Complete deployment documentation for Laravel Forge + GitHub CI/CD.

---

## DEMO URL
https://exora.exchange/

## Table of Contents

1. [Architecture Overview](#architecture-overview)
2. [Prerequisites](#prerequisites)
3. [Server Setup (Laravel Forge)](#server-setup-laravel-forge)
4. [GitHub CI/CD Configuration](#github-cicd-configuration)
5. [Environment Configuration](#environment-configuration)
6. [Database Setup](#database-setup)
7. [Application Deployment](#application-deployment)
8. [Queue Workers (Horizon)](#queue-workers-horizon)
9. [Scheduled Tasks](#scheduled-tasks)
10. [Blockchain Bridges](#blockchain-bridges)
11. [TradingView Chart Service](#tradingview-chart-service)
12. [WebSocket Configuration](#websocket-configuration)
13. [SSL & Domain Setup](#ssl--domain-setup)
14. [Monitoring & Maintenance](#monitoring--maintenance)
15. [Rollback Procedures](#rollback-procedures)
16. [Troubleshooting](#troubleshooting)

---

## Architecture Overview

```
┌─────────────────────────────────────────────────────────────────────┐
│                         INFRASTRUCTURE                               │
├─────────────────────────────────────────────────────────────────────┤
│                                                                      │
│  ┌──────────────┐     ┌──────────────┐     ┌──────────────┐        │
│  │   GitHub     │────▶│  GitHub      │────▶│  Laravel     │        │
│  │   Repository │     │  Actions CI  │     │  Forge       │        │
│  └──────────────┘     └──────────────┘     └──────────────┘        │
│                                                    │                 │
│                                                    ▼                 │
│  ┌─────────────────────────────────────────────────────────────┐   │
│  │                    PRODUCTION SERVER                         │   │
│  │  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐         │   │
│  │  │   Nginx     │  │    PHP      │  │   Redis     │         │   │
│  │  │   (Web)     │  │   8.3-FPM   │  │   (Cache)   │         │   │
│  │  └─────────────┘  └─────────────┘  └─────────────┘         │   │
│  │                                                              │   │
│  │  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐         │   │
│  │  │  PostgreSQL │  │   Horizon   │  │   Cron      │         │   │
│  │  │   (Database)│  │   (Queues)  │  │ (Scheduler) │         │   │
│  │  └─────────────┘  └─────────────┘  └─────────────┘         │   │
│  │                                                              │   │
│  │  ┌─────────────────────────────────────────────────────┐   │   │
│  │  │              BLOCKCHAIN BRIDGES (PM2)                │   │   │
│  │  │  ┌─────┐ ┌─────┐ ┌─────┐ ┌─────┐ ┌─────┐ ┌─────┐  │   │   │
│  │  │  │ ETH │ │ BNB │ │ TRX │ │MATIC│ │ SOL │ │ TON │  │   │   │
│  │  │  └─────┘ └─────┘ └─────┘ └─────┘ └─────┘ └─────┘  │   │   │
│  │  └─────────────────────────────────────────────────────┘   │   │
│  │                                                              │   │
│  │  ┌─────────────┐  ┌─────────────┐                          │   │
│  │  │ TradingView │  │   Pusher/   │                          │   │
│  │  │ Chart (UDF) │  │  WebSocket  │                          │   │
│  │  └─────────────┘  └─────────────┘                          │   │
│  └─────────────────────────────────────────────────────────────┘   │
└─────────────────────────────────────────────────────────────────────┘
```

### Tech Stack

| Component | Technology | Version |
|-----------|------------|---------|
| Backend | Laravel | 11.x    |
| Frontend | Vue.js 2 + Inertia | 2.x     |
| Database | PostgreSQL | 15.x    |
| Cache/Queue | Redis | 7.x     |
| Queue Manager | Laravel Horizon | 5.x     |
| Web Server | Nginx | Latest  |
| PHP | PHP-FPM | 8.3     |
| Process Manager | PM2 | 5.x     |
| Node.js | Node.js | 20.x LTS |

---

## Prerequisites

### Development Machine
- Git
- PHP 8.3+ with extensions: `mbstring, bcmath, intl, pgsql, redis, curl, zip, gd, gmp, xml`
- Composer 2.x
- Node.js 20.x LTS
- NPM 9.x+

### Production Server (Forge-managed)
- Ubuntu 22.04 LTS
- 4+ CPU cores recommended
- 8GB+ RAM recommended
- 100GB+ SSD storage
- PostgreSQL 15
- Redis 7
- Nginx
- PHP 8.3-FPM
- Node.js 20 LTS
- PM2 (global)
- Supervisor

---

## Server Setup (Laravel Forge)

### 1. Create Server in Forge

1. Log in to [Laravel Forge](https://forge.laravel.com)
2. **Create Server** → Select provider (DigitalOcean, AWS, etc.)
3. Server configuration:
   - **PHP Version:** 8.3
   - **Database:** PostgreSQL 15
   - **Node.js:** Install (will add later)

### 2. Create Site

1. **Sites** → **New Site**
2. Configure:
   ```
   Root Domain: yourdomain.com
   Project Type: General PHP / Laravel
   Web Directory: /public
   PHP Version: 8.3
   ```

### 3. Install Additional Software

SSH into server and install:

```bash
# Node.js 20 LTS
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt-get install -y nodejs

# PM2 globally
sudo npm install -g pm2

# Verify installations
node --version   # Should be v20.x or higher
npm --version    # Should be 9.x+
pm2 --version    # Should be 5.x
```

### 4. Configure PHP

In Forge → Server → PHP → Update `php.ini`:

```ini
memory_limit = 512M
max_execution_time = 120
upload_max_filesize = 50M
post_max_size = 50M
```

### 5. Configure Redis

Forge installs Redis automatically. Verify:

```bash
redis-cli ping
# Should return: PONG
```

---

## GitHub CI/CD Configuration

### 1. GitHub Repository Setup

Ensure your repository has the following branch structure:
- `main` or `master` - Production branch
- `develop` - Development branch
- `feature/*` - Feature branches

### 2. GitHub Actions Workflow

The CI/CD pipeline is configured in `.github/workflows/ci.yml`:

```yaml
name: CI + Deploy

on:
  push:
    branches: [ "main" ]

jobs:
  tests:
    runs-on: ubuntu-latest

    services:
      postgres:
        image: postgres:15
        env:
          POSTGRES_DB: test_db
          POSTGRES_USER: postgres
          POSTGRES_PASSWORD: postgres
        ports:
          - 5432:5432
        options: >-
          --health-cmd pg_isready
          --health-interval 10s
          --health-timeout 5s
          --health-retries 5

    steps:
      - uses: actions/checkout@v4

      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: mbstring, bcmath, intl, pgsql, redis, curl, zip, gd, gmp, xml
          coverage: none

      - run: composer install --no-interaction --prefer-dist

      - name: Prepare env
        run: |
          cp .env.example .env
          php artisan key:generate

      - name: Run migrations
        run: php artisan migrate --force
        env:
          APP_ENV: testing
          DB_CONNECTION: pgsql
          DB_HOST: 127.0.0.1
          DB_PORT: 5432
          DB_DATABASE: test_db
          DB_USERNAME: postgres
          DB_PASSWORD: postgres
          CACHE_DRIVER: array
          QUEUE_CONNECTION: sync
          SESSION_DRIVER: array

      - name: Run tests
        run: php artisan test

  deploy:
    needs: tests
    runs-on: ubuntu-latest
    if: github.ref == 'refs/heads/main'

    steps:
      - name: Deploy to Forge
        run: curl -X POST "$FORGE_DEPLOY_URL"
        env:
          FORGE_DEPLOY_URL: ${{ secrets.FORGE_DEPLOY_URL }}
```

### 3. Configure GitHub Secrets

Go to **Repository → Settings → Secrets and variables → Actions**

Add the following secret:

| Secret Name | Value |
|-------------|-------|
| `FORGE_DEPLOY_URL` | Get from Forge: Site → Deploy → Deploy URL |

### 4. Get Forge Deploy URL

1. In Forge → Your Site → **Deployment**
2. Enable **Quick Deploy**
3. Copy the **Deployment Trigger URL**
4. Add to GitHub Secrets as `FORGE_DEPLOY_URL`

---

## Environment Configuration

### 1. Forge Environment Variables

In Forge → Site → **Environment**, configure:

```env
# Application
APP_NAME="CryptoTech"
APP_ENV=production
APP_KEY=base64:YOUR_GENERATED_KEY
APP_DEBUG=false
APP_URL=https://yourdomain.com
SANCTUM_STATEFUL_DOMAINS=yourdomain.com

# Logging
LOG_CHANNEL=daily
LOG_LEVEL=error

# Database (Forge fills these automatically)
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=your_database
DB_USERNAME=forge
DB_PASSWORD=your_password

# Cache & Queue (PRODUCTION SETTINGS)
BROADCAST_DRIVER=pusher
CACHE_DRIVER=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

# Redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_CLIENT=predis

# Mail
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-username
MAIL_PASSWORD=your-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"

# Pusher/WebSocket
PUSHER_APP_ID=your-app-id
PUSHER_APP_KEY=your-app-key
PUSHER_APP_SECRET=your-app-secret
PUSHER_HOST=socket.yourdomain.com
PUSHER_PORT=443
PUSHER_SCHEME=https
PUSHER_APP_CLUSTER=mt1

# Frontend Mix Variables
MIX_PUSHER_APP_KEY="${PUSHER_APP_KEY}"
MIX_PUSHER_HOST="${PUSHER_HOST}"
MIX_PUSHER_SCHEME="${PUSHER_SCHEME}"
MIX_PUSHER_APP_CLUSTER="${PUSHER_APP_CLUSTER}"
MIX_PUSHER_PORT="${PUSHER_PORT}"

# Trading
BINANCE_API_KEY=your-key
BINANCE_API_SECRET=your-secret

# Bitcoin (RPC)
BITCOIND_HOST=127.0.0.1
BITCOIND_PORT=18332
BITCOIND_USER=your-user
BITCOIND_PASSWORD=your-password

# Third-party Services
NOCAPTCHA_SITEKEY=your-sitekey
NOCAPTCHA_SECRET=your-secret

# OAuth (optional)
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI=https://yourdomain.com/login/google/callback

# KYC (optional)
SUMSUB_ENABLED=false
SUMSUB_APP_TOKEN=
SUMSUB_APP_SECRET=

# Feature Flags
READ_ONLY_MODE=false
ENABLE_AUTO_WITHDRAWALS=false
DEBUGBAR_ENABLED=false
```

---

## Database Setup

### 1. Create Database (Forge)

Forge → Server → **Database**:
1. Create database: `cryptotech_production`
2. Create user with full privileges

### 2. Run Migrations

```bash
cd /home/forge/yourdomain.com
php artisan migrate --force
```

### 3. Seed Initial Data

```bash
# Core seeders (required)
php artisan db:seed --class=RolesSeeder
php artisan db:seed --class=DefaultSettingSeeder
php artisan db:seed --class=LanguageSeeder
php artisan db:seed --class=CountriesSeeder
php artisan db:seed --class=CoinTypeSeeder
php artisan db:seed --class=PagesSeeder

# Optional network seeders
php artisan db:seed --class=PayeerNetworkSeeder
```

---

## Application Deployment

### 1. Forge Deploy Script

In Forge → Site → **Deployment**, set the deploy script:

```bash
cd /home/forge/yourdomain.com

# Pull latest code
git pull origin $FORGE_SITE_BRANCH

# Install PHP dependencies
$FORGE_COMPOSER install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Install Node dependencies & build assets
npm install
./compile.sh

# Laravel optimization
$FORGE_PHP artisan migrate --force
$FORGE_PHP artisan route:cache
$FORGE_PHP artisan view:cache
$FORGE_PHP artisan event:cache

# Restart queue workers
$FORGE_PHP artisan horizon:terminate

# Restart PM2 services (bridges)
pm2 reload all --update-env || true

# Clear old cache
$FORGE_PHP artisan cache:clear

echo "Deployment completed at $(date)"
```

### 2. First-Time Deployment

For initial setup, run manually:

```bash
cd /home/forge/yourdomain.com

# Clone repository
git clone git@github.com:your-org/your-repo.git .

# Install dependencies
composer install --no-dev --optimize-autoloader
npm ci
npm run production

# Setup Laravel
cp .env.example .env
php artisan key:generate
# Then configure .env in Forge

# Database
php artisan migrate --force
php artisan db:seed

# Permissions
chmod -R 775 storage bootstrap/cache
chown -R forge:forge storage bootstrap/cache

# Optimization
php artisan route:cache
php artisan view:cache
```

---

## Queue Workers (Horizon)

### 1. Horizon Configuration

The project uses Laravel Horizon with multiple supervisors defined in `config/horizon.php`:

| Supervisor | Queues | Max Processes | Purpose |
|------------|--------|---------------|---------|
| supervisor-1 | default, events | 10 | General jobs |
| supervisor-2 | orderbook | 10 | Order book updates |
| supervisor-3 | market | 10 | Market data |
| supervisor-4 | merchant-webhooks | 10 | Merchant webhooks |
| supervisor-orders | orders | 15 | Order processing |
| supervisor-low | low | 5 | Background tasks |

### 2. Configure Daemon in Forge

Forge → Server → **Daemons** → **New Daemon**:

```
Command: php artisan horizon
Directory: /home/forge/yourdomain.com
User: forge
Processes: 1
```
---

## Scheduled Tasks

### 1. Configure Cron in Forge

Forge → Server → **Scheduler**:

```
Command: php /home/forge/yourdomain.com/artisan schedule:run
User: forge
Frequency: Every Minute
```

### 2. Key Scheduled Tasks

The scheduler (`app/Console/Kernel.php`) runs:

| Task | Frequency | Description |
|------|-----------|-------------|
| System Monitor | Every 5 min | Health checks |
| Wallet Balances | Every 5 min | Sync wallet balances |
| Deposit Monitors | Every 1 min | ETH, BNB, TRX, SOL, MATIC |
| Transfer Pending | Every 3 min | Process pending transfers |
| Staking Rewards | Daily 00:00 | Calculate staking rewards |
| Funding Fees | Hourly | Futures funding fees |
| P2P Watchers | Every 1-5 min | P2P order monitoring |

---

## Blockchain Bridges

### 1. Bridge Overview

Located in `/bridges/` directory:

| Bridge | Port | Directory |
|--------|------|-----------|
| Ethereum | 8000 | `bridges/ethereum` |
| BNB/BSC | 8001 | `bridges/bnb` |
| Tron | 8002 | `bridges/tron` |
| Polygon | 8003 | `bridges/polygon` |
| Solana | 8006 | `bridges/solana` |
| TON | 8007 | `bridges/ton` |

### 2. Install Bridge Dependencies

```bash
cd /home/forge/yourdomain.com

# Install all bridges
for bridge in ethereum bnb tron polygon solana ton; do
  cd bridges/$bridge
  npm install
  cd ../..
done
```

### 3. Configure Bridge Environment

Each bridge needs a `.env` file. Example for Ethereum:

```bash
cd bridges/ethereum
npm install
```

### 4. PM2 Ecosystem File

Each bridge must be up and running via PM2 command for each bridge network separately:

```bash
pm2 start bridges/ethereum/app.js
```

---

## TradingView Chart Service

### 1. Configuration

The TradingView UDF service runs on port 8081 (configured in PM2).

### 2. Nginx Proxy (Optional)

If you need HTTPS for the chart service, add to Nginx:

```nginx
# In /etc/nginx/sites-available/yourdomain.com

location /chart-api/ {
    proxy_pass http://127.0.0.1:8081/;
    proxy_http_version 1.1;
    proxy_set_header Upgrade $http_upgrade;
    proxy_set_header Connection 'upgrade';
    proxy_set_header Host $host;
    proxy_cache_bypass $http_upgrade;
}
```

---

## WebSocket Configuration

### 1. Setup PM2 Process

- File socket-config.json in the project folder needs to be created:

```bash
{
    "debug": false,
    "port": 6001,
    "appManager.array.apps": [
        {
            "id": "",
            "key": "",
            "secret": ""
        }
    ]
}
```
---
- Start PM2 Process:

```bash
pm2 start socket.json
pm2 save
```
---

## SSL & Domain Setup

### 1. Configure SSL in Forge

Forge → Site → **SSL**:
1. Select **LetsEncrypt**
2. Click **Obtain Certificate**
3. Enable **Auto-Renewal**

### 2. Force HTTPS

Forge automatically configures Nginx for HTTPS redirect.

---

## Monitoring & Maintenance

### 1. Log Files

```bash
# Laravel logs
tail -f /home/forge/yourdomain.com/storage/logs/laravel.log

# Nginx logs
tail -f /var/log/nginx/yourdomain.com-error.log

# PM2 logs
pm2 logs

# Horizon logs
tail -f /home/forge/yourdomain.com/storage/logs/horizon.log
```
---

## Rollback Procedures

### 1. Quick Rollback via Forge

Forge → Site → **Deployments** → Select previous deployment → **Rollback**

### 2. Database Rollback

```bash
# Rollback last migration
php artisan migrate:rollback --step=1

# Rollback to specific batch
php artisan migrate:rollback --batch=5
```

---

## Troubleshooting

### Common Issues

#### 1. 500 Server Error
```bash
# Check logs
tail -100 storage/logs/laravel.log

# Check permissions
chmod -R 775 storage bootstrap/cache
chown -R forge:forge storage bootstrap/cache

# Regenerate caches
php artisan optimize:clear
php artisan optimize
```

#### 2. Queue Jobs Not Processing
```bash
# Check Horizon status
php artisan horizon:status

# Restart Horizon
php artisan horizon:terminate

# Check Redis
redis-cli ping
```

#### 3. Bridge Not Connecting
```bash
# Check PM2 status
pm2 status
pm2 logs eth-bridge --lines 100

# Check if port is in use
netstat -tlnp | grep 3001
```

#### 4. Assets Not Loading (404)
```bash
# Rebuild assets
./compile.sh
```

#### 5. Database Connection Failed
```bash
# Test connection
php artisan tinker
>>> DB::connection()->getPdo();

# Check credentials in .env
# Verify PostgreSQL is running
sudo systemctl status postgresql
```

## Deployment Checklist

### Pre-Deployment
- [ ] Code reviewed and approved
- [ ] Tests passing in CI
- [ ] Database migrations tested locally
- [ ] Environment variables updated (if needed)
- [ ] Backup database (for major releases)

### During Deployment
- [ ] Monitor GitHub Actions
- [ ] Check Forge deployment logs
- [ ] Verify Horizon restarts
- [ ] Verify PM2 services restart

### Post-Deployment
- [ ] Verify site is accessible
- [ ] Check error logs
- [ ] Verify critical functionality
- [ ] Monitor queues processing
- [ ] Check blockchain bridges status

---

## Quick Reference

### SSH Access
```bash
ssh forge@your-server-ip
cd /home/forge/yourdomain.com
```

### Manual Deploy
```bash
git pull origin main
composer install --no-dev --optimize-autoloader
npm install
php artisan optimize
php artisan horizon:terminate
./compile.sh
pm2 reload all
```

### View Logs
```bash
# All logs
tail -f storage/logs/laravel.log

# Specific date
tail -f storage/logs/laravel-2026-01-22.log
```

### Restart Services
```bash
# PHP-FPM
sudo systemctl restart php8.3-fpm

# Nginx
sudo systemctl restart nginx

# Redis
sudo systemctl restart redis

# Horizon
php artisan horizon:terminate

# PM2 bridges
pm2 reload all
```
