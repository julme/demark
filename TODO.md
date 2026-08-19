# Demark — TODO

Hors scope : watermarks statistiques n-grammes (KGW / De-mark ICML). On reste sur l’Unicode.

## Suite logique

- [ ] **Analyse des bits cachés** — compter ZWSP, TAG, PUA, VS, bidi, etc. avant nettoyage ; afficher combien de bits / canaux étaient dans le texte.
- [ ] **API + CLI** — `POST /api/demark` (JSON `{text, flatten}`) et un `php bin/demark.php` pour coller / piper du texte.
- [ ] **Cyrillique majuscule** — ajouter `А О Р С Е Х У` (et équivalents) à la map lookalike ; trou actuel, seuls les minuscules sont couverts.

## Confort

- [ ] **Batch / fichier** — coller plusieurs blocs ou uploader un `.txt`.
- [ ] **Mode rapport** — détecter sans modifier (utile pour auditer un texte).
- [ ] **Alerte Spoofchecker** (`intl`) — signaler un mot mixte sans le latiniser automatiquement.

## Plus tard / si le domaine est public

- [ ] Rate-limit + CSRF.
- [ ] Drapeaux régionaux (`🏴󠁧󠁢󠁥󠁮󠁧󠁿`) : les TAG font partie du glyphe, aujourd’hui on les strippe comme watermark.
