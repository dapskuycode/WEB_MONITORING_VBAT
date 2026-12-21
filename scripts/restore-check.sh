#!/usr/bin/env bash
# Uji pulih: memulihkan cadangan TERBARU dari scripts/backup.sh ke database uji dan ke folder sementara.
#
# Pakai:
#   BACKUP_DIR=/www/backup/vbat scripts/restore-check.sh vbat_restore_check
#
# Argumen 1 (wajib): nama database uji. Tidak boleh sama dengan DB_DATABASE di .env, dan harus
# kosong (atau belum ada, lalu dibuat) supaya tidak ada tabel yang tertimpa karena salah ketik.
# Database live dan storage live tidak disentuh. Kata sandi tidak muncul di argumen maupun keluaran.
# Kode keluar bukan nol bila ada langkah yang gagal.
set -euo pipefail
umask 077

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
OPT_FILE=""
WORK=""

fail() { echo "GAGAL: $*" >&2; exit 1; }
cleanup() { [ -z "$OPT_FILE" ] || rm -f "$OPT_FILE"; [ -z "$WORK" ] || rm -rf "$WORK"; }
trap cleanup EXIT
trap 'echo "GAGAL: perintah di baris $LINENO berhenti dengan galat." >&2' ERR

TARGET_DB="${1:-}"
[ -n "$TARGET_DB" ] || fail "pakai: BACKUP_DIR=... $0 <nama_database_uji>"
[[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]] || fail "nama database hanya boleh huruf, angka, dan _."
[ -n "${BACKUP_DIR:-}" ] || fail "BACKUP_DIR belum diisi."
[ -f "$APP_DIR/.env" ] || fail "$APP_DIR/.env tidak ditemukan."
command -v mysql >/dev/null || fail "mysql tidak terpasang."

env_value() {
    local line
    line="$(grep -E "^$1=" "$APP_DIR/.env" | tail -n 1 || true)"
    line="${line#*=}"
    line="${line%$'\r'}"
    if [[ "$line" =~ ^\"(.*)\"$ ]] || [[ "$line" =~ ^\'(.*)\'$ ]]; then line="${BASH_REMATCH[1]}"; fi
    printf '%s' "$line"
}

LIVE_DB="$(env_value DB_DATABASE)"
[ -n "$LIVE_DB" ] || fail "DB_DATABASE kosong di .env."
[ "${TARGET_DB,,}" != "${LIVE_DB,,}" ] || fail "database uji tidak boleh sama dengan database live ($LIVE_DB)."

# Cadangan terbaru = nama berkas dengan tanggal terbesar; arsip storage harus berasal dari hari yang sama.
DB_FILE="$(ls -1 "$BACKUP_DIR"/vbat-db-????-??-??.sql.gz 2>/dev/null | sort | tail -n 1 || true)"
[ -n "$DB_FILE" ] || fail "tidak ada cadangan database di $BACKUP_DIR."
DAY="$(basename "$DB_FILE" | grep -oE '[0-9]{4}-[0-9]{2}-[0-9]{2}')"
STORAGE_FILE="$BACKUP_DIR/vbat-storage-$DAY.tar.gz"
[ -f "$STORAGE_FILE" ] || fail "arsip storage untuk $DAY tidak ada ($STORAGE_FILE)."
echo "Cadangan terbaru: $DAY"

PASS="$(env_value DB_PASSWORD)"
PASS="${PASS//\\/\\\\}"
PASS="${PASS//\"/\\\"}"
OPT_FILE="$(mktemp)"
{
    echo "[client]"
    echo "user=\"$(env_value DB_USERNAME)\""
    echo "password=\"$PASS\""
    echo "host=\"$(env_value DB_HOST)\""
    [ -z "$(env_value DB_PORT)" ] || echo "port=\"$(env_value DB_PORT)\""
    [ -z "$(env_value DB_SOCKET)" ] || echo "socket=\"$(env_value DB_SOCKET)\""
} >"$OPT_FILE"
run_mysql() { mysql --defaults-extra-file="$OPT_FILE" --default-character-set=utf8mb4 "$@"; }

gzip -t "$DB_FILE" || fail "dump rusak."
tar -tzf "$STORAGE_FILE" >/dev/null || fail "arsip storage rusak."

run_mysql -e "CREATE DATABASE IF NOT EXISTS \`$TARGET_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" \
    || fail "database $TARGET_DB tidak bisa dibuat; buat manual lalu ulangi."
EXISTING="$(run_mysql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$TARGET_DB'")"
[ "$EXISTING" = "0" ] || fail "database $TARGET_DB sudah berisi $EXISTING tabel; pakai database kosong."

echo "Memulihkan database ke $TARGET_DB..."
gzip -dc "$DB_FILE" | run_mysql "$TARGET_DB"

TABLES="$(run_mysql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$TARGET_DB'")"
MIGRATIONS="$(run_mysql -N -B "$TARGET_DB" -e "SELECT COUNT(*) FROM migrations")"
USERS="$(run_mysql -N -B "$TARGET_DB" -e "SELECT COUNT(*) FROM users")"
[ "$TABLES" -gt 0 ] && [ "$MIGRATIONS" -gt 0 ] || fail "hasil pulih kosong ($TABLES tabel, $MIGRATIONS migrasi)."

echo "Mengekstrak storage ke folder sementara..."
WORK="$(mktemp -d)"
tar -xzf "$STORAGE_FILE" -C "$WORK"
FILES="$(find "$WORK/app" -type f | wc -l)"
PDFS="$(find "$WORK/app" -type f -name '*.pdf' | wc -l)"

echo "OK: $TABLES tabel, $MIGRATIONS migrasi, $USERS pengguna, $FILES berkas storage ($PDFS PDF)."
echo "Database uji $TARGET_DB masih ada; hapus setelah selesai: DROP DATABASE $TARGET_DB;"
echo "Langkah manual: arahkan salinan aplikasi ke $TARGET_DB dan buka satu sertifikat PDF."
