
#!/usr/bin/env bash

# =========================================================
# GRADEXA INSTALLER
# Version : 1.0.0
# OS      : Ubuntu 24.04 LTS
# Author  : Melunox
# =========================================================

set -Eeuo pipefail

REPO_URL="https://github.com/melunoxid/gradexa.git"

SOURCE_DIR=""
LOCAL_REPO=""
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

INSTALL_STARTED=0
INSTALL_COMPLETE=0

CREATED_DB=0
CREATED_DB_USER=0
CREATED_WEBROOT=0
CREATED_SOURCE=0
CREATED_NGINX_CONFIG=0
CREATED_PHP_CONFIG=0

DEFAULT_SITE_DISABLED=0
DEFAULT_SITE_BACKUP=""

# =========================================================
# COLORS
# =========================================================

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

# =========================================================
# CLEANUP
# =========================================================

rollback() {
    warning "Menjalankan rollback instalasi Gradexa..."

    if [[ "$CREATED_NGINX_CONFIG" == "1" ]]; then
        rm -f /etc/nginx/sites-enabled/gradexa
        rm -f /etc/nginx/sites-available/gradexa
    fi

    if [[ "$CREATED_PHP_CONFIG" == "1" ]]; then
        rm -f /etc/php/8.3/fpm/conf.d/99-gradexa.ini
    fi

    if [[ "$DEFAULT_SITE_DISABLED" == "1" ]]; then
        if [[ -n "$DEFAULT_SITE_BACKUP" && -e "$DEFAULT_SITE_BACKUP" ]]; then
            mv "$DEFAULT_SITE_BACKUP" /etc/nginx/sites-enabled/default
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

    warning "Rollback selesai. Paket sistem yang sudah dipasang tidak dihapus."
}

on_exit() {
    local status=$?

    trap - EXIT

    if [[ "$status" -ne 0 && "$INSTALL_STARTED" == "1" && "$INSTALL_COMPLETE" == "0" ]]; then
        error "Instalasi gagal pada proses sebelumnya."
        rollback
    fi

    exit "$status"
}

trap on_exit EXIT

# =========================================================
# BASIC CHECK
# =========================================================

check_root() {
    if [[ "$EUID" -ne 0 ]]; then
        error "Jalankan installer sebagai root."
        echo "Contoh: sudo bash installer.sh"
        exit 1
    fi
}

check_os() {
    if [[ ! -f /etc/os-release ]]; then
        error "Tidak dapat mendeteksi sistem operasi."
        exit 1
    fi

    source /etc/os-release

    if [[ "$ID" != "ubuntu" || "$VERSION_ID" != "24.04" ]]; then
        error "Installer ini hanya mendukung Ubuntu 24.04 LTS."
        exit 1
    fi

    success "Ubuntu 24.04 LTS terdeteksi."
}

check_existing_installation() {
    if [[ -e "$WEB_ROOT" ]]; then
        error "Direktori $WEB_ROOT sudah ada."
        exit 1
    fi

    if [[ -e "$SOURCE_ROOT" ]]; then
        error "Direktori $SOURCE_ROOT sudah ada."
        exit 1
    fi

    if [[ -e /etc/nginx/sites-available/gradexa ]]; then
        error "Konfigurasi Nginx Gradexa sudah ada."
        exit 1
    fi
}

install_base_packages() {
    info "Memasang dependensi dasar..."

    apt-get update

    apt-get install -y \
        ca-certificates \
        curl \
        git \
        openssl \
        iproute2 \
        gnupg

    success "Dependensi dasar terpasang."
}

