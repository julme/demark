<?php declare(strict_types=1);

mb_internal_encoding('UTF-8');

$passed = 0;
$failed = 0;
$failures = [];

function assertSame(string $name, mixed $got, mixed $want): void
{
    global $passed, $failed, $failures;
    if ($got === $want) {
        $passed++;
        echo "PASS  {$name}\n";
        return;
    }

    $failed++;
    $failures[] = $name;
    echo "FAIL  {$name}\n";
    echo '      got : ' . var_export($got, true) . "\n";
    echo '      want: ' . var_export($want, true) . "\n";
}

function assertContains(string $name, string $haystack, string $needle): void
{
    global $passed, $failed, $failures;
    if (str_contains($haystack, $needle)) {
        $passed++;
        echo "PASS  {$name}\n";
        return;
    }

    $failed++;
    $failures[] = $name;
    echo "FAIL  {$name}\n";
    echo "      missing: {$needle}\n";
}

function assertNotContains(string $name, string $haystack, string $needle): void
{
    global $passed, $failed, $failures;
    if (!str_contains($haystack, $needle)) {
        $passed++;
        echo "PASS  {$name}\n";
        return;
    }

    $failed++;
    $failures[] = $name;
    echo "FAIL  {$name}\n";
    echo "      unexpected: {$needle}\n";
}

function assertMatch(string $name, string $haystack, string $pattern): void
{
    global $passed, $failed, $failures;
    if (preg_match($pattern, $haystack) === 1) {
        $passed++;
        echo "PASS  {$name}\n";
        return;
    }

    $failed++;
    $failures[] = $name;
    echo "FAIL  {$name}\n";
    echo "      pattern: {$pattern}\n";
}

function pickFreePort(int $start = 18500, int $max = 18550): int
{
    for ($port = $start; $port <= $max; $port++) {
        $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($sock === false) {
            return $port;
        }

        fclose($sock);
    }

    throw new RuntimeException('No free localhost port found for integration test');
}

function startServer(string $publicDir, int $port): array
{
    $command = sprintf('php -S 127.0.0.1:%d -t %s', $port, escapeshellarg($publicDir));
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, dirname($publicDir), null);
    if (!is_resource($process)) {
        throw new RuntimeException('Failed to launch PHP builtin server');
    }

    return [$process, $pipes];
}

function stopServer($process, array $pipes): void
{
    if (is_array($pipes)) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
    }

    if (is_resource($process)) {
        $status = proc_get_status($process);
        if ($status['running']) {
            proc_terminate($process);
            for ($i = 0; $i < 20; $i++) {
                $status = proc_get_status($process);
                if (!$status['running']) {
                    break;
                }
                usleep(50_000);
            }
        }
        proc_close($process);
    }
}

function waitServerReady(int $port, int $attempts = 60, int $sleepMs = 50): void
{
    for ($i = 0; $i < $attempts; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if (is_resource($socket)) {
            fclose($socket);
            return;
        }

        usleep($sleepMs * 1000);
    }

    throw new RuntimeException('Timed out waiting for PHP builtin server');
}

function postIndex(int $port, string $text, bool $flatten = false): string
{
    $payload = ['text' => $text];
    if ($flatten) {
        $payload['flatten'] = '1';
    }

    $data = http_build_query($payload);
    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => [
                'Content-type: application/x-www-form-urlencoded',
                'Content-Length: ' . strlen($data),
            ],
            'content' => $data,
            'timeout' => 2,
        ],
    ]);

    $url = "http://127.0.0.1:{$port}/index.php";
    $response = file_get_contents($url, false, $context);
    if ($response === false) {
        throw new RuntimeException("HTTP request failed for {$url}");
    }

    return $response;
}

function extractResultText(string $html): string
{
    if (preg_match('/<textarea id="result" readonly>(.*?)<\/textarea>/s', $html, $matches) !== 1) {
        return '';
    }

    return html_entity_decode((string) $matches[1], ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Integration via php -S
// ---------------------------------------------------------------------------

$publicDir = realpath(__DIR__ . '/../public');
if ($publicDir === false) {
    throw new RuntimeException('Public directory missing');
}

$port = pickFreePort();
$process = null;
$pipes = [];

try {
    [$process, $pipes] = startServer($publicDir, $port);
    waitServerReady($port);

    $withHidden = postIndex($port, "a\u{200B}b\u{202E}c\u{FE00}d\u{E000}e\u{E0061}f", false);
    assertMatch('http UI shows hidden channel total', $withHidden, '/5 canal\(x\) caché\(s\) détecté\(s\)/u');
    assertContains('http UI shows zwsp detail', $withHidden, 'ZWSP=1');
    assertContains('http UI shows bidi detail', $withHidden, 'BIDI=1');
    assertContains('http UI shows variation selector detail', $withHidden, 'VS=1');
    assertContains('http UI shows pua detail', $withHidden, 'PUA=1');
    assertContains('http UI shows tag detail', $withHidden, 'TAG=1');
    assertContains('http UI copy button present', $withHidden, 'Copier le résultat');
    assertSame('http UI keeps sanitized result for hidden channels', extractResultText($withHidden), 'abcdef');

    $withoutHidden = postIndex($port, 'Hello world', false);
    assertMatch('http UI reports zero hidden channels', $withoutHidden, '/0 canal\(x\) caché\(s\) détecté\(s\)/');
    assertNotContains('http UI does not show hidden detail when none', $withoutHidden, 'Détail canaux cachés :');

    $emojiOnly = postIndex($port, "x\u{263A}\u{FE0F}y", false);
    assertMatch('http UI reports zero hidden channels for emoji', $emojiOnly, '/0 canal\(x\) caché\(s\) détecté\(s\)/');
    assertSame('http UI keeps emoji output', extractResultText($emojiOnly), "x\u{263A}\u{FE0F}y");

    $flattened = postIndex($port, "n\u{2013}dash", true);
    assertSame('http UI flattens typography via POST', extractResultText($flattened), 'n-dash');
} finally {
    if ($process !== null) {
        stopServer($process, $pipes);
    }
}

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------

$total = $passed + $failed;
echo "========\n";
echo "{$passed} passed, {$failed} failed, {$total} total\n";

if ($failed > 0) {
    echo "Failed tests:\n";
    foreach ($failures as $name) {
        echo "  - {$name}\n";
    }
    exit(1);
}

exit(0);
