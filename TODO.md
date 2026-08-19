# Demark — TODO

Hors scope : watermarks statistiques n-grammes (KGW / De-mark ICML). On reste sur l’Unicode.

## Suite logique

- [x] **Analyse des bits cachés** — compter ZWSP, TAG, PUA, VS, bidi, etc. avant nettoyage ; afficher combien de bits / canaux étaient dans le texte.
- [ ] **API + CLI** — `POST /api/demark` (JSON `{text, flatten}`) et un `php bin/demark.php` pour coller / piper du texte.
- [x] **Cyrillique majuscule** — ajouter `А О Р С Е Х У` (et équivalents) à la map lookalike ; trou actuel, seuls les minuscules sont couverts.
- [x] **Ellipse `…` aplatie même sans l'option** — NFKC décompose `U+2026` → `...` (incohérent avec la décision « typo française préservée par défaut », cf. test `ellipsis nfkc even without flatten`). Protéger `…` par placeholder avant NFKC quand `flatten=false`.
- [ ] **Sur-normalisation NFKC** — `m²`→`m2`, `½`→`1⁄2`, `№`→`No`, `1ºC`→`1oC` (vérifié). Ces caractères de compatibilité sont légitimes et porteurs de sens ; définir une liste protégée (exposants, ordinaux, fractions) sauvegardée/restaurée autour du NFKC.
- [x] **Zalgo / empilement de diacritiques** — `á́́́` passe intact aujourd'hui ; N marques combinantes empilées = canal stégo (et rendu cassé). Limiter à 1–2 `\p{Mn}` consécutives après NFKC.
- [x] **Tests d'idempotence + propriétés** — `sanitize(sanitize(x)) === sanitize(x)` sur tout le corpus de tests ; propriété globale : aucune `\p{C}` hors `\t\n` en sortie. Fuzz léger avec codepoints aléatoires.

## Confort

- [ ] **Batch / fichier** — coller plusieurs blocs ou uploader un `.txt`.
- [ ] **Mode rapport** — détecter sans modifier (utile pour auditer un texte).
- [ ] **Alerte Spoofchecker** (`intl`) — signaler un mot mixte sans le latiniser automatiquement.
- [ ] **Noms Unicode dans les pastilles du diff** — `IntlChar::charName()` (`intl` déjà requis) dans le `title` des pills : « ZERO WIDTH SPACE » est plus parlant que `U+200B`.
- [ ] **Diff scalable** — le cap Myers à 4000 dégrade en del/ins global sur les gros textes ; pré-diff par lignes, puis Myers caractère uniquement dans les lignes modifiées.
- [ ] **Limite de taille d'entrée** — garde-fou explicite (ex. 1 Mo) avec message clair, plutôt que dépendre de `post_max_size`.

## Plus tard / si le domaine est public

- [ ] Rate-limit + CSRF.
- [ ] Drapeaux régionaux (`🏴󠁧󠁢󠁥󠁮󠁧󠁿`) : les TAG font partie du glyphe, aujourd’hui on les strippe comme watermark.
- [ ] **IVS japonais** — même problème que les drapeaux : `U+E0100–E01EF` sont légitimes dans les séquences de variation idéographique (kanji) ; aujourd'hui strippés en bloc.
- [ ] **Typo française NBSP/NNBSP** — option pour préserver l'insécable avant `: ; ! ?` et dans `« »` (actuellement tout `\p{Zs}` → espace simple). Trade-off : l'alternance NBSP/espace est un canal watermark connu, donc opt-in seulement.
- [ ] **Version JS côté client** — porter le pipeline en JS pour que le texte ne quitte jamais le navigateur (argument privacy fort pour un outil public ; les regex `\p{...}` existent en JS avec le flag `u`).
