<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Syndicat mixte Gironde Numérique
//
// SPDX-License-Identifier: Apache-2.0

namespace Gaapse\Console;

use Gaapse\Entity\Organization;
use Gaapse\Lib\OrganizationDAO;
use Gaapse\Lib\UserDAO;
use Gaapse\Service\PastellService;
use Monolog\Logger;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Synchronize Pastell account with Gaapse.
 * First implementation only lists Pastell entities and linked accounts.
 *
 * @package Gaapse\Console
 *
 * @author  Xavier MADIOT <x.madiot@girondenumerique.fr>
 */
final class SynchronizePastellAccountWithGaapse extends Command {
    protected Logger $logger;

    private readonly PastellService $pastellService;

    private readonly OrganizationDAO $organizationDao;

    private readonly UserDAO $userDao;

    /**
     * $pastellEntitiesToGaapseOrganizations. (phpstan ignore because it is a work in progress).
     *
     * @var array<string, string>
     *
     * @phpstan-ignore property.onlyWritten
     */
    private array $pastellEntitiesToGaapseOrganizations = [
        '293301610' => 'blasimon.fr', // AFR de Blasimon
        '293301412' => 'dieulivol.fr', // AFR de Dieulivol
        '293301701' => 'landerrouetsursegur.fr', // AFR de Landerrouet sur Segur
        '293301693' => 'rimons.fr', // AFR de Rimons
        '293301974' => 'mairie-saintdenisdepile.fr', // AFR de St Denis de Pile
        '293301578' => 'saintviviendeblaye.fr', // AFR de St Vivien de Blaye
        '293301883' => 'saintantoineduqueyret.fr', // AFR Saint Antoine du Queyret
        '439504960' => 'TODO', // Arcachon Expansion (plusieurs options dans Gaapse)
        '293302774' => 'arveyres.fr', // Asa Arveyres | ASA des Palus d'Arveyres et Génissac | PALUS ARVEYRES ET GENISSAC
        '293300984' => 'loubens33.fr', // ASA d'irrigation et d'assainissement de la région de Loubens
        '293302832' => 'TODO', // ASA de condat
        '293301255' => 'TODO', // ASA de la GAMAGE
        '293303327' => 'TODO', // Asa des berges de l'isle
        '293301941' => 'arbanats.fr', // ASA des Palus d'Arbanats
        '293302741' => 'mairie-asques.com', // ASA des Palus d'Asques
        '200047207' => 'TODO', // ASA des Palus de l'Aruan
        '293302725' => 'TODO', // ASA des Palus de la Rouanne
        '293300265' => 'budos.fr', // ASA DFCI BUDOS | 214 Budos
        '293300422' => 'cerons.fr', // ASA DFCI Illats Cérons | 230 ILLATS CERONS
        '293302717' => 'TODO', // ASA du Bas Virvée
        '293302824' => 'TODO', // ASA du Petit Nauzegrand
        '253301329' => 'begadan.fr', // ASA Marais de Bégadan St CHRISTOLY
        '293302337' => 'jau-dignac-loirac.com', // ASA Marais de Jau Dignac Loirac
        '293303053' => 'TODO', // ASA Marais de la plaine Queyzans
        '253301303' => 'mairie-lesparre.fr', // ASA Marais de Lesparre Carcanieux
        '293302329' => 'mairie-soulac.fr', // ASA Marais de Soulac
        '293302378' => 'TODO', // ASA Marais de St Vivien
        '253301162' => 'TODO', // ASA Marais de Talais Grayan
        '293302956' => 'TODO', // ASA Marais de Troussas
        '293303152' => 'TODO', // ASA Marais des Cousteyres de Lesparre
        '293302972' => 'TODO', // ASA Marais du Cabireaux
        '293302980' => 'TODO', // ASA Marais du Conseiller
        '253301188' => 'TODO', // ASA Marais du Gâ
        '293301685' => 'TODO', // ASA Mattes de Valeyrac
        '253301170' => 'TODO', // ASA Mattes du Bas Medoc
        '293301875' => 'TODO', // ASA PALUS DE ST-LOUBES
        '293303137' => 'TODO', // ASA Polders de Hollande Goulee
        '293302964' => 'TODO', // ASA Polders de Hollande Richard
        '943547158' => 'TODO', // ASA SAINT PIERRE DE MONS
        '293301529' => 'TODO', // ASA Toulenne
        '293302295' => 'TODO', // ASA Virelade
        '263307142' => 'TODO', // Caisse des écoles Ayguemorte les Graves
        '263306672' => 'TODO', // Caisse des écoles Bernos-Beaulac
        '263306938' => 'TODO', // Caisse des écoles Carignan de Bordeaux
        '263306003' => 'TODO', // Caisse des écoles de Camblanes et Meynac
        '263306136' => 'TODO', // Caisse des écoles de Castres
        '263305534' => 'TODO', // Caisse des écoles de La Réole
        '263306995' => 'TODO', // Caisse des écoles de Lestiac
        '263307027' => 'TODO', // Caisse des écoles Gaillan
        '200039600' => 'TODO', // Caisse des écoles intecommunale du Haut Ciron
        '263306649' => 'TODO', // Caisse des Ecoles Rions
        '263307092' => 'TODO', // Caisse des écoles Vertheuil
        '253303994' => 'TODO', // CAPOAR Castres
        '263300014' => 'TODO', // CCAS Abzac
        '263300071' => 'TODO', // CCAS Arbanats
        '263300097' => 'TODO', // CCAS Arcachon
        '263300113' => 'TODO', // CCAS Arès
        '263300121' => 'TODO', // CCAS Arsac
        '263300196' => 'TODO', // CCAS Audenge
        '263300212' => 'TODO', // CCAS Auros
        '263300220' => 'TODO', // CCAS Avensan
        '263300238' => 'TODO', // CCAS Ayguemorte les Graves
        '263300279' => 'TODO', // CCAS Barie
        '263300303' => 'TODO', // CCAS Barsac
        '263300360' => 'TODO', // CCAS Bazas
        '263300378' => 'TODO', // CCAS Beautiran
        '263300451' => 'TODO', // CCAS Bernos-Beaulac
        '263300485' => 'TODO', // CCAS Beychac et Cailleau
        '263300501' => 'TODO', // CCAS Biganos
        '263300568' => 'TODO', // CCAS Blasimon
        '263300600' => 'TODO', // CCAS Bonnetan
        '263300766' => 'TODO', // CCAS Cabanac et Villagrains
        '263300840' => 'TODO', // CCAS Camblanes et Meynac
        '262900343' => 'TODO', // CCAS Canejan
        '263300949' => 'TODO', // CCAS Captieux
        '263300980' => 'TODO', // CCAS Carignan de Bordeaux
        '263301038' => 'TODO', // CCAS Castelnau Médoc | RH
        '263301087' => 'TODO', // CCAS Castres
        '263301095' => 'TODO', // CCAS Caudrot
        '263301160' => 'TODO', // CCAS Cénac
        '263301202' => 'TODO', // CCAS Cestas | CCAS Cestas -MP
        '263301210' => 'TODO', // CCAS Cézac
        '263301368' => 'TODO', // CCAS Coutras
        '263301418' => 'cubzaclesponts.fr', // CCAS Cubzac les ponts
        '263301442' => 'TODO', // CCAS Cussac Fort Médoc
        '263302002' => 'TODO', // CCAS d'Hostens
        '263301285' => 'TODO', // CCAS de COIMERES
        '263301772' => 'TODO', // CCAS de Galgon
        '263304743' => 'TODO', // CCAS de Sainte-Terre
        '263304859' => 'TODO', // CCAS de Salleboeuf
        '263301624' => 'TODO', // CCAS Fargues
        '263301632' => 'TODO', // CCAS Fargues Saint Hilaire
        '263301756' => 'TODO', // CCAS Gaillan en Médoc
        '263301855' => 'TODO', // CCAS Gironde sur Dropt
        '263301863' => 'TODO', // CCAS Giscos
        '263301962' => 'TODO', // CCAS Guitres
        '263302010' => 'TODO', // CCAS Hourtin
        '263302028' => 'TODO', // CCAS Hure
        '263302036' => 'TODO', // CCAS Illats
        '263302044' => 'TODO', // CCAS Isle Saint Georges
        '263302051' => 'TODO', // CCAS Izon
        '263302119' => 'TODO', // CCAS La brede
        '263303463' => 'TODO', // CCAS La Réole | CCAS La Réole - Finances
        '263302093' => 'TODO', // CCAS Labarde
        '263302127' => 'TODO', // CCAS Lacanau
        '263302234' => 'TODO', // CCAS Langoiran
        '263302242' => 'TODO', // CCAS LANGON
        '263302267' => 'TODO', // CCAS Lanton
        '263302317' => 'TODO', // CCAS Latresne
        '263300295' => 'TODO', // CCAS Le Barp
        '263303018' => 'TODO', // CCAS Le Nizan
        '263303281' => 'TODO', // CCAS Le Porge
        '263305229' => 'TODO', // CCAS Le Tourne
        '263302333' => 'TODO', // CCAS Lege Cap Ferret
        '263302358' => 'TODO', // CCAS Léognan
        '263302374' => 'TODO', // CCAS Lesparre-Médoc
        '263302382' => 'TODO', // Ccas Lestiac
        '263302408' => 'TODO', // CCAS Libourne
        '263302457' => 'TODO', // CCAS Listrac Médoc
        '263302481' => 'TODO', // CCAS Louchats
        '263302515' => 'TODO', // CCAS Loupiac de la Réole
        '263305435' => 'TODO', // CCAS Marcheprime
        '200068021' => 'TODO', // CCAS Margaux Cantenac
        '263302705' => 'TODO', // CCAS Martillac
        '263302804' => 'TODO', // CCAS Mios
        '263302853' => 'TODO', // CCAS Monségur
        '263302895' => 'TODO', // CCAS Montussan
        '263302937' => 'TODO', // CCAS Moulis
        '263302994' => 'TODO', // CCAS Nérigean
        '263303034' => 'TODO', // CCAS Noaillan
        '263303075' => 'TODO', // CCAS Paillet
        '263303091' => 'TODO', // CCAS Pauillac
        '263303166' => 'TODO', // CCAS Peujard
        '263303224' => 'TODO', // CCAS Podensac
        '263307100' => 'TODO', // CCAS Pompignac
        '263303299' => 'TODO', // CCAS Portets
        '263303497' => 'TODO', // CCAS Rions
        '263303513' => 'TODO', // CCAS Roaillan
        '263303604' => 'TODO', // CCAS Saint André de Cubzac
        '263303869' => 'TODO', // CCAS Saint Denis de Pile
        '263304016' => 'TODO', // CCAS Saint Genes de Lombaud
        '263304149' => 'TODO', // CCAS Saint Jean d'Illac
        '263304248' => 'TODO', // CCAS Saint Loubès
        '263304297' => 'TODO', // CCAS Saint Maixant
        '263304305' => 'TODO', // CCAS Saint Mariens
        '263304396' => 'TODO', // CCAS Saint Médard d'Eyrans
        '263304388' => 'TODO', // CCAS Saint Médard de Guizieres
        '263304438' => 'TODO', // CCAS Saint Michel de Rieufret
        '263304537' => 'TODO', // CCAS Saint Pierre d'Aurillac
        '263304552' => 'TODO', // CCAS Saint Pierre de Mons
        '263304636' => 'TODO', // CCAS Saint Selve
        '263304677' => 'TODO', // CCAS Saint seurin sur l'isle | EHPAD Jacqueline Auriol
        '263304693' => 'TODO', // CCAS Saint-Sulpice-de-Faleyrens
        '263303851' => 'TODO', // CCAS Sainte Croix du Mont
        '263303950' => 'TODO', // CCAS Sainte Foy La Grande
        '263304099' => 'TODO', // CCAS Sainte Hélène
        '263304867' => 'TODO', // CCAS Salles | CCAS Salles - RH
        '263304891' => 'TODO', // CCAS Saucats
        '263304925' => 'TODO', // CCAS Sauternes
        '263304941' => 'TODO', // CCAS Sauveterre de Guyenne
        '263303877' => 'TODO', // CCAS St Emilion
        '263304263' => 'TODO', // CCAS St Macaire
        '263305096' => 'TODO', // CCAS Talais
        '263305104' => 'TODO', // CCAS Talence
        '263305211' => 'TODO', // CCAS Toulenne
        '263305252' => 'TODO', // CCAS Uzeste
        '263305286' => 'TODO', // CCAS Vendays Montalivet
        '263305336' => 'TODO', // CCAS Vertheuil
        '263305351' => 'TODO', // CCAS Villandraut
        '263305401' => 'TODO', // CCAS Virelade
        '263306607' => 'TODO', // CCAS Yvrac
        '200046761' => 'TODO', // CIAS Bazadais | CIAS Bazadais - RH
        '263300576' => 'TODO', // CIAS Blaye | CIAS Blaye Agents | CIASBlaye_RH
        '263306433' => 'TODO', // CIAS Bourgeais
        '200007938' => 'TODO', // CIAS CC Créonnais
        '200031540' => 'TODO', // CIAS Coteaux Bordelais
        '200032191' => 'TODO', // CIAS Estuaire
        '200028157' => 'TODO', // CIAS Latitude Nord Gironde
        '200032852' => 'TODO', // CIAS Libourne
        '263307159' => 'TODO', // CIAS Pays Foyen
        '200090900' => 'TODO', // CIAS Portes de l'entre deux mers
        '200059459' => 'TODO', // CIAS Saint Loubès
        '200062735' => 'TODO', // CIAS Sud Gironde
        '852931443' => 'TODO', // CLICMAP
        '213300635' => 'TODO', // Collectivité test
        '243301538' => 'TODO', // Communauté de commune du Canton de Podensac
        '243301421' => 'TODO', // Communauté de communes de coeur médoc
        '243300894' => 'TODO', // Communauté de communes du Canton de Bourg
        '183300342' => 'TODO', // DFCI | DFCI_RH
        '293300547' => 'TODO', // DFCI Lege Cap Ferret | 238 LEGE CAP FERRET
        '200028546' => 'TODO', // Ecole Beaux Arts Bordeaux
        '130000763' => 'TODO', // GIP AtGeri
        '781843750' => 'TODO', // Gironde Tourisme
        '817389562' => 'TODO', // Gironde Très Haut Débit | GIronde Très haut débit
        '215600792' => 'TODO', // Guillac
        '503559841' => 'TODO', // ICM Services
        '213300205' => 'mairie-auriolles.fr', // Mairie d'Auriolles
        '213303100' => 'origne33.fr', // Mairie d'Origne
        '213300551' => 'TODO', // Mairie de Blaignan
        '213300866' => 'TODO', // Mairie de Camiac et Saint-denis
        '213300916' => 'mairiedecantenac.fr', // Mairie de Cantenac
        '213301062' => 'TODO', // Mairie de Castets-en-Dorthe
        '213301070' => 'TODO', // Mairie de Castillon-de-Castets
        '213301393' => 'TODO', // Mairie de Coutures sur Drot
        '213301716' => 'TODO', // Mairie de Fossès-et-Baleyssac
        '213301724' => 'TODO', // Mairie de Fours 2 options dans Gaapse
        '213301732' => 'TODO', // Mairie de Francs
        '213302102' => 'TODO', // Mairie de Juillac
        '213302672' => 'marcillac33.fr', // Mairie de Marcillac
        '213303076' => 'noaillan.fr', // Mairie de Noaillan
        '213303258' => 'plassac.fr', // Mairie de Plassac
        '213303381' => 'TODO', // Mairie de Prignac en Médoc
        '213303514' => 'reignac33.fr', // Mairie de Reignac
        '213303530' => 'rimons.fr', // Mairie de Rimons
        '213303597' => 'roquebrune33.fr', // Mairie de Roquebrune
        '213304207' => 'saint-hippolyte.fr', // Mairie de Saint Hippolyte
        '213304462' => 'TODO', // Mairie de Saint Martin du Puy
        '213304587' => 'TODO', // Mairie de Saint Paul
        '213304934' => 'TODO', // Mairie de Saint Yzans de Médoc
        '213303712' => 'TODO', // Mairie de Saint-Antoine
        '213303985' => 'saintexupery33.fr', // Mairie de Saint-Exupéry
        '213304157' => 'mairiesaintgervais33.fr', // Mairie de Saint-Gervais
        '213304272' => 'stlaurentdubois.fr', // Mairie de Saint-Laurent-du-Bois
        '213304595' => 'TODO', // Mairie de Saint-Pey-d'Armens
        '213304793' => 'saint-seve.fr', // Mairie de Saint-Sève
        '213304959' => 'TODO', // Mairie de Salignac
        '213305089' => 'savignac33.fr', // Mairie de Savignac
        '213305113' => 'sendets.fr', // Mairie de Sendets
        '213304041' => 'TODO', // Mairie de Ste Gemme
        '213305519' => 'mairie-villeneuve.fr', // Mairie de Villeneuve
        '898856240' => 'TODO', // Margaux Médoc Tourisme
        '909156010' => 'TODO', // Office de tourime de la Teste de Buch
        '824929954' => 'TODO', // Office de tourisme Cœur du Bassin d'Arcachon
        '938751773' => 'TODO', // Office de Tourisme et des Loisirs - La Gironde du Sud OTELI
        '407899053' => 'TODO', // Office de Tourisme Lège-Cap Ferret
        '487556664' => 'TODO', // Office de Tourisme Montesquieu
        '818082810' => 'TODO', // Régie syndicale de l'eau du SIVOM du Bazadais
        '253303168' => 'TODO', // RPI Cazalis - Lucmau - Prechac | RPI CAZALIS LUCMAU PRECHAC
        '263307126' => 'TODO', // Saucats - Caisse des Ecoles
        '432931533' => 'TODO', // SDIS Gironde | SDIS - Administration générale | SDIS - Finances | SDIS - Marchés publics | SDIS - Ressources Humaines | SDIS-BDC-Ciril
        '477578058' => 'TODO', // SEML - Route des Lasers
        '253304414' => 'TODO', // SI PORT DES CALLONGES
        '253302293' => 'TODO', // SIAE LOUCHATS ORIGNE GUILLOS
        '253302160' => 'TODO', // SIAE Salles et Mios
        '200038891' => 'TODO', // SIAEA St Jean d'Illac
        '253302806' => 'TODO', // SIAEBVELG Carcans
        '253301972' => 'TODO', // SIAEP ArPoCaBe
        '999115678' => 'TODO', // SIAEP DES COTEAUX DE GARONNE
        '253302178' => 'TODO', // SIAEP Saumos - Le Temple
        '253302202' => 'TODO', // SIAEP St Genès de Lombaud
        '200079812' => 'TODO', // SIAEPA de Caudrot
        '253302277' => 'TODO', // SIAEPA DE GRIGNOLS
        '253302251' => 'TODO', // SIAEPA de la région de Castets en Dorthe
        '200080687' => 'TODO', // SIAEPA de Langoiran
        '253301964' => 'TODO', // SIAEPA des coteaux de l'Estuaire
        '253300578' => 'TODO', // SICTOM du Sud Gironde
        '253301535' => 'TODO', // SIE Arès
        '253302004' => 'TODO', // SIE Budos
        '253302467' => 'TODO', // SIE CAVIGNAC
        '200090199' => 'TODO', // SIE du Médoc
        '253302095' => 'TODO', // SIE Leognan Cadaujac
        '253302582' => 'TODO', // SIE St Philippe d'Aiguilhe
        '253302541' => 'TODO', // SIE Sud de la Réole
        '253302236' => 'TODO', // SIEA Sud Bazadais
        '253302533' => 'TODO', // SIELECT du Sauternais
        '253300354' => 'TODO', // SIES Fours St Genès St Seurin
        '507693737' => 'TODO', // SIMAX
        '253304711' => 'TODO', // SIRP Asques St Romain la Virvée
        '253304703' => 'TODO', // SIRP BALIZAC ORIGNE SAINT LEGER DE BALSON
        '253306328' => 'TODO', // SIRP Bayon St Seurin
        '253304810' => 'TODO', // Sirp Blasimon Mauriac et Ruch
        '253306237' => 'TODO', // SIRP Bommes
        '253306344' => 'TODO', // SIRP Budos - Léogeats
        '253304117' => 'TODO', // SIRP Cabara Naujan St Aubin
        '253304836' => 'TODO', // SIRP Cars St Martin Lacaussade
        '253303341' => 'TODO', // SIRP CASSOUFER
        '253304778' => 'TODO', // SIRP Comps - Gauriac
        '253304646' => 'TODO', // SIRP Daignac Grézillac
        '253306245' => 'TODO', // SIRP de Ponbartignac
        '253304406' => 'TODO', // SIRP de Talais
        '253304174' => 'TODO', // SIRP Espiet Tizac de Curton Camiac et St Denis
        '253304026' => 'TODO', // SIRP Flaujagues Mouliets Villemartin
        '253304299' => 'TODO', // SIRP Francs
        '253306609' => 'TODO', // SIRP Generac-Saugon
        '253300677' => 'TODO', // SIRP Haut Benauge
        '253304463' => 'TODO', // SIRP Le Temple - Saumos
        '253303291' => 'TODO', // SIRP Mombrier-Samonac-Saint Trojan
        '253304190' => 'TODO', // SIRP Petit Palais St Sauveur
        '253304844' => 'TODO', // SIRP St Ciers de Canesse Villeneuve
        '253300388' => 'TODO', // SIRPEP Capian
        '253304257' => 'TODO', // SIV Bonnetan - Camarsac - Croignon
        '200079838' => 'TODO', // SIVOM Adduction Eau Assainissement de Saint Brice
        '938767704' => 'TODO', // SIVOM Castets Langonnais et Sauternais
        '200036234' => 'TODO', // SIVOM de l'entre 2 mers
        '243300639' => 'TODO', // SIVOM du Bazadais
        '253303747' => 'TODO', // SIVOS de Grignols
        '253306070' => 'TODO', // SIVU Assainissement Brannais
        '253303952' => 'TODO', // SIVU Chenil Libournais
        '253306559' => 'TODO', // SIVU du Réolais
        '253302913' => 'TODO', // SM Ruisseau du Guâ
        '200078848' => 'TODO', // SMABVO SYNDICAT MIXTE D'AMENAGEMENT DU BASSIN VERSANT DE L'OEUILLE ET DU MATELOT/CHAY
        '200029510' => 'TODO', // SMERSCOT
        '938623345' => 'TODO', // SMF DE GESTION DU SYSTEME D'ENDIGUEMENT BASSANNE-BARIE-CASTETS
        '251702320' => 'TODO', // SOLURIS
        '824021299' => 'TODO', // SPL Enfance Jeunesse Médullienne
        '253303234' => 'TODO', // SRPI Haux Madirac Saint Genes de Lombaud
        '253303770' => 'TODO', // SRPI Lignan Pompejac Uzeste
        '200078970' => 'TODO', // SYER - Syndicat des Eaux et Rivières des Coteaux de Dordogne
        '253304661' => 'TODO', // Syndicat d'ambulance de Captieux
        '253300636' => 'TODO', // Syndicat d'aménagement hydraulique des bassins versants du Beuve et de la Bassanne
        '200082055' => 'TODO', // Syndicat des eaux du Blayais
        '253300412' => 'TODO', // Syndicat Intercommunal BACALOMO
        '253303762' => 'TODO', // Syndicat Intercommunal d'Assainissement de la Région de Saint Macaire (SIA)
        '253302525' => 'TODO', // syndicat intercommunal d'electrification de bernos
        '253302772' => 'TODO', // Syndicat intercommunal de transports de corps
        '200081966' => 'TODO', // Syndicat Intercommunal des Ecoles de Lestiac et Paillet
        '253300016' => 'TODO', // Syndicat Intercommunal du Collège de Bourg
        '253300024' => 'TODO', // Syndicat Intercommunal du collège du Val de la Saye
        '253306492' => 'TODO', // Syndicat Intercommunal pour la surveillance des plages et des lacs du littoral girondin
        '253301766' => 'TODO', // Syndicat mixte des bassins versants de l'Artigue et de la Maqueline (SMBVAM)
        '253306591' => 'TODO', // Syndicat mixte pour la réalisation et la gestion d'une aire d'accueil des gens du voyage Medoc Estuaire
        '293303046' => 'TODO', // Union des Marais ARRT de Lesparre
        '253304307' => 'TODO', // USSGETOM
        '253303499' => 'TODO', // USTOM du Castillonnais et du Réolais
        '200041523' => 'TODO', // CDC Haute Saintonge
        '293301503' => 'TODO', // 186 DFCI 33
        '0'         => 'TODO', // 201 ANDERNOS | 240 LERM ET MUSSET | Palus de l'Aruan | CdC Bourg Marchés Publics | CdC Convergence Garonne Marches Publics (désactivé) | Enfance Jeunesse
        '293300166' => 'arbanats.fr', // 202 ARBANATS
        '293300174' => 'ville-ares.fr', // 203 ARES
        '293300182' => 'TODO', // 204 LE PIAN ARSAC
        '200031672' => 'TODO', // 205 Audenge Lanton Marcheprime
        '293300208' => 'mairie-avensan.fr', // 206 AVENSAN
        '293300117' => 'balizac.fr', // 207 BALIZAC
        '293300216' => 'lebarp.fr', // 208 LE BARP
        '293300224' => 'ville-bazas.fr', // 209 Bazas
        '293300232' => 'TODO', // 210 BELIN
        '293300240' => 'bernos-beaulac.fr', // 211 Bernos
        '293300133' => 'villedebiganos.fr', // 212 Biganos
        '293300257' => 'mairie-brach.fr', // 213 BRACH
        '293300091' => 'captieux.fr', // 215 Captieux
        '293300109' => 'carcans.fr', // 216 CARCANS
        '293300273' => 'mairie-castelnau-medoc.fr', // 217 CASTELNAU
        '293302113' => 'mairie-cestas.fr', // 218 CESTAS
        '293300299' => 'TODO', // 219 CISSAC
        '293300059' => 'TODO', // 221 FARGUES SAUTERNES
        '293300349' => 'gaillanenmedoc.fr', // 222 GAILLAN
        '293300364' => 'goualade.fr', // 223  GOUALADE
        '293300356' => 'grayan.fr', // 224 GRAYAN
        '293301826' => 'grignols.fr', // 225 Grignols
        '293300406' => 'guillos.fr', // 226 GUILLOS
        '200031763' => 'TODO', // 227 Gujan - Le Teich
        '293300067' => 'mairie-hostens.fr', // 228 HOSTENS (siren dans Pastell pas bon)
        '293300034' => 'mairie-hourtin.fr', // 229 HOURTIN
        '293300448' => 'TODO', // 231 CABANAC
        '293300497' => 'lagorce33.fr', // 232 LAGORCE
        '293300489' => 'lacanau.fr', // 233 LACANAU
        '293300513' => 'landiras.fr', // 234 LANDIRAS
        '293300083' => 'lapouyade.fr', // 236 LAPOUYADE
        '293300570' => 'mairie-lesparre.fr', // 241 LESPARRE
        '293300588' => 'listrac-medoc.fr', // 242 LISTRAC MEDOC
        '293300596' => 'louchats.fr', // 243 LOUCHATS
        '293300604' => 'commune-lugos.fr', // 244 LUGOS
        '293300620' => 'TODO', // 246 MARTIGNAS
        '293301636' => 'TODO', // 248 Noaillan Fargues
        '293300679' => 'TODO', // 249 Mios (2 options dans Gaapse)
        '293300687' => 'naujac.com', // 250 NAUJAC SUR MER
        '293302154' => 'TODO', // 252 PESSAC MERIGNAC
        '293300695' => 'TODO', // 253 LE PIAN MEDOC
        '293300703' => 'mairie-leporge.fr', // 254 LE PORGE
        '293300141' => 'TODO', // 255 Préchac
        '293300711' => 'mairie-salaunes.fr', // 256 SALAUNES (siren dans Pastell pas bon)
        '293301453' => 'ville-de-salles.com', // 257 SALLES  (siren dans Pastell pas bon)
        '293300729' => 'saucats.fr', // 258 SAUCATS (siren dans Pastell pas bon)
        '293300745' => 'saumos.fr', // 259 SAUMOS (siren dans Pastell pas bon)
        '293300752' => 'TODO', // 260 SOULAC LE VERDON
        '293302923' => 'TODO', // 261 SAINT AUBIN ? Lequel ?
        '293303038' => 'saintchristophededouble.fr', // 262 SAINT CHRISTOPHE DE DOUBLE
        '293300786' => 'saintgermaindesteuil.com', // 263 SAINT GERMAIN D'ESTEUIL
        '293300794' => 'TODO', // 264 SAINTE HELENE 2 options dans Gaapse
        '293300802' => 'mairie-stjeandillac.fr', // 265 SAINT JEAN D'ILLAC
        '293300810' => 'saint-laurent-medoc.fr', // 266 SAINT LAURENT MEDOC
        '293300828' => 'saintlegerdebalson.fr', // 267 SAINT LEGER DE BALSON
        '293300836' => 'TODO', // 268 SAINT MAGNE
        '293300950' => 'TODO', // 269 SAINT MEDARD EN JALLES
        '293300844' => 'saintmichelderieufret.fr', // 270 SAINT MICHEL DE RIEUFRET
        '293300851' => 'saint-morillon.fr', // 271 SAINT MORILLON (siren dans Pastell pas bon)
        '200037216' => 'TODO', // 272 BLAYAIS
        '293302170' => 'mairie-saint-symphorien-gironde.fr', // 273 SAINT SYMPHORIEN (siren dans Pastell pas bon)
        '293301784' => 'TODO', // 274 LE TAILLAN MEDOC
        '293300885' => 'mairie-letemple.fr', // 276 LE TEMPLE (siren dans Pastell pas bon)
        '293300893' => 'latestedebuch.fr', // 277 La Teste de Buch (siren dans Pastell pas bon)
        '293300042' => 'TODO', // 279 VENDAYS QUEYRAC
        '293302766' => 'TODO', // BARAILS DE ST MICHEL DE FRONSAC
        '293302733' => 'TODO', // Palus Caille Prades et Chemin Court
        '293302782' => 'TODO', // PALUS DU GLAUGELAS
        '293302758' => 'TODO', // Palus La Rivière
        '293301909' => 'TODO', // Palus St Germain La Rivière
        '293302808' => 'TODO', // PRADES D'IZON
    ];

