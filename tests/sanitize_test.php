<?php declare(strict_types=1);

mb_internal_encoding('UTF-8');

$sanitizerPath = __DIR__ . '/../public/DemarkSanitizer.php';
if (!is_file($sanitizerPath)) {
    fwrite(STDERR, "FAIL: sanitizer not found: {$sanitizerPath}\n");
    exit(1);
}

require_once $sanitizerPath;

$passed = 0;
$failed = 0;
$failures = [];

function dump(mixed $value): string
{
    if (!is_string($value)) {
        return var_export($value, true);
    }

    $out = '';
    $len = mb_strlen($value, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr($value, $i, 1, 'UTF-8');
        $cp = mb_ord($ch, 'UTF-8');
        if ($cp === 0x0A) {
            $out .= '\n';
        } elseif ($cp === 0x09) {
            $out .= '\t';
        } elseif ($cp === 0x0D) {
            $out .= '\r';
        } elseif ($cp === 0x20) {
            $out .= ' ';
        } elseif ($cp < 0x20 || $cp === 0x7F || $cp === 0xFEFF
            || ($cp >= 0x80 && $cp < 0xA0)
            || ($cp >= 0x200B && $cp <= 0x200F)
            || ($cp >= 0x202A && $cp <= 0x202E)
            || ($cp >= 0x2060 && $cp <= 0x206F)
            || ($cp >= 0xFE00 && $cp <= 0xFE0F)
            || ($cp >= 0xE0100 && $cp <= 0xE01EF)
            || ($cp >= 0xE0000 && $cp <= 0xE007F)
            || ($cp >= 0xE000 && $cp <= 0xF8FF)
        ) {
            $out .= sprintf('\\u{%04X}', $cp);
        } else {
            $out .= $ch;
        }
    }

    return '"' . $out . '" [' . strlen($value) . ' bytes]';
}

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
    echo '      got : ' . dump($got) . "\n";
    echo '      want: ' . dump($want) . "\n";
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

function assertContains(string $name, string $haystack, string $needle): void
{
    assertTrue($name, str_contains($haystack, $needle));
}

function removeEmojiForCategoryCheck(string $text): string
{
    $emojiPattern = '/'
        . '(?:'
        .   '\p{Extended_Pictographic}'
        .   '(?:\x{FE0E}|\x{FE0F}|[\x{1F3FB}-\x{1F3FF}])?'
        . ')'
        . '(?:'
        .   '\x{200D}'
        .   '\p{Extended_Pictographic}'
        .   '(?:\x{FE0E}|\x{FE0F}|[\x{1F3FB}-\x{1F3FF}])?'
        . ')+'
        . '|[#*0-9]\x{FE0F}?\x{20E3}'
        . '|[\x{1F1E6}-\x{1F1FF}]{2}'
        . '|\p{Extended_Pictographic}[\x{1F3FB}-\x{1F3FF}]'
        . '|\p{Extended_Pictographic}[\x{FE0E}\x{FE0F}]'
        . '/u';

    return preg_replace($emojiPattern, '', $text) ?? $text;
}

function assertNoDisallowedCategoryC(string $name, string $text): void
{
    $withoutEmoji = removeEmojiForCategoryCheck($text);
    assertTrue($name, preg_match('/[\p{C}&&[^\x{0009}\x{000A}]]/u', $withoutEmoji) !== 1);
}

function assertSanitizeIdempotent(string $name, string $input, bool $flatten = false): void
{
    $sanitized = S($input, $flatten);
    assertSame("idempotent: {$name}" . ($flatten ? ' (flatten)' : ''), $sanitized, S($sanitized, $flatten));
    assertNoDisallowedCategoryC("no category C in sanitized output: {$name}" . ($flatten ? ' (flatten)' : ''), $sanitized);
}

function randomSafeUnicodeChar(): string
{
    $ranges = [
        [0x20, 0x7E],
        [0xA0, 0x2FF],
        [0x370, 0x4FF],
        [0x1F00, 0x1FFF],
        [0x2000, 0x2FFF],
    ];

    while (true) {
        [$min, $max] = $ranges[array_rand($ranges)];
        $cp = mt_rand($min, $max);

        if (0xD800 <= $cp && $cp <= 0xDFFF) {
            continue;
        }

        $ch = mb_chr($cp, 'UTF-8');
        if ($ch === false || preg_match('/\p{C}/u', $ch) === 1) {
            continue;
        }

        return $ch;
    }
}

