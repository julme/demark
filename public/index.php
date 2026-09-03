<?php declare(strict_types=1);
require_once __DIR__ . '/DemarkSanitizer.php';
require_once __DIR__ . '/DemarkDiff.php';
?>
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
        .info code { font-size: 0.9em; }
        .diff-info {
            background: #fef9c3;
            color: #854d0e;
            padding: 0.5rem 0.75rem;
            border-radius: 6px;
            font-size: 0.8rem;
            margin-bottom: 0.75rem;
        }
        .diff-wrap { margin-top: 1.25rem; }
        .diff-wrap label { margin-bottom: 0.4rem; }
        .diff-view {
            padding: 0.75rem;
            border: 1px solid #e4e4e7;
            border-radius: 8px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 0.9rem;
            line-height: 1.75;
            white-space: pre-wrap;
            word-break: break-word;
            background: #fafafa;
        }
        .diff-del {
            background: #fecaca;
            color: #991b1b;
            text-decoration: line-through;
            border-radius: 3px;
        }
        .diff-ins {
            background: #bbf7d0;
            color: #166534;
            text-decoration: none;
            border-radius: 3px;
        }
        .diff-ghost {
            display: inline-block;
            font-size: 0.68em;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-decoration: none;
            padding: 0.05em 0.35em;
            border-radius: 999px;
            vertical-align: 0.1em;
            line-height: 1.4;
        }
        .diff-del .diff-ghost { background: #f87171; color: #7f1d1d; }
        .diff-ins .diff-ghost { background: #4ade80; color: #14532d; }
        .diff-legend {
            margin-top: 0.4rem;
            font-size: 0.75rem;
            color: #71717a;
        }
        .diff-legend i { font-style: normal; padding: 0.05em 0.3em; border-radius: 3px; }
        .diff-none { font-size: 0.85rem; color: #71717a; }
        .hidden-stats {
            margin-top: 0.5rem;
            font-size: 0.78rem;
            color: #6b7280;
            line-height: 1.4;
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
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['text'])) {
            $raw = $_POST['text'];
            $flatten = isset($_POST['flatten']) && $_POST['flatten'] === '1';
            $stats = DemarkSanitizer::sanitizeWithStats($raw, $flatten);
            $clean = $stats['text'];
            $before = mb_strlen($raw);
            $after = mb_strlen($clean);
            $diff = $before - $after;
            $diffOps = DemarkDiff::ops($raw, $clean);
            $diffChanged = DemarkDiff::hasChanges($diffOps);
            $diffHtml = DemarkDiff::render($diffOps);

            $hiddenChannels = $stats['hidden_channels']['channels'] ?? [];
            $hiddenChannelLabels = [
                'zwsp' => 'ZWSP',
                'zwnj' => 'ZWNJ',
                'zwj' => 'ZWJ',
                'word_joiner' => 'WJ',
                'bidi' => 'BIDI',
                'variation_selector' => 'VS',
                'tag' => 'TAG',
                'pua' => 'PUA',
                'bom' => 'BOM',
                'category_c_other' => 'C(other)',
            ];

            $hiddenSummaryParts = [];
            foreach ($hiddenChannelLabels as $key => $label) {
                $count = (int) ($hiddenChannels[$key] ?? 0);
                if ($count > 0) {
                    $hiddenSummaryParts[] = "{$label}={$count}";
                }
            }
        ?>
            <div class="result-area">
                <div class="diff-info">
                    Nettoyage : <?= $diff ?> caractère(s) retiré(s) / normalisé(s) &middot;
                    Avant : <?= $before ?> &middot; Après : <?= $after ?>
                    <?php if ($stats['homoglyphs_replaced'] > 0): ?>
                        &middot; <?= $stats['homoglyphs_replaced'] ?> homoglyphe(s)
                    <?php endif; ?>
                    <?php if ($stats['emoji_preserved'] > 0): ?>
                        &middot; <?= $stats['emoji_preserved'] ?> emoji préservé(s)
                    <?php endif; ?>
                    &middot; <?= (int) ($stats['hidden_channels']['total'] ?? 0) ?> canal(x) caché(s) détecté(s)
                </div>
                <?php if ($hiddenSummaryParts !== []): ?>
                    <p class="hidden-stats">
                        Détail canaux cachés : <?= htmlspecialchars(implode(' · ', $hiddenSummaryParts), ENT_QUOTES, 'UTF-8') ?>
                    </p>
                <?php endif; ?>
                <label for="result">
                    Résultat nettoyé
                    <span class="badge"><?= $after ?> caractères</span>
                </label>
                <textarea id="result" readonly><?= htmlspecialchars($clean, ENT_QUOTES, 'UTF-8') ?></textarea>
                <div class="diff-wrap">
                    <label>Détail des changements</label>
                    <?php if ($diffChanged): ?>
                        <div class="diff-view"><?= $diffHtml ?></div>
                        <p class="diff-legend">
                            <i class="diff-del">rouge</i> retiré
                            &middot; <i class="diff-ins">vert</i> ajouté / remplacé
                            &middot; pastilles = caractères invisibles
                        </p>
                    <?php else: ?>
                        <p class="diff-none">Aucun changement.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php } ?>

        <div class="info">
            <strong>Ce qui est retiré / normalisé :</strong>
            <ul>
                <li>Espaces à largeur nulle (ZWSP, ZWNJ, Word Joiner ; ZWJ hors séquences emoji)</li>
                <li>BOM / ZWNBSP en plein texte</li>
                <li>Contrôles bidirectionnels (LRM, RLM, bidi, isolats)</li>
                <li>Espaces exotiques (fine, insécable étroite, idéographique…)</li>
                <li>Soft hyphen, séparateurs de ligne/paragraphe Unicode</li>
                <li>Sélecteurs de variation (VS1–VS256)</li>
                <li>Caractères "tag" Unicode (stéganographie)</li>
                <li>Catégories C (Other) : contrôles, format, non assignés, usage privé</li>
                <li>Faux glyphes (fillers hangul, braille blank, CGJ)</li>
                <li>Homoglyphes cyrilliques/grecs lookalike → latin (uniquement hors mots cyrilliques/grecs réels)</li>
                <li>Ligatures de compatibilité et alphabets mathématiques (via NFKC)</li>
            </ul>
            <strong style="margin-top:0.5rem;display:block;">Ce qui est conservé :</strong>
            <ul>
                <li>Toutes les lettres et accents UTF-8 légitimes (français, cyrillique réel, grec réel, CJK…)</li>
                <li>Chiffres, ponctuation visible, symboles mathématiques, emoji</li>
                <li>Exposants, indices, fractions vulgaires, ordinaux (<code>m²</code>, <code>½</code>, <code>1ºC</code>, <code>№</code>)</li>
                <li>La structure du texte (paragraphes)</li>
            </ul>
        </div>
    </div>

    <script>
        function copyResult() {
            const result = document.getElementById('result');
            if (!result) return;
            const btn = document.querySelector('button.secondary');
            const original = btn.textContent;
            const done = () => {
                btn.textContent = 'Copié !';
                setTimeout(() => btn.textContent = original, 1500);
            };
            const fallback = () => {
                result.select();
                document.execCommand('copy');
                done();
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(result.value).then(done).catch(fallback);
            } else {
                fallback();
            }
        }
    </script>
</body>
</html>
