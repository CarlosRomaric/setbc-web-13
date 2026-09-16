<?php

namespace App\Console\Commands;

use App\Services\Ccc\AgrementMiroir;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  N'OUVRIR LA CAMPAGNE QU'AUX COOPÉRATIVES AGRÉÉES PAR LE CONSEIL
 * ============================================================================
 *
 * Une coopérative dont `status` vaut 0 est refusée à la connexion : sur le site
 * par DisabledAgribusinessRule, sur l'application mobile par le contrôle ajouté
 * dans API\Auth\LoginController. Fermer la coopérative suffit donc à fermer
 * l'accès à tous ses utilisateurs.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ON NE TOUCHE JAMAIS À users.is_active
 * ----------------------------------------------------------------------------
 *
 * La tentation serait de propager la fermeture vers les utilisateurs. Ce serait
 * une perte d'information IRRÉVERSIBLE : on ne saurait plus distinguer celui
 * qu'on vient de fermer avec sa coopérative de celui qu'un administrateur avait
 * désactivé exprès, des mois plus tôt. À la réactivation, on rouvrirait l'accès
 * au second — c'est-à-dire à quelqu'un qu'on avait délibérément écarté.
 *
 * En ne jouant que sur le statut de la coopérative, l'opération est symétrique :
 * les deux règles de refus restent indépendantes, chacune garde sa mémoire.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE COMMANDE EST FAITE POUR ÊTRE REJOUÉE
 * ----------------------------------------------------------------------------
 *
 * Le Conseil n'accorde pas ses agréments d'un bloc : il instruit au fil des
 * semaines. Au 31/08/2026, 143 agréments accordés sur 1 971 demandes déposées.
 * Une exécution unique fermerait donc la plateforme à des coopératives qui
 * seront agréées le lendemain.
 *
 * L'import CCC ne les rattrapera PAS : voyant que la coopérative existe déjà,
 * il classe sa ligne en `deja_cooperative`, un refus définitif, et n'a de toute
 * façon aucune notion du statut. La réactivation n'appartient qu'à cette
 * commande, et elle doit tourner aussi souvent que le miroir est rafraîchi.
 */
class AlignerCooperativesSurAgrements extends Command
{
    protected $signature = 'cooperatives:aligner-sur-agrements
                            {--campagne= : campagne CCC (defaut : config ccc.campagne)}
                            {--instantane= : fichier CSV ou ecrire le statut AVANT modification}
                            {--jamais-reactiver= : fichier de references a ne jamais rouvrir, une par ligne}
                            {--ne-jamais-fermer= : fichier de references a ne jamais fermer, EN PLUS de config ccc.alignement.ne_jamais_fermer}
                            {--appliquer : ECRIRE REELLEMENT (sans ce drapeau, simulation)}';

    protected $description = "Ferme les cooperatives non agreees et rouvre celles que le Conseil a agreees";

