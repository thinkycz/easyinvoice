#!/bin/bash

set -euo pipefail

connection=${1:-${WORKER_CONNECTION:-redis}}
timeout=${5:-${WORKER_TIMEOUT:-300}}
if [[ "$connection" == redis ]]; then
    retry_after=$(php8.5 -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo $app["config"]->get("queue.connections.redis.retry_after");
    ')
    if [[ ! "$timeout" =~ ^[1-9][0-9]{0,6}$ || ! "$retry_after" =~ ^[1-9][0-9]{0,6}$ ]] || (( timeout >= retry_after )); then
        echo "Worker timeout must be positive and shorter than Redis retry_after." >&2
        exit 1
    fi
fi

exec php8.5 artisan queue:work "$connection" \
    --tries="${2:-${WORKER_TRIES:-3}}" --sleep="${3:-${WORKER_SLEEP:-3}}" \
    --memory="${4:-${WORKER_MEMORY:-128}}" --timeout="$timeout" \
    --queue="${6:-${WORKER_QUEUE:-default}}" --max-time="${7:-${WORKER_MAX_TIME:-3600}}" \
    --max-jobs="${8:-${WORKER_MAX_JOBS:-50}}" --backoff="${9:-${WORKER_BACKOFF:-60}}" \
    --no-ansi --no-interaction
