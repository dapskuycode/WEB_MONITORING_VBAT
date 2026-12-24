#!/usr/bin/env bash
# Cek asap sesudah deploy: hanya GET, tanpa login, tanpa rahasia. Tidak mengubah data apa pun.
#
# Pakai:
#   scripts/smoke-staging.sh http://157.173.97.6:8088
#   scripts/smoke-staging.sh https://<domain-produksi>
#
# Keluar 0 bila semua cek lulus, 1 bila ada yang gagal, 2 bila argumen salah atau curl tidak ada.
# Panduan dan arti tiap cek: docs/testing/smoke-staging.md

set -u

if [ $# -ne 1 ] || [ -z "$1" ]; then
    echo "Pakai: $0 <base-url>   contoh: $0 http://157.173.97.6:8088" >&2
    exit 2
fi
command -v curl >/dev/null 2>&1 || { echo "curl tidak ditemukan" >&2; exit 2; }

BASE="${1%/}"
BODY="$(mktemp)"
trap 'rm -f "$BODY"' EXIT
FAILED=0

# Teks yang hanya muncul bila halaman galat membocorkan isi kode (APP_DEBUG=true atau pengecualian mentah).
LEAKS=('Stack trace' 'Whoops' 'Illuminate\' 'vendor/laravel' 'Symfony\Component' 'SQLSTATE' '"exception":' '"trace":' 'APP_DEBUG' 'APP_KEY')

pass() { printf 'LULUS  %s\n' "$1"; }
fail() { printf 'GAGAL  %s: %s\n' "$1" "$2"; FAILED=1; }

# check <nama> <path> <kode-yang-diterima, dipisah spasi> [pola grep -E yang wajib ada di isi]...
check() {
    local name="$1" path="$2" accepted="$3" code marker problem=""
    shift 3
    code="$(curl -sS -o "$BODY" -w '%{http_code}' --max-time 20 -H 'Accept: text/html,application/json' "$BASE$path" 2>/dev/null)" || code="000"
    case " $accepted " in
        *" $code "*) ;;
        *) problem="GET $path memberi HTTP $code, diharapkan $accepted" ;;
    esac
    # Bocoran diperiksa pada setiap jawaban, juga pada 500 yang tidak terduga.
    for marker in "${LEAKS[@]}"; do
        if grep -qF -- "$marker" "$BODY"; then
            problem="${problem:+$problem; }GET $path membocorkan detail galat (ditemukan: $marker)"
            break
        fi
    done
    if [ -z "$problem" ]; then
        for marker in "$@"; do
            grep -qE -- "$marker" "$BODY" || { problem="GET $path tidak berisi pola $marker"; break; }
        done
    fi
    if [ -n "$problem" ]; then fail "$name" "$problem"; else pass "$name (HTTP $code)"; fi
}

echo "Cek asap: $BASE"
check "Hidup (/up)"             "/up"                          "200"
check "Kesehatan API"           "/api/v1/health"               "200" '"success": *true' '"status": *"ok"'
check "Halaman publik"          "/"                            "200"
check "Konfigurasi aplikasi"    "/api/v1/app-config"           "200" '"min_app_version"'
check "Mitra sponsor"           "/api/v1/sponsors/partners"    "200" '"status": *"success"'
# 404 wajar selama VBAT_ANDROID_SHA256 belum diisi; 500 atau bocoran tetap gagal.
check "Tautan aplikasi Android" "/.well-known/assetlinks.json" "200 404"
check "404 web tanpa bocoran"   "/smoke-halaman-tidak-ada-$$"  "404"
check "404 API tanpa bocoran"   "/api/v1/smoke-tidak-ada-$$"   "404"

if [ "$FAILED" -ne 0 ]; then
    echo "Hasil: GAGAL. Jangan buka akses pengguna sebelum diperbaiki."
    exit 1
fi
echo "Hasil: semua cek lulus."
