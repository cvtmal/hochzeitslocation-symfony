#!/bin/sh
# Runs one share of the test files: `sh tests/ci-shard.sh 2/8` is the second of eight CI jobs. Each file
# belongs to exactly one shard. The file sets are those of phpunit.dist.xml.
#
# The slowest files come first and each file goes to the shard with the least work so far. The weights
# are seconds in CI; a file that is not listed counts as one second. When one job takes much longer than the
# others, read its `junit-*` artifact and correct the list. A stale list only costs balance.
#
# Inside a shard ParaTest deals the files out to PROCESSES processes, one per core of the runner, in the same
# order. Each has its own database, app_test<n> (`make db-test-clones`). ParaTest takes one path only, so the
# files go into a copy of phpunit.dist.xml.
#
#   sh tests/ci-shard.sh --list 2/8    prints the files instead
set -eu

list=
[ "$1" != --list ] || { list=1; shift; }
shard="${1%/*}"
total="${1#*/}"
[ "$shard" -ge 1 ] && [ "$shard" -le "$total" ]

files="$({
    find tests/Unit tests/Integration tests/Application -name '*Test.php'
    find tests/Architecture -name '*ProbeTest.php'
} | awk '
    BEGIN {
        weight["tests/Application/Cms/VenueCardsValidationTest.php"] = 64
        weight["tests/Application/Cms/VenueEditorTest.php"] = 53
        weight["tests/Application/Shared/PublicCacheHeadersTest.php"] = 32
        weight["tests/Application/Admin/AdminRoutesAreProtectedTest.php"] = 27
        weight["tests/Integration/Cms/VenueCardFormsTest.php"] = 20
        weight["tests/Application/Portal/LocationCardsTest.php"] = 16
        weight["tests/Integration/Search/FilterSetDemoTest.php"] = 15
        weight["tests/Integration/Search/ListingQueryPerformanceTest.php"] = 15
        weight["tests/Integration/Venues/DemoStoryTest.php"] = 15
        weight["tests/Integration/Venues/RegionsStoryTest.php"] = 15
        weight["tests/Application/Inquiries/SubmitInquiryControllerTest.php"] = 14
        weight["tests/Application/Billing/InvoiceFormTest.php"] = 12
        weight["tests/Application/Crm/InquiryInboxTest.php"] = 11
        weight["tests/Integration/Shared/RateLimiterLockTest.php"] = 11
        weight["tests/Application/Admin/ExtensionPointsTest.php"] = 10
        weight["tests/Application/Portal/EntryVenueFlowTest.php"] = 10
        weight["tests/Integration/Media/ImageVariantGeneratorTest.php"] = 10
        weight["tests/Application/Search/LandingHtmlBudgetTest.php"] = 9
        weight["tests/Integration/Crm/DownloadListingPhotosCommandTest.php"] = 9
        weight["tests/Integration/Search/ListingQueryTest.php"] = 9
        weight["tests/Application/Search/HomePageTest.php"] = 8
        weight["tests/Integration/Portal/EntrySaverTest.php"] = 8
        weight["tests/Application/Admin/ComponentStyleguideTest.php"] = 7
        weight["tests/Application/Billing/InvoicesAreAdminOnlyTest.php"] = 7
        weight["tests/Application/Cms/VenueStatusActionsTest.php"] = 7
        weight["tests/Application/Search/LandingPageTest.php"] = 7
        weight["tests/Application/Search/LegacyListingPathTest.php"] = 7
        weight["tests/Application/Search/NearbyHtmlBudgetTest.php"] = 7
        weight["tests/Integration/Venues/VenueSchemaMigrationTest.php"] = 7
        weight["tests/Application/Cms/HostsPhotoTest.php"] = 6
        weight["tests/Application/Cms/PhotoApiTest.php"] = 6
        weight["tests/Application/Crm/TimelineApiTest.php"] = 6
    }
    { print ($0 in weight ? weight[$0] : 1), $0 }
' | LC_ALL=C sort -k1,1nr -k2 | awk -v shard="$shard" -v total="$total" '
    {
        least = 1
        for (i = 2; i <= total; i++) if (load[i] + 0 < load[least] + 0) least = i
        load[least] += $1
        if (least == shard) print $2
    }
')"
[ -n "$files" ]

if [ -n "$list" ]; then
    printf '%s\n' "$files"
    exit 0
fi

# In the project root, because the paths in the file are relative to it.
config=phpunit.shard.xml
printf '%s\n' "$files" | awk '
    NR == FNR { files[++count] = $0; next }
    /<testsuites>/ {
        print "    <testsuites>\n        <testsuite name=\"Shard\">"
        for (i = 1; i <= count; i++) print "            <file>" files[i] "</file>"
        print "        </testsuite>\n    </testsuites>"
        skip = 1
    }
    !skip { print }
    /<\/testsuites>/ { skip = 0 }
' - phpunit.dist.xml > "$config"

exec php vendor/bin/paratest -p"${PROCESSES:-4}" --configuration "$config" --log-junit var/junit.xml \
    --passthru-php="'-d' 'opcache.enable_cli=1' '-d' 'opcache.revalidate_freq=0'"
