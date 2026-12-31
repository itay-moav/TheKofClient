<?php

declare(strict_types=1);

/*
 * Fails if the line coverage in a PHPUnit clover report is too low, and lists the lines that are not covered.
 *
 *     php bin/check-coverage.php var/coverage/clover.xml 100
 */

$file = $argv[1] ?? '';
$minimum = filter_var($argv[2] ?? '', FILTER_VALIDATE_FLOAT);
if ($file === '' || $minimum === false) {
    fwrite(STDERR, "Usage: php bin/check-coverage.php <clover.xml> <minimum percent>\n");
    exit(2);
}

$xml = is_file($file) ? simplexml_load_file($file) : false;
if ($xml === false) {
    fwrite(STDERR, "[{$file}] is not a clover report\n");
    exit(2);
}

$lines = $xml->xpath('//file/line[@type="stmt"]') ?: [];
if ($lines === []) {
    fwrite(STDERR, "[{$file}] has no lines, was the coverage driver on?\n");
    exit(2);
}

$missed = $xml->xpath('//file/line[@type="stmt" and @count="0"]') ?: [];
foreach ($missed as $line) {
    $parent = $line->xpath('..')[0] ?? null;
    echo "Not covered: {$parent?->attributes()?->name}:{$line['num']}\n";
}

$percent = 100 * (count($lines) - count($missed)) / count($lines);
// Rounded down, so 99.999 does not look like 100.
printf("Line coverage: %.2f%% (%d of %d lines)\n", floor($percent * 100) / 100, count($lines) - count($missed), count($lines));
exit($percent < $minimum ? 1 : 0);
