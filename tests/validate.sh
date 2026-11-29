#!/usr/bin/env bash
# Local preflight: no production configuration, no real mail, no database access.
set -Eeuo pipefail
umask 077
cd "$(dirname "${BASH_SOURCE[0]}")/.."
command -v php >/dev/null || { echo 'PHP CLI no disponible' >&2; exit 1; }
php -r 'if(PHP_VERSION_ID<80100){fwrite(STDERR,"PHP 8.1 o superior requerido\n");exit(1);}foreach(["curl","fileinfo","iconv","openssl","session","mbstring","sodium"] as $e)if(!extension_loaded($e)){fwrite(STDERR,"Extension ausente: ".$e."\n");exit(1);}'
echo '=== Sintaxis PHP ==='
for f in *.php ubuntu/*.php tests/*.php; do php -l "$f"; done
echo '=== Sintaxis Bash ==='
for f in *.sh ubuntu/*.sh tests/*.sh; do bash -n "$f"; done
if command -v node >/dev/null; then node --check app.js; else echo 'AVISO: Node no instalado; sintaxis JS pendiente.'; fi
echo '=== Suites PHP con datos ficticios ==='
suites=(campaigns directory_management enrichment imports inbox multigroup rc_smoke worker corporate_sources)
passed=0
failed=0
for suite in "${suites[@]}"; do
  echo "--- $suite ---"
  if output=$(php -d display_errors=stderr -d error_reporting=32767 "tests/${suite}_test.php" 2>&1); then
    printf '%s\n' "$output"
    # fail() renders HTML and exits; detect that path and require at least one assertion.
    if grep -Eq '^OK ' <<<"$output" && ! grep -Eiq '<!doctype html|PHP (Warning|Fatal error|Parse error|Notice|Deprecated)|Uncaught|^Warning:|^Fatal error:|^Notice:|^Deprecated:' <<<"$output"; then
      passed=$((passed+1)); echo "APROBADA: $suite"
    else
      failed=$((failed+1)); echo "FALLIDA: $suite (salida inesperada)" >&2
    fi
  else
    printf '%s\n' "$output" >&2
    failed=$((failed+1)); echo "FALLIDA: $suite" >&2
  fi
done
printf 'Resultado: %s/%s suites aprobadas; %s fallidas.\n' "$passed" "${#suites[@]}" "$failed"
(( failed == 0 ))
echo '=== Prueba aislada de copia y restauracion ==='
bash tests/backup_test.sh
