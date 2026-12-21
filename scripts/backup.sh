#!/usr/bin/env bash
# Cadangan harian VBAT: dump MySQL (snapshot konsisten) + storage/app.
#
# Pakai (cron, sebagai user web, mis. www):
#   BACKUP_DIR=/www/backup/vbat scripts/backup.sh
#
# Variabel (semuanya opsional kecuali BACKUP_DIR):
#   BACKUP_DIR   folder tujuan, di luar folder web (wajib)
#   APP_DIR      folder aplikasi (bawaan: satu tingkat di atas scripts/)
#   KEEP_DAYS    lama simpan dalam hari (bawaan: 14)
#   COPY_TO      salinan ke luar server: folder lokal/mount, atau user@host:/folder (lewat rsync)
#
# Kata sandi database dibaca dari .env, ditaruh di berkas sementara berizin 600, dan tidak pernah
# muncul di argumen perintah maupun keluaran. Kode keluar bukan nol bila ada langkah yang gagal.
# Cadangan lama baru dihapus setelah cadangan hari ini lengkap dan terverifikasi.
set -euo pipefail
umask 077

APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
KEEP_DAYS="${KEEP_DAYS:-14}"
TODAY="$(date +%F)"
OPT_FILE=""
WORK=""

fail() { echo "GAGAL: $*" >&2; exit 1; }
cleanup() { [ -z "$OPT_FILE" ] || rm -f "$OPT_FILE"; [ -z "$WORK" ] || rm -rf "$WORK"; }
trap cleanup EXIT
trap 'echo "GAGAL: perintah di baris $LINENO berhenti dengan galat." >&2' ERR

[ -n "${BACKUP_DIR:-}" ] || fail "BACKUP_DIR belum diisi."
[[ "$KEEP_DAYS" =~ ^[0-9]+$ ]] && [ "$KEEP_DAYS" -ge 1 ] || fail "KEEP_DAYS harus bilangan bulat >= 1."
[ -f "$APP_DIR/.env" ] || fail "$APP_DIR/.env tidak ditemukan."
[ -d "$APP_DIR/storage/app" ] || fail "$APP_DIR/storage/app tidak ditemukan."
command -v mysqldump >/dev/null || fail "mysqldump tidak terpasang."
command -v flock >/dev/null || fail "flock tidak terpasang."