    /**
     * Constructor.
     *
     * @param ContainerInterface $container The container
     * @param string|null        $name      The script name
     */
    public function __construct(ContainerInterface $container, ?string $name = null) {
        parent::__construct($name);
        $this->logger          = $container->get(LoggerInterface::class);
        $this->pastellService  = $container->get(PastellService::class);
        $this->organizationDao = $container->get(OrganizationDAO::class);
        $this->userDao         = $container->get(UserDAO::class);
        setlocale(LC_ALL, 'fr_FR.UTF-8');
    }

    protected function configure(): void {
        parent::configure();
        $this->setName('SynchronizePastellAccountWithGaapse')
            ->setDescription('Synchronize Pastell entities with Gaapse accounts')
            ->setHelp('Script command : SynchronizePastellAccountWithGaapse')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $io = new SymfonyStyle($input, $output);
        $io->title('Exécution du script synchronize Pastell account with Gaapse');

        $entities = $this->pastellService->getAllEntities();
        if ([] === $entities) {
            $io->error('Impossible de récupérer les entités Pastell.');
            $this->logger->error('SynchronizePastellAccountWithGaapse: no entities returned by PastellService');

            return Command::FAILURE;
        }

        $organizations         = $this->getGaapseOrganizations();
        $entitiesWithoutGaapse = [];
        foreach ($entities as $entity) {
            if (empty($entity->id_e)) {
                continue;
            }

            $gaapseOrganization = $this->pastellEntityExistsInGaapse($io, $entity, $organizations);
            if ($gaapseOrganization instanceof Organization) {
                $io->info('Entity exists in GAAPSE: ' . $gaapseOrganization->getName());
                $pastellUsers = $this->pastellService->getUsersByEntity((string) $entity->id_e);
                if ([] === $pastellUsers) {
                    $io->info('No users found for this entity in Pastell.');
                    continue;
                }

                $gaapseUsers = $this->getUsersFromOrganization($gaapseOrganization->getName());
                if ([] === $gaapseUsers) {
                    $io->info('No users found for this entity in GAAPSE.');
                }

                $gaapseLogins = [];
                foreach ($gaapseUsers as $gaapseUser) {
                    if (is_object($gaapseUser) && method_exists($gaapseUser, 'getLogin')) {
                        $gaapseLogins[] = strtolower((string) $gaapseUser->getFullyQualifiedLogin());
                    }
                }

                $io->table(
                    ['Login', 'Email', 'Action to perform'],
                    array_map(
                        static function (object $user) use ($gaapseLogins): array {
                            $login  = strtolower((string) ($user->login ?? ''));
                            $action = 'Creation in GAAPSE + update Pastell';
                            if ('' !== $login) {
                                foreach ($gaapseLogins as $gaapseLogin) {
                                    if ($login === $gaapseLogin) {
                                        $action = 'Nothing to do (' . $gaapseLogin . ' => ' . $login . ')';
                                        break;
                                    }

                                    if (str_contains($gaapseLogin, $login)) {
                                        $action = 'Update Pastell (' . $login . ' => ' . $gaapseLogin . ')';
                                        break;
                                    }
                                }
                            }

                            return [
                                (string) ($user->login ?? ''),
                                (string) ($user->email ?? ''),
                                $action,
                            ];
                        },
                        $pastellUsers
                    )
                );
            } else {
                $io->warning('Entity ' . $entity->denomination . ' (' . $entity->siren . ') does not exist in GAAPSE');
                // $shouldCreateOrganization = $io->confirm(
                //     'Do you want to create organization "' . $entity->denomination . '" (' . $entity->siren . ') in GAAPSE ?',
                //     false
                // );
                // if ($shouldCreateOrganization) {
                //     $io->note('Organization creation requested for ' . $entity->denomination . ' (' . $entity->siren . ').');
                // } else {
                //     $io->text('Organization creation skipped.');
                // }
                $entitiesWithoutGaapse[] = [
                    (string) $entity->id_e,
                    (string) ($entity->denomination ?? ''),
                    (string) ($entity->siren ?? ''),
                    isset($entity->entite_mere) && '0' !== (string) $entity->entite_mere ? 'child' : 'main',
                ];
            }
        }

        $io->section('Pastell entities without GAAPSE organization');
        if ([] === $entitiesWithoutGaapse) {
            $io->success('All Pastell entities have a matching GAAPSE organization.');
        } else {
            $io->table(
                ['ID entité', 'Entité Pastell', 'SIREN', 'Type'],
                $entitiesWithoutGaapse
            );
        }

        return Command::SUCCESS;
    }

