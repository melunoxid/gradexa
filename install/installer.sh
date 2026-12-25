
#!/usr/bin/env bash

# ============================================================
# GRADEXA INSTALLER
# Version : 1.1.0
# OS      : Ubuntu 24.04 LTS
# Repository: https://github.com/melunoxid/gradexa
# ============================================================

set -Eeuo pipefail

REPO_URL="https://github.com/melunoxid/gradexa.git"

WEB_ROOT="/var/www/gradexa"
SOURCE_ROOT="/opt/gradexa/source"
BACKUP_ROOT="/var/backups/gradexa"

DB_NAME="gradexa"
DB_USER="gradexa_user"
DB_PASSWORD=""

DOMAIN=""
EMAIL=""
APP_URL=""

PHP_VERSION="8.3"
PHP_FPM_SOCKET="/run/php/php8.3-fpm.sock"

SOURCE_DIR=""
LOCAL_REPO=""

INSTALL_STARTED=0
INSTALL_COMPLETE=0

CREATED_DB=0
CREATED_DB_USER=0
CREATED_WEBROOT=0
CREATED_SOURCE=0
CREATED_NGINX_CONFIG=0
CREATED_PHP_CONFIG=0

DEFAULT_SITE_DISABLED=0
DEFAULT_SITE_BACKUP="/root/gradexa-default-nginx.backup"

# ============================================================
# OUTPUT
# ============================================================

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

success() {
    echo -e "${GREEN}[OK]${NC} $1"
}

warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

# ============================================================
# ROLLBACK
# ============================================================