    public function handle()
    {
        $campagne = (int) ($this->option('campagne') ?: config('ccc.campagne'));

        if ($campagne <= 0) {
            $this->error('Aucune campagne : renseignez CCC_CAMPAGNE ou passez --campagne=2026.');
            $this->line("Se tromper de campagne ici, c'est fermer la plateforme aux mauvaises cooperatives.");

            return Command::FAILURE;
        }

        $agrees = $this->referencesAgreees($campagne);

        if (empty($agrees)) {
            // Un miroir vide n'est pas « aucune cooperative agreee » : c'est un
            // import qui n'a pas tourne. Fermer les 2 700 cooperatives sur cette
            // base serait une panne, pas une decision.
            $this->error("Aucun agrement accorde trouve pour la campagne {$campagne}.");
            $this->line('Le miroir ccc_agrement_states est-il alimente ? Rien ne sera modifie.');

            return Command::FAILURE;
        }

        $jamaisRouvrir = $this->listeDeReferences('jamais-reactiver');
        $neJamaisFermer = $this->referencesProtegees();
        $cooperatives = DB::table('agribusinesses')->select('id', 'reference', 'sigle', 'status')->get();

        $aFermer = [];
        $aRouvrir = [];
        $epargnees = 0;

        foreach ($cooperatives as $c) {
            $ref = strtoupper(trim((string) $c->reference));
            $estAgree = isset($agrees[$ref]);

            if ($estAgree && ! isset($jamaisRouvrir[$ref])) {
                if ((int) $c->status !== 1) {
                    $aRouvrir[] = $c;
                }
            } elseif ((int) $c->status !== 0) {
                // Une entite protegee reste ouverte meme sans agrement : c'est la
                // decision d'un agent SETBC, et elle prime sur le silence de
                // SYDORE. Le cas type est celui des traitants « A… », qui
                // achetent reellement mais dont l'agrement ne transite pas par
                // agrement_op ; s'y ajoutent les agrements accordes mais pas
                // encore saisis, et les derogations. Les fermer serait un
                // dommage collateral, pas une decision.
                //
                // La protection ne joue QUE dans ce sens : elle empeche la
                // fermeture, elle n'ouvre rien. Une cooperative listee mais
                // deja fermee reste fermee — on est ici dans la branche
                // « status !== 0 », donc elle est ouverte.
                if (isset($neJamaisFermer[$ref])) {
                    $epargnees++;

                    continue;
                }

                $aFermer[] = $c;
            }
        }

        $absentes = array_keys(array_diff_key(
            $agrees,
            array_flip($cooperatives->map(function ($c) {
                return strtoupper(trim((string) $c->reference));
            })->all())
        ));

        $this->line('');
        $this->info("Campagne {$campagne}");
        $this->line('  Cooperatives en base        : ' . $cooperatives->count());
        $this->line('  Agreees par le Conseil      : ' . count($agrees));
        $this->line('  A FERMER                    : ' . count($aFermer));
        $this->line('  A ROUVRIR                   : ' . count($aRouvrir));
        $this->line('  Agreees ABSENTES de SETBC   : ' . count($absentes));

        if (! empty($jamaisRouvrir)) {
            $this->line('  Exclues de toute reouverture : ' . count($jamaisRouvrir));
        }

        if (! empty($neJamaisFermer)) {
            $this->line('  Protegees de la fermeture    : ' . count($neJamaisFermer)
                . ' (dont ' . $epargnees . ' epargnees a ce passage)');
        }

        // Une reference protegee qui ne correspond a aucune cooperative est
        // presque toujours une faute de frappe — et une faute de frappe dans
        // cette liste ne protege rien du tout. Comme la coopérative visee se
        // fera fermer au prochain passage sans que personne ne comprenne
        // pourquoi, on le dit tout de suite.
        $protegeesInconnues = array_keys(array_diff_key(
            $neJamaisFermer,
            array_flip($cooperatives->map(function ($c) {
                return strtoupper(trim((string) $c->reference));
            })->all())
        ));

        if (! empty($protegeesInconnues)) {
            $this->warn('  Protegees INTROUVABLES en base (faute de frappe ?) : '
                . implode(', ', array_slice($protegeesInconnues, 0, 20)));
        }

        if (! empty($absentes)) {
            $this->line('');
            $this->warn('Agrees introuvables en base (aucune action possible) :');

            foreach (array_slice($absentes, 0, 20) as $ref) {
                $this->line('  . ' . $ref);
            }

            if (count($absentes) > 20) {
                $this->line('  . ... et ' . (count($absentes) - 20) . ' autres');
            }
        }

        if (! $this->option('appliquer')) {
            $this->line('');
            $this->warn('SIMULATION — rien n a ete modifie. Ajouter --appliquer pour ecrire.');

            return Command::SUCCESS;
        }

        // L'instantane precede TOUTE ecriture : c'est lui qui rend l'operation
        // annulable sans restauration de base.
        if ($chemin = $this->option('instantane')) {
            $this->ecrireInstantane($chemin, $cooperatives);
            $this->info('Instantane du statut avant modification : ' . $chemin);
        } else {
            $this->warn('Aucun --instantane : cette execution ne sera pas annulable ligne a ligne.');
        }

        // La confirmation ne vaut que devant un humain. Sous cron, confirm()
        // renvoie sa valeur par defaut — false — et la commande s'annulerait a
        // chaque passage, silencieusement : elle rapporterait « Annule » dans
        // une sortie que personne ne lit, et aucune cooperative agreee ne
        // s'ouvrirait jamais. On ne demande donc qu'en mode interactif.
        //
        // Le garde-fou du miroir vide, lui, reste actif dans les deux modes :
        // c'est celui qui protege d'une fermeture massive sur une panne
        // d'import, et il n'a pas besoin d'un humain pour avoir raison.
        if ($this->input->isInteractive()) {
            if (! $this->confirm(
                'Fermer ' . count($aFermer) . ' cooperatives et en rouvrir ' . count($aRouvrir) . ' ?',
                false
            )) {
                $this->warn('Annule.');

                return Command::SUCCESS;
            }
        }

        DB::transaction(function () use ($aFermer, $aRouvrir) {
            foreach (array_chunk(array_column($aFermer, 'id'), 500) as $lot) {
                DB::table('agribusinesses')->whereIn('id', $lot)->update(['status' => 0]);
            }

            foreach (array_chunk(array_column($aRouvrir, 'id'), 500) as $lot) {
                DB::table('agribusinesses')->whereIn('id', $lot)->update(['status' => 1]);
            }
        });

        $restantes = DB::table('agribusinesses')->where('status', 1)->count();

        // Une commande qui ouvre et ferme des cooperatives toute seule doit
        // laisser une trace : sans elle, personne ne saura POURQUOI une
        // cooperative a change d'etat, ni quand. On ne journalise que les
        // passages qui ont AGI — les heures ou rien ne bouge noieraient
        // l'information utile, et elles sont la majorite.
        if (! empty($aFermer) || ! empty($aRouvrir)) {
            Log::info('cooperatives:aligner-sur-agrements', [
                'campagne' => $campagne,
                'epargnees' => $epargnees,
                'fermees' => count($aFermer),
                'rouvertes' => count($aRouvrir),
                'references_fermees' => array_slice(array_column($aFermer, 'reference'), 0, 50),
                'references_rouvertes' => array_column($aRouvrir, 'reference'),
                'actives_apres' => $restantes,
            ]);
        }

        $this->line('');
        $this->info('Fermees : ' . count($aFermer) . ' | Rouvertes : ' . count($aRouvrir));
        $this->info('Cooperatives actives apres operation : ' . $restantes);

        return Command::SUCCESS;
    }

