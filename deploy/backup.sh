#!/usr/bin/env bash
# Daily MySQL backup, kept 14 days.
# Cron (root):  30 2 * * * /var/www/nexora-tutor-server/deploy/backup.sh
# Login details in /root/.my.cnf:
#   [mysqldump]
#   user=nexora
#   password=YOUR_PASSWORD
set -euo pipefail
DIR=/var/backups/nexora-tutor
DB=nexora_tutor
mkdir -p "$DIR"
mysqldump --single-transaction --quick --routines --no-tablespaces "$DB" | gzip > "$DIR/$DB-$(date +%F).sql.gz"
find "$DIR" -name "$DB-*.sql.gz" -mtime +14 -delete
