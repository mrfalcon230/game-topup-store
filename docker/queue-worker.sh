#!/bin/sh
# The worker's timeout has to stay under the queue's retry_after, otherwise a
# job that is still running gets handed to a second worker and both write.
set -e

exec php artisan queue:work "${QUEUE_CONNECTION:-redis}" \
    --queue="${QUEUE_NAME:-default}" \
    --sleep=1 \
    --tries="${QUEUE_TRIES:-3}" \
    --timeout="${QUEUE_TIMEOUT:-60}" \
    --max-time=3600 \
    --max-jobs=1000
