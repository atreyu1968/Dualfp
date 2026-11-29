#!/usr/bin/env bash
# DualFP Conecta A&G: actualizacion controlada de la version 4.0 RC3.
set -Eeuo pipefail
umask 077
[[ $EUID -eq 0 ]] || { echo 'Ejecute con sudo.' >&2; exit 1; }
EXPECTED_REV=''
if (( $# )); then
  [[ $# -eq 2 && "$1" == --revision && "$2" =~ ^[0-9a-f]{40}$ ]] || { echo 'Uso: sudo bash update.sh [--revision SHA_COMPLETO]' >&2; exit 1; }
  EXPECTED_REV=$2
fi
[[ -f /etc/fpdual/config.php && -f /var/www/fpdual/index.php && -d /var/lib/fpdual ]] || { echo 'No hay una instalacion existente. Use install.sh.' >&2; exit 1; }
exec 8>/run/lock/fpdual-update.lock
flock -n 8 || { echo 'Ya hay una actualizacion en curso.' >&2; exit 1; }
if ! command -v git >/dev/null; then
  apt-get update
  apt-get install -y git ca-certificates
fi
if ! command -v pdfsig >/dev/null; then
  apt-get update
  apt-get install -y poppler-utils
fi
command -v pdfsig >/dev/null || { echo 'No se pudo instalar pdfsig' >&2; exit 1; }
# mbstring is used by document batches and the public revision check.
if ! php -r 'exit(extension_loaded("mbstring")?0:1);'; then
  apt-get update
  apt-get install -y php-mbstring
fi
if ! command -v python3 >/dev/null || ! php -r 'exit(extension_loaded("pdo_sqlite")?0:1);'; then
  apt-get update
  apt-get install -y python3 php-sqlite3
fi
WORK=$(mktemp -d /tmp/fpdual-update.XXXXXX)
BACKUP=''
APACHE=0
TIMER=0
BORME_TIMER=0
CORPORATE_TIMER=0
DISCOVERY_TIMER=0
MAINT=0
MUTATING=0
NEW_FILES=()
DATA_LOCK=0
cleanup() {
  rc=$?
  trap - EXIT
  set +e
  if (( MAINT )); then
    if (( rc != 0 && MUTATING )); then
      echo "Error en actualizacion. Restaurando archivos de aplicacion desde $BACKUP" >&2
      # Puede haber arrancado Apache antes de fallar la activacion del temporizador.
      if [[ -f /etc/systemd/system/fpdual-discovery.timer ]]; then systemctl disable --now fpdual-discovery.timer && systemctl stop fpdual-discovery.service || { echo 'No se pudo detener prospección activa.' >&2; exit 1; }; fi
      systemctl disable --now fpdual-corporate.timer 2>/dev/null || true
      if [[ -f /etc/systemd/system/fpdual-corporate.service ]]; then systemctl stop fpdual-corporate.service || { echo 'No se pudo detener el trabajador corporativo.' >&2; exit 1; }; fi
      if ! systemctl stop fpdual-borme.timer fpdual-borme.service fpdual-worker.timer fpdual-worker.service apache2; then
        echo 'No se pudieron detener los servicios; no se sustituira codigo en caliente. Restaure desde la copia en mantenimiento.' >&2
        rm -rf -- "$WORK"
        exit 1
      fi
      fpdual_restore_code / "$BACKUP" "${NEW_FILES[@]}"
      if (( $? != 0 )); then
        echo 'Fallo de restauracion. Servicios detenidos; revise la copia privada.' >&2
        rm -rf -- "$WORK"
        exit 1
      fi
    fi
    if (( DATA_LOCK )); then flock -u 9; exec 9>&-; DATA_LOCK=0; fi
    systemctl daemon-reload || rc=1
    if (( APACHE )); then systemctl start apache2 || rc=1; fi
    if (( TIMER )); then systemctl start fpdual-worker.timer || rc=1; fi
    if (( BORME_TIMER )); then systemctl start fpdual-borme.timer || rc=1; fi
    if (( CORPORATE_TIMER )); then systemctl enable --now fpdual-corporate.timer || rc=1; fi
    if (( DISCOVERY_TIMER )); then systemctl enable --now fpdual-discovery.timer || rc=1; fi
  fi
  rm -rf -- "$WORK"
  if (( rc != 0 )); then echo "Actualizacion no completada. Copia: ${BACKUP:-no creada}" >&2; fi
  exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
git clone --depth 1 --branch main https://github.com/atreyu1968/Dualfp.git "$WORK/source"
cd "$WORK/source"
REV=$(git rev-parse HEAD)
# A pinned revision must match the current main checkout; never silently deploy a different commit.
if [[ -n "$EXPECTED_REV" && "$REV" != "$EXPECTED_REV" ]]; then
  echo "Revision descargada $REV distinta de la autorizada $EXPECTED_REV. No se modificara la aplicacion." >&2
  exit 1
fi
source ubuntu/backup-lib.sh
FILES=(index.php lib.php auth.php inbox.php prospecting.php mail_composer.php campaigns.php imports.php public_sources.php corporate_sources.php discovery.php panels.php portal.php teacher.php app.js style.css favicon.svg logo-dualfp.png logo-dualfp-cuadrado.png favicon-dualfp.png landing-hero-311.jpg landing-formacion-311.jpg landing-empleo-311.jpg landing-ayudas-311.jpg seed.json .htaccess)
for f in "${FILES[@]}" ubuntu/worker.php ubuntu/fpdual-worker.service ubuntu/fpdual-worker.timer ubuntu/fpdual-borme.service ubuntu/fpdual-borme.timer ubuntu/borme-worker.py tools/borme_candidates.py ubuntu/corporate-worker.php ubuntu/fpdual-corporate.service ubuntu/fpdual-corporate.timer ubuntu/discovery-worker.php ubuntu/fpdual-discovery.service ubuntu/fpdual-discovery.timer; do
  [[ -s "$f" && ! -L "$f" ]] || { echo "Archivo ausente o no valido: $f" >&2; exit 1; }
done
echo 'Validando revision descargada con las pruebas locales...'
bash tests/validate.sh || { echo 'Validacion fallida. No se ha modificado la instalacion.' >&2; exit 1; }
bash ubuntu/landing-assets.sh --check-source
apache2ctl configtest
for f in /usr/local/lib/fpdual/worker.php /etc/systemd/system/fpdual-worker.service /etc/systemd/system/fpdual-worker.timer; do
  [[ -f "$f" ]] || { echo "Instalacion previa incompleta: $f" >&2; exit 1; }
done
printf 'Revision descargada: %s\n' "$REV"
if [[ -t 0 ]]; then
  read -r -p 'Se detendra Apache y el trabajador FEOE temporalmente. Continuar (s/N)? ' answer
  [[ "$answer" =~ ^[sS]$ ]] || exit 0
else
  echo 'Se requiere una terminal interactiva para confirmar.' >&2
  exit 1
fi
systemctl is-active --quiet apache2 && APACHE=1
systemctl is-active --quiet fpdual-worker.timer && TIMER=1
systemctl is-active --quiet fpdual-borme.timer && BORME_TIMER=1
systemctl is-active --quiet fpdual-corporate.timer && CORPORATE_TIMER=1
systemctl is-active --quiet fpdual-discovery.timer && DISCOVERY_TIMER=1
MAINT=1
if [[ -f /etc/systemd/system/fpdual-discovery.timer ]]; then systemctl stop fpdual-discovery.timer fpdual-discovery.service; fi
if [[ -f /etc/systemd/system/fpdual-corporate.timer ]]; then systemctl stop fpdual-corporate.timer fpdual-corporate.service; fi
# Stop the independent BORME writer before archiving SQLite and its WAL.
if [[ -f /etc/systemd/system/fpdual-borme.timer ]]; then systemctl stop fpdual-borme.timer fpdual-borme.service; fi
systemctl stop fpdual-worker.timer
# No interrumpir un envio en curso: esperar al trabajador antes de copiar.
for ((i=0; i<60; i++)); do
  state=$(systemctl show -p ActiveState --value fpdual-worker.service)
  [[ "$state" != active && "$state" != activating && "$state" != deactivating ]] && break
  sleep 1
done
if [[ "$state" == active || "$state" == activating || "$state" == deactivating ]]; then
  echo 'El trabajador sigue ocupado; reintente mas tarde.' >&2
  exit 1
fi
systemctl stop apache2
# Respect the application lock even when another local process is using the store.
[[ -e /var/lib/fpdual/lock ]] || runuser -u www-data -- touch /var/lib/fpdual/lock
exec 9<>/var/lib/fpdual/lock
flock -x -w 60 9 || { echo 'Almacen ocupado; actualizacion cancelada.' >&2; exit 1; }
DATA_LOCK=1
install -d -o root -g root -m 0700 /var/backups/fpdual
BACKUP=$(mktemp /var/backups/fpdual/update-XXXXXXXX.tar.gz)
chmod 0600 "$BACKUP"
BORME_BACKUP=()
for f in fpdual-borme.service fpdual-borme.timer fpdual-corporate.service fpdual-corporate.timer fpdual-discovery.service fpdual-discovery.timer; do
  if [[ -f "/etc/systemd/system/$f" ]]; then BORME_BACKUP+=("etc/systemd/system/$f"); else NEW_FILES+=("etc/systemd/system/$f"); fi
done
fpdual_backup_create / "$BACKUP" etc/fpdual var/lib/fpdual var/www/fpdual usr/local/lib/fpdual etc/systemd/system/fpdual-worker.service etc/systemd/system/fpdual-worker.timer "${BORME_BACKUP[@]}"
BACKUP_VERIFIED_AT=$(date +%s)
BACKUP_BYTES=$(stat -c %s -- "$BACKUP")
echo "Copia privada: $BACKUP"
for f in "${FILES[@]}" postal-tenerife.csv; do [[ -e "/var/www/fpdual/$f" || -L "/var/www/fpdual/$f" ]] || NEW_FILES+=("var/www/fpdual/$f"); done
for f in revision backup-status.json borme-worker.py borme_candidates.py corporate-worker.php corporate_sources.php discovery-worker.php discovery.php; do [[ -e "/usr/local/lib/fpdual/$f" || -L "/usr/local/lib/fpdual/$f" ]] || NEW_FILES+=("usr/local/lib/fpdual/$f"); done
MUTATING=1
for f in "${FILES[@]}"; do install -o root -g root -m 0644 "$f" /var/www/fpdual/; done
# Obtain the public reference catalogue without transferring any personal data.
if wget -q --timeout=20 --tries=2 -O "$WORK/postal.csv" 'https://raw.githubusercontent.com/inigoflores/ds-codigos-postales-ine-es/master/data/codigos_postales_municipios_entidades.csv' && grep -q '^codigo_postal,municipio_id,municipio_nombre,' "$WORK/postal.csv"; then
  { head -n 1 "$WORK/postal.csv"; grep -E '^38[0-9]{3},38[0-9]{3},' "$WORK/postal.csv" || true; } > "$WORK/postal-tenerife.csv"
  if [[ $(wc -l < "$WORK/postal-tenerife.csv") -gt 100 ]] && php -r 'define("FPDUAL_ENTRY",true);require "lib.php";$c=location_catalogue_read($argv[1]);foreach(["Arona","Adeje","Guía de Isora","Santiago del Teide"] as $m)if(empty($c[$m]))exit(1);' "$WORK/postal-tenerife.csv"; then install -o root -g root -m 0644 "$WORK/postal-tenerife.csv" /var/www/fpdual/postal-tenerife.csv; else echo 'Aviso: catálogo postal incompleto; se conserva el anterior.'; fi
else echo 'Aviso: no se pudo descargar el catálogo postal; se conserva el anterior.'; fi
install -o root -g root -m 0644 ubuntu/worker.php /usr/local/lib/fpdual/worker.php
install -o root -g root -m 0644 ubuntu/fpdual-worker.service ubuntu/fpdual-worker.timer /etc/systemd/system/
install -o root -g root -m 0644 ubuntu/borme-worker.py tools/borme_candidates.py /usr/local/lib/fpdual/
# Initialize the private schema without network activity or changing authorization.
runuser -u www-data -- python3 -c 'import os,sys; os.umask(0o077); sys.path.insert(0,"/usr/local/lib/fpdual"); import borme_candidates as b; b.open_store("/var/lib/fpdual/borme.sqlite").close()'
php -r 'exit(extension_loaded("pdo_sqlite")?0:1);'
install -o root -g root -m 0644 ubuntu/fpdual-borme.service ubuntu/fpdual-borme.timer /etc/systemd/system/
install -o root -g root -m 0644 ubuntu/corporate-worker.php corporate_sources.php /usr/local/lib/fpdual/
install -o root -g root -m 0644 ubuntu/fpdual-corporate.service ubuntu/fpdual-corporate.timer /etc/systemd/system/
install -o root -g root -m 0644 ubuntu/discovery-worker.php discovery.php /usr/local/lib/fpdual/
install -o root -g root -m 0644 ubuntu/fpdual-discovery.service ubuntu/fpdual-discovery.timer /etc/systemd/system/
for f in /var/www/fpdual/*.php /usr/local/lib/fpdual/worker.php /usr/local/lib/fpdual/corporate-worker.php /usr/local/lib/fpdual/corporate_sources.php /usr/local/lib/fpdual/discovery-worker.php /usr/local/lib/fpdual/discovery.php; do php -l "$f" >/dev/null; done
bash ubuntu/landing-assets.sh --check-installed
apache2ctl configtest
systemctl daemon-reload
# No se modifican datos ni configuracion privada. Publicar metadatos antes de arrancar.
# Public metadata only; never grant Apache access to the archives.
printf '%s\n' "$REV" > "$WORK/revision"
install -o root -g root -m 0644 "$WORK/revision" /usr/local/lib/fpdual/revision
printf '{"schema":1,"verified_at":%s,"bytes":%s}\n' "$BACKUP_VERIFIED_AT" "$BACKUP_BYTES" > "$WORK/backup-status.json"
STATUS_TMP=$(mktemp /usr/local/lib/fpdual/.backup-status.XXXXXX)
install -o root -g root -m 0644 "$WORK/backup-status.json" "$STATUS_TMP"
mv -fT -- "$STATUS_TMP" /usr/local/lib/fpdual/backup-status.json
flock -u 9
exec 9>&-
DATA_LOCK=0
if (( APACHE )); then systemctl start apache2; fi
if (( TIMER )); then systemctl start fpdual-worker.timer; fi
# Enable only the timer; the private authorization flag remains untouched.
systemctl enable --now fpdual-borme.timer
systemctl enable --now fpdual-corporate.timer
systemctl enable --now fpdual-discovery.timer
MUTATING=0
MAINT=0
echo "Actualizacion completada: $REV"
echo 'Compruebe el acceso HTTPS y el temporizador. No se han cambiado credenciales ni datos.'
