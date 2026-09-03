<?php declare(strict_types=1);

final class DemarkSanitizer
{
    public static function sanitize(string $text, bool $flattenTypography = false): string
    {
        return self::sanitizeWithStats($text, $flattenTypography)['text'];
    }

    /**
     * @return array{
     *     text: string,
     *     homoglyphs_replaced: int,
     *     emoji_preserved: int,
     *     hidden_channels: array{total: int, channels: array<string, int>}
     * }
     */
    public static function sanitizeWithStats(string $text, bool $flattenTypography = false): array
    {
        if ($text === '') {
            return [
                'text' => '',
                'homoglyphs_replaced' => 0,
                'emoji_preserved' => 0,
                'hidden_channels' => self::emptyHiddenChannelStats(),
            ];
        }

        // 1. UTF-8 valide (supprime octets illégaux)
        $text = self::toValidUtf8($text);

        // 1b. Analyse des canaux cachés AVANT nettoyage (hors emoji)
        $hiddenChannels = self::analyzeHiddenChannels($text);

        // 2. BOM explicite
        $text = preg_replace('/\x{FEFF}/u', '', $text) ?? $text;

        // 3. Préserver les ellipses quand la typographie n'est pas aplatie
        $ellipsisMap = [];
        if (!$flattenTypography) {
            [$text, $ellipsisMap] = self::extractEllipsisSequences($text);
        }

        // 4. Protéger certains caractères de compatibilité légitimes avant NFKC
        [$text, $compatibilityMap] = self::protectCompatibilityTokens($text);

        // 4b. NFKC — fusionne compatibilité, ligatures, alphabets mathématiques
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
        if ($normalized !== false) {
            $text = $normalized;
        }

        if ($compatibilityMap !== []) {
            $text = self::restoreCompatibilityTokens($text, $compatibilityMap);
        }

        // 5. Limiter les marques diacritiques consécutives
        $text = self::limitConsecutiveCombiningMarks($text);

        // 6. Fins de ligne canoniques
        $text = preg_replace('/\r\n|\r|\x{2028}|\x{2029}/u', "\n", $text) ?? $text;

        // 7. Preserve emoji sequences (ZWJ / VS / flags / keycaps / skin tones)
        [$text, $emojiMap, $emojiPreserved] = self::extractEmojiSequences($text);

        // 8. Destruction canaux cachés
        $text = self::stripHiddenChannels($text);
        [$text, $homoglyphsReplaced] = self::latinizeMixedLookalikes($text);

        // 9. Espaces exotiques (Zs) → espace simple
        $text = preg_replace('/\p{Zs}/u', ' ', $text) ?? $text;

        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;

        // 9. Optionnel : aplatir ponctuation signature-LLM
        if ($flattenTypography) {
            $text = self::flattenTypography($text);
        }

        // 10. Nettoyage final espaces
        $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = trim($text);

        if (!$flattenTypography && $ellipsisMap !== []) {
            $text = self::restoreEllipsisSequences($text, $ellipsisMap);
        }

        // 11. Restore emoji
        $text = self::restoreEmojiSequences($text, $emojiMap);

        return [
            'text' => $text,
            'homoglyphs_replaced' => $homoglyphsReplaced,
            'emoji_preserved' => $emojiPreserved,
            'hidden_channels' => $hiddenChannels,
        ];
    }

    private static function toValidUtf8(string $text): string
    {
        if (function_exists('mb_scrub')) {
            $prev = mb_substitute_character();
            mb_substitute_character('none');
            $text = mb_scrub($text, 'UTF-8');
            mb_substitute_character($prev);
            return $text;
        }
        $clean = iconv('UTF-8', 'UTF-8//IGNORE', $text);
        return $clean === false ? '' : $clean;
    }

