#!/usr/bin/env bash
# PHPStan against the classes of Bagisto.
#
#   phpstan.sh DIR    DIR has a Bagisto with this package and larastan (composer require --dev larastan/larastan)
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
cd "${1:?folder of a Bagisto with this package}"
cp "$root/phpstan.neon" phpstan-turmite.neon
vendor/bin/phpstan analyse --no-progress --memory-limit=2G -c phpstan-turmite.neon
