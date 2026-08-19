<?php declare(strict_types=1);

mb_internal_encoding('UTF-8');

require_once __DIR__ . '/../public/DemarkDiff.php';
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

function assertTrue(string $name, bool $cond): void
{
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "PASS  {$name}\n";
        return;
    }
    $failed++;
    $failures[] = $name;
    echo "FAIL  {$name}\n";
}

assertSame('identical', DemarkDiff::ops('café', 'café'), [['eq', 'café']]);
assertTrue('identical has no changes', !DemarkDiff::hasChanges(DemarkDiff::ops('abc', 'abc')));
assertSame('empty both', DemarkDiff::ops('', ''), []);
assertSame('empty to text', DemarkDiff::ops('', 'ab'), [['ins', 'ab']]);
assertSame('text to empty', DemarkDiff::ops('ab', ''), [['del', 'ab']]);

assertSame(
    'delete middle',
    DemarkDiff::ops('aXb', 'ab'),
    [['eq', 'a'], ['del', 'X'], ['eq', 'b']]
);
assertSame(
    'insert middle',
    DemarkDiff::ops('ab', 'aXb'),
    [['eq', 'a'], ['ins', 'X'], ['eq', 'b']]
);
assertSame(
    'replace one char',
    DemarkDiff::ops('abc', 'aXc'),
    [['eq', 'a'], ['del', 'b'], ['ins', 'X'], ['eq', 'c']]
);

$zwsp = DemarkDiff::ops("ca\u{200B}fé", 'café');
assertSame('zwsp ops', $zwsp, [['eq', 'ca'], ['del', "\u{200B}"], ['eq', 'fé']]);
$html = DemarkDiff::render($zwsp);
assertTrue('zwsp html has del', str_contains($html, '<del class="diff-del">'));
assertTrue('zwsp html labels ZWSP', str_contains($html, 'ZWSP'));
assertTrue('zwsp html has title', str_contains($html, 'U+200B'));

$lig = DemarkDiff::ops("ﬁle", 'file');
assertSame('ligature ops', $lig, [['del', 'ﬁ'], ['ins', 'fi'], ['eq', 'le']]);

$homo = DemarkDiff::ops('сlick', 'click');
assertSame(
    'homoglyph ops',
    $homo,
    [['del', "\u{0441}"], ['ins', 'c'], ['eq', 'lick']]
);

assertTrue(
    'html escapes markup',
    str_contains(DemarkDiff::toHtml('<b>', '<b>'), '&lt;b&gt;')
);
assertTrue(
    'deleted space is visible',
    str_contains(DemarkDiff::toHtml('a b', 'ab'), '·')
);

$raw = "Hello\u{200B} — world ﬁ";
$clean = DemarkSanitizer::sanitize($raw, true);
$ops = DemarkDiff::ops($raw, $clean);
assertTrue('sanitize pipeline has changes', DemarkDiff::hasChanges($ops));
assertTrue(
    'pipeline keeps hello',
    str_contains(DemarkDiff::render($ops), 'Hello')
);

$privet = DemarkDiff::ops('Привет', DemarkSanitizer::sanitize('Привет'));
assertTrue('real russian unchanged', !DemarkDiff::hasChanges($privet));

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
