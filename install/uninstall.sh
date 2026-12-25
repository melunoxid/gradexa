
#!/usr/bin/env bash

# ============================================================
# GRADEXA UNINSTALLER
# Version : 1.0.0
# Compatible with : Gradexa Installer 1.1.0
# OS : Ubuntu 24.04 LTS
# ============================================================

set -Eeuo pipefail

# ============================================================
# PATH AND DATABASE CONFIGURATION
# Must match installer.sh
# ============================================================

WEB_ROOT="/var/www/gradexa"
SOURCE_ROOT="/opt/gradexa/source"
BACKUP_ROOT="/var/backups/gradexa"

DB_NAME="gradexa"
DB_USER="gradexa_user"

NGINX_AVAILABLE="/etc/nginx/sites-available/gradexa"
NGINX_ENABLED="/etc/nginx/sites-enabled/gradexa"
NGINX_DEFAULT="/etc/nginx/sites-enabled/default"

PHP_CONFIG="/etc/php/8.3/fpm/conf.d/99-gradexa.ini"

DEFAULT_SITE_BACKUP="/root/gradexa-default-nginx.backup"

REMOVE_DATABASE=0
REMOVE_BACKUP=0

# ============================================================
# COLORS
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
# ROOT CHECK
# ============================================================

check_root() {
    if [[ "$EUID" -ne 0 ]]; then
        error "Jalankan uninstaller sebagai root."
        exit 1
    fi
}

# ============================================================
# INSTALLATION DETECTION
# ============================================================

check_gradexa_installation() {
    local markers=0

    info "Memeriksa instalasi Gradexa..."

    [[ -f "$WEB_ROOT/index.php" ]] && ((markers+=1))
    [[ -f "$WEB_ROOT/.env" ]] && ((markers+=1))
    [[ -f "$NGINX_AVAILABLE" ]] && ((markers+=1))
    [[ -d "$SOURCE_ROOT/.git" ]] && ((markers+=1))

    if (( markers < 2 )); then
        error "Instalasi Gradexa tidak ditemukan atau penanda instalasinya tidak cukup."
        error "Tidak ada file yang dihapus."
        exit 1
    fi

    # Hindari menghapus lokasi yang ternyata merupakan symlink.
    for path in "$WEB_ROOT" "$SOURCE_ROOT" "$BACKUP_ROOT"; do
        if [[ -L "$path" ]]; then
            error "Lokasi berikut merupakan symbolic link: $path"
            error "Uninstaller dihentikan demi keamanan."
            exit 1
        fi
    done

    success "Penanda instalasi Gradexa ditemukan."
    info "Web root: $WEB_ROOT"
    info "Source  : $SOURCE_ROOT"
}

# ============================================================
# YES / NO INPUT
# Return 0 = YES
# Return 1 = NO
# Return 2 = INPUT ERROR
# ============================================================

ask_yes_no() {
    local prompt="$1"
    local answer

    while true; do
        echo
        read -r -p "$prompt (Y/N): " answer || {
            error "Input tidak dapat dibaca."
            return 2
        }

        answer="${answer^^}"

        case "$answer" in
            Y)
                return 0
                ;;
            N)
                return 1
                ;;
            *)
                warning "Masukkan Y atau N."
                ;;
        esac
    done
}

# ============================================================
# CONFIRMATION
# ============================================================

confirm_uninstallation() {
    echo
    echo "=========================================="
    echo "          GRADEXA UNINSTALLER"
    echo "=========================================="
    echo

    info "Instalasi Gradexa ditemukan."

    if ! ask_yes_no "Apakah Anda yakin ingin menguninstall Gradexa?"; then
        warning "Uninstall dibatalkan."
        exit 0
    fi

    echo
    warning "Konfirmasi terakhir diperlukan."

    if ! ask_yes_no "Apakah Anda yakin ingin menguninstall Gradexa?"; then
        warning "Uninstall dibatalkan."
        exit 0
    fi

    success "Konfirmasi uninstall berhasil."
}

# ============================================================
# OPTIONAL REMOVAL SETTINGS
# ============================================================