    /**
     * Les references agreees, lues dans le MIROIR et non dans SYDORE.
     *
     * Le miroir est rafraichi par ccc:import-agrements ; s'en servir evite un
     * aller-retour par le serveur lie, lent, et garantit que cette commande voit
     * exactement ce que l'import a vu.
     *
     * ⚠️ Le critere est « date_agrement renseignee », et NON le predicat
     * estUnAgrementAccorde() qu'emploie l'import. Ce dernier ajoute un plancher
     * de date destine a reperer les agrements NOUVELLEMENT accordes ; ici la
     * question est differente : « cette cooperative est-elle agreee ? ». Un
     * agrement accorde avant le plancher reste un agrement.
     *
     * @return array<string,true> references en majuscules, indexees pour un test en O(1)
     */
    private function referencesAgreees(int $campagne): array
    {
        // Le critere vit dans AgrementMiroir, et non ici : la regle de connexion
        // au site (DisabledAgribusinessRule) et le choix de la campagne affichee
        // (Year::enCours()) posent desormais la MEME question. Trois copies d'un
        // critere subtil finissent toujours par diverger, et celle qu'on oublie
        // de mettre a jour ouvre ou ferme l'acces a tort.
        return app(AgrementMiroir::class)->references($campagne);
    }

    /**
     * Les references que la commande ne fermera JAMAIS, quoi qu'en dise SYDORE.
     *
     * L'exception vit dans la CONFIGURATION (ccc.alignement.ne_jamais_fermer),
     * et non dans un fichier passe en option, pour une raison operationnelle :
     * la commande tourne sous cron, et le cron de Kernel.php ne passe aucune
     * option. Une liste qui n'existerait que dans --ne-jamais-fermer serait donc
     * inerte exactement la ou elle compte — a 20 minutes apres chaque heure,
     * quand la commande ferme reellement des cooperatives.
     *
     * Dans la configuration, elle est versionnee, relue en revue, et deployee
     * avec le code. Le fichier --ne-jamais-fermer reste accepte et s'AJOUTE a
     * la configuration : il depanne une exploitation qui doit proteger une
     * cooperative sans attendre un deploiement.
     *
     * ⚠️ Ne pas oublier « php artisan config:cache » apres modification : en
     * production la configuration est mise en cache, et l'ancienne liste
     * resterait en vigueur.
     *
     * @return array<string,true> references en majuscules, indexees pour un test en O(1)
     */
    private function referencesProtegees(): array
    {
        $out = [];

        foreach ((array) config('ccc.alignement.ne_jamais_fermer', []) as $ref) {
            $cle = strtoupper(trim((string) $ref));

            if ($cle !== '') {
                $out[$cle] = true;
            }
        }

        return $out + $this->listeDeReferences('ne-jamais-fermer');
    }

    /**
     * Une liste de references lue depuis un fichier, une par ligne.
     *
     * Deux listes symetriques encadrent la regle automatique, parce qu'aucune
     * regle ne couvre tous les cas :
     *
     *   --jamais-reactiver : ne JAMAIS rouvrir. Une cooperative fermee pour un
     *     motif etranger a l'agrement — fraude, litige, decision de justice —
     *     que la prochaine execution rouvrirait sinon, au seul motif que le
     *     Conseil l'a agreee.
     *
     *   --ne-jamais-fermer : ne JAMAIS fermer. Complement d'urgence a
     *     ccc.alignement.ne_jamais_fermer, qui est la source normale — voir
     *     referencesProtegees().
     *
     * Les lignes vides et celles commencant par # sont ignorees.
     *
     * @return array<string,true>
     */
    private function listeDeReferences(string $option): array
    {
        $chemin = $this->option($option);

        if (! $chemin || ! is_readable($chemin)) {
            return [];
        }

        $out = [];

        foreach (file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $ligne) {
            $cle = strtoupper(trim($ligne));

            if ($cle !== '' && strpos($cle, '#') !== 0) {
                $out[$cle] = true;
            }
        }

        return $out;
    }

    /** Statut de chaque cooperative avant modification, pour pouvoir revenir en arriere. */
    private function ecrireInstantane(string $chemin, $cooperatives): void
    {
        $fh = fopen($chemin, 'w');
        fputcsv($fh, ['reference', 'sigle', 'status_avant', 'id']);

        foreach ($cooperatives as $c) {
            fputcsv($fh, [$c->reference, $c->sigle, $c->status, $c->id]);
        }

        fclose($fh);
    }
}
