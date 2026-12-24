# Werken aan OWN Framework

## Branches

- **`main`** is altijd releasebaar: alleen code die werkt en getest is. GitHub
  dwingt af dat er niets op `main` komt zonder pull request en groene CI. Geen
  directe pushes, geen force-push.
- **Werk gebeurt op een korte branch** vanaf `main`, één onderwerp per branch:
  - `feat/…` iets nieuws (wordt een minor-versie)
  - `fix/…` een bugfix (patch-versie)
  - `chore/…` onderhoud, documentatie, tooling (geen eigen release nodig)
- **Pull request naar `main`**, CI moet groen zijn. Mergen met *squash* (één
  nette commit per onderwerp) of *rebase*; merge-commits staan uit. De branch
  verdwijnt na het mergen vanzelf.
- **Tags `v*`** zijn beschermd: niet te verwijderen of te verplaatsen. Sites
  updaten vanaf die tags, dus een uitgebrachte versie verandert nooit meer.

## Lokaal

```bash
pnpm install && composer install
pnpm dev               # thema-CSS/JS bij elke wijziging
pnpm dev:developer     # de ontwikkelaarspagina (developer/src)
pnpm lint:developer
pnpm build             # alles, zoals CI en de release het doen
```

## Een release

1. Zet de wijzigingen onder **Unreleased** in `CHANGELOG.md` (doe dat al in
   elke pull request).
2. Branch `chore/release-x.y.z`: hernoem *Unreleased* naar
   `## [x.y.z] - JJJJ-MM-DD`, zet er een nieuwe lege *Unreleased* boven en
   werk de links onderaan bij.
3. Versie ophogen op twee plekken: `Version:` in `style.css` en `version` in
   `package.json`.
4. Pull request, CI groen, mergen.
5. Op `main`: `git tag -a vX.Y.Z -m "OWN Framework X.Y.Z"` en
   `git push origin vX.Y.Z`.

De release-workflow controleert dat de tag gelijk is aan de versie in
`style.css` en `package.json` én dat `CHANGELOG.md` een sectie voor die versie
heeft, bouwt `own-framework.zip` en zet die sectie als releasetekst op GitHub.
Sites zien de update binnen 12 uur, of meteen via "Opnieuw controleren" op
Netwerkbeheer → Updates.

## Checklist vóór een release

- CI is groen, ook de job `render`.
- Getest op een **kopie van een echte klantsite**, op een netwerk ook op een
  subsite: voorpagina, een gewone pagina, de archieven en detailpagina's, en
  opslaan in de editor zonder "Dit blok bevat onverwachte inhoud".
- Op de kopie gekeken welke sjablonen in de Site Editor zijn aangepast
  (`wp post list --post_type=wp_template,wp_template_part`, per site). Die
  krijgen wijzigingen uit `templates/` en `parts/` niet.
- Voor het bijwerken van een live site: een backup van de database én de
  themamap.
- Terugdraaien weet je vooraf: upload de zip van de vorige release
  (`https://github.com/own-agency/own-framework/releases/download/vX.Y.Z/own-framework.zip`)
  via Weergave → Thema's → Thema uploaden (netwerk: Netwerkbeheer → Thema's)
  en kies voor vervangen. Op een netwerk geldt dat voor alle sites tegelijk.
- Vraag vóór het taggen om een uitdrukkelijk akkoord. Een release komt bij
  alle klantsites terecht, en een tag kun je niet verplaatsen of verwijderen.

## Veilig wijzigen

Live sites moeten kunnen bijwerken zonder iets te verliezen.

- **Hernoem niets dat is opgeslagen**: blocks, attributen, velden, opties,
  meta, slugs, capabilities (zie "Never rename these" in `CLAUDE.md`).
- **Verander geen standaardwaarde van een bestaand attribuut.** Een block dat
  de standaard gebruikt, heeft hem niet opgeslagen en ziet er dan ineens
  anders uit. Een nieuw attribuut krijgt als standaard het oude gedrag.
- **`render.php` blijft oude attributen en waarden begrijpen.** Zet de oude
  markup als voorbeeld in `tests/fixtures/`.
- **Houd preset-slugs in `theme.json`** (kleuren, lettergroottes, ruimtes,
  schaduwen): ze staan in de opgeslagen inhoud.
- **Verhoog `modified` in een gewijzigd `acf-json`-bestand** (nooit in de
  toekomst), anders meldt wp-admin niet dat er iets te synchroniseren is. De
  website gebruikt altijd de JSON uit het thema, ook als er een kopie in de
  database staat.
- **Bewerk veldgroepen van het thema niet op een klantsite.** Zonder child
  theme schrijft SCF de wijziging in de themamap en gooit de volgende update
  die weg.
- **Zet niets eigens in de themamap.** Een update vervangt de hele map.
- **Data omzetten** gaat via `inc/functions/upgrade.php`: herhaalbaar, en
  alleen toevoegen of kopiëren, nooit wissen of overschrijven.

## Wat je niet breekt

- **Opgeslagen namen** (blocknamen, ACF-velden, post types, capabilities):
  zie "Never rename these" in `CLAUDE.md`. Hernoemen breekt bestaande content.
- **Alleen stabiele `@wordpress/components`** op de ontwikkelaarspagina, geen
  `__experimental*`.
- **De zip bevat de build, niet de bronnen.** Een bestand dat WordPress nodig
  heeft hoort niet in `.distignore`; de release-workflow controleert dat
  `assets/`, `developer/build/` en `vendor/` erin zitten.