function makeUnicodeFuzzText(int $length): string
{
    $markers = ["\u{200B}", "\u{200C}", "\u{200D}", "\u{FEFF}", "\u{034F}", "\u{00AD}", "\u{2800}", "\u{180E}", "\u{E000}", "\u{E0061}"];
    $out = '';

    for ($i = 0; $i < $length; $i++) {
        if (mt_rand(1, 5) === 1) {
            $out .= $markers[array_rand($markers)];
            continue;
        }

        $out .= randomSafeUnicodeChar();
    }

    return $out;
}

function S(string $text, bool $flatten = false): string
{
    return DemarkSanitizer::sanitize($text, $flatten);
}

// ---------------------------------------------------------------------------
// Preservation
// ---------------------------------------------------------------------------

assertSame('empty string', S(''), '');
assertSame('plain ASCII', S('Hello, world.'), 'Hello, world.');
assertSame('french cafe', S('café'), 'café');
assertSame('french oeuf', S('œuf'), 'œuf');
assertSame('french naive', S('naïve'), 'naïve');
assertSame('french Ete', S('Été'), 'Été');
assertSame('real russian sentence', S('Привет мир'), 'Привет мир');
assertSame('real greek sentence', S('Καλημέρα κόσμε'), 'Καλημέρα κόσμε');
assertSame('cjk japanese', S('日本語テスト'), '日本語テスト');
assertSame('math symbols not compatibility', S('∑ ∫ ∞ ≠'), '∑ ∫ ∞ ≠');
assertSame('regular emoji', S('😀🎉'), '😀🎉');
assertSame('tab between words', S("hello\tworld"), "hello\tworld");
assertSame('single newline', S("hello\nworld"), "hello\nworld");
assertSame('euro sign', S('€'), '€');
assertSame('digits and punctuation', S('Price: 12.50!'), 'Price: 12.50!');
assertSame('real cyrillic word with lookalike letters', S('Привет'), 'Привет');
assertSame('real cyrillic reka', S('река'), 'река');
assertSame('real greek kalos', S('καλός'), 'καλός');

// ---------------------------------------------------------------------------
// Hidden channels
// ---------------------------------------------------------------------------

assertSame('zwsp mid-word', S("hel\u{200B}lo"), 'hello');
assertSame('zwnj between latin', S("a\u{200C}b"), 'ab');
assertSame('zwj between latin not emoji', S("a\u{200D}b"), 'ab');
assertSame('word joiner', S("hel\u{2060}lo"), 'hello');
assertSame('bom at start', S("\u{FEFF}hello"), 'hello');
assertSame('bom in middle', S("hel\u{FEFF}lo"), 'hello');
assertSame('bidi LRE+PDF', S("ab\u{202A}cd\u{202C}ef"), 'abcdef');
assertSame('bidi LRM', S("ab\u{200E}cd"), 'abcd');
assertSame('bidi RLM', S("ab\u{200F}cd"), 'abcd');
assertSame('bidi LRI', S("ab\u{2066}cd"), 'abcd');
assertSame('bidi RLI', S("ab\u{2067}cd"), 'abcd');
assertSame('bidi FSI', S("ab\u{2068}cd"), 'abcd');
assertSame('bidi PDI', S("ab\u{2069}cd"), 'abcd');
assertSame('soft hyphen', S("soft\u{00AD}hyphen"), 'softhyphen');
assertSame('tag block U+E0061', S("hello\u{E0061}world"), 'helloworld');
assertSame('pua U+E000', S("hello\u{E000}world"), 'helloworld');
assertSame('vs16 after latin letter', S("a\u{FE0F}"), 'a');
assertSame('braille blank', S("a\u{2800}b"), 'ab');
assertSame('cgj', S("a\u{034F}b"), 'ab');

$invalidUtf8 = 'ab' . hex2bin('ff') . 'cd';
assertSame('invalid utf-8 bytes dropped', S($invalidUtf8), 'abcd');
assertTrue('invalid utf-8 no replacement char', !str_contains(S($invalidUtf8), "\u{FFFD}"));

$invalidSeq = 'x' . hex2bin('c0af') . 'y';
assertSame('invalid utf-8 overlong dropped', S($invalidSeq), 'xy');

assertSame('null byte stripped', S("a\x00b"), 'ab');
assertSame('bell stripped', S("a\x07b"), 'ab');

// ---------------------------------------------------------------------------
// NFKC
// ---------------------------------------------------------------------------

