#!/usr/bin/env bash
#
# Deploys origin/master in place, on the server, as the user of the site. GitHub Actions (on every push to master,
# once the tests pass) and a deploy by hand start it the same way, from the folder of the app:
#
#   git fetch -q origin master && PHP_BIN=php8.4 bash <(git show origin/master:deploy.sh)
#
# so the script that runs is always the one of the commit being deployed. PHP_BIN is the PHP to use (the default
# php of the VPS is older), and Node comes from nvm, which only interactive shells load.

set -Eeuo pipefail

PHP_BIN="${PHP_BIN:-php}"
stage='preflight'

step() {
    stage="$1"
    echo "==> $stage"
}

on_error() {
    if [[ "$stage" == 'preflight' ]]; then
        echo "Deploy stopped at [$stage]. The site was not touched." >&2
    else
        echo "Deploy stopped at [$stage]. The site is still in maintenance mode: fix the cause and deploy again." >&2
    fi
}

trap on_error ERR

if [[ ! -f artisan ]]; then
    echo "Run this from the folder of the app, not from $PWD." >&2
    exit 1
fi

if [[ -s "$HOME/.nvm/nvm.sh" ]]; then
    export NVM_DIR="$HOME/.nvm"
    set +u # nvm reads variables that may not be set
    # shellcheck disable=SC1091
    source "$NVM_DIR/nvm.sh"
    set -u
fi

# A deploy by hand and an automatic one can overlap: the second waits its turn.
exec 9> "$HOME/.redstone-panel-deploy.lock"
if ! flock -w 600 9; then
    echo 'Another deploy is still running after 10 minutes. The site was not touched.' >&2
    exit 1
fi

echo "Deploying $(git log -1 --format='%h %s' origin/master) in $PWD"

step 'preflight'
"$PHP_BIN" -r 'if (PHP_VERSION_ID < 80400) { echo "PHP 8.4+ required, found ".PHP_VERSION."\n"; exit(1); }'
node -e 'if (Number(process.versions.node.split(".")[0]) < 24) { console.error("Node 24+ required, found " + process.version); process.exit(1); }'
yarn --version
COMPOSER_BIN="$(command -v composer)"
"$PHP_BIN" "$COMPOSER_BIN" --version

step 'site-down'
"$PHP_BIN" artisan down --retry=60

step 'git'
git reset --hard origin/master

# Dependencies, the build of the client and the SSR, migrations, caches, and a restart of the queue worker and of
# the SSR server (systemd starts them again): see the deploy script of composer.json.
step 'build'
"$PHP_BIN" "$COMPOSER_BIN" deploy --no-interaction

step 'site-up'
"$PHP_BIN" artisan up

echo "Deployed $(git log -1 --format='%h %s')"