get_removal_options() {
    echo
    echo "=========================================="
    echo "          DATA REMOVAL OPTIONS"
    echo "=========================================="

    if ask_yes_no "Maukah menghapus database Gradexa?"; then
        REMOVE_DATABASE=1
    else
        REMOVE_DATABASE=0
    fi

    if ask_yes_no "Maukah menghapus backup Gradexa?"; then
        REMOVE_BACKUP=1
    else
        REMOVE_BACKUP=0
    fi

    echo
    echo "=========================================="
    echo "          UNINSTALL SUMMARY"
    echo "=========================================="

    if [[ "$REMOVE_DATABASE" == "1" ]]; then
        echo "Database       : AKAN DIHAPUS"
        echo "Database User  : AKAN DIHAPUS"
    else
        echo "Database       : DIPERTAHANKAN"
        echo "Database User  : DIPERTAHANKAN"
    fi

    if [[ "$REMOVE_BACKUP" == "1" ]]; then
        echo "Backup         : AKAN DIHAPUS"
    else
        echo "Backup         : DIPERTAHANKAN"
    fi

    echo "Aplikasi       : AKAN DIHAPUS"
    echo "Source         : AKAN DIHAPUS"
    echo "Konfigurasi    : AKAN DIHAPUS"
    echo "Paket sistem   : DIPERTAHANKAN"
    echo "Sertifikat SSL : DIPERTAHANKAN"

    echo
}

# ============================================================
# SAFE DIRECTORY REMOVAL
# ============================================================

remove_directory() {
    local target="$1"
    local expected="$2"
    local resolved

    if [[ ! -e "$target" ]]; then
        info "Direktori tidak ditemukan, dilewati: $target"
        return 0
    fi

    if [[ -L "$target" || ! -d "$target" ]]; then
        warning "Bukan direktori biasa, tidak dihapus: $target"
        return 1
    fi

    resolved=$(realpath -m -- "$target")

    if [[ "$resolved" != "$expected" ]]; then
        error "Validasi lokasi gagal: $target"
        return 1
    fi

    rm -rf -- "$expected"

    success "Direktori dihapus: $expected"
}

# ============================================================
# DATABASE REMOVAL
# ============================================================