assertSame('ligature fi', S("\u{FB01}"), 'fi');
assertSame('fullwidth A', S("\u{FF21}"), 'A');
assertSame('math bold a', S("\u{1D5EE}"), 'a');
assertSame('ligature in word', S("ef\u{FB01}cient"), 'efficient');
assertSame('fullwidth word', S("\u{FF28}\u{FF29}"), 'HI');
assertSame('superscript 2 kept', S("m\u{00B2}"), "m\u{00B2}");
assertSame('superscript 3 kept', S("x\u{00B3}"), "x\u{00B3}");
assertSame('superscript 1 kept', S("x\u{00B9}"), "x\u{00B9}");
assertSame('superscript 0 kept', S("x\u{2070}"), "x\u{2070}");
assertSame('subscript 0 kept', S("x\u{2080}y"), "x\u{2080}y");
assertSame('vulgar fraction 1/4 kept', S("\u{00BC}"), "\u{00BC}");
assertSame('vulgar fraction 1/2 kept', S("\u{00BD}"), "\u{00BD}");
assertSame('vulgar fraction 3/4 kept', S("\u{00BE}"), "\u{00BE}");
assertSame('vulgar fraction 1/3 kept', S("\u{2153}"), "\u{2153}");
assertSame('numero sign kept', S("\u{2116} 1"), "\u{2116} 1");
assertSame('feminine ordinal kept', S("1\u{00AA}"), "1\u{00AA}");
assertSame('masculine ordinal kept in 1oC', S("1\u{00BA}C"), "1\u{00BA}C");
assertSame('degree sign not folded by nfkc', S("1\u{00B0}C"), "1\u{00B0}C");
assertSame('mixed protected and nfkc', S("m\u{00B2} \u{FB01}"), "m\u{00B2} fi");
assertSame('protected plus zwsp', S("m\u{200B}\u{00B2}"), "m\u{00B2}");
assertSame('compat placeholder collision', S("@@DMK_COMP0@@\u{00B2}"), "@@DMK_COMP0@@\u{00B2}");

$protected = DemarkSanitizer::compatibilityProtectedCharacters();
assertTrue('protected list is non-empty', $protected !== []);
foreach ($protected as $ch) {
    $cp = sprintf('U+%04X', mb_ord($ch, 'UTF-8'));
    $folded = \Normalizer::normalize($ch, \Normalizer::FORM_KC);
    assertTrue("protected {$cp} would fold under NFKC", is_string($folded) && $folded !== $ch);
    assertSame("protected {$cp} kept by sanitize", S($ch), $ch);
    assertSanitizeIdempotent("protected {$cp}", $ch, false);
}

// ---------------------------------------------------------------------------
// Spaces / line endings
// ---------------------------------------------------------------------------

assertSame('nbsp to space', S("a\u{00A0}b"), 'a b');
assertSame('thin space to space', S("a\u{2009}b"), 'a b');
assertSame('crlf to lf', S("a\r\nb"), "a\nb");
assertSame('cr to lf', S("a\rb"), "a\nb");
assertSame('line separator to lf', S("a\u{2028}b"), "a\nb");
assertSame('paragraph separator to lf', S("a\u{2029}b"), "a\nb");
assertSame('multiple spaces collapsed', S('a    b'), 'a b');
assertSame('three blank lines to one', S("a\n\n\n\nb"), "a\n\nb");
assertSame('four blank lines to one', S("a\n\n\n\n\nb"), "a\n\nb");
assertSame('trim leading trailing', S('  hello  '), 'hello');
assertSame('trailing spaces on line', S("hello   \nworld"), "hello\nworld");
assertSame('two tabs collapsed to space', S("a\t\tb"), 'a b');
assertSame('mixed spaces and tabs collapsed', S("a \t b"), 'a b');

// ---------------------------------------------------------------------------
// Homoglyphs contextual
// ---------------------------------------------------------------------------

assertSame('spoof click cyrillic es', S("\u{0441}lick"), 'click');
assertSame('spoof paypal lookalikes', S("\u{0440}\u{0430}\u{0443}\u{0440}\u{0430}l"), 'paypal');
assertSame('spoof lowercase cyrillic chain', S("\u{0430}\u{043E}\u{0440}\u{0441}\u{0435}\u{0445}\u{0443}"), 'aopcexy');
assertSame('spoof uppercase cyrillic', S("\u{0410}\u{041E}\u{0420}\u{0421}\u{0415}\u{0425}\u{0423}"), 'AOPCEXY');
assertSame('uppercase with distinctive Cyrillic stays', S("\u{0410}\u{0413}\u{041e}"), "\u{0410}\u{0413}\u{041e}");
assertSame('privet stays cyrillic', S('Привет'), 'Привет');
assertSame('mixed real russian and spoof latin', S("Привет \u{0441}lick"), 'Привет click');
assertSame('mixed real russian and spoof paypal', S("мир \u{0440}\u{0430}\u{0443}\u{0440}\u{0430}l"), 'мир paypal');
assertSame('mixed real russian uppercase with lookalikes kept', S('ПРИВЕТ'), 'ПРИВЕТ');
assertSame('lookalike-only word cyrillic o', S("\u{043E}\u{043E}\u{043E}"), 'ooo');
assertSame('lookalike-only word cyrillic ha', S("\u{0445}\u{0445}\u{0445}"), 'xxx');
assertSame('greek lookalike only OK', S("\u{039F}\u{039A}"), 'OK');
assertSame('greek lookalike alpha only word', S("\u{03B1}\u{03B1}\u{03B1}"), 'aaa');
assertSame('real greek word Ellada', S('Ελλάδα'), 'Ελλάδα');

