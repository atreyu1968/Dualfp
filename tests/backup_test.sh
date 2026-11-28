#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
cd "$(dirname "${BASH_SOURCE[0]}")/.."
source ubuntu/backup-lib.sh
tmp=$(mktemp -d)
trap 'rm -rf -- "$tmp"' EXIT
root="$tmp/root"
mkdir -p "$root"/{etc/fpdual,etc/systemd/system,var/lib/fpdual/files,var/www/fpdual,usr/local/lib/fpdual}
printf 'fictitious config\n' > "$root/etc/fpdual/config.php"
printf '{"students":{"fictional":true}}\n' > "$root/var/lib/fpdual/data.json"
printf 'fictitious document\n' > "$root/var/lib/fpdual/files/document"
printf 'old code\n' > "$root/var/www/fpdual/index.php"
printf 'old worker\n' > "$root/usr/local/lib/fpdual/worker.php"
printf 'old unit\n' > "$root/etc/systemd/system/fpdual-worker.service"
printf 'old timer\n' > "$root/etc/systemd/system/fpdual-worker.timer"
archive=$(mktemp "$tmp/backup-XXXXXXXX.tar.gz")
fpdual_backup_create "$root" "$archive" etc/fpdual var/lib/fpdual var/www/fpdual usr/local/lib/fpdual etc/systemd/system/fpdual-worker.service etc/systemd/system/fpdual-worker.timer
[[ $(stat -c %a "$archive") == 600 ]]
echo 'OK copia privada verificada contra los originales'
mkdir "$tmp/restore"
tar -xzf "$archive" -C "$tmp/restore"
diff -r "$root" "$tmp/restore"
echo 'OK restauracion completa aislada conserva todos los bytes'
printf 'changed code\n' > "$root/var/www/fpdual/index.php"
printf 'new asset\n' > "$root/var/www/fpdual/new.js"
printf 'new revision\n' > "$root/usr/local/lib/fpdual/revision"
printf 'new private data\n' > "$root/var/lib/fpdual/data.json"
if fpdual_backup_verify "$root" "$archive" 2>/dev/null; then echo 'ERROR copia difiere y no se detecta' >&2; exit 1; fi
echo 'OK detecta diferencia con el original'
fpdual_restore_code "$root" "$archive" var/www/fpdual/new.js usr/local/lib/fpdual/revision
cmp "$root/var/www/fpdual/index.php" "$tmp/restore/var/www/fpdual/index.php"
[[ ! -e "$root/var/www/fpdual/new.js" && ! -e "$root/usr/local/lib/fpdual/revision" ]]
[[ $(cat "$root/var/lib/fpdual/data.json") == 'new private data' ]]
cmp "$root/etc/fpdual/config.php" "$tmp/restore/etc/fpdual/config.php"
echo 'OK rollback de codigo elimina nuevos archivos gestionados y conserva datos actuales'
printf 'corrupt' > "$tmp/bad"
if fpdual_backup_verify "$root" "$tmp/bad" 2>/dev/null; then exit 1; fi
echo 'OK copia corrupta rechazada'
