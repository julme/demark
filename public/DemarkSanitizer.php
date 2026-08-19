<?php declare(strict_types=1);

final class DemarkSanitizer
{
    public static function sanitize(string $text, bool $flattenTypography = false): string
    {
        return self::sanitizeWithStats($text, $flattenTypography)['text'];
    }

    public static function sanitizeWithStats(string $text, bool $flattenTypography = false): array
    {
        if ($text === '') {
            return ['text' => '', 'homoglyphs_replaced' => 0, 'emoji_preserved' => 0];
        }

        // 1. UTF-8 valide (supprime octets illégaux)
        $text = self::toValidUtf8($text);

        // 2. BOM explicite
        $text = preg_replace('/\x{FEFF}/u', '', $text) ?? $text;

        // 3. Préserver les ellipses quand la typographie n'est pas aplatie
        $ellipsisMap = [];
        if (!$flattenTypography) {
            [$text, $ellipsisMap] = self::extractEllipsisSequences($text);
        }

        // 4. NFKC — fusionne compatibilité, ligatures, alphabets mathématiques
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
        if ($normalized !== false) {
            $text = $normalized;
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

    private static function restoreEllipsisSequences(string $text, array $map): string
    {
        if ($map === []) {
            return $text;
        }
        return strtr($text, $map);
    }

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

    private static function restoreEmojiSequences(string $text, array $map): string
    {
        if ($map === []) {
            return $text;
        }
        return strtr($text, $map);
    }

    private static function latinizeMixedLookalikes(string $text): array
    {
        static $cyrMap = [
            "\u{0430}" => 'a', "\u{0435}" => 'e', "\u{043E}" => 'o',
            "\u{0440}" => 'p', "\u{0441}" => 'c', "\u{0443}" => 'y',
            "\u{0445}" => 'x', "\u{0456}" => 'i', "\u{0501}" => 'd',
        ];
        static $greekMap = [
            "\u{0391}" => 'A', "\u{0392}" => 'B', "\u{0395}" => 'E',
            "\u{0397}" => 'H', "\u{0399}" => 'I', "\u{039A}" => 'K',
            "\u{039C}" => 'M', "\u{039D}" => 'N', "\u{039F}" => 'O',
            "\u{03A1}" => 'P', "\u{03A4}" => 'T', "\u{03A5}" => 'Y',
            "\u{03A7}" => 'X', "\u{03B1}" => 'a', "\u{03BF}" => 'o',
            "\u{03BD}" => 'v', "\u{03C1}" => 'p', "\u{03C5}" => 'u',
            "\u{03F2}" => 'c', "\u{03F3}" => 'j',
        ];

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
        return preg_match(
            '/(?![\x{0430}\x{0435}\x{043E}\x{0440}\x{0441}\x{0443}\x{0445}\x{0456}\x{0501}])\p{Cyrillic}/u',
            $word
        ) === 1;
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
