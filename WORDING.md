# Glossaire technique

## ASCII
Jeu de caractères historique de 128 symboles. Utilisé ici comme point de comparaison, tandis que le traitement conserve l’UTF-8.

## BOM
`Byte Order Mark` (marqueur d’ordre d’octets), souvent `U+FEFF`.

## Combine / Marque combinante
Signe diacritique qui se combine à un autre caractère (ex. accents). En Unicode, beaucoup sont dans la catégorie `Mn`.

## Diff
Affichage visuel des différences entre le texte original et le texte nettoyé (`DemarkDiff.php`).

## Emoji sequence / ZWJ / VS
Séquences d’émojis pouvant inclure `ZWJ` (`U+200D`) ou selectors de variation. Elles sont protégées pour rester intactes.

## Fuzz léger
Petits tests aléatoires avec graine fixe (`seed`) pour couvrir des cas non-couverts par les fixtures.

## Flatten / aplatir la typographie
Option qui convertit certains symboles typographiques en équivalents ASCII (`—` -> `-`, `“` -> `"`, `…` -> `...`).

## Idempotence
Propriété de stabilité : une seconde passe ne change plus rien (`sanitize(sanitize(x)) === sanitize(x)`).

## NFKC
`Normalization Form Compatibility Composition` (Unicode). Normalise les formes de compatibilité (`ﬁ` -> `fi`) pour casser certains canaux cachés. Les exposants, indices, fractions vulgaires et ordinaux (`m²`, `½`, `1ºC`) sont extraits avant cette étape puis restaurés, pour ne pas perdre le glyphe.

## Placeholder
Jeton de remplacement temporaire pour conserver un segment durant une étape de traitement puis le remettre après.

## Pipeline
Séquence ordonnée d’étapes de traitement (nettoyage + normalisation + normalisations d’exception, etc.).

## Regex / Regex Unicode
Expressions régulières (`preg_*`) avec classes Unicode comme `\p{...}`.

## Regex Category `\p{C}`
Catégorie Unicode qui regroupe les caractères de type `Other` (contrôles, formats, etc.). Le sanitizer supprime ces caractères sauf `\t` et `\n`.

## sanitize
Fonction principale de nettoyage (`DemarkSanitizer::sanitize`) qui retire watermark invisibles et normalise la sortie.

## Test de régression
Jeu de cas fixes (fixtures) avec résultats attendus pour prévenir les régressions.

## Test de propriété / invariant
Vérification répétée d’une règle globale (ex. idempotence, absence de catégories interdites) sur un ensemble plus large.

## Unicode
Standard qui attribue des points de code aux caractères et définit leurs propriétés (`U+...`, catégories, scripts, etc.).

## Zalgo (ou zalgoo)
Abus consistant à empiler de manière abusive des marques combinantes pour tromper visuellement le texte. On limite ici le nombre de marks consécutifs.

## ZWSP / catégories C
`ZWSP` = `U+200B` (espace largeur zéro), ainsi que d’autres caractères de la catégorie `C` (cachés/contrôles). Le sanitizer les supprime en priorité quand ils ne sont pas utiles.
