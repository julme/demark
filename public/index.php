<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demark — Nettoyage de texte LLM</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f4f4f5;
            color: #18181b;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            min-height: 100vh;
            padding: 3rem 1rem;
        }
        .container {
            background: #fff;
            width: 100%;
            max-width: 720px;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 4px 24px rgba(0,0,0,0.06);
        }
        h1 { font-size: 1.5rem; margin-bottom: 0.5rem; }
        p.desc { color: #52525b; font-size: 0.95rem; margin-bottom: 1.5rem; line-height: 1.5; }
        label { display: block; font-weight: 600; margin-bottom: 0.5rem; font-size: 0.9rem; }
        textarea {
            width: 100%;
            min-height: 160px;
            padding: 0.75rem;
            border: 1px solid #d4d4d8;
            border-radius: 8px;
            font-size: 1rem;
            font-family: inherit;
            resize: vertical;
            transition: border-color 0.2s;
        }
        textarea:focus { outline: none; border-color: #18181b; }
        .options { margin: 1rem 0; display: flex; gap: 1.5rem; align-items: center; flex-wrap: wrap; }
        .options label { display: inline-flex; align-items: center; gap: 0.4rem; font-weight: 500; cursor: pointer; margin: 0; }
        .options input[type="checkbox"] { width: 1.1rem; height: 1.1rem; cursor: pointer; }
        .actions {
            margin-top: 1rem;
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }
        button {
            background: #18181b;
            color: #fff;
            border: none;
            padding: 0.6rem 1.2rem;
            font-size: 1rem;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.2s;
        }
        button:hover { background: #000; }
        .secondary {
            background: #e4e4e7;
            color: #18181b;
        }
        .secondary:hover { background: #d4d4d8; }
        .result-area {
            margin-top: 1.5rem;
        }
        .result-area label { display: flex; justify-content: space-between; align-items: center; }
        .badge {
            font-size: 0.75rem;
            font-weight: 600;
            background: #dcfce7;
            color: #166534;
            padding: 0.2rem 0.5rem;
            border-radius: 999px;
        }
        .info {
            margin-top: 1rem;
            font-size: 0.8rem;
            color: #71717a;
        }
        .info ul { margin-left: 1.2rem; margin-top: 0.25rem; }
        .info li { margin-bottom: 0.15rem; }
        .diff-info {
            background: #fef9c3;
            color: #854d0e;
            padding: 0.5rem 0.75rem;
            border-radius: 6px;
            font-size: 0.8rem;
            margin-bottom: 0.75rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Demark</h1>
        <p class="desc">
            Colle un texte ci-dessous et clique sur <strong>Demark</strong>.<br>
            Le texte sera nettoyé des watermarks invisibles (Unicode) tout en conservant
            son sens, ses accents et sa structure. UTF-8 pur, sans canaux cachés.
        </p>

        <form method="POST" action="">
            <label for="input">Texte source</label>
            <textarea id="input" name="text" placeholder="Colle ton texte ici..."><?= isset($_POST['text']) ? htmlspecialchars($_POST['text'], ENT_QUOTES, 'UTF-8') : '' ?></textarea>
            
            <div class="options">
                <label>
                    <input type="checkbox" name="flatten" value="1" <?= (isset($_POST['flatten']) && $_POST['flatten'] === '1') ? 'checked' : '' ?>>
                    Aplatir la ponctuation typographique
                </label>
            </div>
            
            <div class="actions">
                <button type="submit">Demark</button>
                <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['text'])): ?>
                    <button type="button" class="secondary" onclick="copyResult()">Copier le résultat</button>
                <?php endif; ?>
            </div>
        </form>

        <?php

        final class DemarkSanitizer
        {
            public static function sanitize(string $text, bool $flattenTypography = true): string
            {
                if ($text === '') {
                    return '';
                }

                // 1. UTF-8 valide (supprime octets illégaux)
                $text = self::toValidUtf8($text);

                // 2. BOM explicite
                $text = preg_replace('/\x{FEFF}/u', '', $text) ?? $text;

                // 3. NFKC — fusionne compatibilité, ligatures, alphabets mathématiques
                $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
                if ($normalized !== false) {
                    $text = $normalized;
                }

                // 4. Fins de ligne canoniques
                $text = preg_replace('/\r\n|\r|\x{2028}|\x{2029}/u', "\n", $text) ?? $text;

                // 5. Destruction canaux cachés
                $text = self::stripHiddenChannels($text);

                // 6. Espaces exotiques (Zs) → espace simple
                $text = preg_replace('/\p{Zs}/u', ' ', $text) ?? $text;

                // 7. Contrôles ASCII hors \t\n
                $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text) ?? $text;

                // 8. Optionnel : aplatir ponctuation signature-LLM
                if ($flattenTypography) {
                    $text = self::flattenTypography($text);
                }

                // 9. Nettoyage final espaces
                $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
                $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
                $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;

                return trim($text);
            }

            private static function toValidUtf8(string $text): string
            {
                if (function_exists('mb_scrub')) {
                    return mb_scrub($text, 'UTF-8');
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

                // d) Anti-homoglyphes cyrilliques/grecs lookalike → latin
                $text = self::latinizeMixedLookalikes($text);

                return $text;
            }

            private static function latinizeMixedLookalikes(string $text): string
            {
                static $map = [
                    "\u{0430}" => 'a', "\u{0435}" => 'e', "\u{043E}" => 'o',
                    "\u{0440}" => 'p', "\u{0441}" => 'c', "\u{0443}" => 'y',
                    "\u{0445}" => 'x', "\u{0456}" => 'i', "\u{0501}" => 'd',
                    "\u{0391}" => 'A', "\u{0392}" => 'B', "\u{0395}" => 'E',
                    "\u{0397}" => 'H', "\u{0399}" => 'I', "\u{039A}" => 'K',
                    "\u{039C}" => 'M', "\u{039D}" => 'N', "\u{039F}" => 'O',
                    "\u{03A1}" => 'P', "\u{03A4}" => 'T', "\u{03A5}" => 'Y',
                    "\u{03A7}" => 'X', "\u{03B1}" => 'a', "\u{03BF}" => 'o',
                    "\u{03BD}" => 'v', "\u{03C1}" => 'p', "\u{03C5}" => 'u',
                    "\u{03F2}" => 'c', "\u{03F3}" => 'j',
                ];
                return strtr($text, $map);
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

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['text'])) {
            $raw = $_POST['text'];
            $flatten = isset($_POST['flatten']) && $_POST['flatten'] === '1';
            $clean = DemarkSanitizer::sanitize($raw, $flatten);
            $before = mb_strlen($raw);
            $after = mb_strlen($clean);
            $diff = $before - $after;
        ?>
            <div class="result-area">
                <div class="diff-info">
                    Nettoyage : <?= $diff ?> caractère(s) retiré(s) / normalisé(s) &middot;
                    Avant : <?= $before ?> &middot; Après : <?= $after ?>
                </div>
                <label for="result">
                    Résultat nettoyé
                    <span class="badge"><?= $after ?> caractères</span>
                </label>
                <textarea id="result" readonly><?= htmlspecialchars($clean, ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
        <?php } ?>

        <div class="info">
            <strong>Ce qui est retiré / normalisé :</strong>
            <ul>
                <li>Espaces à largeur nulle (ZWSP, ZWNJ, ZWJ, Word Joiner)</li>
                <li>BOM / ZWNBSP en plein texte</li>
                <li>Contrôles bidirectionnels (LRM, RLM, bidi, isolats)</li>
                <li>Espaces exotiques (fine, insécable étroite, idéographique…)</li>
                <li>Soft hyphen, séparateurs de ligne/paragraphe Unicode</li>
                <li>Sélecteurs de variation (VS1–VS256)</li>
                <li>Caractères "tag" Unicode (stéganographie)</li>
                <li>Catégories C (Other) : contrôles, format, non assignés, usage privé</li>
                <li>Faux glyphes (fillers hangul, braille blank, CGJ)</li>
                <li>Homoglyphes cyrilliques/grecs lookalike → latin</li>
                <li>Ligatures de compatibilité et alphabets mathématiques (via NFKC)</li>
            </ul>
            <strong style="margin-top:0.5rem;display:block;">Ce qui est conservé :</strong>
            <ul>
                <li>Toutes les lettres et accents UTF-8 légitimes (français, cyrillique réel, grec réel, CJK…)</li>
                <li>Chiffres, ponctuation visible, symboles mathématiques, emoji</li>
                <li>La structure du texte (paragraphes)</li>
            </ul>
        </div>
    </div>

    <script>
        function copyResult() {
            const result = document.getElementById('result');
            if (!result) return;
            result.select();
            document.execCommand('copy');
            const btn = document.querySelector('button.secondary');
            const original = btn.textContent;
            btn.textContent = 'Copié !';
            setTimeout(() => btn.textContent = original, 1500);
        }
    </script>
</body>
</html>
