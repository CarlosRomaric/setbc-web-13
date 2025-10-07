<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;

class CoopReference extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'coop:reference';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {

	$coops = [
"Société Cooperative Simplifiée des Produteurs Agricoles de Goulaleu",	
"SOCIETE COOPERATIVE SIMPLIFIEE AGRICOLE LE PLANTEUR DE M'BATTO",	
"Societe Cooperative Puramax Négoce de Duékoué",	
"Société coopérative avec conseil d'administration dignité de l'indenie",	
"ENTREPRISE COOPÉRATIVE DES PRODUITS AGRICOLE DE KABOREKRO",	
"SOCIETE COOPERATIVE AGRICOLE ENTENTE DE MAHINO",	
"Société Coopérative avec Conseil d'Administration des Agriculteurs de Dagbego 2",	
"SAMA HS SCOOPS",	
"Société coopérative avec conseil d'administration des Agriculteurs de DAGBEGOII",	
"société coopérative agricole de gabiadji",	
"SOCIETE COOPERATIVE AGRICOLE AMBEGNANFÊ DE DUEKOUE",	
"Coopérative Agricole Patounizambo de Kabadougou",	
"société coopérative des planteurs solidaires de sassandra",	
"Entreprise Coopérative des Agriculteurs Modernes",	
"SOCIETE COOPERATIVE DES PRODUCTEURS AGRICOLES DE DIVO",	
"Société Coopérative Agricole de SUIKRO",	
"SOCIETE COOPERATIVE AVEC CONSEIL D’ADMINISTRATION BENKADI DE KRAGUI",	
"Société Coopérative Agricole la Paix de Guiglo",	
"Société coopérative agricole de toulepleu",	
"Société Coopérative Anouanze avec Conseil d'Administration",	
"Société Coopérative Agricole de Kouadiokro",	
"Société coopérative entente de Djekanou",	
"Société cooperative agricole le soutien de Dieu de vavoua",	
"Société Coopérative avec Conseil d'Administration Coopérative Moderne de Bangolo",	
"Société coopérative agricole simplifiée Ewounbo de Tiassalé",	
"Société Coopérative des Producteurs Agricoles de DAHIRI avec Conseil d'administration",	
"Société Coopérative Agricole de Bagré",	
"Coopérative des Exploitants Agricoles de Guiglo",	
"Société Coopérative Agricole Émergence de Daloa",	
"Société Coopérative Agricole Sayebo De Hermankono-Garo",	
"Société Coopérative Simplifiée AZIEL de Gagnoa",	
"Societe Coopération des Meilleurs Agriculteurs de Gagnoa",	
"Société coopérative avec conseil d'administration des agriculteurs de Dahoro",	
"Coopérative des Producteurs Associés de l'Agnéby",	
"Société Coopérative Agricole du Bandama",	
"Société Coopérative Agricole Cotière de Lazoua-carrefour",	
"Société Coopérative des planteurs et agriculteurs du canton gagba",	
"SOCIETE COOPERATIVE SOURALÊ DE GUIGLO",	
"Société Coopérative Agricole des Jeune Producteur de Koua",	
"SOCIÉTÉ COOPÉRATIVE AGRICOLES UNION DES PRODUCTEURS AGRICOLE KEASSE DE KOUA",	
"COOP CA ZRANSSA",	
"Societe Cooperative Simplifiée Sababsongo des Agriculteurs Cafe- Cacao de Lakota",	
"SOCIETE COOPERATIVE SIMPLIFIÉE BENIANSOU DU GOH",	
"Société coopérative des producteurs agricoles de dabouyo",	
"Société coopérative agricole de Céchi avec conseil d'administration",	
"Coopérative Agricole pour le Développement Durable",	
"SOCIETE COOPÉRATIVE AVEC CA AGRICOLE GBADRIKRO DE GODEYAOKRO",	
"COOP CA LAFILA BOUMBOU",	
"SCOOPS ALLAH KABO",	
"Societe Coopérative Agricole des Exploitants de Grand-Lahou avec Conseil d4administration",	
"SOCIETE COOPÉRATIVE SOUBREENNE DES PRODUCTEURS AGRICOLES",	
"société coopérative GNETAGA DE KOSSEHOA",	
"Societe cooperative agricole WEND-WAOGA d'Ahouanou",	
"Societe Cooperative Agricole Basnére du Bandama",	
"societe coopérative agricole de dobre",	
"SOCIETE COOPERATIVE DES AGRICULTEURS DE TIASSALE",	
"ivoirienne de société coopérative cafe cacao bouafle",	
"Coopération agricole bacon espoir",	
"Société Coopérative Simplifiée Agricole des Producteurs de Gueya",	
"SOCIETE COOPERATIVE SIMPLIFIEE SOLIDARITÉ D’AKOUPE",	
"Coop CA DDKRO",	
"OTUTRU NAM",	
"SOCIETE COOPERATIVE AVEC CONSEIL D’ADMINISTRATION WENDE PANGA DE BONAHOUIN",	
"SOCIETE COOPERATIVE AGRICOLE KIS WEND SIDA",	
"SOCIÉTÉ COOPÉRATIVE EBLEGBA D'ANANGUIÉ",	
"Société Coopérative Union des Producteurs Café Cacao de Soubré",	
"Société coopérative Agricole Bademaya de Danane",	
"SOCIETE COOPERATIVE SIMPLIFIEE ABÔKA DE YAOBOU",	
"Société Coopérative Agricole de Dobré",	
"coopérative agricole avec conseil d'administration Inchallah de Sangouiné",	
"Alliance Coopérative Agricole d’Alépé",	
"société cooperative des planteurs unis d'ottawa",	
"Société Coopérative Avec Conseil d'Administration des Entrepreneurs et Coopératives Agricoles de Yao",	
"Société Coopérative Agricole avec CA de Yabayo",	
"Société Coopérative Agricole De Zéga",	
"SOCIETE COOPERATIVE AGRACOLE POUR LE DEVELOPPEMENT DE YAKASSE-ATTOBROU",	
"COOP-CA CAG",	
"Société Coopérative Agricol Espoir de Blolequin",	
"Société coopérative d'Appui aux Producteurs de Blolequin",	
"Société coopérative agricole sayebo de bacanda",	
"Société Coopérative Wende la Sida de Kouakoukro",	
"Société Cooperative des Producteurs Agricoles de Zokolilie avec Conseil d'Adminitration",	
"Société Coopérative des Producteurs Agricoles de Douaville avec Conseil d'Administration",	
"Société Coopérative Simplifiée Espoir de Lakota",	
"Société coopérative Agricole Fiédifouè de Taabo",	
"Union Inter-Regional des Coopératives de Café Cacao de Côte d’Ivoire",	
"Société coopérative avec conseil d'administration union et progrès des agriculteurs de soubré",	
"SOCIÉTÉ COOPÉRATIVE BENKADI DE BETTIÉ",	
"Société Coopérative Simplifiée Solidarité de Sinfra",	
"Société Coopérative agricole Entente de Karié",	
"Société Coopérative Simplifiée SONGTAABA",	
"Société Coopérative Des producteurs Agricoles de Bloléquin et Secteur",	
"SOCIETE COOPERATIVE NOUVELLE ALLIANCE DE VAVOUA SOCIETE COOPERATIVE SIMPLIFIEE AGRICOLE",	
"SOCIETE COOPERATIVE AGRICOLE ET VIVRIERE AVEC CONSEIL D’ADMINISTRATION DE BONAHOUIN",	
"Coopérative des Jeunes Producteurs Aagricoles du Worodougou",	
"SOCIETE COOPERATIVE SIMPLIFIÉE CAFE-CACAO D’AKOUPE",	
"Société Cooperative Agricole des Producteurs Unis du Worodougou",	
"SOCIETE COOPERATIVE SIMPLIFIE DE COMMERCIALISATION DES PRODUITS AGRICOLE EN CÔTE D'IVOIRE",	
"SOCIETE COOPERATIVE AGRICOLE SIMPLIFIÉE la grâce divine de Bacon",	
"Société Simplifiée Lapaix",	
"Société Coopérative simplifiée coopérative agricole d'abronamoue",	
"Sociètè Coopérative Agricole BINKADI",	
"Société cooperative simplifiée agricole dounougnan sougouri de vavoua",	
"Société Ivoirienne des Produits Agricoles",	
"Société Cooperative Simplifiée Agricole BARAKADI de Ganaté",	
"Société Coopérative des Producteurs Agricoles de Cacaokro de Dies",	
"societe coopérative simplifie espoir de sipilou",	
"Société coopérative avec conseil d'administration COASI de SINIKOSSON",	
"société coopérative des agriculteurs de gnipi 2",	
"Société coopérative simplifiée AGROFANGAN",	
"SOCIÉTÉ COOPÉRATIVE SIMPLIFIÉE",	
"Société Coopérative Agricole de Koffikro",	
"Société Coopérative Simplifiée des Jeunes agriculteurs de Vavoua",	
"Société Coopérative Agricole Boh Nouman de Zoukougbeu",	
"Société Coopérative Agricole Espoir de M'batto",	
"societe cooperative simplifiee radee",	
"Société Coopérative Agricole des Planteurs de Café Cacao et Anacarde",	
"Société Coopérative des Nouveaux Agricultures de Soubre",	
"société coopérative simplifie eliakim",	
"Societe Coopérative Simplifiee Agricole TRAAOUNIN d'Ahouanou",	
"Societé Cooperative Agricole de Broubrou",	
"Entreprise Coopérative Agricole pour l'Epanouissement Social de Bacon",	
"Société Coopérative Agricole de Hiré",	
"SOCIETE COOPERATIVE AGRICOLE BORIBANA DE BLOLEQUIN",	
"SOCAK COOP CA",	
"Union des Sociétés Coopératives de la Région du Gôh",	
"CCOPERATIVE AGRICOLE BINKADI DE DOUGBO",	
"Société Coopérative Awané de Guiberoua",	
"SOCIETE COOPERATIVE AGRICOLE DES ALLIES DE CÔTE D'IVOIRE",	
"Société Coopérative avec Conseil d'Administration Référence de Sinfra",	
"Société Coopérative Agricole des Producteurs de Café cacao d'Ahouanou",	
"Société Coopérative Simplifiée Progrès de Songan",	
"Entreprise Coopérative des Frères Associés de Bonon",	
"Société Coopérative avec conseil d'Administration Anonklon d'Agnibilekro",	
"Société Coopérative Agricole Wend Waoga de Sikensi Société Coopérative avec Conseil d'Administration",	
"Société Coopérative agricole avec Conseil d'Administration Agir Pour Man de Daloa",	
"Société Coopérative avec conseil d'Administration Anouanzè des Producteurs de l'Indénié",	
"Sociéte Coopérative De La Nouvelle Alliance Du Dandji",	
"Société Coopérative le Progrès des Agriculteurs de Nagadoukou, Société coopérative Simplifiée",	
"SOCIÉTÉ COOPÉRATIVE BIENVENUE DE GALEBRE",	
"SOCIETE COOPERATIVE SIMPLIFIEE AGRICOLE ANOUANZÊ DES 3A DE BACANDAMPLI",	
"Coopérative agricole de n'drikro sinfra",	
"Société Coopérative Agricole Yehoulo-Yehon de Maféré",	
"SOCIÉTÉ COOPÉRATIVE AGRICOLE AVEC CONSEIL D'ADMINISTRATION MOYE DE MAN",	
"COOP CA ABOTRE",	
"Coopérative Agricole Mawoubé de yèrè yèrè",	
"Société Coopérative Agricole Anouanzè d'Aniassué (SCAANIAS COOP-CA)",	
"Société coopérative pour une production ameliorée en cote d'ivoire",	
"entreprise coopérative des producteurs agricole de dieouzon",	
"SOCIÉTÉ COOPERATIVE ENTENTE DE NEKA HANNIE",	
"Société Coopérative Simplifiée CAPG de Guéyo",	
"SOCIETE COOPERATIVE AGRICOLE DE SIETINFLA CÖTE D IVOIRE",	
"Société coopérative agricole akayara de datta",	
"COOPERATIVE AGRICOLE CONFIANCE DU HAUT SASSANDRA / COOPERATIVE AVEC CONSEIL D'ADMINISTRATION",	
"Societé Cooperative avec Conseil d'Administration,Coopérative Agricole Beni de Selieguhé.",	
"Société Coopérative Agricole Espérance de Kpélékro",	
"Société simplifiée agricole LAFIBEBE",	
"SOCIÉTÉ COOPÉRATIVE DES PRODUCTEURS AGRICOLES DE DUEKOUE",	
"SOCIÉTÉ COOPÉRATIVE SIMPLIFIÉE DES PRODUCTEURS AGRICOLES DE KASSIMKRO",	
"société coopérative agricole la renaissance de bianouan",	
"SOCIETE COOPERATIVE DES PRODUCTEURS AGRICOLES ''NANTABA'' DU HAUT SASSANDRA",	
"SOCOOPENHA",	
"SOCIETE COOPERATIVE avec conseil d'administration, COOPERAIVE AGRICOLE LANGMTABA DE BONON",	
"SOCIETE COOPERATIVE AGRICOLE SIMPLIFIEE DES PETITS PRODUCTEURS DE DIDOKO",	
"SOCIETE IVOIRIENNE DES PRODUCTEURS AGRICOLES DE CAFE-CACAO D'ANANGUIE",	
"SOCIÉTÉ COOPÉRATIVE DES PRODUCTEURS DE CAFÉ CACAO DE TIASSALÉ AVEC CONSEIL ADMINISTRATION DE GRAND-L",	
"SOCIETE COOPERATIVE AVEC CONSEIL D'ADMINISTRATION,COOPERATIVE AGRICOLE NAN ETITINOU DE KRANZADOUGOU",	
"SOCIÉTÉ COOPÉRATIVE SIMPLIFIÉE AGRICOLE HOBENDJANA DE BIANKOUMA",	
"ENTREPRISE COOPERATIVE AGRICOLE KOOGNANAN DE GROGOUYA",	
"SOCIETE COOPERATIVE SIMPLIFIEE COOPERATIVE AGRICOLE DU CAVALLY",	
"société agricole prémière de buyo",	
"Société Coopérative Avec Conseil d'Administration Agricole de Diangobo",	
"Société Coopérative Agricole Niamkey et Famille de l'Indénié",	
"COOPERATIVE UNITE SOLIDARITE DES CACAOCULTEURS D'APPOUESSO ET SOUBRE",	
"Société Coopérative SETBC Test",	
"Société Coopérative Panelys Test",	
"Société coopérative agricole de bayota",	
"Société coopérative avec conseil d'Administration YAWOUBE d'Aniassué"
];


	$agribusinesses = Agribusiness::whereIn('name',$coops)->get()->pluck('name','reference')->toArray();

	dd($agribusinesses);

        return 0;
    }
}
