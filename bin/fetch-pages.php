<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

/*
 * Downloads the real-world pages listed in tests/pages.txt into tests/pages/ (git-ignored).
 * The semantic test suite and the benchmark pick them up automatically.
 */

$dir = __DIR__.'/../tests/pages';
if (!is_dir($dir)) {
    mkdir($dir);
}
$list = file(__DIR__.'/../tests/pages.txt', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) ?: [];
$context = stream_context_create(['http' => [
    'header' => "User-Agent: Mozilla/5.0 (compatible; html-min-test-pages)\r\nAccept-Encoding: identity\r\n",
    'timeout' => 30,
    'follow_location' => 1,
]]);

foreach ($list as $line) {
    if ('' === $line || '#' === $line[0]) {
        continue;
    }
    $parts = preg_split('/\s+/', trim($line), 2) ?: [];
    $name = (string) ($parts[0] ?? '');
    $url = (string) ($parts[1] ?? '');
    $html = @file_get_contents($url, false, $context);
    if (false === $html || '' === $html) {
        fwrite(\STDERR, "failed: $name ($url)\n");

        continue;
    }
    file_put_contents("$dir/$name.html", $html);
    printf("%-14s %8d bytes  %s\n", $name, strlen($html), $url);
}
