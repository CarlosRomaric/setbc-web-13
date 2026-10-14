<?php

namespace App\Services\Chargement;

use App\Mail\RetraitScellesMail;
use App\Models\SealedRemoval;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;
use Throwable;

/**
 * ============================================================================
 *  RETIRER DES SCELLÉS D'UN CHARGEMENT — OU LES SUPPRIMER DE LEUR ACHAT
 * ============================================================================
 *
 * Le support demande régulièrement, fichier Excel à l'appui : « le camion est
 * parti sans ces sacs, retirez-les du chargement », ou « cet achat est faux,
 * supprimez-le pour ressaisie ». Ces corrections se faisaient à la main, en
 * base de production. Ce service en est la version outillée ; l'écran est
 * « Retrait de scellés » du portail développeur.
 *
 * ----------------------------------------------------------------------------
 *  DEUX MODES
 * ----------------------------------------------------------------------------
 *
 * MODE « chargement » — le sac existe, il n'est simplement pas parti.
 *   « Non chargé » n'est PAS un statut stocké : un scellé est chargé s'il a une
 *   ligne dans chargement_items. On supprime cette ligne, on recalcule
 *   chargements.load_quantity, et c'est tout. L'achat n'est pas touché, le
 *   scellé reste USED (il est toujours acheté).
 *
 * MODE « achat » — le sac n'aurait jamais dû être saisi.
 *   On retire la ligne de chargement s'il y en a une, la ligne de réception
 *   magasin, puis la ligne purchase_items. L'achat est recalculé (poids, hash,
 *   part espèces) ; s'il ne lui reste aucun sac, il est supprimé avec sa
 *   réception. Le scellé repasse à NO USED, sinon la ressaisie ouvrirait un
 *   litige « DOUBLON DE SCELLE » par sac.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI EST REFUSÉ, CODE PAR CODE
 * ----------------------------------------------------------------------------
 *
 * Un code refusé n'empêche pas les autres : il est listé avec son motif.
 *   - scellé inconnu, ou absent de tout chargement (mode chargement) ;
 *   - scellé d'un AUTRE chargement que celui sélectionné ;
 *   - mode achat : code porté par plusieurs achats (lequel supprimer ?), achat
 *     réglé par carte Push ou Mobile Money (l'argent n'est pas repris par cet
 *     outil), achat lié à un dépôt-vente.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ REDIS : SANS LE NETTOYAGE, LES SACS REVIENNENT
 * ----------------------------------------------------------------------------
 *
 * Le terminal du magasinier relit le zset « chrg:<référence> » AVANT la base
 * (ChargementController::refresh), et StoreChargementJob recrée les lignes par
 * updateOrCreate à la re-soumission. Supprimer seulement en base laisse donc
 * les sacs affichés sur le TPE, puis les fait revenir. D'où le ZREM, fait ici
 * après la transaction. Un achat supprimé libère aussi « achats:<id> » et
 * « hash:<hash> », sans quoi une ressaisie identique répond 429.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ SQL SERVER : 2 100 PARAMÈTRES PAR REQUÊTE
 * ----------------------------------------------------------------------------
 *
 * La production est sur SQL Server, qui refuse plus de 2 100 paramètres. Tout
 * whereIn passe donc par parLots(). Les colonnes nchar y sont complétées par
 * des espaces : chaque valeur lue est passée par t() avant comparaison.
 */
class RetraitScelles
{
    public const MODE_CHARGEMENT = SealedRemoval::MODE_CHARGEMENT;
    public const MODE_ACHAT = SealedRemoval::MODE_ACHAT;

    /** Plafond d'une opération : au-delà, c'est un chantier, pas une correction. */
    public const MAX_CODES = 2000;

    private const LOT = 500;

    // ------------------------------------------------------------------------
    //  ENTRÉES
    // ------------------------------------------------------------------------

    /**
     * Nettoie une liste de codes saisis, collés ou lus d'un fichier : espaces
     * retirés (le fichier du support en met un devant chaque code), doublons
     * écartés. Ce qui ne ressemble pas à un code est rendu à part.
     *
     * @return array{codes: string[], rejetes: string[]}
     */
    public function normaliser(array $bruts): array
    {
        $codes = [];
        $rejetes = [];

        foreach ($bruts as $brut) {
            if (is_array($brut) || is_object($brut)) {
                continue;
            }

            $code = preg_replace('/\s+/u', '', (string) $brut);
            if ($code === '' || $code === null) {
                continue;
            }

            if (! preg_match('/^[A-Za-z0-9\-]{4,30}$/', $code)) {
                $rejetes[$code] = true;
                continue;
            }

            $codes[$code] = true;
        }

        return [
            'codes' => array_map('strval', array_keys($codes)),
            'rejetes' => array_map('strval', array_keys($rejetes)),
        ];
    }

