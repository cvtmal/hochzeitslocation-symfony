#!/bin/sh
# Runs every n-th test file: `sh tests/ci-shard.sh 2/6` is the second of six CI jobs. Each file belongs
# to exactly one shard, and dealing them out in path order spreads the slow neighbours. The file sets
# are those of phpunit.dist.xml.
set -eu

shard="${1%/*}"
total="${1#*/}"
[ "$shard" -ge 1 ] && [ "$shard" -le "$total" ]

files="$({
    find tests/Unit tests/Integration tests/Application -name '*Test.php'
    find tests/Architecture -name '*ProbeTest.php'
} | LC_ALL=C sort | awk -v shard="$shard" -v total="$total" 'NR % total == shard % total')"
[ -n "$files" ]

# shellcheck disable=SC2086 # One argument per file.
exec php -d opcache.enable_cli=1 -d opcache.revalidate_freq=0 vendor/bin/phpunit --log-junit var/junit.xml $files
