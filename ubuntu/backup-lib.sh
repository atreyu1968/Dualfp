#!/usr/bin/env bash
# Shared primitives for a quiescent installation and an isolated restore drill.
# Paths are trusted, fixed relative paths supplied by the administrator's updater.
fpdual_backup_create() {
  local root=$1 archive=$2; shift 2
  [[ -d "$root" && -f "$archive" && ! -L "$archive" && $# -gt 0 ]] || return 1
  chmod 0600 "$archive" || return 1
  tar -czf "$archive" -C "$root" -- "$@" || return 1
  fpdual_backup_verify "$root" "$archive"
}
fpdual_backup_verify() {
  local root=$1 archive=$2
  [[ -s "$archive" && ! -L "$archive" ]] || return 1
  gzip -t -- "$archive" || return 1
  tar -tzf "$archive" >/dev/null || return 1
  # GNU tar compares archived content and metadata against the stopped installation.
  tar -dzf "$archive" -C "$root" >/dev/null || return 1
}
fpdual_restore_code() {
  local root=$1 archive=$2; shift 2
  [[ -d "$root" && -s "$archive" && ! -L "$archive" ]] || return 1
  # No private configuration or data roots may be selected by automatic rollback.
  tar -xzf "$archive" -C "$root" -- var/www/fpdual usr/local/lib/fpdual etc/systemd/system/fpdual-worker.service etc/systemd/system/fpdual-worker.timer || return 1
  local unit
  for unit in fpdual-borme.service fpdual-borme.timer fpdual-corporate.service fpdual-corporate.timer fpdual-discovery.service fpdual-discovery.timer; do
    if tar -tzf "$archive" -- "etc/systemd/system/$unit" >/dev/null 2>&1; then
      tar -xzf "$archive" -C "$root" -- "etc/systemd/system/$unit" || return 1
    fi
  done
  # Only managed files explicitly recorded as absent before installation are removed.
  local p
  for p in "$@"; do
    case "$p" in
      var/www/fpdual/*|usr/local/lib/fpdual/revision|usr/local/lib/fpdual/backup-status.json|usr/local/lib/fpdual/borme-worker.py|usr/local/lib/fpdual/borme_candidates.py|etc/systemd/system/fpdual-borme.service|etc/systemd/system/fpdual-borme.timer|etc/systemd/system/fpdual-corporate.service|etc/systemd/system/fpdual-corporate.timer|etc/systemd/system/fpdual-discovery.service|etc/systemd/system/fpdual-discovery.timer|usr/local/lib/fpdual/corporate-worker.php|usr/local/lib/fpdual/corporate_sources.php|usr/local/lib/fpdual/discovery-worker.php|usr/local/lib/fpdual/discovery.php) ;;
      *) return 1;;
    esac
    [[ "$p" != *'/../'* && "$p" != */.. ]] || return 1
    rm -f -- "$root/$p" || return 1
  done
}
