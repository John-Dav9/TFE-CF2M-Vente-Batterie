# Photos de démonstration

Photos utilisées par les produits de démo (`doctrine:fixtures:load`, story `CatalogStory`). Ce dossier est **versionné** : les photos fournies sont commitées avec le dépôt.

Ordre de recherche pour chaque produit :

1. **photo du produit** : `fixtures/photos/produits/<slug-du-produit>.jpg|.jpeg|.png|.webp` ;
2. **photo de la sous-catégorie** : `fixtures/photos/<slug-de-la-sous-catégorie>.jpg|.jpeg|.png|.webp` (slug identique à celui de `Category`) ;
3. à défaut, l'image générée avec GD : le chargement fonctionne sans aucune photo.

Le fichier importé est nommé `<slug-du-produit>-<8 premiers caractères du sha1 de la photo source>.jpg` : le nom (donc l'URL des miniatures) change quand la photo change, ce qui évite les images périmées en cache navigateur. L'image GD de repli garde le nom `<slug-du-produit>.jpg`.

## Photos par sous-catégorie : noms attendus (16)

| Catégorie | Sous-catégorie | Fichier |
|---|---|---|
| Batteries | Batteries acoustiques | `batteries-acoustiques.jpg` |
| Batteries | Batteries électroniques | `batteries-electroniques.jpg` |
| Cymbales | Crash | `crash.jpg` |
| Cymbales | Ride | `ride.jpg` |
| Cymbales | Charleston (hi-hat) | `charleston-hi-hat.jpg` |
| Cymbales | Splash et china | `splash-et-china.jpg` |
| Caisses claires | Caisses claires en bois | `caisses-claires-en-bois.jpg` |
| Caisses claires | Caisses claires en métal | `caisses-claires-en-metal.jpg` |
| Percussions | Cajóns | `cajons.jpg` |
| Percussions | Djembés | `djembes.jpg` |
| Percussions | Congas et bongos | `congas-et-bongos.jpg` |
| Percussions | Petites percussions | `petites-percussions.jpg` |
| Accessoires | Baguettes | `baguettes.jpg` |
| Accessoires | Peaux | `peaux.jpg` |
| Accessoires | Housses et sacs | `housses-et-sacs.jpg` |
| Accessoires | Pédales et hardware | `pedales-et-hardware.jpg` |

(L'extension peut être `.jpeg`, `.png` ou `.webp` à la place de `.jpg`.)

## Photos par produit : noms attendus (63), dans `produits/`

Le slug est celui du nom du produit (même nom que l'image générée). Extension au choix parmi `.jpg`, `.jpeg`, `.png`, `.webp`.

| Sous-catégorie | Produit | Fichier |
|---|---|---|
| Batteries acoustiques | Kit Pearl Export EXX 5 fûts Jet Black | `produits/kit-pearl-export-exx-5-futs-jet-black.jpg` |
| Batteries acoustiques | Kit Tama Imperialstar 5 fûts Black Oak Wrap | `produits/kit-tama-imperialstar-5-futs-black-oak-wrap.jpg` |
| Batteries acoustiques | Kit Yamaha Stage Custom Birch 5 fûts | `produits/kit-yamaha-stage-custom-birch-5-futs.jpg` |
| Batteries acoustiques | Kit Ludwig Classic Maple Fab 3 fûts | `produits/kit-ludwig-classic-maple-fab-3-futs.jpg` |
| Batteries acoustiques | Kit DW Collector's Series Maple Mahogany | `produits/kit-dw-collector-s-series-maple-mahogany.jpg` |
| Batteries acoustiques | Kit Mapex Mars Crossover 5 fûts | `produits/kit-mapex-mars-crossover-5-futs.jpg` |
| Batteries acoustiques | Kit Sonor AQX Jungle 4 fûts | `produits/kit-sonor-aqx-jungle-4-futs.jpg` |
| Batteries électroniques | Kit électronique Roland TD-07KV | `produits/kit-electronique-roland-td-07kv.jpg` |
| Batteries électroniques | Kit électronique Roland TD-17KVX2 | `produits/kit-electronique-roland-td-17kvx2.jpg` |
| Batteries électroniques | Kit électronique Alesis Nitro Max | `produits/kit-electronique-alesis-nitro-max.jpg` |
| Batteries électroniques | Kit électronique Yamaha DTX6K-X | `produits/kit-electronique-yamaha-dtx6k-x.jpg` |
| Batteries électroniques | Kit électronique Millenium MPS-850 | `produits/kit-electronique-millenium-mps-850.jpg` |
| Crash | Crash Zildjian A Custom 17" | `produits/crash-zildjian-a-custom-17.jpg` |
| Crash | Crash Sabian AAX Thin 16" | `produits/crash-sabian-aax-thin-16.jpg` |
| Crash | Crash Meinl Byzance Brilliant 18" | `produits/crash-meinl-byzance-brilliant-18.jpg` |
| Crash | Crash Paiste 2002 18" | `produits/crash-paiste-2002-18.jpg` |
| Ride | Ride Zildjian K Custom Dark 20" | `produits/ride-zildjian-k-custom-dark-20.jpg` |
| Ride | Ride Sabian HHX Evolution 21" | `produits/ride-sabian-hhx-evolution-21.jpg` |
| Ride | Ride Meinl Classics Custom Medium 20" | `produits/ride-meinl-classics-custom-medium-20.jpg` |
| Ride | Ride Paiste Signature Dark Energy 22" | `produits/ride-paiste-signature-dark-energy-22.jpg` |
| Charleston (hi-hat) | Charleston Zildjian A Custom 14" | `produits/charleston-zildjian-a-custom-14.jpg` |
| Charleston (hi-hat) | Charleston Sabian B8X 14" | `produits/charleston-sabian-b8x-14.jpg` |
| Charleston (hi-hat) | Charleston Meinl Byzance Jazz 14" | `produits/charleston-meinl-byzance-jazz-14.jpg` |
| Splash et china | Splash Zildjian A Custom 10" | `produits/splash-zildjian-a-custom-10.jpg` |
| Splash et china | China Sabian AAX 18" | `produits/china-sabian-aax-18.jpg` |
| Splash et china | China Meinl Classics Custom 16" | `produits/china-meinl-classics-custom-16.jpg` |
| Caisses claires en bois | Caisse claire Ludwig Standard Maple 14" x 5" | `produits/caisse-claire-ludwig-standard-maple-14-x-5.jpg` |
| Caisses claires en bois | Caisse claire Pearl Session Studio Select 14" x 6,5" | `produits/caisse-claire-pearl-session-studio-select-14-x-6-5.jpg` |
| Caisses claires en bois | Caisse claire Tama Starclassic Walnut/Birch 14" x 6,5" | `produits/caisse-claire-tama-starclassic-walnut-birch-14-x-6-5.jpg` |
| Caisses claires en bois | Caisse claire Yamaha Recording Custom 14" x 5,5" | `produits/caisse-claire-yamaha-recording-custom-14-x-5-5.jpg` |
| Caisses claires en métal | Caisse claire Ludwig Supraphonic LM402 14" x 6,5" | `produits/caisse-claire-ludwig-supraphonic-lm402-14-x-6-5.jpg` |
| Caisses claires en métal | Caisse claire Pearl Sensitone Steel 14" x 5" | `produits/caisse-claire-pearl-sensitone-steel-14-x-5.jpg` |
| Caisses claires en métal | Caisse claire Tama S.L.P. Bell Brass 14" x 5,5" | `produits/caisse-claire-tama-s-l-p-bell-brass-14-x-5-5.jpg` |
| Cajóns | Cajón Schlagwerk 2inOne CP4010 | `produits/cajon-schlagwerk-2inone-cp4010.jpg` |
| Cajóns | Cajón Meinl Headliner Série | `produits/cajon-meinl-headliner-serie.jpg` |
| Cajóns | Cajón LP Aspire Accents | `produits/cajon-lp-aspire-accents.jpg` |
| Djembés | Djembé Meinl Headliner 12" | `produits/djembe-meinl-headliner-12.jpg` |
| Djembés | Djembé Remo Kinte 12" | `produits/djembe-remo-kinte-12.jpg` |
| Djembés | Djembé Toca Freestyle 12" | `produits/djembe-toca-freestyle-12.jpg` |
| Congas et bongos | Congas LP Aspire 11" et 12" avec support | `produits/congas-lp-aspire-11-et-12-avec-support.jpg` |
| Congas et bongos | Bongos Meinl Headliner 6,75" et 8" | `produits/bongos-meinl-headliner-6-75-et-8.jpg` |
| Congas et bongos | Bongos Toca Synergy 7" et 8,5" | `produits/bongos-toca-synergy-7-et-8-5.jpg` |
| Petites percussions | Œufs shakers Meinl, lot de 3 | `produits/oeufs-shakers-meinl-lot-de-3.jpg` |
| Petites percussions | Cloche vache LP Rock Ridge Rider | `produits/cloche-vache-lp-rock-ridge-rider.jpg` |
| Petites percussions | Tambourin Meinl 10" | `produits/tambourin-meinl-10.jpg` |
| Petites percussions | Triangle Schlagwerk Studio 49 6" | `produits/triangle-schlagwerk-studio-49-6.jpg` |
| Baguettes | Baguettes Vic Firth 5A en hickory (paire) | `produits/baguettes-vic-firth-5a-en-hickory-paire.jpg` |
| Baguettes | Baguettes Vic Firth 7A à embout nylon (paire) | `produits/baguettes-vic-firth-7a-a-embout-nylon-paire.jpg` |
| Baguettes | Baguettes Vic Firth 2B en hickory (paire) | `produits/baguettes-vic-firth-2b-en-hickory-paire.jpg` |
| Baguettes | Baguettes Promark Rebound 5A (paire) | `produits/baguettes-promark-rebound-5a-paire.jpg` |
| Baguettes | Balais Vic Firth Jazz Wire Brush (paire) | `produits/balais-vic-firth-jazz-wire-brush-paire.jpg` |
| Peaux | Peau Remo Ambassador Coated 14" | `produits/peau-remo-ambassador-coated-14.jpg` |
| Peaux | Peau Evans G2 Coated 14" | `produits/peau-evans-g2-coated-14.jpg` |
| Peaux | Peau de grosse caisse Evans EMAD2 22" | `produits/peau-de-grosse-caisse-evans-emad2-22.jpg` |
| Peaux | Peau de grosse caisse Remo Powerstroke 3 Clear 22" | `produits/peau-de-grosse-caisse-remo-powerstroke-3-clear-22.jpg` |
| Housses et sacs | Housse caisse claire Protection Racket 14" x 6,5" | `produits/housse-caisse-claire-protection-racket-14-x-6-5.jpg` |
| Housses et sacs | Housse grosse caisse Tama Power Pad 22" | `produits/housse-grosse-caisse-tama-power-pad-22.jpg` |
| Housses et sacs | Sac à cymbales Meinl Professional jusqu'à 22" | `produits/sac-a-cymbales-meinl-professional-jusqu-a-22.jpg` |
| Pédales et hardware | Pédale simple Pearl Eliminator Redline | `produits/pedale-simple-pearl-eliminator-redline.jpg` |
| Pédales et hardware | Pédale simple Tama Speed Cobra | `produits/pedale-simple-tama-speed-cobra.jpg` |
| Pédales et hardware | Double pédale DW 5000 | `produits/double-pedale-dw-5000.jpg` |
| Pédales et hardware | Stand de cymbale Pearl BC-930 | `produits/stand-de-cymbale-pearl-bc-930.jpg` |
| Pédales et hardware | Siège de batteur Roc-N-Soc Nitro | `produits/siege-de-batteur-roc-n-soc-nitro.jpg` |

## Format

- Carré, **1024 px minimum** et **4000 px maximum** de côté.
- Photo de studio (fond uni ou neutre), sans texte ni filigrane.
- Pas de visuel officiel de marque (droits) : photo libre de droits ou prise par vos soins.

## Traitement au chargement

Chaque produit reçoit sa propre copie dans `public/uploads/products/`, réencodée avec GD en JPEG (EXIF supprimé, orientation appliquée, largeur 1600 px maximum). Les photos d'origine ne sont jamais servies.
