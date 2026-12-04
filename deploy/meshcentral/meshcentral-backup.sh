#!/bin/sh
# Daily archive of MeshCentral data (database, server certificates, config). Keeps 14 days.
set -eu
umask 077
D=/opt/meshcentral/backups/daily
mkdir -p "$D"
F="$D/meshcentral-$(date +%Y%m%d-%H%M).tar.gz"
tar -czf "$F.part" -C /opt/meshcentral --exclude=data/signedagents docker-compose.yml data files web signer
gzip -t "$F.part"
mv "$F.part" "$F"
find "$D" -name 'meshcentral-*.tar.gz' -mtime +14 -delete