# Membaca satu kunci dari .env tanpa menjalankan isinya (bukan 'source'); tanda kutip luar dibuang.
env_value() {
    local line
    line="$(grep -E "^$1=" "$APP_DIR/.env" | tail -n 1 || true)"
    line="${line#*=}"
    line="${line%$'\r'}"
    if [[ "$line" =~ ^\"(.*)\"$ ]] || [[ "$line" =~ ^\'(.*)\'$ ]]; then line="${BASH_REMATCH[1]}"; fi
    printf '%s' "$line"
}

[ "$(env_value DB_CONNECTION)" = "mysql" ] || fail "DB_CONNECTION di .env bukan mysql."
DB_NAME="$(env_value DB_DATABASE)"
DB_USER="$(env_value DB_USERNAME)"
[ -n "$DB_NAME" ] && [ -n "$DB_USER" ] || fail "DB_DATABASE atau DB_USERNAME kosong di .env."

mkdir -p "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.backup.lock"
flock -n 9 || fail "cadangan lain sedang berjalan."

# Berkas opsi MySQL: kata sandi hanya ada di sini. Nilai dikutip; \ dan " di-escape.
PASS="$(env_value DB_PASSWORD)"
PASS="${PASS//\\/\\\\}"
PASS="${PASS//\"/\\\"}"
OPT_FILE="$(mktemp)"
{
    echo "[client]"
    echo "user=\"$DB_USER\""
    echo "password=\"$PASS\""
    echo "host=\"$(env_value DB_HOST)\""
    [ -z "$(env_value DB_PORT)" ] || echo "port=\"$(env_value DB_PORT)\""
    [ -z "$(env_value DB_SOCKET)" ] || echo "socket=\"$(env_value DB_SOCKET)\""
} >"$OPT_FILE"

# Disimpan dulu di folder kerja; baru dipindah ke nama akhir setelah lolos pemeriksaan.
WORK="$(mktemp -d "$BACKUP_DIR/.work.XXXXXX")"
DB_FILE="vbat-db-$TODAY.sql.gz"
STORAGE_FILE="vbat-storage-$TODAY.tar.gz"

# Hanya InnoDB yang konsisten dengan --single-transaction; Laravel membuat semua tabel dengan InnoDB.
DUMP_OPTS=(--single-transaction --quick --routines --triggers --events --default-character-set=utf8mb4)
# MySQL 8 meminta hak PROCESS untuk tablespace, dan kita tidak memerlukannya.
if mysqldump --help 2>/dev/null | grep -q -- '--no-tablespaces'; then DUMP_OPTS+=(--no-tablespaces); fi

echo "[$(date +%T)] dump database..."
mysqldump --defaults-extra-file="$OPT_FILE" "${DUMP_OPTS[@]}" -- "$DB_NAME" | gzip -9 >"$WORK/$DB_FILE"
gzip -t "$WORK/$DB_FILE" || fail "berkas dump rusak."
# mysqldump menulis baris ini hanya bila dump selesai sampai akhir.
gzip -dc "$WORK/$DB_FILE" | tail -c 300 | grep -q 'Dump completed' || fail "dump database tidak lengkap."

echo "[$(date +%T)] arsip storage/app..."
tar_rc=0
tar -czf "$WORK/$STORAGE_FILE" -C "$APP_DIR/storage" app || tar_rc=$?
# Kode 1 = ada berkas yang berubah saat dibaca (unggahan baru): peringatan, bukan kegagalan.
[ "$tar_rc" -le 1 ] || fail "tar gagal (kode $tar_rc)."
[ "$tar_rc" -eq 0 ] || echo "PERINGATAN: ada berkas storage yang berubah saat diarsipkan." >&2
tar -tzf "$WORK/$STORAGE_FILE" >/dev/null || fail "arsip storage rusak."

mv -f "$WORK/$DB_FILE" "$BACKUP_DIR/$DB_FILE"
mv -f "$WORK/$STORAGE_FILE" "$BACKUP_DIR/$STORAGE_FILE"

if [ -n "${COPY_TO:-}" ]; then
    echo "[$(date +%T)] salin ke luar server..."
    if [[ "$COPY_TO" == *:* ]]; then
        command -v rsync >/dev/null || fail "rsync tidak terpasang."
        rsync -a -- "$BACKUP_DIR/$DB_FILE" "$BACKUP_DIR/$STORAGE_FILE" "$COPY_TO/"
    else
        [ -d "$COPY_TO" ] || fail "COPY_TO ($COPY_TO) bukan folder."
        cp -f -- "$BACKUP_DIR/$DB_FILE" "$BACKUP_DIR/$STORAGE_FILE" "$COPY_TO/"
    fi
fi

# Pembersihan paling akhir: sampai di sini cadangan hari ini sudah lengkap. Tanggal diambil dari nama berkas.
CUTOFF="$(date -d "$((KEEP_DAYS - 1)) days ago" +%F)"
for f in "$BACKUP_DIR"/vbat-db-????-??-??.sql.gz "$BACKUP_DIR"/vbat-storage-????-??-??.tar.gz; do
    [ -e "$f" ] || continue
    day="$(basename "$f" | grep -oE '[0-9]{4}-[0-9]{2}-[0-9]{2}')"
    if [[ "$day" < "$CUTOFF" ]]; then rm -f -- "$f"; fi
done

echo "OK: $BACKUP_DIR/$DB_FILE ($(du -h "$BACKUP_DIR/$DB_FILE" | cut -f1)), $BACKUP_DIR/$STORAGE_FILE ($(du -h "$BACKUP_DIR/$STORAGE_FILE" | cut -f1))"