rollback() {
    warning "Memulai rollback Gradexa..."

    if [[ "$CREATED_NGINX_CONFIG" == "1" ]]; then
        rm -f /etc/nginx/sites-enabled/gradexa
        rm -f /etc/nginx/sites-available/gradexa
    fi

    if [[ "$CREATED_PHP_CONFIG" == "1" ]]; then
        rm -f /etc/php/8.3/fpm/conf.d/99-gradexa.ini
    fi

    if [[ "$DEFAULT_SITE_DISABLED" == "1" ]]; then
        if [[ -e "$DEFAULT_SITE_BACKUP" || -L "$DEFAULT_SITE_BACKUP" ]]; then
            cp -a "$DEFAULT_SITE_BACKUP" /etc/nginx/sites-enabled/default
            rm -f "$DEFAULT_SITE_BACKUP"
        fi
    fi

    if [[ "$CREATED_WEBROOT" == "1" ]]; then
        rm -rf "$WEB_ROOT"
    fi

    if [[ "$CREATED_SOURCE" == "1" ]]; then
        rm -rf "$SOURCE_ROOT"
    fi

    if command -v mariadb >/dev/null 2>&1; then
        if [[ "$CREATED_DB_USER" == "1" ]]; then
            mariadb -e "DROP USER IF EXISTS '${DB_USER}'@'localhost';" || true
        fi

        if [[ "$CREATED_DB" == "1" ]]; then
            mariadb -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`;" || true
        fi
    fi

    systemctl reload nginx >/dev/null 2>&1 || true

    warning "Rollback selesai."
    warning "Paket sistem yang sudah terpasang tidak dihapus."
}

on_exit() {
    local status=$?

    trap - EXIT

    if [[ "$status" -ne 0 &&
          "$INSTALL_STARTED" == "1" &&
          "$INSTALL_COMPLETE" == "0" ]]; then
        error "Instalasi gagal."
        rollback
    fi

    exit "$status"
}

trap on_exit EXIT

# ============================================================
# SYSTEM CHECK
# ============================================================

check_root() {
    if [[ "$EUID" -ne 0 ]]; then
        error "Jalankan installer sebagai root."
        exit 1
    fi
}

check_os() {
    source /etc/os-release

    if [[ "$ID" != "ubuntu" || "$VERSION_ID" != "24.04" ]]; then
        error "Installer hanya mendukung Ubuntu 24.04 LTS."
        exit 1
    fi

    success "Ubuntu 24.04 LTS terdeteksi."
}

check_existing_installation() {
    if [[ -e "$WEB_ROOT" || -L "$WEB_ROOT" ]]; then
        error "$WEB_ROOT sudah ada."
        exit 1
    fi

    if [[ -e "$SOURCE_ROOT" ]]; then
        error "$SOURCE_ROOT sudah ada."
        exit 1
    fi

    if [[ -e /etc/nginx/sites-available/gradexa ]]; then
        error "Konfigurasi Gradexa sudah ada."
        exit 1
    fi

    if [[ -e "$DEFAULT_SITE_BACKUP" ]]; then
        error "File backup Nginx lama ditemukan: $DEFAULT_SITE_BACKUP"
        exit 1
    fi
}

check_resources() {
    local ram disk

    ram=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
    disk=$(df -BG / | awk 'NR==2 {gsub("G","",$2); print $2}')

    info "RAM: ${ram} MB"
    info "Disk root: ${disk} GB"

    if (( ram < 1024 )); then
        warning "RAM kurang dari 1 GB."
    fi

    if (( disk < 10 )); then
        error "Storage minimal 10 GB."
        exit 1
    fi
}

install_base_packages() {
    info "Memasang dependensi dasar..."

    apt-get update

    DEBIAN_FRONTEND=noninteractive apt-get install -y \
        ca-certificates \
        curl \
        git \
        openssl \
        iproute2

    success "Dependensi dasar terpasang."
}

check_internet() {
    info "Memeriksa koneksi internet..."

    if ! curl -4 -fsS --max-time 10 \
        https://github.com >/dev/null; then
        error "Koneksi ke GitHub gagal."
        exit 1
    fi

    success "Koneksi internet tersedia."
}

check_ports() {
    info "Memeriksa port 80 dan 443..."

    for port in 80 443; do
        if ss -ltnH "sport = :$port" | grep -q .; then
            error "Port $port sedang digunakan."
            ss -ltnp "sport = :$port" || true
            exit 1
        fi
    done

    success "Port 80 dan 443 tersedia."
}

# ============================================================
# INSTALLATION INPUT
# ============================================================

get_public_ip() {
    local ip=""

    ip=$(curl -4 -fsS --max-time 8 \
        https://api.ipify.org 2>/dev/null || true)

    if [[ -z "$ip" ]]; then
        ip=$(hostname -I | awk '{print $1}')
    fi

    printf '%s' "$ip"
}

get_installation_settings() {
    local detected_ip

    detected_ip=$(get_public_ip)

    echo
    echo "=========================================="
    echo "          GRADEXA INSTALLATION"
    echo "=========================================="
    echo

    read -rp "Domain Gradexa (kosongkan untuk IP): " DOMAIN

    if [[ -z "$DOMAIN" ]]; then
        if [[ -z "$detected_ip" ]]; then
            error "IP VPS tidak dapat dideteksi."
            exit 1
        fi

        APP_URL="http://${detected_ip}"

    else
        DOMAIN="${DOMAIN,,}"

        if [[ ! "$DOMAIN" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$ ]]; then
            error "Format domain tidak valid."
            exit 1
        fi

        APP_URL="http://${DOMAIN}"

        echo
        read -rp "Email SSL Let's Encrypt: " EMAIL

        if [[ ! "$EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]; then
            error "Format email tidak valid."
            exit 1
        fi
    fi

    echo
    info "URL aplikasi: $APP_URL"
}

# ============================================================
# INSTALL PACKAGES
# ============================================================

install_service_packages() {
    info "Memasang Nginx, MariaDB, PHP 8.3, dan Certbot..."

    DEBIAN_FRONTEND=noninteractive apt-get install -y \
        nginx \
        mariadb-server \
        mariadb-client \
        php8.3-fpm \
        php8.3-cli \
        php8.3-mysql \
        php8.3-curl \
        php8.3-mbstring \
        php8.3-xml \
        php8.3-zip \
        php8.3-gd \
        certbot \
        python3-certbot-nginx

    systemctl enable --now mariadb
    systemctl enable --now php8.3-fpm
    systemctl enable --now nginx

    success "Paket layanan terpasang."
}

# ============================================================
# SOURCE CODE
# ============================================================

prepare_source() {
    info "Menyiapkan source code..."

    LOCAL_REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

    if [[ -d "$LOCAL_REPO/.git" ]]; then
        SOURCE_DIR="$LOCAL_REPO"
        info "Menggunakan repository lokal."
    else
        mkdir -p "$(dirname "$SOURCE_ROOT")"

        git clone \
            --depth 1 \
            --filter=blob:none \
            --sparse \
            "$REPO_URL" \
            "$SOURCE_ROOT"

        CREATED_SOURCE=1

        git -C "$SOURCE_ROOT" sparse-checkout set \
            app database install

        SOURCE_DIR="$SOURCE_ROOT"
    fi

    for file in \
        app/index.php \
        app/.env.example \
        database/schema.sql \
        database/seed.sql; do

        if [[ ! -f "$SOURCE_DIR/$file" ]]; then
            error "File tidak ditemukan: $file"
            exit 1
        fi
    done

    success "Source code siap."
}

# ============================================================
# DATABASE
# ============================================================

setup_database() {
    info "Menyiapkan MariaDB..."

    if mariadb -Nse \
        "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='${DB_NAME}';" \
        | grep -q .; then

        error "Database ${DB_NAME} sudah ada."
        exit 1
    fi

    if mariadb -Nse \
        "SELECT User FROM mysql.user WHERE User='${DB_USER}' AND Host='localhost';" \
        | grep -q .; then

        error "User database ${DB_USER} sudah ada."
        exit 1
    fi

    DB_PASSWORD=$(openssl rand -hex 32)

    mariadb -e "
        CREATE DATABASE \`${DB_NAME}\`
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci;
    "

    CREATED_DB=1

    mariadb -e "
        CREATE USER '${DB_USER}'@'localhost'
        IDENTIFIED BY '${DB_PASSWORD}';
    "

    CREATED_DB_USER=1

    mariadb -e "
        GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.*
        TO '${DB_USER}'@'localhost';

        FLUSH PRIVILEGES;
    "

    info "Mengimpor schema.sql..."
    mariadb "$DB_NAME" < "$SOURCE_DIR/database/schema.sql"

    info "Mengimpor seed.sql..."
    mariadb "$DB_NAME" < "$SOURCE_DIR/database/seed.sql"

    success "Database berhasil dibuat dan diimpor."
}

# ============================================================
# APPLICATION DEPLOYMENT
# ============================================================

deploy_application() {
    info "Menyalin aplikasi..."

    mkdir -p "$WEB_ROOT"
    CREATED_WEBROOT=1

    cp -a "$SOURCE_DIR/app/." "$WEB_ROOT/"

    chown -R root:www-data "$WEB_ROOT"

    find "$WEB_ROOT" -type d -exec chmod 755 {} \;
    find "$WEB_ROOT" -type f -exec chmod 644 {} \;

    success "Aplikasi berhasil disalin."
}

# ============================================================
# ENVIRONMENT
# ============================================================

escape_sed() {
    printf '%s' "$1" | sed 's/[\\&|]/\\&/g'
}

set_env_value() {
    local key="$1"
    local value="$2"
    local file="$3"
    local escaped

    escaped=$(escape_sed "$value")

    if ! grep -q "^${key}=" "$file"; then
        error "Variabel ${key} tidak ditemukan."
        return 1
    fi

    sed -i "s|^${key}=.*|${key}=${escaped}|" "$file"
}

setup_environment() {
    info "Mengatur environment aplikasi..."

    cp "$WEB_ROOT/.env.example" "$WEB_ROOT/.env"

    set_env_value APP_NAME "Gradexa" "$WEB_ROOT/.env"
    set_env_value APP_ENV "production" "$WEB_ROOT/.env"
    set_env_value APP_DEBUG "false" "$WEB_ROOT/.env"
    set_env_value APP_URL "$APP_URL" "$WEB_ROOT/.env"

    set_env_value DB_HOST "localhost" "$WEB_ROOT/.env"
    set_env_value DB_PORT "3306" "$WEB_ROOT/.env"
    set_env_value DB_DATABASE "$DB_NAME" "$WEB_ROOT/.env"
    set_env_value DB_USERNAME "$DB_USER" "$WEB_ROOT/.env"
    set_env_value DB_PASSWORD "$DB_PASSWORD" "$WEB_ROOT/.env"

    chown root:www-data "$WEB_ROOT/.env"
    chmod 640 "$WEB_ROOT/.env"

    success "Environment berhasil dikonfigurasi."
}

# ============================================================
# ADMINISTRATOR
# ============================================================

setup_admin() {
    local username name password confirm hash sql_file

    echo
    echo "=========================================="
    echo "        ADMINISTRATOR SETUP"
    echo "=========================================="

    read -rp "Username administrator: " username
    read -rp "Nama administrator: " name

    if [[ ! "$username" =~ ^[a-zA-Z0-9_.-]{3,50}$ ]]; then
        error "Username harus 3-50 karakter."
        exit 1
    fi

    if [[ -z "$name" || ${#name} -gt 100 ]]; then
        error "Nama administrator tidak valid."
        exit 1
    fi

    while true; do
        read -rsp "Password administrator (minimal 12 karakter): " password
        echo

        if (( ${#password} < 12 )); then
            warning "Password minimal 12 karakter."
            continue
        fi

        read -rsp "Ulangi password: " confirm
        echo

        if [[ "$password" == "$confirm" ]]; then
            break
        fi

        warning "Password tidak sama."
    done

    hash=$(ADMIN_PASSWORD="$password" php -r '
        echo password_hash(getenv("ADMIN_PASSWORD"), PASSWORD_DEFAULT);
    ')

    unset password confirm

    if [[ -z "$hash" ]]; then
        error "Gagal membuat password hash."
        exit 1
    fi

    # Escape string untuk SQL
    username=${username//\\/\\\\}
    username=${username//\'/\'\'}

    name=${name//\\/\\\\}
    name=${name//\'/\'\'}

    sql_file=$(mktemp)
    chmod 600 "$sql_file"

    cat > "$sql_file" <<SQL
INSERT INTO admin_users
(username, password, nama, role, is_active)
VALUES
('${username}', '${hash}', '${name}', 'admin', 1);
SQL

    if ! mariadb "$DB_NAME" < "$sql_file"; then
        rm -f "$sql_file"
        error "Gagal membuat administrator."
        exit 1
    fi

    rm -f "$sql_file"

    success "Administrator berhasil dibuat."
}

# ============================================================
# NGINX DEFAULT SITE
# ============================================================

prepare_nginx_default() {
    local default_site="/etc/nginx/sites-enabled/default"

    if [[ -e "$default_site" || -L "$default_site" ]]; then
        cp -a "$default_site" "$DEFAULT_SITE_BACKUP"
        rm -f "$default_site"
        DEFAULT_SITE_DISABLED=1
    fi

    shopt -s nullglob

    local item

    for item in /etc/nginx/sites-enabled/*; do
        error "Konfigurasi Nginx lain ditemukan: $item"
        error "Installer membutuhkan VPS tanpa website lain."
        exit 1
    done

    shopt -u nullglob
}

# ============================================================
# NGINX CONFIGURATION
# ============================================================

configure_nginx() {
    local server_name

    info "Mengatur konfigurasi Nginx..."

    if [[ -n "$DOMAIN" ]]; then
        server_name="$DOMAIN"
    else
        server_name="_"
    fi

    prepare_nginx_default

    cat > /etc/nginx/sites-available/gradexa <<NGINX
server {
    listen 80 default_server;
    listen [::]:80 default_server;

    server_name ${server_name};

    root ${WEB_ROOT};
    index index.php index.html;

    charset utf-8;

    client_max_body_size 10M;

    location = /home {
        rewrite ^ /index.php last;
    }

    location ~ ^/([0-9]+)$ {
        rewrite ^/([0-9]+)$ /index.php?nisn=\$1 last;
    }

    location / {
        try_files \$uri \$uri/ =404;
    }

    location ~ \.php$ {
        try_files \$uri =404;

        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_FPM_SOCKET};
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    location ~* \.(sql|log|ini|bak|sh)$ {
        deny all;
    }

    location = /.env {
        deny all;
    }

    error_page 403 /403.html;
    error_page 404 /404.html;
}
NGINX

    CREATED_NGINX_CONFIG=1

    ln -s /etc/nginx/sites-available/gradexa \
        /etc/nginx/sites-enabled/gradexa

    cat > /etc/php/8.3/fpm/conf.d/99-gradexa.ini <<'PHPINI'
date.timezone = Asia/Jakarta
expose_php = Off
PHPINI

    CREATED_PHP_CONFIG=1

    nginx -t

    systemctl restart php8.3-fpm
    systemctl reload nginx

    success "Nginx berhasil dikonfigurasi."
}

# ============================================================
# SSL
# ============================================================

configure_ssl() {
    if [[ -z "$DOMAIN" ]]; then
        warning "SSL dilewati karena menggunakan IP."
        return 0
    fi

    info "Memeriksa DNS domain..."

    local resolved_ip public_ip

    resolved_ip=$(getent ahostsv4 "$DOMAIN" | awk 'NR==1 {print $1}' || true)
    public_ip=$(get_public_ip)

    if [[ -z "$resolved_ip" ]]; then
        warning "DNS domain belum dapat di-resolve."
        return 0
    fi

    if [[ -n "$public_ip" && "$resolved_ip" != "$public_ip" ]]; then
        warning "DNS belum mengarah ke IP VPS."
        return 0
    fi

    info "Meminta sertifikat SSL..."

    if certbot --nginx \
        -d "$DOMAIN" \
        --non-interactive \
        --agree-tos \
        --redirect \
        -m "$EMAIL"; then

        APP_URL="https://${DOMAIN}"

        set_env_value APP_URL "$APP_URL" "$WEB_ROOT/.env"

        success "SSL berhasil dipasang."
    else
        warning "SSL gagal. Website tetap menggunakan HTTP."
    fi
}

# ============================================================
# BACKUP DIRECTORY
# ============================================================

setup_backup_directory() {
    mkdir -p "$BACKUP_ROOT"

    chown root:root "$BACKUP_ROOT"
    chmod 750 "$BACKUP_ROOT"

    success "Direktori backup dibuat."
}

# ============================================================
# FINAL CHECK
# ============================================================

final_check() {
    info "Memeriksa layanan..."

    systemctl is-active --quiet nginx || {
        error "Nginx tidak aktif."
        exit 1
    }

    systemctl is-active --quiet mariadb || {
        error "MariaDB tidak aktif."
        exit 1
    }

    systemctl is-active --quiet php8.3-fpm || {
        error "PHP-FPM tidak aktif."
        exit 1
    }

    test -f "$WEB_ROOT/index.php" || {
        error "index.php tidak ditemukan."
        exit 1
    }

    test -f "$WEB_ROOT/.env" || {
        error ".env tidak ditemukan."
        exit 1
    }

    success "Pemeriksaan dasar berhasil."
}

# ============================================================
# SUMMARY
# ============================================================

show_summary() {
    echo
    echo "=========================================="
    echo "      GRADEXA INSTALLATION COMPLETE"
    echo "=========================================="
    echo

    echo "Website       : $APP_URL"
    echo "Admin Login   : $APP_URL/admin/login.php"
    echo "Web Root      : $WEB_ROOT"
    echo "Database      : $DB_NAME"
    echo "Database User : $DB_USER"
    echo "PHP Version   : $PHP_VERSION"

    echo
    echo "Database Password:"
    echo "$DB_PASSWORD"

    echo
    warning "Simpan password database di tempat aman."
    warning "Jangan membagikan file .env."

    echo
    success "Gradexa berhasil diinstal."
}

# ============================================================
# MAIN
# ============================================================

main() {
    echo
    echo "=========================================="
    echo "         GRADEXA INSTALLER v1.1.0"
    echo "=========================================="
    echo

    check_root
    check_os
    check_existing_installation
    check_resources

    install_base_packages
    check_internet
    check_ports

    INSTALL_STARTED=1

    get_installation_settings

    install_service_packages
    prepare_source
    setup_database
    deploy_application
    setup_environment
    setup_admin
    configure_nginx
    configure_ssl
    setup_backup_directory
    final_check

    INSTALL_COMPLETE=1

    show_summary
}

main "$@"
