#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
cd "$(dirname "${BASH_SOURCE[0]}")/.."
[[ ! -e /etc/fpdual/config.php ]] || { echo 'No ejecutar HTTP en servidor de produccion.' >&2; exit 1; }
python3 -c 'import requests, bs4'
failed=0
for suite in inbox_http mail_composer_http prospecting_http public_interest_http profiles_http; do
 echo "--- $suite ---"
 if python3 "tests/$suite.py"; then echo "APROBADA: $suite"; else failed=$((failed+1)); echo "FALLIDA: $suite" >&2; fi
done
printf 'Resultado HTTP: %s/5 suites aprobadas.\n' "$((5-failed))"
((failed==0))
