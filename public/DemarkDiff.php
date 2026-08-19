<?php declare(strict_types=1);

final class DemarkDiff
{
    public static function ops(string $before, string $after): array
    {
        $a = self::chars($before);
        $b = self::chars($after);
        return self::coalesce(self::diffChars($a, $b));
    }

    public static function hasChanges(array $ops): bool
    {
        foreach ($ops as [$type]) {
            if ($type !== 'eq') {
                return true;
            }
        }
        return false;
    }

    public static function toHtml(string $before, string $after): string
    {
        return self::render(self::ops($before, $after));
    }

    public static function render(array $ops): string
    {
        $html = '';
        foreach ($ops as [$type, $text]) {
            $html .= self::renderChunk($type, $text);
        }
        return $html;
    }

    private static function chars(string $text): array
    {
        if ($text === '') {
            return [];
        }
        if (function_exists('mb_scrub')) {
            $prev = mb_substitute_character();
            mb_substitute_character('none');
            $text = mb_scrub($text, 'UTF-8');
            mb_substitute_character($prev);
        }
        return mb_str_split($text, 1, 'UTF-8');
    }

    private static function diffChars(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $pre = 0;
        $limit = min($n, $m);
        while ($pre < $limit && $a[$pre] === $b[$pre]) {
            $pre++;
        }
        $suf = 0;
        while ($suf < $n - $pre && $suf < $m - $pre && $a[$n - 1 - $suf] === $b[$m - 1 - $suf]) {
            $suf++;
        }

        $ops = [];
        if ($pre > 0) {
            $ops[] = ['eq', implode('', array_slice($a, 0, $pre))];
        }

        $midA = array_slice($a, $pre, $n - $pre - $suf);
        $midB = array_slice($b, $pre, $m - $pre - $suf);
        foreach (self::myers($midA, $midB) as $op) {
            $ops[] = $op;
        }

        if ($suf > 0) {
            $ops[] = ['eq', implode('', array_slice($a, $n - $suf))];
        }
        return $ops;
    }

    private static function myers(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        if ($n === 0 && $m === 0) {
            return [];
        }
        if ($n === 0) {
            return [['ins', implode('', $b)]];
        }
        if ($m === 0) {
            return [['del', implode('', $a)]];
        }

        $max = $n + $m;
        $cap = 4000;
        $v = [1 => 0];
        $trace = [];

        for ($d = 0; $d <= $max; $d++) {
            if ($d > $cap) {
                return [['del', implode('', $a)], ['ins', implode('', $b)]];
            }
            $trace[] = $v;
            for ($k = -$d; $k <= $d; $k += 2) {
                if ($k === -$d || ($k !== $d && ($v[$k - 1] ?? 0) < ($v[$k + 1] ?? 0))) {
                    $x = $v[$k + 1] ?? 0;
                } else {
                    $x = ($v[$k - 1] ?? 0) + 1;
                }
                $y = $x - $k;
                while ($x < $n && $y < $m && $a[$x] === $b[$y]) {
                    $x++;
                    $y++;
                }
                $v[$k] = $x;
                if ($x >= $n && $y >= $m) {
                    return self::backtrack($trace, $a, $b);
                }
            }
        }

        return [['del', implode('', $a)], ['ins', implode('', $b)]];
    }

    private static function backtrack(array $trace, array $a, array $b): array
    {
        $x = count($a);
        $y = count($b);
        $ops = [];

        for ($d = count($trace) - 1; $d >= 0; $d--) {
            $v = $trace[$d];
            $k = $x - $y;
            if ($k === -$d || ($k !== $d && ($v[$k - 1] ?? 0) < ($v[$k + 1] ?? 0))) {
                $prevK = $k + 1;
            } else {
                $prevK = $k - 1;
            }
            $prevX = $v[$prevK] ?? 0;
            $prevY = $prevX - $prevK;

            while ($x > $prevX && $y > $prevY) {
                $ops[] = ['eq', $a[$x - 1]];
                $x--;
                $y--;
            }
            if ($d > 0) {
                if ($x === $prevX) {
                    $ops[] = ['ins', $b[$y - 1]];
                } else {
                    $ops[] = ['del', $a[$x - 1]];
                }
            }
            $x = $prevX;
            $y = $prevY;
        }

        return array_reverse($ops);
    }

