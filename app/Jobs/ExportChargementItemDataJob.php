<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\ExportFile;
use Illuminate\Support\Str;
use Illuminate\Bus\Queueable;
use App\Models\ChargementItem;
use App\Exports\StreamingXlsxWriter;
use App\Services\Chargement\ChargementListService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;

/**
 * ============================================================================
 *  LE CLASSEUR DES ÉLÉMENTS D'UN CHARGEMENT
 * ============================================================================
 *
 * Prépare l'extraction en tâche de fond et l'envoie par mail. Le périmètre est
 * le chargement, et rien d'autre : c'est TOUT son contenu qui part (voir
 * ChargementItemExcel, la fenêtre qui déclenche ce job).
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ UN FICHIER PARTI PAR MAIL NE SE RATTRAPE PAS
 * ----------------------------------------------------------------------------
 *
 * D'où la façon dont le périmètre est écrit plus bas : le chargement ciblé est
 * EXIGÉ, et non « appliqué s'il est présent ». Voir requete() pour le détail du
 * défaut que cela ferme.
 *
 * ----------------------------------------------------------------------------
 *  🐞 « JE N'AI JAMAIS REÇU LE FICHIER » — TROIS CAUSES, TOUTES SILENCIEUSES
 * ----------------------------------------------------------------------------
 *
 * Des coopératives signalaient ne rien recevoir. L'utilisateur voyait « votre
 * fichier est en cours de préparation », puis plus rien. Trois défauts y
 * menaient, et aucun ne laissait de trace côté utilisateur :
 *
 *   1. LE DÉLAI. Le job partait sur la file commune : 60 secondes, 3
 *      tentatives. Or chaque ligne déclenchait QUATRE requêtes de plus (le
 *      scellé, son achat, le producteur, le délégué n'étaient pas préchargés).
 *      Un gros chargement dépassait la minute, était tué, rejoué deux fois à
 *      l'identique, puis abandonné. → file « exports », 600 s, une tentative,
 *      relations préchargées.
 *
 *   2. UNE SEULE DONNÉE MANQUANTE. La ligne était fabriquée par une chaîne
 *      « $row->sealed->purchaseItem->first()->purchase->farmer->lastname ». Un
 *      seul scellé sans achat retrouvé, un seul achat sans producteur, et
 *      c'était « Attempt to read property on null » : TOUT le fichier était
 *      perdu pour une seule ligne incomplète. → ligne() tolère les trous.
 *
 *   3. PERSONNE N'ÉTAIT PRÉVENU. Il n'y avait pas de failed(). → failed()
 *      écrit au demandeur.
 *
 * ⚠️ MISE À JOUR APRÈS VÉRIFICATION EN PRODUCTION : la cause des échecs du
 * 23/10 était le SERVEUR DE MAIL (« Swift_TransportException: Expected
 * response code 250 but got an empty response »), qui a raccroché tout
 * l'après-midi puis est revenu. D'où les essais espacés ($backoff) et le
 * classeur gardé sur le serveur si le mail échoue pour de bon. Les trois
 * points ci-dessus restent de vrais défauts, mais ce n'étaient pas eux.
 *
 * Le classeur est en outre écrit AU FIL DE L'EAU (StreamingXlsxWriter) et non
 * plus monté en mémoire : Laravel Excel meurt vers 7 500 lignes dans un worker
 * à 128 Mo, quel que soit le format. Un chargement de camion n'en est pas loin.
 */
class ExportChargementItemDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Les intitulés des colonnes, dans l'ordre.
     *
     * Ils vivent ICI, une seule fois : ligne() fabrique ses cellules dans le
     * même ordre, et un fichier sans aucune ligne garde quand même ses
     * en-têtes — sans quoi le destinataire recevrait un classeur entièrement
     * vide, qu'il ne pourrait pas distinguer d'un bug.
     */
    public const ENTETES = [
        'Quantité chargée (kg)',
        'Producteur',
        'scellé',
        'Magasinier',
        'Délégué',
        'Date',
        'Heure',
    ];

    /** La position du poids dans ENTETES : la seule colonne écrite en nombre. */
    public const COLONNE_POIDS = 0;

    public $queryChargementItem;
    public $email;
    public $filename;

    /**
     * ⚠️ QUATRE TENTATIVES, ESPACÉES — LA CAUSE RÉELLE ÉTAIT LE MAIL.
     *
     * Horizon l'a montré le 23/10 : « Swift_TransportException: Expected
     * response code 250 but got an empty response ». Le classeur était PRÊT ;
     * c'est le serveur de mail qui raccrochait, tout l'après-midi, puis il est
     * revenu. Une panne de mail est PASSAGÈRE.
     *
     * L'ancien réglage (trois essais à la suite, en moins de deux minutes)
     * tombait trois fois dans la même panne. Ici, le premier essai, puis trois
     * autres après 2, 10 et 30 minutes : 42 minutes de marge pour que le
     * serveur revienne. Refaire le classeur à chaque essai coûte peu, depuis
     * le préchargement et l'écriture en flux.
     */
    public $tries = 4;

    /**
     * L'attente avant chaque nouvel essai, en secondes : 2, 10 puis 30 minutes.
     *
     * Laravel lit ce tableau dans l'ordre : la 1re valeur après le 1er échec,
     * la 2e après le 2e, etc.
     */
    public $backoff = [120, 600, 1800];

    /**
     * L'identifiant du classeur, FIXÉ À LA CRÉATION DU JOB.
     *
     * ⚠️ Il voyage dans la charge du job : il est donc le même à chaque essai.
     * Le classeur est toujours écrit au même endroit, et failed() — appelée
     * après le dernier essai — sait où retrouver celui qui n'a pas pu partir.
     */
    public $jeton;

    /**
     * Le temps accordé à l'écriture du fichier.
     *
     * ⚠️ Doit rester INFÉRIEUR au « retry_after » de la connexion redis
     * (config/queue.php : 1250 s). Sinon la file redonnerait le job à un second
     * worker pendant que le premier travaille encore, et le demandeur recevrait
     * deux fichiers identiques.
     */
    public $timeout = 600;

    /**
     * ⚠️ LA SIGNATURE A PERDU SES DEUX DATES.
     *
     * Elles servaient à découper le contenu d'un chargement par date de saisie,
     * ce qui ne répond à aucune question métier : un chargement est déjà un
     * périmètre arrêté. Les garder « au cas où » laisserait un chemin capable de
     * produire un fichier partiel que rien ne signalerait comme tel.
     *
     * @return void
     */
    public function __construct($queryChargementItem, $email, $filename)
    {
        $this->queryChargementItem = $queryChargementItem;
        $this->email = $email;
        $this->filename = $filename;
        $this->jeton = (string) Str::uuid();

        /**
         * ⚠️ FILE DÉDIÉE : une extraction ne doit pas retarder les SMS.
         *
         * Sur la file commune, elle occuperait l'un des processus partagés avec
         * les mails, les SMS et les synchronisations, et y serait tuée au bout
         * de 60 secondes. Le superviseur « supervisor-exports »
         * (config/horizon.php) lui accorde les 600 secondes ci-dessus.
         */
        $this->onQueue('exports');
    }

    /**
     * Écrit le classeur, l'envoie, efface le fichier.
     *
     * ⚠️ LE FICHIER N'EST EFFACÉ QU'APRÈS UN ENVOI RÉUSSI.
     *
     * Si le mail échoue, le classeur RESTE sur le disque, toujours au même
     * endroit (voir $jeton) : l'essai suivant l'écrase, et si tous échouent,
     * failed() le confie à l'application (table export_files) pour que le
     * demandeur le télécharge. Le disque ne se remplit pas pour autant : un
     * seul fichier par demande, et la commande export-files:purge efface ceux
     * qui ont expiré.
     */
    public function handle()
    {
        $query = $this->requete();

        // null = rien ne DOIT être exporté (aucun chargement ciblé, ou hors du
        // périmètre du demandeur). On n'envoie alors AUCUN CLASSEUR — un
        // fichier vide laisserait croire que le chargement ne contient rien —
        // mais on PRÉVIENT le demandeur.
        //
        // ⚠️ SE TAIRE ICI, C'ÉTAIT REPRODUIRE LA PLAINTE D'ORIGINE. La fenêtre
        // a déjà annoncé « votre fichier est en cours de préparation » ; un
        // refus muet ne se distingue pas, pour l'utilisateur, d'un fichier
        // perdu. La fenêtre vérifie le périmètre avant d'annoncer quoi que ce
        // soit, donc ce cas devrait être rare — mais les droits peuvent changer
        // entre le clic et l'exécution, et un appel direct ne passe pas par
        // elle.
        if ($query === null) {
            $this->prevenirDuRefus();

            return;
        }

        $chemin = $this->chemin();

        // ⚠️ SEULE LA PANNE DE MAIL MÉRITE UN NOUVEL ESSAI.
        //
        // Les quatre essais espacés ($tries, $backoff) existent pour attendre
        // que le serveur de mail revienne. Une erreur pendant la FABRICATION du
        // classeur (une donnée inattendue, un disque plein) n'a aucune raison
        // de disparaître en 2, 10 ou 30 minutes : la rejouer ferait attendre
        // le demandeur 42 minutes pour rien, en occupant l'un des deux seuls
        // processus de la file « exports ». On fait donc échouer le job TOUT
        // DE SUITE : $this->fail() saute les essais restants et appelle
        // failed(), qui prévient le demandeur.
        //
        // ⚠️ fail() ne fait RIEN quand le job n'est pas exécuté par un worker
        // (handle() appelé directement) : l'erreur serait avalée sans bruit.
        // Dans ce cas, on la relance.
        try {
            $contenu = $this->ecrireLeClasseur($query, $chemin);
        } catch (\Throwable $erreur) {
            if (! $this->job) {
                throw $erreur;
            }

            $this->fail($erreur);

            return;
        }

        // Si le serveur de mail raccroche, Mail::send lève une exception : on
        // la laisse remonter. Laravel replanifie alors le job (voir $backoff)
        // et le classeur reste sur le disque.
        Mail::send([], [], function ($message) use ($contenu) {
            $message->to([$this->email])
                ->subject('SNT | Extraction en excel')
                ->attachData($contenu, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });

        // Livré : le fichier n'a plus rien à faire sur le serveur.
        Storage::disk('local')->delete($chemin);
    }

    /**
     * Fabrique le classeur à son emplacement et en rend le contenu.
     *
     * @return string  Le .xlsx, prêt à être joint au mail.
     */
    private function ecrireLeClasseur(Builder $query, string $chemin): string
    {
        // Le dossier n'est pas versionné : il est absent d'un serveur
        // fraîchement déployé, et ZipArchive n'écrit pas dans un dossier qui
        // n'existe pas.
        Storage::disk('local')->makeDirectory(dirname($chemin));
        $cheminComplet = Storage::disk('local')->path($chemin);

        $classeur = new StreamingXlsxWriter('Chargement');
        $classeur->ecrireEntetes(self::ENTETES);

        // Une ligne lue, une ligne écrite : rien ne s'accumule en mémoire.
        //
        // La colonne 0 (le poids) part en NOMBRE : c'est sur elle que la
        // coopérative fait la SOMME pour retrouver le tonnage du camion.
        // L'ancien export (Laravel Excel) l'écrivait déjà ainsi.
        $query->lazy(500)->each(function (ChargementItem $row) use ($classeur) {
            $classeur->ecrireLigne(array_values($this->ligne($row)), null, [self::COLONNE_POIDS]);
        });

        $classeur->fermer($cheminComplet);

        // ⚠️ LE CONTENU EST JOINT, PAS LE CHEMIN. attach($chemin) ne lit le
        // fichier qu'au moment où le mail est sérialisé, ce qui n'est pas
        // forcément tout de suite. Le classeur est compressé (c'est un ZIP), il
        // pèse peu : le lire ici ne remet pas en cause l'écriture en flux.
        return file_get_contents($cheminComplet);
    }

    /**
     * L'emplacement du classeur, le même à chaque essai.
     *
     * Un job mis en file AVANT ce changement n'a pas de jeton (la propriété
     * n'existait pas quand il a été sérialisé) : on lui en donne un à la volée,
     * ce qui revient à l'ancien comportement — un fichier par essai.
     */
    private function chemin(): string
    {
        if (empty($this->jeton)) {
            $this->jeton = (string) Str::uuid();
        }

        return 'exports/en-attente/' . $this->jeton . '.xlsx';
    }

    /**
     * ⚠️ PRÉVENIR PLUTÔT QUE DE LAISSER ATTENDRE.
     *
     * Appelée par Laravel quand le job échoue définitivement : délai dépassé,
     * donnée inattendue, serveur de mail en panne. Sans elle, l'utilisateur a
     * vu « votre fichier est en cours de préparation », et puis plus rien —
     * c'est exactement la plainte qui a mené à cette correction.
     *
     * ⚠️ DEUX CAS, SELON QUE LE CLASSEUR A ÉTÉ ÉCRIT OU NON.
     *
     *   - Il est sur le disque : seul le MAIL a échoué (le cas du 23/10). On le
     *     confie à l'application (table export_files) : le demandeur le verra
     *     à sa prochaine connexion, avec un bouton de téléchargement. Ce canal
     *     ne dépend pas du serveur de mail, qui est justement en panne.
     *   - Il n'y est pas : c'est sa fabrication qui a échoué. Il n'y a rien à
     *     proposer, seulement à prévenir.
     *
     * ⚠️ Le mail d'avertissement est tenté quand même — 42 minutes ont passé,
     * le serveur est peut-être revenu — mais il est enveloppé : s'il échoue à
     * son tour, il ne doit pas masquer la cause d'origine dans les journaux.
     */
    public function failed(\Throwable $erreur): void
    {
        Log::error("Extraction des éléments de chargement en échec pour {$this->email}", [
            'fichier' => $this->filename,
            'chargement_id' => $this->queryChargementItem['chargement_id'] ?? null,
            'erreur' => $erreur->getMessage(),
        ]);

        $fichier = $this->confierLeClasseur();

        $message = $fichier
            ? "Votre extraction « {$this->filename} » est prête, mais elle n'a pas pu vous être envoyée par mail.\n\n"
                . "Téléchargez-la ici (connexion requise), jusqu'au {$fichier->expires_at->format('d/m/Y')} :\n"
                . route('backend.export-files.download', $fichier) . "\n\n"
                . "Elle vous est aussi proposée dans SNT, à votre prochaine connexion.\n\n"
            : "Votre extraction « {$this->filename} » n'a pas pu être générée.\n\n"
                . "Merci de relancer la demande dans quelques minutes. "
                . "Si le problème persiste, contactez l'équipe SNT en indiquant la référence du chargement.\n\n";

        try {
            Mail::raw(
                "Bonjour,\n\n" . $message . "SNT",
                function ($mail) {
                    $mail->to($this->email)->subject("SNT | Votre extraction n'a pas abouti");
                }
            );
        } catch (\Throwable $envoiEnEchec) {
            Log::error("Impossible de prévenir {$this->email} de l'échec de son extraction", [
                'erreur' => $envoiEnEchec->getMessage(),
            ]);
        }
    }

    /**
     * Garde le classeur non livré et le rattache à son demandeur.
     *
     * @return ExportFile|null  null si aucun classeur n'a été écrit, ou si le
     *                          demandeur est inconnu (un fichier que personne
     *                          ne peut réclamer est supprimé, pas gardé).
     */
    private function confierLeClasseur(): ?ExportFile
    {
        $chemin = $this->chemin();

        if (! Storage::disk('local')->exists($chemin)) {
            return null;
        }

        $userId = $this->queryChargementItem['userId'] ?? null;

        if (empty($userId)) {
            Storage::disk('local')->delete($chemin);

            return null;
        }

        return ExportFile::create([
            'user_id' => $userId,
            'filename' => $this->filename . '.xlsx',
            'path' => $chemin,
            'expires_at' => now()->addDays(ExportFile::DUREE_DE_CONSERVATION_EN_JOURS),
        ]);
    }

    /**
     * Le mail envoyé quand l'export est REFUSÉ (et non quand il échoue).
     *
     * Volontairement vague sur la raison : dire « ce chargement appartient à
     * une autre coopérative » confirmerait à un curieux qu'il existe. Le
     * détail est dans les journaux (voir requete()), pour l'équipe.
     */
    private function prevenirDuRefus(): void
    {
        if (empty($this->email)) {
            return;
        }

        Mail::raw(
            "Bonjour,\n\n"
                . "Votre extraction « {$this->filename} » n'a pas été générée : ce chargement "
                . "n'est pas accessible depuis votre compte.\n\n"
                . "Rechargez la page du chargement puis relancez l'export. "
                . "Si le problème persiste, contactez l'équipe SNT en indiquant la référence du chargement.\n\n"
                . "SNT",
            function ($message) {
                $message->to($this->email)->subject("SNT | Votre extraction n'a pas abouti");
            }
        );
    }

    /**
     * Les lignes du classeur, en tableau.
     *
     * Réservée aux TESTS et aux petits volumes : handle() n'y passe pas, il
     * écrit en flux. Elle parcourt pourtant exactement la même requête et la
     * même fabrique de ligne — ce qu'elle rend est donc ce que le fichier
     * contient.
     *
     * @return array|null  Les lignes, ou null si rien ne doit être exporté.
     */
    public function donnees(): ?array
    {
        $query = $this->requete();

        if ($query === null) {
            return null;
        }

        $data = [];

        $query->lazy(500)->each(function (ChargementItem $row) use (&$data) {
            $data[] = $this->ligne($row);
        });

        return $data;
    }

    /**
     * La requête du classeur, ou null si rien ne doit être exporté.
     */
    private function requete(): ?Builder
    {
        // Récupérer les paramètres de la requête
        $user = User::find($this->queryChargementItem['userId'] ?? null);
        $chargement_id = $this->queryChargementItem['chargement_id'] ?? null;

        // ------------------------------------------------------------------
        //  LE PÉRIMÈTRE : UN CHARGEMENT, ET UN SEUL
        // ------------------------------------------------------------------
        //
        // ⚠️ CE FILTRE N'EST PAS CONDITIONNEL, ET C'EST LE POINT IMPORTANT.
        //
        // Avant, le filtre sur le chargement — et avec lui le cloisonnement par
        // coopérative, écrit dans le même « if » — ne s'appliquait QUE si un
        // chargement_id était présent. Une valeur absente faisait DISPARAÎTRE
        // le filtre, et le classeur partait avec la totalité des éléments de
        // chargement de la base, toutes coopératives mêlées.
        //
        // C'est le même défaut que ExportChargementDataJob a déjà connu, et que
        // ChargementExportScopeTest protège depuis : une restriction qui
        // DISPARAÎT, au lieu d'être absente, ne se remarque pas à l'usage.
        if (empty($chargement_id)) {
            Log::warning('Export des éléments de chargement abandonné : aucun chargement ciblé.', [
                'email' => $this->email,
                'user_id' => $this->queryChargementItem['userId'] ?? null,
            ]);

            return null;
        }

        // ------------------------------------------------------------------
        //  🔐 CE CHARGEMENT EST-IL DANS LE PÉRIMÈTRE DU DEMANDEUR ?
        // ------------------------------------------------------------------
        //
        // La réponse est demandée à ChargementListService, la classe qui
        // décide déjà de ce que l'écran des chargements affiche :
        //
        //   DELEGATION                              sa seule délégation
        //   CONSEIL, ADMINISTRATEUR, DEVELOPER,     le pays entier
        //      PANELYS
        //   compte rattaché à une coopérative       sa seule coopérative
        //   tout autre compte                       rien
        //
        // ⚠️ POURQUOI NE PAS RÉÉCRIRE LA RÈGLE ICI. Ce job portait sa propre
        // version : « filtrer sur la coopérative SI le compte en a une ». Un
        // compte DELEGATION n'en a pas : il n'était donc borné à RIEN, et
        // pouvait extraire le chargement de n'importe quelle région. Une
        // deuxième copie d'une règle de cloisonnement finit toujours par dire
        // autre chose que la première ; une seule source, et l'écran et le
        // fichier ne peuvent plus diverger.
        //
        // 🔐 Porte fermée si le demandeur est inconnu : sans compte, pas de
        // périmètre calculable, donc rien ne sort — et surtout pas « tout ».
        if (! $user || ! $this->dansLePerimetre($user, $chargement_id)) {
            Log::warning('Export des éléments de chargement refusé : chargement hors du périmètre du demandeur.', [
                'user_id' => $this->queryChargementItem['userId'] ?? null,
                'chargement_id' => $chargement_id,
            ]);

            return null;
        }

        // ⚠️ LE PRÉCHARGEMENT EST LA MOITIÉ DE LA CORRECTION DU DÉLAI.
        //
        // Sans lui, chaque ligne allait chercher séparément les achats du
        // scellé, l'achat, le producteur et le délégué : quatre allers-retours
        // vers la base PAR LIGNE. Ici, chaque relation est lue une fois par
        // paquet de 500 lignes.
        $query = ChargementItem::query()
            ->with([
                'user',
                'sealed.purchaseItem.purchase.farmer',
                'sealed.purchaseItem.purchase.user',
            ])
            ->where('chargement_id', '=', $chargement_id)
            // ⚠️ L'identifiant DÉPARTAGE les ex æquo. lazy() lit par paquets
            // successifs (« les 500 suivants ») : sur un tri par date seule,
            // deux sacs scannés à la même minute peuvent changer de place d'un
            // paquet à l'autre — l'un sortirait deux fois, l'autre jamais. Et
            // le mobile enregistre à la minute près : les ex æquo sont la norme.
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        // ⚠️ PLUS DE FILTRE « MAGASINIER DE MA COOPÉRATIVE » SUR LES LIGNES.
        //
        // Il servait de cloisonnement quand le chargement n'était pas vérifié.
        // Le périmètre se décide maintenant UNE FOIS, sur le chargement
        // (ci-dessus) ; une fois le chargement autorisé, c'est tout son contenu
        // qui sort. Le garder aurait aussi vidé le fichier d'un compte
        // DELEGATION rattaché par ailleurs à une coopérative.

        // ⚠️ PLUS AUCUNE BORNE TEMPORELLE. Le chargement EST le périmètre, et
        // les éléments qu'il contient partent tous. Ne pas réintroduire un
        // filtre sur created_at « pour alléger » : il produirait un fichier
        // incomplet que rien, à la lecture, ne distinguerait d'un fichier
        // complet.

        return $query;
    }

    /**
     * Le demandeur a-t-il le droit de voir ce chargement ?
     *
     * Une requête « exists » sur la liste que l'écran lui montrerait : si le
     * chargement n'y figure pas, il ne sort pas non plus dans un fichier.
     */
    private function dansLePerimetre(User $user, $chargementId): bool
    {
        return (new ChargementListService($user))->contient($chargementId);
    }

    /**
     * Une ligne du classeur.
     *
     * ⚠️ AUCUNE DONNÉE MANQUANTE NE DOIT FAIRE TOMBER LE FICHIER ENTIER.
     *
     * Le producteur et le délégué ne sont pas sur la ligne de chargement : on
     * les retrouve en remontant scellé → achat (par le CODE du scellé, pas par
     * une clé étrangère) → producteur / délégué. Chaque maillon peut manquer —
     * un scellé saisi sans achat retrouvé, un compte supprimé. data_get()
     * renvoie alors null au lieu de lever une erreur, et la cellule reste vide.
     *
     * Une cellule vide se voit et s'explique ; un fichier jamais reçu, non.
     */
    private function ligne(ChargementItem $row): array
    {
        // Le premier achat rattaché au scellé : un scellé n'est acheté qu'une
        // fois, mais la relation est déclarée « plusieurs » (hasMany sur le code).
        $achat = data_get($row, 'sealed.purchaseItem.0.purchase');

        $ligne = [
            $row->weight,
            $this->nomComplet(data_get($achat, 'farmer.lastname'), data_get($achat, 'farmer.firstname')),
            // L'espace devant le code empêche Excel de le prendre pour un
            // nombre et d'en manger les zéros de tête.
            ' ' . data_get($row, 'sealed.code'),
            $this->nomComplet(data_get($row, 'user.firstname'), data_get($row, 'user.lastname')),
            $this->nomComplet(data_get($achat, 'user.lastname'), data_get($achat, 'user.firstname')),
            $row->created_at ? date('d-m-Y', strtotime($row->created_at)) : '',
            $row->created_at ? date('H:i:s', strtotime($row->created_at)) : '',
        ];

        return array_combine(self::ENTETES, $ligne);
    }

    /** « Nom Prénom », sans espace orphelin quand l'un des deux manque. */
    private function nomComplet(?string $premier, ?string $second): string
    {
        return trim($premier . ' ' . $second);
    }
}