check_internet() {
    info "Memeriksa koneksi internet..."

    if ! curl -4 -fsS --max-time 10 https://github.com >/dev/null; then
        error "Tidak dapat mengakses GitHub."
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

check_resources() {
    local ram
    local disk

    ram=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
    disk=$(df -BG / | awk 'NR==2 {gsub("G","",$2); print $2}')

    info "RAM terdeteksi: ${ram} MB"
    info "Disk root terdeteksi: ${disk} GB"

    if (( ram < 1024 )); then
        warning "RAM kurang dari 1 GB. Instalasi tetap dilanjutkan."
    fi

    if (( disk < 10 )); then
        error "Storage root minimal 10 GB."
        exit 1
    fi
}

# =========================================================
# USER INPUT
# =========================================================

get_public_ip() {
    local detected_ip=""

    detected_ip=$(curl -4 -fsS --max-time 8 https://api.ipify.org 2>/dev/null || true)

    if [[ -z "$detected_ip" ]]; then
        detected_ip=$(hostname -I | awk '{print $1}')
    fi

    echo "$detected_ip"
}

get_installation_settings() {
    local detected_ip

    detected_ip=$(get_public_ip)

    echo
    echo "=========================================="
    echo "         GRADEXA INSTALLATION"
    echo "=========================================="

    echo
    read -rp "Domain Gradexa (kosongkan untuk IP): " DOMAIN

    if [[ -z "$DOMAIN" ]]; then
        if [[ -z "$detected_ip" ]]; then
            error "IP tidak terdeteksi."
            exit 1
        fi

        APP_URL="http://${detected_ip}"
    else
        DOMAIN="${DOMAIN,,}"

        if [[ ! "$DOMAIN" =~ ^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$ ]]; then
            error "Format domain tidak valid."
            exit 1
        fi

        if [[ "$DOMAIN" == *..* || "$DOMAIN" == *-*.* ]]; then
            error "Format domain tidak valid."
            exit 1
        fi

        APP_URL="http://${DOMAIN}"

        echo
        read -rp "Email untuk SSL Let's Encrypt: " EMAIL

        if [[ ! "$EMAIL" =~ ^[^[:space:]@]+@[^[:space:]@]+\.[^[:space:]@]+$ ]]; then
            error "Format email tidak valid."
            exit 1
        fi
    fi

    echo
    info "URL aplikasi: $APP_URL"
}

# =========================================================
# INSTALL PACKAGES
# =========================================================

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

# =========================================================
# REPOSITORY
# =========================================================

prepare_source() {
    info "Menyiapkan source code Gradexa..."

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

        git -C "$SOURCE_ROOT" sparse-checkout set app database installer

        SOURCE_DIR="$SOURCE_ROOT"
    fi

    if [[ ! -f "$SOURCE_DIR/app/index.php" ]]; then
        error "File app/index.php tidak ditemukan."
        exit 1
    fi

    if [[ ! -f "$SOURCE_DIR/app/.env.example" ]]; then
        error "File app/.env.example tidak ditemukan."
        exit 1
    fi

    if [[ ! -f "$SOURCE_DIR/database/schema.sql" ]]; then
        error "File database/schema.sql tidak ditemukan."
        exit 1
    fi

    if [[ ! -f "$SOURCE_DIR/database/seed.sql" ]]; then
        error "File database/seed.sql tidak ditemukan."
        exit 1
    fi

    success "Source code Gradexa siap."
}

# =========================================================
# DATABASE
# =========================================================

setup_database() {
    info "Menyiapkan database..."

    if mariadb -Nse \
        "SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME='${DB_NAME}';" \
        | grep -q .; then
        error "Database ${DB_NAME} sudah ada."
        exit 1
    fi

    if mariadb -Nse \
        "SELECT User FROM mysql.user WHERE User='${DB_USER}' AND Host='localhost';" \
        | grep -q .; then
        error "Database user ${DB_USER} sudah ada."
        exit 1
    fi

    DB_PASSWORD=$(openssl rand -hex 32)

    mariadb -e "CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    CREATED_DB=1

    mariadb -e "
        CREATE USER '${DB_USER}'@'localhost'
        IDENTIFIED BY '${DB_PASSWORD}';

        GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.*
        TO '${DB_USER}'@'localhost';

        FLUSH PRIVILEGES;
    "

    CREATED_DB_USER=1

    info "Mengimpor schema.sql..."
    mariadb "$DB_NAME" < "$SOURCE_DIR/database/schema.sql"

    info "Mengimpor seed.sql..."
    mariadb "$DB_NAME" < "$SOURCE_DIR/database/seed.sql"

    success "Database berhasil disiapkan."
}

# =========================================================
# ENVIRONMENT
# =========================================================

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
        error "Variabel ${key} tidak ditemukan dalam .env."
        return 1
    fi

    sed -i "s|^${key}=.*|${key}=${escaped}|" "$file"
}

setup_environment() {
    info "Mengatur file .env..."

    cp "$WEB_ROOT/.env.example" "$WEB_ROOT/.env"

    set_env_value "APP_NAME" "Gradexa" "$WEB_ROOT/.env"
    set_env_value "APP_ENV" "production" "$WEB_ROOT/.env"
    set_env_value "APP_DEBUG" "false" "$WEB_ROOT/.env"
    set_env_value "APP_URL" "$APP_URL" "$WEB_ROOT/.env"

    set_env_value "DB_HOST" "localhost" "$WEB_ROOT/.env"
    set_env_value "DB_PORT" "3306" "$WEB_ROOT/.env"
    set_env_value "DB_DATABASE" "$DB_NAME" "$WEB_ROOT/.env"
    set_env_value "DB_USERNAME" "$DB_USER" "$WEB_ROOT/.env"
    set_env_value "DB_PASSWORD" "$DB_PASSWORD" "$WEB_ROOT/.env"

    chown root:www-data "$WEB_ROOT/.env"
    chmod 640 "$WEB_ROOT/.env"

    success "File .env berhasil dikonfigurasi."
}

# =========================================================
# WEB ROOT
# =========================================================

deploy_application() {
    info "Menyalin file aplikasi..."

    mkdir -p "$WEB_ROOT"
    CREATED_WEBROOT=1

    cp -a "$SOURCE_DIR/app/." "$WEB_ROOT/"

    chown -R root:www-data "$WEB_ROOT"

    find "$WEB_ROOT" -type d -exec chmod 755 {} \;
    find "$WEB_ROOT" -type f -exec chmod 644 {} \;

    chmod 640 "$WEB_ROOT/.env"

    success "Aplikasi berhasil disalin."
}

# =========================================================
# ADMIN ACCOUNT
# =========================================================

setup_admin() {
    local admin_username
    local admin_name
    local admin_password
    local admin_hash
    local sql_file

    echo
    echo "=========================================="
    echo "         ADMINISTRATOR SETUP"
    echo "=========================================="

    read -rp "Username administrator: " admin_username
    read -rp "Nama administrator: " admin_name

    if [[ ! "$admin_username" =~ ^[a-zA-Z0-9_.-]{3,50}$ ]]; then
        error "Username harus 3-50 karakter."
        exit 1
    fi

    if [[ -z "$admin_name" || ${#admin_name} -gt 100 ]]; then
        error "Nama administrator tidak valid."
        exit 1
    fi

    while true; do
        read -rsp "Password administrator (minimal 12 karakter): " admin_password
        echo

        if (( ${#admin_password} < 12 )); then
            warning "Password minimal 12 karakter."
            continue
        fi

        read -rsp "Ulangi password: " admin_password_confirm
        echo

        if [[ "$admin_password" == "$admin_password_confirm" ]]; then
            break
        fi

        warning "Password tidak sama."
    done

    admin_hash=$(ADMIN_PASSWORD="$admin_password" php -r '
        echo password_hash(getenv("ADMIN_PASSWORD"), PASSWORD_DEFAULT);
    ')

    unset admin_password admin_password_confirm

    if [[ -z "$admin_hash" ]]; then
        error "Gagal membuat password hash."
        exit 1
    fi

    # Escape SQL string
    admin_username=${admin_username//\\/\\\\}
    admin_username=${admin_username//\'/\'\'}

    admin_name=${admin_name//\\/\\\\}
    admin_name=${admin_name//\'/\'\'}

    sql_file=$(mktemp)

    chmod 600 "$sql_file"

    cat > "$sql_file" <<SQL
INSERT INTO admin_users
(username, password, nama, role, is_active)
VALUES
('${admin_username}', '${admin_hash}', '${admin_name}', 'admin', 1);
SQL

    mariadb "$DB_NAME" < "$sql_file"

    rm -f "$sql_file"

    success "Administrator berhasil dibuat."
}

# =========================================================
# NGINX
# =========================================================

prepare_nginx_default() {
    local enabled_dir="/etc/nginx/sites-enabled"
    local item

    mkdir -p "$enabled_dir"

    shopt -s nullglob

    for item in "$enabled_dir"/*; do
        if [[ "$(basename "$item")" == "default" ]]; then
            DEFAULT_SITE_BACKUP="/etc/nginx/sites-enabled/default.gradexa-backup"

            if [[ -e "$DEFAULT_SITE_BACKUP" ]]; then
                error "Backup konfigurasi default Nginx sudah ada."
                exit 1
            fi

            mv "$item" "$DEFAULT_SITE_BACKUP"
            DEFAULT_SITE_DISABLED=1
        else
            error "Ada konfigurasi Nginx lain: $item"
            error "Gunakan VPS kosong untuk instalasi ini."
            exit 1
        fi
    done

    shopt -u nullglob
}

configure_nginx() {
    local server_name

    info "Mengatur Nginx..."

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

    location = /403.html {
        internal;
    }

    location = /404.html {
        internal;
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

# =========================================================
# SSL
# =========================================================

configure_ssl() {
    if [[ -z "$DOMAIN" ]]; then
        warning "SSL dilewati karena menggunakan IP address."
        return 0
    fi

    info "Memeriksa DNS domain..."

    local resolved_ip

    resolved_ip=$(getent ahostsv4 "$DOMAIN" | awk 'NR==1 {print $1}' || true)

    if [[ -z "$resolved_ip" ]]; then
        warning "Domain belum dapat di-resolve. SSL dilewati."
        return 0
    fi

    local public_ip
    public_ip=$(get_public_ip)

    if [[ -n "$public_ip" && "$resolved_ip" != "$public_ip" ]]; then
        warning "DNS domain belum mengarah ke IP VPS."
        warning "SSL dilewati. Kamu dapat menjalankan Certbot setelah DNS benar."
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

        set_env_value "APP_URL" "$APP_URL" "$WEB_ROOT/.env"

        success "SSL berhasil dipasang."
    else
        warning "SSL gagal dipasang. Website tetap tersedia melalui HTTP."
    fi
}

# =========================================================
# BACKUP DIRECTORY
# =========================================================

setup_backup_directory() {
    mkdir -p "$BACKUP_ROOT"

    chown root:root "$BACKUP_ROOT"
    chmod 750 "$BACKUP_ROOT"

    success "Direktori backup dibuat."
}

# =========================================================
# FINAL CHECK
# =========================================================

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

    if [[ ! -f "$WEB_ROOT/index.php" ]]; then
        error "index.php tidak ditemukan."
        exit 1
    fi

    if [[ ! -f "$WEB_ROOT/.env" ]]; then
        error ".env tidak ditemukan."
        exit 1
    fi

    success "Semua pemeriksaan dasar berhasil."
}

# =========================================================
# INSTALLATION SUMMARY
# =========================================================

show_summary() {
    echo
    echo "=========================================="
    echo "       GRADEXA INSTALLATION COMPLETE"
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
    warning "Jangan bagikan file .env kepada siapa pun."

    echo
    success "Gradexa berhasil diinstal!"
    echo
}

# =========================================================
# MAIN
# =========================================================

main() {
    echo
    echo "=========================================="
    echo "        GRADEXA INSTALLER v1.0.0"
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