    /**
     * Normalize a SIREN.
     *
     * @param string $value SIREN value
     *
     * @return ?string Normalized SIREN value
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function normalizeSiren(string $value): ?string {
        $digitsOnly = preg_replace('/\D+/', '', $value);
        if (!is_string($digitsOnly) || '' === $digitsOnly) {
            return null;
        }

        if (strlen($digitsOnly) >= 9) {
            return substr($digitsOnly, 0, 9);
        }

        return null;
    }

    /**
     * Get GAAPSE organizations.
     *
     * @return list<Organization> GAAPSE organizations rows
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getGaapseOrganizations(): array {
        return $this->organizationDao->getOrganizations()['rows'];
    }

    /**
     * Get GAAPSE users by organization name.
     *
     * @param string $organizationName GAAPSE organization name
     *
     * @return array<int, mixed> GAAPSE users
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function getUsersFromOrganization(string $organizationName): array {
        return $this->userDao->getUsersByOrganization($organizationName);
    }

    /**
     * Check whether a Pastell entity exists in GAAPSE organizations.
     *
     * @param SymfonyStyle      $io                  Symfony style
     * @param stdClass          $entity              Pastell entity
     * @param array<int, mixed> $gaapseOrganizations GAAPSE organizations rows
     *
     * @return ?Organization the GAAPSE organization if the Pastell entity exists in GAAPSE organizations, null otherwise
     *
     * @author Xavier MADIOT <x.madiot@girondenumerique.fr>
     */
    private function pastellEntityExistsInGaapse(SymfonyStyle $io, stdClass $entity, array $gaapseOrganizations): ?Organization {
        // Parent entity is the main entity
        if ('0' === $entity->entite_mere) {
            $io->section('Processing main entity: ' . $entity->denomination . ' (' . $entity->siren . ')');
            $normalizedSiren = $this->normalizeSiren($entity->siren);
            if (null === $normalizedSiren) {
                return null;
            }

            foreach ($gaapseOrganizations as $organization) {
                if (!is_object($organization)) {
                    continue;
                }

                if (!method_exists($organization, 'getSiret')) {
                    continue;
                }

                $organizationSiret = preg_replace('/\D+/', '', (string) $organization->getSiret());
                if (!is_string($organizationSiret)) {
                    continue;
                }

                if ('' === $organizationSiret) {
                    continue;
                }

                if (str_contains($organizationSiret, $normalizedSiren)) {
                    return $organization;
                }
            }
        }
        // Child entity is a sub entity of a parent entity
        else {
            $io->section('Processing child entity: ' . $entity->denomination . ' (' . $entity->siren . ')');
            $parentEntity = $this->pastellService->getEntityById($entity->entite_mere);
            if ($parentEntity instanceof stdClass) {
                $io->section('Main entity to process: ' . $parentEntity->denomination . ' (' . $parentEntity->siren . ')');

                return $this->pastellEntityExistsInGaapse($io, $parentEntity, $gaapseOrganizations);
            }

            $io->warning('Main entity ' . $entity->entite_mere . ' not found for child entity: ' . $entity->denomination . ' (' . $entity->siren . ')');

            return null;
        }

        return null;
    }
}