// ---------------------------------------------------------------------------
// Emoji preservation
// ---------------------------------------------------------------------------

$family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";
$familyGot = S($family);
assertSame('zwj family intact', $familyGot, $family);
assertContains('zwj family keeps U+200D', $familyGot, "\u{200D}");

$smile = "\u{263A}\u{FE0F}";
$smileGot = S($smile);
assertTrue('vs16 smile keeps face', str_contains($smileGot, "\u{263A}"));
assertTrue('vs16 smile keeps presentation', $smileGot === $smile || $smileGot === "\u{263A}");

$flag = "\u{1F1EB}\u{1F1F7}";
assertSame('flag regional indicators pair', S($flag), $flag);

$skin = "\u{1F44D}\u{1F3FD}";
assertSame('skin tone modifier survives', S($skin), $skin);

$keycap = "1\u{FE0F}\u{20E3}";
assertSame('keycap sequence survives', S($keycap), $keycap);

$statsEmoji = DemarkSanitizer::sanitizeWithStats($family);
assertTrue('stats emoji_preserved >= 1', ($statsEmoji['emoji_preserved'] ?? 0) >= 1);
assertSame('stats emoji text matches family', $statsEmoji['text'] ?? null, $family);

// ---------------------------------------------------------------------------
// Typography flatten
// ---------------------------------------------------------------------------

$emDash = "wait\u{2014}what";
assertSame('em dash kept when flatten false', S($emDash, false), $emDash);
assertSame('em dash kept by default', S($emDash), $emDash);
assertSame('em dash flattened', S($emDash, true), 'wait-what');
assertSame('ellipsis flattened', S("wait\u{2026}", true), 'wait...');
assertSame('ellipsis kept when flatten false', S("wait\u{2026}", false), "wait\u{2026}");
assertSame('ellipsis kept by default', S("wait\u{2026}"), "wait\u{2026}");
assertSame('multiple ellipses preserved when flatten false', S("a\u{2026}\u{2026}b"), "a\u{2026}\u{2026}b");
assertSame('ellipsis placeholder collision', S("@@DMK_ELL0@@\u{2026}"), "@@DMK_ELL0@@\u{2026}");
assertSame('curly quotes flattened', S("\u{201C}quoted\u{201D}", true), '"quoted"');
assertSame('curly quotes kept by default', S("\u{201C}quoted\u{201D}"), "\u{201C}quoted\u{201D}");
assertSame('en dash flattened', S("n\u{2013}dash", true), 'n-dash');

// ---------------------------------------------------------------------------
// Combining marks / Zalgo
// ---------------------------------------------------------------------------

assertSame('two combining marks preserved', S("a\u{0301}\u{0301}"), "\u{00E1}\u{0301}");
assertSame('three combining marks capped', S("a\u{0301}\u{0301}\u{0301}"), "\u{00E1}\u{0301}\u{0301}");
assertSame('four combining marks capped', S("a\u{0301}\u{0301}\u{0301}\u{0301}"), "\u{00E1}\u{0301}\u{0301}");
assertSame('mixed combining marks capped', S("a\u{0301}\u{0302}\u{0303}\u{0304}\u{0305}"), "\u{00E1}\u{0302}\u{0303}");
assertSame('combining run reset after separator', S("a\u{0301}\u{0301}\u{0301} b\u{0301}\u{0301}\u{0301}"), "\u{00E1}\u{0301}\u{0301} \u{0062}\u{0301}\u{0301}");

// ---------------------------------------------------------------------------
// Stats API
// ---------------------------------------------------------------------------

