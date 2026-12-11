<?php

declare(strict_types=1);

namespace App\Story;

/**
 * Catalogue de démonstration écrit en dur (déterministe : mêmes noms, prix et stocks à chaque chargement).
 *
 * Structure : racine => sous-catégories => produits.
 * Produit : [nom, marque, prix en centimes (int), stock, description, actif (optionnel, true par défaut)].
 * Les produits fictifs ne reprennent que des gammes publiques de marques connues, à titre d'illustration.
 */
final class DemoCatalog
{
    /**
     * @return list<array{
     *     name: string,
     *     description: string,
     *     color: array{int<0, 255>, int<0, 255>, int<0, 255>},
     *     subs: list<array{name: string, description: string, products: list<array{0: string, 1: string, 2: int, 3: int, 4: string, 5?: bool}>}>
     * }>
     */
    public static function categories(): array
    {
        return [
            [
                'name' => 'Batteries',
                'description' => 'Kits complets acoustiques et électroniques, du premier kit au modèle professionnel.',
                'color' => [153, 27, 27],
                'subs' => [
                    [
                        'name' => 'Batteries acoustiques',
                        'description' => 'Kits acoustiques complets en bouleau, érable ou peuplier, livrés sans cymbales.',
                        'products' => [
                            ['Kit Pearl Export EXX 5 fûts Jet Black', 'Pearl', 79900, 8, 'Kit 5 fûts en peuplier et acajou, grosse caisse 22", avec hardware de base. Une valeur sûre pour débuter ou répéter.'],
                            ['Kit Tama Imperialstar 5 fûts Black Oak Wrap', 'Tama', 109900, 5, 'Fûts en peuplier et bubinga avec finition Black Oak Wrap, hardware Meinl Brilliant inclus. Son chaleureux et projection généreuse.'],
                            ['Kit Yamaha Stage Custom Birch 5 fûts', 'Yamaha', 129900, 3, 'Fûts en bouleau 100 % pour une attaque précise et un grave rond. Kit de scène réputé pour sa fiabilité.'],
                            ['Kit Ludwig Classic Maple Fab 3 fûts', 'Ludwig', 249900, 2, 'Kit compact 3 fûts en érable, grosse caisse 22". Le son rock classique des années 60, en version moderne.'],
                            ['Kit DW Collector\'s Series Maple Mahogany', 'DW', 389900, 0, 'Fûts en érable et acajou fabriqués en Californie, finition vernie. Rupture temporaire, réassort prévu.'],
                            ['Kit Mapex Mars Crossover 5 fûts', 'Mapex', 69900, 6, 'Kit 5 fûts polyvalent en peuplier, grosse caisse 22", idéal pour répéter en local.'],
                            ['Kit Sonor AQX Jungle 4 fûts', 'Sonor', 54900, 4, 'Kit compact 4 fûts à grosse caisse 16", très transportable. Modèle retiré du catalogue.', false],
                        ],
                    ],
                    [
                        'name' => 'Batteries électroniques',
                        'description' => 'Kits électroniques à pads maillés, modules de sons et ensembles silencieux pour répéter à toute heure.',
                        'products' => [
                            ['Kit électronique Roland TD-07KV', 'Roland', 59900, 7, 'Pads maillés V-Drums, module TD-07 avec 25 kits, Bluetooth audio. Répétition silencieuse sur le toucher d\'une vraie batterie.'],
                            ['Kit électronique Roland TD-17KVX2', 'Roland', 179900, 4, 'Module TD-17 avec moteur de sons Prismatic Sound Modeling, caisse claire et toms à trois zones.'],
                            ['Kit électronique Alesis Nitro Max', 'Alesis', 42900, 10, 'Kit 8 pièces à pads maillés, module 440 sons, Bluetooth. Excellent rapport qualité / prix.'],
                            ['Kit électronique Yamaha DTX6K-X', 'Yamaha', 139900, 3, 'Pads TCS à toucher naturel, module DTX-PRO, plus de 700 sons. Bien équilibré pour le studio comme pour le salon.'],
                            ['Kit électronique Millenium MPS-850', 'Millenium', 34900, 0, 'Kit d\'initiation 5 pièces à pads maillés, 15 kits et 205 sons. Rupture de stock.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Cymbales',
                'description' => 'Crashes, rides, charlestons, splashs et chinas des grandes fonderies.',
                'color' => [180, 120, 20],
                'subs' => [
                    [
                        'name' => 'Crash',
                        'description' => 'Cymbales crash pour les accents et les finales.',
                        'products' => [
                            ['Crash Zildjian A Custom 17"', 'Zildjian', 28900, 6, 'Finition brillante, son net et cristallin, attaque rapide. Un classique du studio.'],
                            ['Crash Sabian AAX Thin 16"', 'Sabian', 20900, 9, 'Fine et explosive, montée rapide et déclin court. Parfaite pour le rock et le pop.'],
                            ['Crash Meinl Byzance Brilliant 18"', 'Meinl', 37900, 4, 'Alliage B20 forgé à la main en Turquie, son riche et complexe, finition brillante.'],
                            ['Crash Paiste 2002 18"', 'Paiste', 32900, 5, 'Le crash puissant et brillant qui a marqué des générations de batteurs de rock.'],
                        ],
                    ],
                    [
                        'name' => 'Ride',
                        'description' => 'Cymbales ride pour le tempo, de la sonorité jazz au rock massif.',
                        'products' => [
                            ['Ride Zildjian K Custom Dark 20"', 'Zildjian', 41900, 4, 'Sombre, sèche et définie, avec un bon équilibre entre ping et nuage sonore.'],
                            ['Ride Sabian HHX Evolution 21"', 'Sabian', 45900, 3, 'Cloche affirmée, ping clair et nuage maîtrisé. Pensée pour les scènes bruyantes.'],
                            ['Ride Meinl Classics Custom Medium 20"', 'Meinl', 25900, 7, 'Polyvalente et abordable, bon compromis entre définition et chaleur.'],
                            ['Ride Paiste Signature Dark Energy 22"', 'Paiste', 52900, 2, 'Grande ride sombre, nuage ample et cloche profonde.'],
                        ],
                    ],
                    [
                        'name' => 'Charleston (hi-hat)',
                        'description' => 'Paires de charlestons de 13" à 15".',
                        'products' => [
                            ['Charleston Zildjian A Custom 14"', 'Zildjian', 39900, 5, 'Paire brillante au pied net et à l\'attaque précise, adaptée à tous les styles.'],
                            ['Charleston Sabian B8X 14"', 'Sabian', 18900, 8, 'Paire en bronze B8 pour débuter avec un son franc et ouvert.'],
                            ['Charleston Meinl Byzance Jazz 14"', 'Meinl', 42900, 0, 'Paire fine, sombre et expressive, appréciée en jazz et acoustique. Rupture de stock.'],
                        ],
                    ],
                    [
                        'name' => 'Splash et china',
                        'description' => 'Effets : splashs courts et chinas explosives.',
                        'products' => [
                            ['Splash Zildjian A Custom 10"', 'Zildjian', 14900, 10, 'Petite cymbale d\'effet, son éclatant et très court.'],
                            ['China Sabian AAX 18"', 'Sabian', 25900, 4, 'China agressive aux bords relevés, trash assuré pour le rock et le métal.'],
                            ['China Meinl Classics Custom 16"', 'Meinl', 15900, 6, 'China compacte, sèche et mordante, très bon rapport qualité / prix.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Caisses claires',
                'description' => 'Caisses claires en bois et en métal, de 13" à 14".',
                'color' => [21, 94, 117],
                'subs' => [
                    [
                        'name' => 'Caisses claires en bois',
                        'description' => 'Caisses claires en érable, bouleau ou noyer : son chaud, ample et musical.',
                        'products' => [
                            ['Caisse claire Ludwig Standard Maple 14" x 5"', 'Ludwig', 34900, 5, 'Fût en érable, son chaleureux et sensible. Convient autant au jazz qu\'au rock.'],
                            ['Caisse claire Pearl Session Studio Select 14" x 6,5"', 'Pearl', 42900, 4, 'Fût en bouleau et acajou, son précis et sec, bien adapté à l\'enregistrement.'],
                            ['Caisse claire Tama Starclassic Walnut/Birch 14" x 6,5"', 'Tama', 59900, 2, 'Fût en noyer et bouleau, grave profond et attaque contrôlée.'],
                            ['Caisse claire Yamaha Recording Custom 14" x 5,5"', 'Yamaha', 45900, 3, 'Fût en bouleau, brillante et sensible. Modèle retiré du catalogue.', false],
                        ],
                    ],
                    [
                        'name' => 'Caisses claires en métal',
                        'description' => 'Caisses claires en acier, laiton ou aluminium : son claquant et projection maximale.',
                        'products' => [
                            ['Caisse claire Ludwig Supraphonic LM402 14" x 6,5"', 'Ludwig', 59900, 5, 'Fût en aluminium, l\'une des caisses claires les plus enregistrées de l\'histoire.'],
                            ['Caisse claire Pearl Sensitone Steel 14" x 5"', 'Pearl', 39900, 6, 'Fût en acier, claquante et très réactive, avec timbre de qualité.'],
                            ['Caisse claire Tama S.L.P. Bell Brass 14" x 5,5"', 'Tama', 49900, 3, 'Fût en laiton à cloche, son puissant et ouvert, harmoniques riches.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Percussions',
                'description' => 'Percussions à main : cajóns, djembés, congas, bongos et petits instruments.',
                'color' => [21, 128, 61],
                'subs' => [
                    [
                        'name' => 'Cajóns',
                        'description' => 'Boîtes à frapper péruviennes, assises et instruments en un.',
                        'products' => [
                            ['Cajón Schlagwerk 2inOne CP4010', 'Schlagwerk', 18900, 7, 'Deux sons en un : basses et timbres réglables sur la face de jeu. Fabrication allemande.'],
                            ['Cajón Meinl Headliner Série', 'Meinl', 11900, 9, 'Cajón compact en bouleau, idéal en acoustique, cordes internes réglables.'],
                            ['Cajón LP Aspire Accents', 'LP', 14900, 5, 'Face en bouleau, cordes réglables et sonorité équilibrée.'],
                        ],
                    ],
                    [
                        'name' => 'Djembés',
                        'description' => 'Djembés en bois véritable, peau de chèvre ou synthétique.',
                        'products' => [
                            ['Djembé Meinl Headliner 12"', 'Meinl', 8900, 8, 'Corps en bois de Sapelli, peau de chèvre. Projection généreuse, ligne soignée.'],
                            ['Djembé Remo Kinte 12"', 'Remo', 11900, 4, 'Peau synthétique Fiberskyn, résiste à l\'humidité, accord stable.'],
                            ['Djembé Toca Freestyle 12"', 'Toca', 9900, 6, 'Djembé en bois avec peau synthétique, accordage rapide à la clé.'],
                        ],
                    ],
                    [
                        'name' => 'Congas et bongos',
                        'description' => 'Congas, bongos et supports pour les rythmes latins.',
                        'products' => [
                            ['Congas LP Aspire 11" et 12" avec support', 'LP', 49900, 3, 'Paire de congas en bois de chêne avec stand, peaux de buffle.'],
                            ['Bongos Meinl Headliner 6,75" et 8"', 'Meinl', 5900, 12, 'Bongos en bois, peaux de buffle, accord par clé. Pour débuter en percussion latine.'],
                            ['Bongos Toca Synergy 7" et 8,5"', 'Toca', 7900, 5, 'Bongos à fût en bois, bon équilibre entre attaque et chaleur.'],
                        ],
                    ],
                    [
                        'name' => 'Petites percussions',
                        'description' => 'Shakers, clochettes, tambourins, triangles : les couleurs de la section rythmique.',
                        'products' => [
                            ['Œufs shakers Meinl, lot de 3', 'Meinl', 1590, 40, 'Trois œufs à sons différents (léger, moyen, lourd), pour accompagner sans bruit.'],
                            ['Cloche vache LP Rock Ridge Rider', 'LP', 3490, 14, 'Cloche en acier à fixer sur la pédale ou sur un stand, son sec et pénétrant.'],
                            ['Tambourin Meinl 10"', 'Meinl', 2490, 15, 'Tambourin en bois avec cymbalettes en acier, pour studio et scène.'],
                            ['Triangle Schlagwerk Studio 49 6"', 'Schlagwerk', 1990, 20, 'Triangle en acier avec pince, son clair et durable.'],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'Accessoires',
                'description' => 'Baguettes, peaux, housses, pédales et hardware.',
                'color' => [79, 70, 160],
                'subs' => [
                    [
                        'name' => 'Baguettes',
                        'description' => 'Baguettes en hickory, érable ou chêne, bois ou nylon.',
                        'products' => [
                            ['Baguettes Vic Firth 5A en hickory (paire)', 'Vic Firth', 1190, 120, 'La référence : longueur et diamètre équilibrés pour tous les styles.'],
                            ['Baguettes Vic Firth 7A à embout nylon (paire)', 'Vic Firth', 1290, 80, 'Plus fines que la 5A, embout nylon pour une meilleure définition sur les cymbales.'],
                            ['Baguettes Vic Firth 2B en hickory (paire)', 'Vic Firth', 1290, 60, 'Plus grosses et lourdes, idéales pour le rock et les longues sessions.'],
                            ['Baguettes Promark Rebound 5A (paire)', 'Promark', 1090, 70, 'Hickory sélectionné, bon rebond et toucher équilibré.'],
                            ['Balais Vic Firth Jazz Wire Brush (paire)', 'Vic Firth', 2290, 18, 'Balais rétractables à fils d\'acier pour les ballades et le jazz.'],
                        ],
                    ],
                    [
                        'name' => 'Peaux',
                        'description' => 'Peaux de frappe et de résonance pour toms, caisses claires et grosses caisses.',
                        'products' => [
                            ['Peau Remo Ambassador Coated 14"', 'Remo', 2490, 30, 'Peau sablée à film simple, la plus montée sur caisse claire dans le monde.'],
                            ['Peau Evans G2 Coated 14"', 'Evans', 2990, 25, 'Double film pour plus de durée et de rondeur, sablée.'],
                            ['Peau de grosse caisse Evans EMAD2 22"', 'Evans', 5990, 10, 'Peau à anneau d\'étouffement intégré, attaque marquée et grave contrôlé.'],
                            ['Peau de grosse caisse Remo Powerstroke 3 Clear 22"', 'Remo', 5490, 12, 'Peau claire à anneau de sourdine intégré, grave profond.'],
                        ],
                    ],
                    [
                        'name' => 'Housses et sacs',
                        'description' => 'Protection pour le transport : caisses claires, grosses caisses et cymbales.',
                        'products' => [
                            ['Housse caisse claire Protection Racket 14" x 6,5"', 'Protection Racket', 4900, 9, 'Housse épaisse et rembourrée, bretelles et poche de rangement.'],
                            ['Housse grosse caisse Tama Power Pad 22"', 'Tama', 8900, 4, 'Housse rembourrée avec poignées renforcées, pour grosse caisse de 22".'],
                            ['Sac à cymbales Meinl Professional jusqu\'à 22"', 'Meinl', 3900, 11, 'Sac rembourré à séparateurs, protège jusqu\'à huit cymbales.'],
                        ],
                    ],
                    [
                        'name' => 'Pédales et hardware',
                        'description' => 'Pédales de grosse caisse, pieds de charleston, stands et sièges.',
                        'products' => [
                            ['Pédale simple Pearl Eliminator Redline', 'Pearl', 21900, 7, 'Entraînement par chaîne ou courroie, réglages fins. Un classique de la pédale rapide.'],
                            ['Pédale simple Tama Speed Cobra', 'Tama', 26900, 5, 'Mécanisme réactif, rail de réglage de la course, pédale solide pour la scène.'],
                            ['Double pédale DW 5000', 'DW', 59900, 2, 'Double pédale à chaîne, finition soignée et très bon toucher.'],
                            ['Stand de cymbale Pearl BC-930', 'Pearl', 12900, 8, 'Stand à bras à bascule, trépied double jambes et filetage renforcé.'],
                            ['Siège de batteur Roc-N-Soc Nitro', 'Roc-N-Soc', 17900, 0, 'Siège à rotation et réglage de hauteur par vis, assise confortable. Rupture de stock.'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
