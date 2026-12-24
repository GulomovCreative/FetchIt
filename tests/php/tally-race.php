<?php
/*
 * One contender of FileStoreTest::testTalliesOfManyAtOnceAreAllCounted: waits
 * for the start time and adds 300 to one tally. Prints only problems.
 *
 * Usage: php tally-race.php <cache path> <start, microtime>
 */

require __DIR__ . '/bootstrap.php';

$modx = new modX();
$modx->cachePath = $argv[1];
$store = new FetchItFileStore($modx, function ($what) {
    echo $what;
}, 86400);
while (microtime(true) < (float)$argv[2]) {
    usleep(500);
}
for ($i = 0; $i < 300; $i++) {
    $store->tally('2026-01-10', 'accepted', 1000);
}