    private static function coalesce(array $ops): array
    {
        $out = [];
        foreach ($ops as [$type, $text]) {
            if ($text === '') {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last][0] === $type) {
                $out[$last][1] .= $text;
            } else {
                $out[] = [$type, $text];
            }
        }
        return $out;
    }

    private static function renderChunk(string $type, string $text): string
    {
        if ($type === 'eq') {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        }

        $inner = '';
        foreach (mb_str_split($text, 1, 'UTF-8') as $ch) {
            [$label, $extra] = self::displayChar($ch);
            if ($label !== $ch || $extra !== '') {
                $inner .= '<span class="diff-ghost" title="'
                    . htmlspecialchars(self::codepointTitle($ch), ENT_QUOTES, 'UTF-8')
                    . '">'
                    . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
                    . '</span>'
                    . htmlspecialchars($extra, ENT_QUOTES, 'UTF-8');
            } else {
                $inner .= htmlspecialchars($ch, ENT_QUOTES, 'UTF-8');
            }
        }

        $tag = $type === 'del' ? 'del' : 'ins';
        $cls = $type === 'del' ? 'diff-del' : 'diff-ins';
        return '<' . $tag . ' class="' . $cls . '">' . $inner . '</' . $tag . '>';
    }

    private static function displayChar(string $ch): array
    {
        $cp = mb_ord($ch, 'UTF-8');
        static $names = [
            0x0009 => '⇥',
            0x000A => '↵',
            0x000D => 'CR',
            0x00A0 => 'NBSP',
            0x00AD => 'SHY',
            0x034F => 'CGJ',
            0x1680 => 'SP',
            0x180E => 'MVS',
            0x2000 => 'SP',
            0x2001 => 'SP',
            0x2002 => 'SP',
            0x2003 => 'SP',
            0x2004 => 'SP',
            0x2005 => 'SP',
            0x2006 => 'SP',
            0x2007 => 'SP',
            0x2008 => 'SP',
            0x2009 => 'THIN',
            0x200A => 'HAIR',
            0x200B => 'ZWSP',
            0x200C => 'ZWNJ',
            0x200D => 'ZWJ',
            0x200E => 'LRM',
            0x200F => 'RLM',
            0x2028 => 'LSEP',
            0x2029 => 'PSEP',
            0x202A => 'LRE',
            0x202B => 'RLE',
            0x202C => 'PDF',
            0x202D => 'LRO',
            0x202E => 'RLO',
            0x202F => 'NNBSP',
            0x205F => 'MMSP',
            0x2060 => 'WJ',
            0x2066 => 'LRI',
            0x2067 => 'RLI',
            0x2068 => 'FSI',
            0x2069 => 'PDI',
            0x2800 => 'BLANK',
            0x3000 => 'IDSP',
            0x3164 => 'HFILL',
            0xFEFF => 'BOM',
            0xFFA0 => 'HFILL',
        ];

        if ($ch === ' ') {
            return ['·', ''];
        }
        if ($cp === 0x000A) {
            return ['↵', "\n"];
        }
        if (isset($names[$cp])) {
            return [$names[$cp], ''];
        }
        if ($cp >= 0xFE00 && $cp <= 0xFE0F) {
            return ['VS' . ($cp - 0xFDFF), ''];
        }
        if ($cp >= 0xE0100 && $cp <= 0xE01EF) {
            return ['VS', ''];
        }
        if ($cp >= 0xE0000 && $cp <= 0xE007F) {
            return ['TAG', ''];
        }
        if (($cp >= 0xE000 && $cp <= 0xF8FF) || ($cp >= 0xF0000 && $cp <= 0xFFFFD) || ($cp >= 0x100000 && $cp <= 0x10FFFD)) {
            return ['PUA', ''];
        }
        if ($cp < 0x20 || $cp === 0x7F || preg_match('/\p{C}|\p{Z}/u', $ch) === 1) {
            return [sprintf('U+%04X', $cp), ''];
        }
        return [$ch, ''];
    }

    private static function codepointTitle(string $ch): string
    {
        return sprintf('U+%04X', mb_ord($ch, 'UTF-8'));
    }
}
