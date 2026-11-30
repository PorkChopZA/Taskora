#!/usr/bin/env bash
#
# Back up i2wT production to S3: the i2wt database (on shared-mysql) and the
# i2wt_storage volume (storage/app). Run on the live server from cron, twice a day.
#
# Each run uploads to:
#   s3://i2w-taskboard/production/YYYY/MM/DD/HHMM/database.sql.gz
#   s3://i2w-taskboard/production/YYYY/MM/DD/HHMM/storage.tar.gz
#
# Needs the AWS CLI on the host with credentials that can s3:PutObject to the bucket
# (an instance role or a profile). Override any setting below with an environment variable.

set -euo pipefail

S3_BUCKET="${S3_BUCKET:-i2w-taskboard}"
S3_PREFIX="${S3_PREFIX:-production}"
DB_CONTAINER="${DB_CONTAINER:-shared-mysql}"
DB_NAME="${DB_NAME:-i2wt}"
STORAGE_VOLUME="${STORAGE_VOLUME:-i2wt_storage}"
WORK_ROOT="${WORK_ROOT:-/var/tmp}"
LOCK_FILE="${LOCK_FILE:-/var/lock/i2wt-backup.lock}"

log() {
    printf '%s %s\n' "$(date -u '+%Y-%m-%dT%H:%M:%SZ')" "$*"
}

fail() {
    log "ERROR: $*"
    exit 1
}

# Never let two runs overlap
exec 9>"$LOCK_FILE"
flock -n 9 || fail "another backup is still running"

command -v aws >/dev/null || fail "the aws CLI is not installed"
command -v docker >/dev/null || fail "docker is not installed"
docker inspect "$DB_CONTAINER" >/dev/null 2>&1 || fail "container $DB_CONTAINER not found"
docker volume inspect "$STORAGE_VOLUME" >/dev/null 2>&1 || fail "volume $STORAGE_VOLUME not found"

STAMP_PATH="$(date -u '+%Y/%m/%d/%H%M')"
DESTINATION="s3://${S3_BUCKET}/${S3_PREFIX}/${STAMP_PATH}"

WORK_DIR="$(mktemp -d "${WORK_ROOT}/i2wt-backup.XXXXXX")"
trap 'rm -rf "$WORK_DIR"' EXIT
chmod 700 "$WORK_DIR"

log "dumping database ${DB_NAME} from ${DB_CONTAINER}"
docker exec "$DB_CONTAINER" sh -c \
    'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -uroot --single-transaction --quick --routines --triggers "$1"' \
    sh "$DB_NAME" \
    | gzip -9 > "${WORK_DIR}/database.sql.gz"
gzip -t "${WORK_DIR}/database.sql.gz"
zcat "${WORK_DIR}/database.sql.gz" | tail -n 1 | grep -q 'Dump completed' \
    || fail "database dump looks incomplete"

log "archiving volume ${STORAGE_VOLUME}"
docker run --rm -v "${STORAGE_VOLUME}:/data:ro" alpine:3.20 \
    tar -czf - -C /data . \
    > "${WORK_DIR}/storage.tar.gz"
gzip -t "${WORK_DIR}/storage.tar.gz"

log "uploading to ${DESTINATION}/"
for file in database.sql.gz storage.tar.gz; do
    aws s3 cp --only-show-errors "${WORK_DIR}/${file}" "${DESTINATION}/${file}"
done

log "done: $(du -h "${WORK_DIR}/database.sql.gz" | cut -f1) database, $(du -h "${WORK_DIR}/storage.tar.gz" | cut -f1) storage"
