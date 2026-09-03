<?php declare(strict_types=1);

mb_internal_encoding('UTF-8');

require_once __DIR__ . '/../public/DemarkSanitizer.php';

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

function renderIndex(string $text, bool $flatten = false): string
{
    $serverBackup = $_SERVER;
    $postBackup = $_POST;

    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/index.php';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/../public/index.php';
    $_SERVER['DOCUMENT_ROOT'] = realpath(__DIR__ . '/../public');
    $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    $_POST = ['text' => $text];
    if ($flatten) {
        $_POST['flatten'] = '1';
    }

    ob_start();
    include __DIR__ . '/../public/index.php';
    $html = ob_get_clean();

    $_SERVER = $serverBackup;
    $_POST = $postBackup;

    return $html;
}

function extractResultText(string $html): string
{
    if (preg_match('/<textarea id="result" readonly>(.*?)<\/textarea>/s', $html, $matches) !== 1) {
        return '';
    }

    return html_entity_decode((string) $matches[1], ENT_QUOTES, 'UTF-8');
}

// ---------------------------------------------------------------------------
// Functional UI
// ---------------------------------------------------------------------------

$withHidden = renderIndex("a\u{200B}b\u{202E}c\u{FE00}d\u{E000}e\u{E0061}f", false);
assertMatch('functional UI shows hidden channel total', $withHidden, '/5 canal\(x\) caché\(s\) détecté\(s\)/u');
assertContains('functional UI shows zwsp detail', $withHidden, 'ZWSP=1');
assertContains('functional UI shows bidi detail', $withHidden, 'BIDI=1');
assertContains('functional UI shows variation selector detail', $withHidden, 'VS=1');
assertContains('functional UI shows pua detail', $withHidden, 'PUA=1');
assertContains('functional UI shows tag detail', $withHidden, 'TAG=1');
assertContains('functional UI copy button present', $withHidden, 'Copier le résultat');
assertSame('functional UI cleans hidden channels in result text', extractResultText($withHidden), 'abcdef');

$withoutHidden = renderIndex('Hello world', false);
assertNotContains('functional UI does not show hidden detail when none', $withoutHidden, 'Détail canaux cachés :');
assertMatch('functional UI reports zero hidden channels', $withoutHidden, '/0 canal\(x\) caché\(s\) détecté\(s\)/');

$emojiOnly = renderIndex("x\u{263A}\u{FE0F}y", false);
assertMatch('functional UI reports zero hidden channels for emoji', $emojiOnly, '/0 canal\(x\) caché\(s\) détecté\(s\)/');
assertContains('functional UI keeps left emoji context', $emojiOnly, 'x');
assertContains('functional UI keeps right emoji context', $emojiOnly, 'y');
assertSame('functional UI keeps emoji visible', extractResultText($emojiOnly), "x\u{263A}\u{FE0F}y");
assertContains('functional UI uses code for superscript example', $withoutHidden, '<code>m²</code>');
assertNotContains('functional UI has no markdown backticks in examples', $withoutHidden, '`m²`');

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