remove_database() {
    if [[ "$REMOVE_DATABASE" != "1" ]]; then
        info "Database dipertahankan."
        return 0
    fi

    info "Menghapus database Gradexa..."

    if ! command -v mariadb >/dev/null 2>&1; then
        warning "MariaDB client tidak ditemukan."
        warning "Database tidak dapat dihapus."
        return 1
    fi

    if ! systemctl is-active --quiet mariadb; then
        warning "Layanan MariaDB tidak aktif."
        warning "Database tidak dapat dihapus."
        return 1
    fi

    if mariadb -e "
        DROP DATABASE IF EXISTS \`${DB_NAME}\`;
        DROP USER IF EXISTS '${DB_USER}'@'localhost';
        FLUSH PRIVILEGES;
    "; then
        success "Database dan user database berhasil dihapus."
    else
        error "Gagal menghapus database."
        return 1
    fi
}

# ============================================================
# NGINX CONFIGURATION REMOVAL
# ============================================================

remove_nginx_configuration() {
    info "Menghapus konfigurasi Nginx Gradexa..."

    # Hanya hapus symlink yang benar-benar dibuat oleh installer.
    if [[ -L "$NGINX_ENABLED" ]]; then
        if [[ "$(readlink "$NGINX_ENABLED")" == "$NGINX_AVAILABLE" ]]; then
            rm -f -- "$NGINX_ENABLED"
            success "Symlink Nginx Gradexa dihapus."
        else
            warning "Symlink Nginx memiliki target berbeda. Tidak dihapus."
        fi
    elif [[ -e "$NGINX_ENABLED" ]]; then
        warning "Konfigurasi enabled bukan symlink yang dikenali. Tidak dihapus."
    fi

    if [[ -f "$NGINX_AVAILABLE" && ! -L "$NGINX_AVAILABLE" ]]; then
        rm -f -- "$NGINX_AVAILABLE"
        success "Konfigurasi Nginx Gradexa dihapus."
    fi

    # Pulihkan konfigurasi default yang disimpan installer.
    if [[ -e "$DEFAULT_SITE_BACKUP" || -L "$DEFAULT_SITE_BACKUP" ]]; then
        if [[ ! -e "$NGINX_DEFAULT" && ! -L "$NGINX_DEFAULT" ]]; then
            cp -a "$DEFAULT_SITE_BACKUP" "$NGINX_DEFAULT"
            rm -f -- "$DEFAULT_SITE_BACKUP"
            success "Konfigurasi Nginx default berhasil dipulihkan."
        else
            warning "Konfigurasi default sudah ada."
            warning "Backup Nginx lama dipertahankan: $DEFAULT_SITE_BACKUP"
        fi
    fi

    if command -v nginx >/dev/null 2>&1; then
        if nginx -t; then
            if systemctl is-active --quiet nginx; then
                systemctl reload nginx
                success "Nginx berhasil dimuat ulang."
            else
                warning "Nginx tidak aktif. Reload dilewati."
            fi
        else
            warning "Konfigurasi Nginx tidak valid setelah penghapusan."
            warning "Nginx tidak dimuat ulang."
        fi
    fi
}

# ============================================================
# PHP CONFIGURATION REMOVAL
# ============================================================

remove_php_configuration() {
    info "Menghapus konfigurasi PHP Gradexa..."

    if [[ -f "$PHP_CONFIG" && ! -L "$PHP_CONFIG" ]]; then
        rm -f -- "$PHP_CONFIG"
        success "Konfigurasi PHP Gradexa dihapus."
    else
        info "Konfigurasi PHP Gradexa tidak ditemukan."
    fi

    if systemctl is-active --quiet php8.3-fpm; then
        if systemctl restart php8.3-fpm; then
            success "PHP-FPM berhasil dimuat ulang."
        else
            warning "PHP-FPM gagal direstart."
        fi
    fi
}

# ============================================================
# APPLICATION REMOVAL
# ============================================================

remove_application() {
    info "Menghapus aplikasi Gradexa..."

    remove_directory "$WEB_ROOT" "/var/www/gradexa" || true
    remove_directory "$SOURCE_ROOT" "/opt/gradexa/source" || true
}

# ============================================================
# BACKUP REMOVAL
# ============================================================

remove_backup() {
    if [[ "$REMOVE_BACKUP" != "1" ]]; then
        info "Backup Gradexa dipertahankan."
        return 0
    fi

    info "Menghapus backup Gradexa..."

    remove_directory "$BACKUP_ROOT" "/var/backups/gradexa"
}

# ============================================================
# FINAL SUMMARY
# ============================================================

show_summary() {
    echo
    echo "=========================================="
    echo "       GRADEXA UNINSTALLATION COMPLETE"
    echo "=========================================="
    echo

    success "Proses uninstall Gradexa selesai."

    if [[ "$REMOVE_DATABASE" == "1" ]]; then
        echo "Database       : Diminta untuk dihapus"
    else
        echo "Database       : Dipertahankan"
    fi

    if [[ "$REMOVE_BACKUP" == "1" ]]; then
        echo "Backup         : Diminta untuk dihapus"
    else
        echo "Backup         : Dipertahankan"
    fi

    echo "Aplikasi       : Penghapusan diproses"
    echo "Source         : Penghapusan diproses"
    echo "Paket sistem   : Tetap terpasang"
    echo "Sertifikat SSL : Tetap dipertahankan"

    echo
    warning "Periksa pesan di atas untuk mengetahui jika ada komponen yang gagal dihapus."
}

# ============================================================
# MAIN
# ============================================================

main() {
    check_root
    check_gradexa_installation

    # Semua konfirmasi dan pilihan dilakukan sebelum penghapusan.
    confirm_uninstallation
    get_removal_options

    echo
    warning "Memulai proses penghapusan Gradexa..."

    remove_database || true
    remove_nginx_configuration
    remove_php_configuration
    remove_application
    remove_backup || true

    show_summary
}

main "$@"