    // ------------------------------------------------------------------------
    //  ANALYSE (aucune écriture)
    // ------------------------------------------------------------------------

    /**
     * Ce que l'opération ferait, sans rien écrire. C'est ce que l'écran affiche
     * avant de demander la confirmation.
     */
    public function analyser(array $codes, string $mode, ?string $chargementId = null): array
    {
        return $this->presenter($this->construire($codes, $mode, $chargementId));
    }

    // ------------------------------------------------------------------------
    //  EXÉCUTION
    // ------------------------------------------------------------------------

    /**
     * Applique le retrait. Seuls les codes « ok » de l'analyse sont traités.
     *
     * @param int|null $attendu Nombre de codes « ok » vus à l'aperçu. S'il ne
     *                          correspond plus (un magasinier a scanné entre
     *                          temps…), rien n'est écrit : on relance l'analyse.
     */
    public function executer(array $codes, string $mode, ?string $chargementId, string $motif, User $auteur, ?int $attendu = null): array
    {
        $motif = trim($motif);
        if (mb_strlen($motif) < 10) {
            throw new InvalidArgumentException('Le motif est obligatoire (10 caractères au minimum).');
        }

        $plan = null;
        $retrait = null;

        DB::transaction(function () use ($codes, $mode, $chargementId, $motif, $auteur, $attendu, &$plan, &$retrait) {
            $plan = $this->construire($codes, $mode, $chargementId);

            $ok = count($plan['ok']);
            if ($ok === 0) {
                throw new DomainException('Aucun scellé à traiter : tous les codes sont refusés.');
            }
            if (! is_null($attendu) && $attendu !== $ok) {
                throw new DomainException(
                    "L'état a changé depuis l'aperçu ({$attendu} scellé(s) prévus, {$ok} maintenant). Relancez l'analyse."
                );
            }

            $snapshot = $this->photographier($plan);

            $this->retirerDesChargements($plan);
            if ($mode === self::MODE_ACHAT) {
                $this->supprimerDesAchats($plan);
            }

            $presentation = $this->presenter($plan);

            $retrait = SealedRemoval::create([
                'user_id' => (string) $auteur->id,
                'mode' => $mode,
                'chargement_id' => $chargementId,
                'chargement_references' => mb_substr(implode(', ', array_column($presentation['chargements'], 'reference')), 0, 500) ?: null,
                'reason' => $motif,
                'sealeds_count' => $ok,
                'weight' => $presentation['resume']['poids'],
                'purchases_deleted' => $presentation['resume']['achats_supprimes'],
                'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
        });

        $presentation = $this->presenter($plan);

        $redis = $this->nettoyerRedis($plan);
        $mail = $this->notifier($retrait, $presentation, $auteur);

        DB::table('sealed_removals')->where('id', (string) $retrait->id)->update([
            'redis_cleaned' => $redis['ok'],
            'mail_sent' => $mail['ok'],
        ]);

        Log::info('Retrait de scellés (portail développeur)', [
            'retrait_id' => (string) $retrait->id,
            'mode' => $mode,
            'user_id' => (string) $auteur->id,
            'scelles' => count($plan['ok']),
            'chargements' => array_column($presentation['chargements'], 'reference'),
            'achats_supprimes' => $presentation['resume']['achats_supprimes'],
            'motif' => $motif,
        ]);

        return [
            'retrait_id' => (string) $retrait->id,
            'analyse' => $presentation,
            'redis' => $redis,
            'mail' => $mail,
        ];
    }

    /** Les destinataires de l'e-mail de confirmation : la liste Push de config/emails.php. */
    public function destinataires(?User $auteur = null): array
    {
        $liste = config('emails.' . (app()->environment('production') ? 'production' : 'local'), []);

        if ($auteur && filter_var((string) $auteur->email, FILTER_VALIDATE_EMAIL)) {
            $liste[] = (string) $auteur->email;
        }

        return array_values(array_unique(array_filter(array_map('trim', $liste))));
    }

    // ------------------------------------------------------------------------
    //  CONSTRUCTION DU PLAN
    // ------------------------------------------------------------------------

    private function construire(array $codesBruts, string $mode, ?string $chargementId): array
    {
        if (! in_array($mode, [self::MODE_CHARGEMENT, self::MODE_ACHAT], true)) {
            throw new InvalidArgumentException('Mode inconnu.');
        }

        $codes = $this->normaliser($codesBruts)['codes'];
        if (empty($codes)) {
            throw new InvalidArgumentException('Aucun code de scellé fourni.');
        }
        if (count($codes) > self::MAX_CODES) {
            throw new InvalidArgumentException('Trop de scellés en une fois (' . self::MAX_CODES . ' au maximum).');
        }

        $cible = null;
        if ($chargementId) {
            $cible = DB::table('chargements')->where('id', $chargementId)->first(['id', 'reference', 'status']);
            if (! $cible) {
                throw new InvalidArgumentException('Chargement introuvable.');
            }
        }

        // Scellés, lignes de chargement et lignes d'achat des codes demandés.
        $scelles = $this->parLots($codes, function (array $lot) {
            return DB::table('sealeds')->whereIn('code', $lot)->get(['id', 'code', 'statut']);
        });
        $codeDuScelle = [];
        foreach ($scelles as $scelle) {
            $codeDuScelle[$this->t($scelle->id)] = $this->t($scelle->code);
        }

        $lignesChargement = $this->parLots(array_keys($codeDuScelle), function (array $lot) {
            return DB::table('chargement_items as ci')
                ->join('chargements as c', 'c.id', '=', 'ci.chargement_id')
                ->whereIn('ci.sealed_id', $lot)
                ->get(['ci.id', 'ci.sealed_id', 'ci.weight', 'ci.chargement_id', 'c.reference', 'c.status']);
        });
        $chargeParCode = [];
        foreach ($lignesChargement as $ligne) {
            $chargeParCode[$codeDuScelle[$this->t($ligne->sealed_id)]][] = $ligne;
        }

        $lignesAchat = $this->parLots($codes, function (array $lot) {
            return DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->whereIn('pi.code', $lot)
                ->get([
                    'pi.id', 'pi.code', 'pi.weight', 'pi.amount', 'pi.purchase_id',
                    'p.reference', 'p.amount_push', 'p.deposit_amount', 'p.gateway',
                ]);
        });
        $achatParCode = [];
        foreach ($lignesAchat as $ligne) {
            $achatParCode[$this->t($ligne->code)][] = $ligne;
        }

        $depotVentes = [];
        if ($mode === self::MODE_ACHAT) {
            $idsAchats = array_values(array_unique(array_map(function ($l) {
                return $this->t($l->purchase_id);
            }, $lignesAchat->all())));

            $depotVentes = $this->parLots($idsAchats, function (array $lot) {
                return DB::table('depotventes')->whereIn('purchase_id', $lot)->get(['purchase_id']);
            })->map(function ($d) {
                return $this->t($d->purchase_id);
            })->flip()->all();
        }

        $connus = array_flip(array_values($codeDuScelle));
        $lignes = [];
        $ok = [];

        foreach ($codes as $code) {
            $charges = $chargeParCode[$code] ?? [];
            $achats = $achatParCode[$code] ?? [];

            $ligne = [
                'code' => $code,
                'etat' => 'ok',
                'motif' => null,
                'charge' => ! empty($charges),
                'chargement' => $charges ? $this->t($charges[0]->reference) : null,
                'chargement_statut' => $charges ? $this->t($charges[0]->status) : null,
                'achat' => $achats ? implode(', ', array_unique(array_map(function ($a) {
                    return $this->t($a->reference);
                }, $achats))) : null,
                'poids' => $charges
                    ? (float) array_sum(array_map(function ($c) { return (float) $c->weight; }, $charges))
                    : ($achats ? (float) $achats[0]->weight : 0.0),
            ];

            $motif = $this->motifDeRefus($code, $mode, $cible, $charges, $achats, isset($connus[$code]), $depotVentes);

            if ($motif !== null) {
                $ligne['etat'] = 'bloque';
                $ligne['motif'] = $motif;
            } else {
                $ok[$code] = ['charges' => $charges, 'achat' => $mode === self::MODE_ACHAT ? $achats[0] : null];
            }

            $lignes[] = $ligne;
        }

        return [
            'mode' => $mode,
            'cible' => $cible,
            'codes' => $codes,
            'lignes' => $lignes,
            'ok' => $ok,
            'chargements' => $this->bilanDesChargements($ok),
            'achats' => $mode === self::MODE_ACHAT ? $this->bilanDesAchats($ok) : [],
        ];
    }

    private function motifDeRefus(string $code, string $mode, $cible, array $charges, array $achats, bool $connu, array $depotVentes): ?string
    {
        if (! $connu && empty($achats)) {
            return 'Scellé introuvable.';
        }

        if (count($charges) > 1) {
            return 'Scellé chargé ' . count($charges) . ' fois : à traiter avec l\'outil « Doublons de chargement ».';
        }

        if ($cible) {
            if (empty($charges)) {
                return 'Ce scellé n\'est pas dans le chargement sélectionné.';
            }
            if ($this->t($charges[0]->chargement_id) !== $this->t($cible->id)) {
                return 'Ce scellé est dans un autre chargement (' . $this->t($charges[0]->reference) . ').';
            }
        }

        if ($mode === self::MODE_CHARGEMENT) {
            return empty($charges) ? 'Ce scellé n\'est dans aucun chargement.' : null;
        }

        // Mode achat.
        if (empty($achats)) {
            return 'Aucun achat ne porte ce scellé : utilisez le mode « Retirer du chargement ».';
        }
        if (count($achats) > 1) {
            return 'Scellé présent dans ' . count($achats) . ' achats (' . implode(', ', array_map(function ($a) {
                return $this->t($a->reference);
            }, $achats)) . ') : à traiter à la main.';
        }

        $achat = $achats[0];
        if ((float) $achat->amount_push > 0 || (float) $achat->deposit_amount > 0 || $this->t($achat->gateway) !== '') {
            return 'Achat ' . $this->t($achat->reference) . ' réglé par carte Push ou Mobile Money : l\'argent ne serait pas repris.';
        }
        if (isset($depotVentes[$this->t($achat->purchase_id)])) {
            return 'Achat ' . $this->t($achat->reference) . ' lié à un dépôt-vente.';
        }

        return null;
    }

    /** Avant / après de chaque chargement touché. */
    private function bilanDesChargements(array $ok): array
    {
        $retires = [];
        foreach ($ok as $code => $element) {
            foreach ($element['charges'] as $ligne) {
                $id = $this->t($ligne->chargement_id);
                $retires[$id]['sacs'] = ($retires[$id]['sacs'] ?? 0) + 1;
                $retires[$id]['poids'] = ($retires[$id]['poids'] ?? 0) + (float) $ligne->weight;
                $retires[$id]['codes'][] = (string) $code;
                $retires[$id]['lignes'][] = $this->t($ligne->id);
            }
        }

        $bilan = [];
        foreach ($retires as $id => $retire) {
            $chargement = DB::table('chargements as c')
                ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
                ->leftJoin('agribusinesses as a', 'a.id', '=', 'u.agribusiness_id')
                ->where('c.id', $id)
                ->first(['c.id', 'c.reference', 'c.status', 'c.quantity', 'c.load_quantity', 'a.name as coop', 'a.reference as coop_code']);

            $sacs = (int) DB::table('chargement_items')->where('chargement_id', $id)->count();
            $poids = (float) DB::table('chargement_items')->where('chargement_id', $id)->sum('weight');

            $bilan[$id] = [
                'id' => $id,
                'reference' => $this->t($chargement->reference),
                'statut' => $this->t($chargement->status),
                'coop' => trim($this->t($chargement->coop_code) . ' ' . $this->t($chargement->coop)),
                'sacs_avant' => $sacs,
                'poids_avant' => round($poids, 2),
                'sacs_retires' => $retire['sacs'],
                'poids_retire' => round($retire['poids'], 2),
                'sacs_apres' => $sacs - $retire['sacs'],
                'poids_apres' => round($poids - $retire['poids'], 2),
                'codes' => $retire['codes'],
                'lignes' => $retire['lignes'],
            ];
        }

        return $bilan;
    }

    /** Avant / après de chaque achat touché (mode achat). */
    private function bilanDesAchats(array $ok): array
    {
        $retires = [];
        foreach ($ok as $code => $element) {
            $item = $element['achat'];
            $id = $this->t($item->purchase_id);
            $retires[$id]['reference'] = $this->t($item->reference);
            $retires[$id]['sacs'] = ($retires[$id]['sacs'] ?? 0) + 1;
            $retires[$id]['poids'] = ($retires[$id]['poids'] ?? 0) + (float) $item->weight;
            $retires[$id]['montant'] = ($retires[$id]['montant'] ?? 0) + (float) $item->amount;
            $retires[$id]['items'][] = $this->t($item->id);
            $retires[$id]['codes'][] = (string) $code;
        }

        $bilan = [];
        foreach ($retires as $id => $retire) {
            $sacs = (int) DB::table('purchase_items')->where('purchase_id', $id)->count();
            $poids = (float) DB::table('purchase_items')->where('purchase_id', $id)->sum('weight');

            $bilan[$id] = [
                'id' => $id,
                'reference' => $retire['reference'],
                'sacs_avant' => $sacs,
                'poids_avant' => round($poids, 2),
                'sacs_retires' => $retire['sacs'],
                'poids_retire' => round($retire['poids'], 2),
                'montant_retire' => round($retire['montant'], 2),
                'sacs_apres' => $sacs - $retire['sacs'],
                'poids_apres' => round($poids - $retire['poids'], 2),
                'supprime' => $sacs - $retire['sacs'] <= 0,
                'hash' => $this->t(DB::table('purchases')->where('id', $id)->value('hash')),
                'items' => $retire['items'],
                'codes' => $retire['codes'],
            ];
        }

        return $bilan;
    }

    /** Le plan tel qu'il sort du service : sans les lignes brutes de la base. */
    private function presenter(array $plan): array
    {
        $nettoyer = function (array $bilan, array $cles) {
            return array_values(array_map(function ($b) use ($cles) {
                return array_diff_key($b, array_flip($cles));
            }, $bilan));
        };

        $chargements = $nettoyer($plan['chargements'], ['codes', 'lignes']);
        $achats = $nettoyer($plan['achats'], ['items', 'codes', 'hash']);

        $avertissements = [];
        foreach ($chargements as $chargement) {
            if ($chargement['statut'] === 'Terminé') {
                $avertissements[] = "Le chargement {$chargement['reference']} est « Terminé » : il est déjà exposé à SYDORE. "
                    . 'Si un connaissement a été établi, il devra être repris côté Conseil.';
            }
        }
        $supprimes = array_values(array_filter($achats, function ($a) { return $a['supprime']; }));
        if ($supprimes) {
            $avertissements[] = count($supprimes) . ' achat(s) seront supprimés entièrement, avec leur réception magasin : '
                . implode(', ', array_column($supprimes, 'reference')) . '.';
        }

        $ok = array_values(array_filter($plan['lignes'], function ($l) { return $l['etat'] === 'ok'; }));

        return [
            'mode' => $plan['mode'],
            'chargement_cible' => $plan['cible'] ? $this->t($plan['cible']->reference) : null,
            'lignes' => $plan['lignes'],
            'chargements' => $chargements,
            'achats' => $achats,
            'avertissements' => $avertissements,
            'resume' => [
                'demandes' => count($plan['codes']),
                'ok' => count($ok),
                'bloques' => count($plan['lignes']) - count($ok),
                'poids' => round(array_sum(array_column($ok, 'poids')), 2),
                'lignes_chargement' => array_sum(array_column($chargements, 'sacs_retires')),
                'achats_touches' => count($achats),
                'achats_supprimes' => count($supprimes),
            ],
        ];
    }

    // ------------------------------------------------------------------------
    //  ÉCRITURES
    // ------------------------------------------------------------------------

    /** Copie des lignes telles qu'elles sont avant l'opération. */
    private function photographier(array $plan): array
    {
        $idsLignes = [];
        foreach ($plan['chargements'] as $chargement) {
            $idsLignes = array_merge($idsLignes, $chargement['lignes']);
        }

        $snapshot = [
            'mode' => $plan['mode'],
            'codes_traites' => array_map('strval', array_keys($plan['ok'])),
            'codes_refuses' => array_values(array_filter($plan['lignes'], function ($l) { return $l['etat'] !== 'ok'; })),
            'chargements' => DB::table('chargements')->whereIn('id', array_keys($plan['chargements']) ?: ['-'])->get()->all(),
            'chargement_items' => $this->parLots($idsLignes, function (array $lot) {
                return DB::table('chargement_items')->whereIn('id', $lot)->get();
            })->all(),
        ];

        if ($plan['mode'] === self::MODE_ACHAT) {
            $idsAchats = array_keys($plan['achats']);
            $idsItems = [];
            foreach ($plan['achats'] as $achat) {
                $idsItems = array_merge($idsItems, $achat['items']);
            }

            $lire = function (string $table, string $colonne, array $ids) {
                return $this->parLots($ids, function (array $lot) use ($table, $colonne) {
                    return DB::table($table)->whereIn($colonne, $lot)->get();
                })->all();
            };

            $snapshot['purchases'] = $lire('purchases', 'id', $idsAchats);
            $snapshot['purchase_items'] = $lire('purchase_items', 'id', $idsItems);
            $snapshot['verified_purchase_items'] = $lire('verified_purchase_items', 'purchase_item_id', $idsItems);
            $snapshot['verified_purchases'] = $lire('verified_purchases', 'purchase_id', $idsAchats);
            $snapshot['sealeds'] = $lire('sealeds', 'code', array_map('strval', array_keys($plan['ok'])));
        }

        return $snapshot;
    }

    private function retirerDesChargements(array $plan): void
    {
        foreach ($plan['chargements'] as $id => $chargement) {
            $supprimees = 0;
            foreach (array_chunk($chargement['lignes'], self::LOT) as $lot) {
                $supprimees += DB::table('chargement_items')->where('chargement_id', $id)->whereIn('id', $lot)->delete();
            }

            if ($supprimees !== count($chargement['lignes'])) {
                throw new DomainException("Chargement {$chargement['reference']} : {$supprimees} ligne(s) supprimée(s) pour "
                    . count($chargement['lignes']) . ' attendue(s). Rien n\'a été modifié.');
            }

            // load_quantity n'est tenue à jour que par le mobile : on la recale
            // sur la seule source fiable, la somme des lignes.
            DB::table('chargements')->where('id', $id)->update([
                'load_quantity' => (float) DB::table('chargement_items')->where('chargement_id', $id)->sum('weight'),
                'updated_at' => $this->maintenant(),
            ]);
        }
    }

    private function supprimerDesAchats(array $plan): void
    {
        foreach ($plan['achats'] as $id => $achat) {
            foreach (array_chunk($achat['items'], self::LOT) as $lot) {
                DB::table('verified_purchase_items')->whereIn('purchase_item_id', $lot)->delete();
                DB::table('purchase_items')->where('purchase_id', $id)->whereIn('id', $lot)->delete();
            }

            $restants = DB::table('purchase_items')->where('purchase_id', $id)->get(['code', 'weight', 'amount']);

            if ($restants->isEmpty()) {
                // La clé étrangère verified_purchases.purchase_id est en NO ACTION :
                // la réception doit partir avant l'achat.
                $receptions = DB::table('verified_purchases')->where('purchase_id', $id)->pluck('id')->map(function ($v) {
                    return $this->t($v);
                })->all();
                if ($receptions) {
                    DB::table('verified_purchase_items')->whereIn('verified_purchase_id', $receptions)->delete();
                    DB::table('verified_purchases')->where('purchase_id', $id)->delete();
                }
                DB::table('purchase_sms')->where('purchase_id', $id)->delete();
                DB::table('purchases')->where('id', $id)->delete();

                continue;
            }

            // Achat conservé : poids, hash et montants suivent les sacs restants.
            // Les montants baissent de la valeur des sacs retirés (et non
            // « = somme des sacs ») : un achat ancien peut porter des montants
            // de ligne à zéro.
            $actuel = DB::table('purchases')->where('id', $id)->first(['farmer_id', 'user_id', 'cash_amount', 'total_amount_purchase']);
            $maj = [
                'total_weight' => round((float) $restants->sum('weight'), 2),
                'hash' => $this->hash($actuel, $restants),
                'cash_amount' => max(0, (float) $actuel->cash_amount - $achat['montant_retire']),
                'updated_at' => $this->maintenant(),
            ];
            if (! is_null($actuel->total_amount_purchase)) {
                $maj['total_amount_purchase'] = max(0, (float) $actuel->total_amount_purchase - $achat['montant_retire']);
            }
            DB::table('purchases')->where('id', $id)->update($maj);
        }

        // Scellé de nouveau disponible — sauf s'il figure encore dans un achat.
        $codes = array_map('strval', array_keys($plan['ok']));
        $encoreAchetes = $this->parLots($codes, function (array $lot) {
            return DB::table('purchase_items')->whereIn('code', $lot)->get(['code']);
        })->map(function ($l) {
            return $this->t($l->code);
        })->flip()->all();

        $aLiberer = array_values(array_filter($codes, function ($code) use ($encoreAchetes) {
            return ! isset($encoreAchetes[$code]);
        }));
        foreach (array_chunk($aLiberer, self::LOT) as $lot) {
            DB::table('sealeds')->whereIn('code', $lot)->where('statut', 'USED')->update([
                'statut' => 'NO USED',
                'updated_at' => $this->maintenant(),
            ]);
        }
    }

    /**
     * Le hash d'un achat — même calcul que PurchaseItemObserver et que le
     * middleware PreventSameRequestSync (CRC-32 standard, donc crc32() de PHP).
     */
    private function hash($achat, Collection $items): string
    {
        $json = json_encode([
            'w' => $items->map(function ($item) {
                return ['c' => $item->code, 'w' => (int) $item->weight];
            })->values()->all(),
            'farmer_id' => $achat->farmer_id,
            'user_id' => $achat->user_id,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return sprintf('%08x', crc32($json) & 0xFFFFFFFF);
    }

    // ------------------------------------------------------------------------
    //  APRÈS LA TRANSACTION
    // ------------------------------------------------------------------------

    private function nettoyerRedis(array $plan): array
    {
        try {
            $retires = 0;
            foreach ($plan['chargements'] as $chargement) {
                foreach (array_chunk($chargement['codes'], self::LOT) as $lot) {
                    $retires += (int) Redis::zrem('chrg:' . $chargement['reference'], ...$lot);
                }
            }

            foreach ($plan['achats'] as $id => $achat) {
                if ($achat['supprime']) {
                    Redis::del('achats:' . $id);
                    if ($achat['hash'] !== '') {
                        Redis::del('hash:' . $achat['hash']);
                    }
                }
            }

            return ['ok' => true, 'retires' => $retires, 'message' => null];
        } catch (Throwable $e) {
            Log::error('Retrait de scellés : nettoyage Redis en échec', ['erreur' => $e->getMessage()]);

            return ['ok' => false, 'retires' => 0, 'message' => $e->getMessage()];
        }
    }

    private function notifier(SealedRemoval $retrait, array $presentation, User $auteur): array
    {
        $destinataires = $this->destinataires($auteur);

        if (empty($destinataires)) {
            return ['ok' => false, 'destinataires' => [], 'message' => 'Aucun destinataire configuré (config/emails.php).'];
        }

        try {
            Mail::to($destinataires)->send(new RetraitScellesMail($retrait, $presentation, $auteur));

            return ['ok' => true, 'destinataires' => $destinataires, 'message' => null];
        } catch (Throwable $e) {
            Log::error('Retrait de scellés : e-mail de confirmation en échec', ['erreur' => $e->getMessage()]);

            return ['ok' => false, 'destinataires' => $destinataires, 'message' => $e->getMessage()];
        }
    }

    // ------------------------------------------------------------------------
    //  OUTILS
    // ------------------------------------------------------------------------

    /** Exécute une lecture par paquets (limite de paramètres de SQL Server). */
    private function parLots(array $valeurs, callable $lecture): Collection
    {
        $resultat = collect();
        foreach (array_chunk(array_values($valeurs), self::LOT) as $lot) {
            $resultat = $resultat->concat($lecture($lot));
        }

        return $resultat;
    }

    /** Valeur de base en chaîne, sans le remplissage des colonnes nchar. */
    private function t($valeur): string
    {
        return trim((string) $valeur);
    }

    /**
     * Même format que App\Models\Model : sur SQL Server, « Y-m-d » passé à une
     * colonne datetime est lu selon la langue de la connexion (jour et mois
     * inversés en français).
     */
    private function maintenant(): string
    {
        return config('database.default') == 'mysql'
            ? now()->format('Y-m-d H:i:s')
            : now()->format('Ymd H:i');
    }
}