$sample = "café \u{200B}Привет";
$stats = DemarkSanitizer::sanitizeWithStats($sample);
assertSame('sanitize equals stats text', S($sample), $stats['text']);
assertTrue('stats has homoglyphs_replaced', array_key_exists('homoglyphs_replaced', $stats));
assertTrue('stats has emoji_preserved', array_key_exists('emoji_preserved', $stats));

$emptyStats = DemarkSanitizer::sanitizeWithStats('');
assertSame('empty stats text', $emptyStats['text'] ?? null, '');
assertSame('empty stats homoglyphs', $emptyStats['homoglyphs_replaced'] ?? -1, 0);
assertSame('empty stats emoji', $emptyStats['emoji_preserved'] ?? -1, 0);

$spoofStats = DemarkSanitizer::sanitizeWithStats("\u{0441}lick");
assertTrue('spoof click counts homoglyphs', ($spoofStats['homoglyphs_replaced'] ?? 0) >= 1);
assertSame('spoof click stats text', $spoofStats['text'] ?? null, 'click');

$oneArg = DemarkSanitizer::sanitize("keep\u{2014}dash");
assertSame('default flatten is false via one-arg sanitize', $oneArg, "keep\u{2014}dash");

// ---------------------------------------------------------------------------
// Hidden channel analysis (before cleanup)
// ---------------------------------------------------------------------------

$analysis = DemarkSanitizer::sanitizeWithStats("a\u{200B}b\u{202E}c\u{FE00}d\u{E000}e\u{E0061}f");
assertSame('hidden channels total', $analysis['hidden_channels']['total'] ?? null, 5);
assertSame('hidden channels zwsp', $analysis['hidden_channels']['channels']['zwsp'] ?? null, 1);
assertSame('hidden channels bidi', $analysis['hidden_channels']['channels']['bidi'] ?? null, 1);
assertSame('hidden channels variation_selector', $analysis['hidden_channels']['channels']['variation_selector'] ?? null, 1);
assertSame('hidden channels pua', $analysis['hidden_channels']['channels']['pua'] ?? null, 1);
assertSame('hidden channels tag', $analysis['hidden_channels']['channels']['tag'] ?? null, 1);

$cleanWithEmoji = DemarkSanitizer::sanitizeWithStats("x\u{263A}\u{FE0F}y");
assertSame('emoji-only hidden channels not counted', $cleanWithEmoji['hidden_channels']['total'] ?? null, 0);

$emptyAnalysis = DemarkSanitizer::sanitizeWithStats('');
assertSame('empty has hidden_channels array', array_key_exists('hidden_channels', $emptyAnalysis), true);
assertSame('empty hidden channels total', $emptyAnalysis['hidden_channels']['total'] ?? null, 0);

// ---------------------------------------------------------------------------
// Regression
// ---------------------------------------------------------------------------

assertSame('ascii apostrophe french', S("l'été"), "l'été");
assertSame('curly apostrophe kept by default', S("l\u{2019}été"), "l\u{2019}été");
assertSame('curly apostrophe flattened', S("l\u{2019}été", true), "l'été");

// ---------------------------------------------------------------------------
// Combined
// ---------------------------------------------------------------------------

assertSame(
    'zwsp plus accents plus newline',
    S("café\u{200B}\nœuf"),
    "café\nœuf"
);
assertSame(
    'bom nfkc zwsp trim',
    S("\u{FEFF}  \u{FF21}\u{200B}B  "),
    'AB'
);

// ---------------------------------------------------------------------------
// Properties
// ---------------------------------------------------------------------------

mt_srand(424242);

foreach ([
    'empty' => '',
    'ascii' => 'The quick brown fox',
    'with zwsp' => "hel\u{200B}lo",
    'with bom' => "\u{FEFF}  hello\u{00A0}world",
    'spoof click' => "\u{0441}lick",
    'greek spoof' => "\u{039F}\u{039A}",
    'emoji family' => "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}",
    'ellipses' => "wait\u{2026} now",
    'flatten punctuation' => "wait\u{2014}now",
    'combo mark spike' => "a\u{0301}\u{0301}\u{0301}b",
    'superscript unit' => "25 m\u{00B2}",
    'fractions and numero' => "\u{00BD} \u{2116} 1\u{00BA}C",
] as $name => $input) {
    assertSanitizeIdempotent("{$name} default", $input, false);
    assertSanitizeIdempotent("{$name} flatten", $input, true);
}

for ($i = 0; $i < 24; $i++) {
    $fuzz = makeUnicodeFuzzText(mt_rand(4, 24));
    assertSanitizeIdempotent("fuzz {$i} default", $fuzz, false);
    assertSanitizeIdempotent("fuzz {$i} flatten", $fuzz, true);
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