    private static function stripHiddenChannels(string $text): string
    {
        // a) Toute catégorie C (Other) sauf \t\n\r
        $text = preg_replace('/[^\P{C}\t\n\r]/u', '', $text) ?? $text;

        // b) Variation selectors (certains Mn selon versions Unicode)
        $text = preg_replace('/[\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $text) ?? $text;

        // c) Faux glyphes / fillers / CGJ / soft hyphen / braille blank
        $text = preg_replace('/[\x{00AD}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180E}\x{3164}\x{FFA0}\x{2800}]/u', '', $text) ?? $text;

        return $text;
    }

    /**
     * @return array{total: int, channels: array<string, int>}
     */
    private static function analyzeHiddenChannels(string $text): array
    {
        [$emojiSafeText] = self::extractEmojiSequences($text);
        $stats = self::emptyHiddenChannelStats();

        if ($emojiSafeText === '') {
            return $stats;
        }

        foreach (mb_str_split($emojiSafeText, 1, 'UTF-8') as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if ($cp === false) {
                continue;
            }

            if ($cp === 0x200B) {
                $stats['channels']['zwsp']++;
            } elseif ($cp === 0x200C) {
                $stats['channels']['zwnj']++;
            } elseif ($cp === 0x200D) {
                $stats['channels']['zwj']++;
            } elseif ($cp === 0x2060) {
                $stats['channels']['word_joiner']++;
            } elseif ($cp === 0xFEFF) {
                $stats['channels']['bom']++;
            } elseif (
                $cp === 0x200E || $cp === 0x200F
                || ($cp >= 0x202A && $cp <= 0x202E)
                || $cp === 0x061C
                || ($cp >= 0x2066 && $cp <= 0x2069)
            ) {
                $stats['channels']['bidi']++;
            } elseif (
                ($cp >= 0xFE00 && $cp <= 0xFE0F)
                || ($cp >= 0xE0100 && $cp <= 0xE01EF)
            ) {
                $stats['channels']['variation_selector']++;
            } elseif ($cp >= 0xE0000 && $cp <= 0xE007F) {
                $stats['channels']['tag']++;
            } elseif (
                ($cp >= 0xE000 && $cp <= 0xF8FF)
                || ($cp >= 0xF0000 && $cp <= 0xFFFFD)
                || ($cp >= 0x100000 && $cp <= 0x10FFFD)
            ) {
                $stats['channels']['pua']++;
            } elseif (preg_match('/[\p{C}&&[^\x{0009}\x{000A}\x{000D}]]/u', $ch) === 1) {
                $stats['channels']['category_c_other']++;
            }
        }

        $stats['total'] = array_sum($stats['channels']);
        return $stats;
    }

    /**
     * @return array{total: int, channels: array<string, int>}
     */
    private static function emptyHiddenChannelStats(): array
    {
        return [
            'total' => 0,
            'channels' => [
                'zwsp' => 0,
                'zwnj' => 0,
                'zwj' => 0,
                'word_joiner' => 0,
                'bidi' => 0,
                'variation_selector' => 0,
                'tag' => 0,
                'pua' => 0,
                'bom' => 0,
                'category_c_other' => 0,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function extractEllipsisSequences(string $text): array
    {
        $prefix = '@@DMK_ELL';
        while (str_contains($text, $prefix)) {
            $prefix .= 'X';
        }

        $map = [];
        $count = 0;
        $text = preg_replace_callback('/\x{2026}/u', static function (array $m) use (&$map, &$count, $prefix): string {
            $key = $prefix . $count . '@@';
            $map[$key] = $m[0];
            $count++;
            return $key;
        }, $text) ?? $text;

        return [$text, $map];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function protectCompatibilityTokens(string $text): array
    {
        if ($text === '') {
            return [$text, []];
        }

        $tokens = self::compatibilityProtectedCharacters();
        if ($tokens === []) {
            return [$text, []];
        }

        static $pattern = null;
        if ($pattern === null) {
            $pattern = '/[' . implode('', array_map(
                static fn(string $token): string => preg_quote($token, '/'),
                $tokens
            )) . ']/u';
        }

        $prefix = '@@DMK_COMP';
        while (str_contains($text, $prefix)) {
            $prefix .= 'X';
        }

        $replacementMap = [];
        $count = 0;
        $text = preg_replace_callback($pattern, static function (array $m) use (&$replacementMap, &$count, $prefix): string {
            $key = $prefix . $count . '@@';
            $replacementMap[$key] = $m[0];
            $count++;
            return $key;
        }, $text) ?? $text;

        return [$text, $replacementMap];
    }

    /**
     * @param array<string, string> $map
     */
    private static function restoreCompatibilityTokens(string $text, array $map): string
    {
        if ($map === []) {
            return $text;
        }

        return strtr($text, $map);
    }

    /**
     * Compatibility glyphs kept as themselves around NFKC.
     * Ligatures, fullwidth and mathematical alphabets still fold.
     *
     * @return list<string>
     */
    public static function compatibilityProtectedCharacters(): array
    {
        static $chars = null;
        if ($chars !== null) {
            return $chars;
        }

        $chars = [
            "\u{00AA}", "\u{00BA}", "\u{2116}",
            "\u{00B2}", "\u{00B3}", "\u{00B9}",
            "\u{2070}", "\u{2071}", "\u{2074}", "\u{2075}",
            "\u{2076}", "\u{2077}", "\u{2078}", "\u{2079}",
            "\u{207A}", "\u{207B}", "\u{207C}", "\u{207D}",
            "\u{207E}", "\u{207F}",
            "\u{2080}", "\u{2081}", "\u{2082}", "\u{2083}",
            "\u{2084}", "\u{2085}", "\u{2086}", "\u{2087}",
            "\u{2088}", "\u{2089}", "\u{208A}", "\u{208B}",
            "\u{208C}", "\u{208D}", "\u{208E}",
            "\u{2090}", "\u{2091}", "\u{2092}", "\u{2093}",
            "\u{2094}", "\u{2095}", "\u{2096}", "\u{2097}",
            "\u{2098}", "\u{2099}", "\u{209A}", "\u{209B}",
            "\u{209C}",
            "\u{00BC}", "\u{00BD}", "\u{00BE}",
            "\u{2150}", "\u{2151}", "\u{2152}", "\u{2153}",
            "\u{2154}", "\u{2155}", "\u{2156}", "\u{2157}",
            "\u{2158}", "\u{2159}", "\u{215A}", "\u{215B}",
            "\u{215C}", "\u{215D}", "\u{215E}", "\u{215F}",
            "\u{2189}",
        ];

        return $chars;
    }

    private static function limitConsecutiveCombiningMarks(string $text, int $maxConsecutiveMarks = 2): string
    {
        if ($text === '' || $maxConsecutiveMarks < 1) {
            return $text;
        }

        $len = mb_strlen($text, 'UTF-8');
        $out = '';
        $run = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = mb_substr($text, $i, 1, 'UTF-8');
            if (preg_match('/\p{Mn}/u', $ch) === 1) {
                $run++;
                if ($run <= $maxConsecutiveMarks) {
                    $out .= $ch;
                }
                continue;
            }

            $run = 0;
            $out .= $ch;
        }

        return $out;
    }

    /**
     * @param array<string, string> $map
     */
    private static function restoreEllipsisSequences(string $text, array $map): string
    {
        if ($map === []) {
            return $text;
        }
        return strtr($text, $map);
    }

    /**
     * @return array{0: string, 1: array<string, string>, 2: int}
     */
    private static function extractEmojiSequences(string $text): array
    {
        $prefix = '@@DMK';
        while (str_contains($text, $prefix)) {
            $prefix .= 'X';
        }

        $pattern = '/'
            . '(?:'
            .   '\p{Extended_Pictographic}'
            .   '(?:\x{FE0E}|\x{FE0F}|[\x{1F3FB}-\x{1F3FF}])?'
            . ')'
            . '(?:'
            .   '\x{200D}'
            .   '\p{Extended_Pictographic}'
            .   '(?:\x{FE0E}|\x{FE0F}|[\x{1F3FB}-\x{1F3FF}])?'
            . ')+'
            . '|[\#*0-9]\x{FE0F}?\x{20E3}'
            . '|[\x{1F1E6}-\x{1F1FF}]{2}'
            . '|\p{Extended_Pictographic}[\x{1F3FB}-\x{1F3FF}]'
            . '|\p{Extended_Pictographic}[\x{FE0E}\x{FE0F}]'
            . '/u';

        $map = [];
        $count = 0;
        $text = preg_replace_callback($pattern, static function (array $m) use (&$map, &$count, $prefix): string {
            $key = $prefix . $count . '@@';
            $map[$key] = $m[0];
            $count++;
            return $key;
        }, $text) ?? $text;

        return [$text, $map, $count];
    }

    /**
     * @param array<string, string> $map
     */
    private static function restoreEmojiSequences(string $text, array $map): string
    {
        if ($map === []) {
            return $text;
        }
        return strtr($text, $map);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private static function latinizeMixedLookalikes(string $text): array
    {
        $cyrMap = self::cyrillicLookalikeMap();
        $greekMap = self::greekLookalikeMap();

        $parts = preg_split('/([\s\p{P}]+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return [$text, 0];
        }

        $replaced = 0;
        foreach ($parts as $i => $part) {
            if ($part === '' || preg_match('/^[\s\p{P}]+$/u', $part) === 1) {
                continue;
            }

            $map = [];
            if (!self::hasDistinctiveCyrillic($part)) {
                $map += $cyrMap;
            }
            if (!self::hasDistinctiveGreek($part)) {
                $map += $greekMap;
            }
            if ($map === []) {
                continue;
            }

            $latinized = strtr($part, $map);
            if ($latinized === $part) {
                continue;
            }

            foreach (mb_str_split($part, 1, 'UTF-8') as $ch) {
                if (isset($map[$ch])) {
                    $replaced++;
                }
            }
            $parts[$i] = $latinized;
        }

        return [implode('', $parts), $replaced];
    }

    private static function hasDistinctiveCyrillic(string $word): bool
    {
        static $nonDistinctive = null;

        if ($nonDistinctive === null) {
            $nonDistinctive = array_fill_keys(array_keys(self::cyrillicLookalikeMap()), true);
        }

        foreach (mb_str_split($word, 1, 'UTF-8') as $ch) {
            if (preg_match('/\p{Cyrillic}/u', $ch) !== 1) {
                continue;
            }

            if (!isset($nonDistinctive[$ch])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function cyrillicLookalikeMap(): array
    {
        return [
            "\u{0430}" => 'a', "\u{0435}" => 'e', "\u{043E}" => 'o',
            "\u{0440}" => 'p', "\u{0441}" => 'c', "\u{0443}" => 'y',
            "\u{0445}" => 'x', "\u{0456}" => 'i', "\u{0501}" => 'd',
            "\u{0410}" => 'A', "\u{041E}" => 'O', "\u{0420}" => 'P',
            "\u{0421}" => 'C', "\u{0415}" => 'E', "\u{0425}" => 'X',
            "\u{0423}" => 'Y',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function greekLookalikeMap(): array
    {
        return [
            "\u{0391}" => 'A', "\u{0392}" => 'B', "\u{0395}" => 'E',
            "\u{0397}" => 'H', "\u{0399}" => 'I', "\u{039A}" => 'K',
            "\u{039C}" => 'M', "\u{039D}" => 'N', "\u{039F}" => 'O',
            "\u{03A1}" => 'P', "\u{03A4}" => 'T', "\u{03A5}" => 'Y',
            "\u{03A7}" => 'X', "\u{03B1}" => 'a', "\u{03BF}" => 'o',
            "\u{03BD}" => 'v', "\u{03C1}" => 'p', "\u{03C5}" => 'u',
            "\u{03F2}" => 'c', "\u{03F3}" => 'j',
        ];
    }

    private static function hasDistinctiveGreek(string $word): bool
    {
        return preg_match(
            '/(?![\x{0391}\x{0392}\x{0395}\x{0397}\x{0399}\x{039A}\x{039C}\x{039D}\x{039F}\x{03A1}\x{03A4}\x{03A5}\x{03A7}\x{03B1}\x{03BF}\x{03BD}\x{03C1}\x{03C5}\x{03F2}\x{03F3}])\p{Greek}/u',
            $word
        ) === 1;
    }

    private static function flattenTypography(string $text): string
    {
        return strtr($text, [
            "\u{2010}" => '-', "\u{2011}" => '-', "\u{2012}" => '-',
            "\u{2013}" => '-', "\u{2014}" => '-', "\u{2212}" => '-',
            "\u{2026}" => '...',
            "\u{2018}" => "'", "\u{2019}" => "'", "\u{201A}" => "'",
            "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"',
            "\u{00B4}" => "'", "\u{02BC}" => "'",
        ]);
    }
}
