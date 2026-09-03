# Demark

Nettoyeur de watermarks Unicode invisibles dans les textes générés par LLM.

Demark détecte et supprime les canaux cachés (caractères invisibles, stéganographie, homoglyphes) tout en préservant intégralement le sens et la forme du texte : accents, typographie française, cyrillique et grec réels, CJK, emoji composés. PHP pur, une seule extension requise (`intl`), aucun framework.

## Pourquoi

Les textes générés par LLM peuvent contenir des watermarks Unicode : caractères à largeur nulle insérés entre les mots, sélecteurs de variation, blocs TAG, homoglyphes cyrilliques… Ces canaux permettent de tracer ou d'identifier un texte sans en changer l'apparence.

Les nettoyeurs naïfs forcent l'ASCII et détruisent le contenu au passage (`café` → `cafe`, emoji perdus, CJK effacé). Demark ferme les canaux cachés **sans toucher au contenu légitime**.

## Ce qui est retiré / normalisé

- Caractères à largeur nulle : ZWSP, ZWNJ, Word Joiner, BOM/ZWNBSP (ZWJ conservé dans les séquences emoji)
- Contrôles bidirectionnels : LRM, RLM, embeddings, isolats
- Blocs TAG Unicode et zones à usage privé (stéganographie)
- Sélecteurs de variation (VS1–VS256, hors emoji)
- Espaces exotiques (fine, insécable étroite, idéographique…) → espace simple
- Soft hyphen, séparateurs de ligne/paragraphe Unicode, faux glyphes (fillers hangul, braille blank, CGJ)
- Toute la catégorie Unicode `C` (contrôles, format, non assignés) hors `\t` `\n`
- Homoglyphes cyrilliques/grecs (`сlick` → `click`) — **contextuel** : les mots russes ou grecs réels (`Привет`, `Ελλάδα`) ne sont jamais modifiés
- Alphabets mathématiques, fullwidth et ligatures de compatibilité via NFKC (`𝗮` → `a`, `ﬁ` → `fi`)
- Octets UTF-8 invalides

## Ce qui est conservé

- Accents et lettres UTF-8 légitimes (français, cyrillique réel, grec réel, CJK…)
- Emoji composés : ZWJ (`👨‍👩‍👧`), drapeaux, tons de peau, keycaps, VS15/16
- Chiffres, ponctuation visible, symboles mathématiques
- Exposants, indices, fractions vulgaires, signes ordinaux et numero (`m²`, `x₀`, `½`, `1ºC`, `№`)
- Structure du texte (paragraphes)

En option (case à cocher), la ponctuation typographique signature-LLM peut être aplatie : tirets cadratins → `-`, guillemets courbes → `"`, ellipse → `...`. Désactivé par défaut pour préserver la typographie française.

## Interface

- Diff caractère par caractère (algorithme de Myers) entre le texte source et le texte nettoyé
- Pastilles nommant chaque caractère invisible retiré (`ZWSP`, `LRM`, `VS16`, `TAG`, `PUA`…)
- Statistiques : caractères retirés, homoglyphes remplacés, emoji préservés
- Copie du résultat en un clic

## Utilisation

### Web

Servir le dossier `public/` avec PHP 8+ et l'extension `intl` :

```sh
php -S localhost:8000 -t public
```

### En code

```php
require 'public/DemarkSanitizer.php';

$clean = DemarkSanitizer::sanitize($texte);                    // nettoyage simple
$clean = DemarkSanitizer::sanitize($texte, true);              // + aplatir la typographie

$stats = DemarkSanitizer::sanitizeWithStats($texte);
// [
//   'text' => ...,
//   'homoglyphs_replaced' => int,
//   'emoji_preserved' => int,
//   'hidden_channels' => [
//     'total' => int,
//     'channels' => [
//       'zwsp', 'zwnj', 'zwj', 'word_joiner', 'bidi',
//       'variation_selector', 'tag', 'pua', 'bom', 'category_c_other'
//     ]
//   ]
// ]
```

## Structure

```
public/
  index.php             UI web (formulaire, diff, stats)
  DemarkSanitizer.php    Pipeline de nettoyage
  DemarkDiff.php         Diff Myers + rendu HTML des invisibles
tests/
  sanitize_test.php      Tests du pipeline (CLI, zéro dépendance)
  diff_test.php          Tests du diff
  functional_ui_test.php Tests fonctionnels (sortie HTML index.php)
  http_integration_test.php Tests d'intégration via php -S
  run_all.sh             Lance l'ensemble des tests
```

## Tests

```sh
php tests/sanitize_test.php
php tests/diff_test.php
php tests/functional_ui_test.php
php tests/http_integration_test.php
# ou simplement
sh tests/run_all.sh
```

## Hors scope

Les watermarks statistiques n-grammes (KGW / De-mark ICML) ne sont pas couverts : Demark se concentre sur les canaux Unicode.
