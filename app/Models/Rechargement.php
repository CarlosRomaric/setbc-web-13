<?php

namespace App\Models;


class Rechargement extends Model
{

    /**
     * ⚠️ LES DEUX DATES DU PARENT SONT REPRISES ICI, ET IL LE FAUT.
     * Déclarer $casts dans un modèle enfant REMPLACE celui du parent, il ne le
     * complète pas. Les omettre ferait silencieusement perdre le transtypage de
     * created_at et updated_at pour les seuls rechargements.
     *
     * « push_transmitted » est transtypé parce que le moteur décide de ce qu'il
     * rend : un entier sous MySQL, une chaîne sous SQL Server pour une colonne
     * « bit ». Or c'est ce champ qui décide de l'affichage d'un bouton qui
     * approvisionne une coopérative — il ne peut pas dépendre du moteur.
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'push_transmitted' => 'boolean',
        'push_last_attempt_at' => 'datetime',
    ];

	public function user()
    {
    	return $this->belongsTo(User::class);
    }

    /**
     * ========================================================================
     *  CETTE DEMANDE PEUT-ELLE ÊTRE RELANCÉE ?
     * ========================================================================
     *
     * Deux conditions, et la PREMIÈRE est une sécurité, pas une formalité.
     *
     * 1. L'ISSUE DE L'ENVOI A ÉTÉ OBSERVÉE — « push_last_attempt_at » est
     *    renseigné.
     *
     *    ⚠️ SANS CETTE CONDITION, LE BOUTON S'AFFICHERAIT SUR TOUTE
     *    L'HISTOIRE. La colonne « push_transmitted » a pour défaut 0, et
     *    personne n'est allé remplir le passé : une demande d'il y a six mois,
     *    parfaitement traitée, porte donc 0 elle aussi. Proposer de la relancer
     *    reviendrait à proposer un SECOND approvisionnement de la coopérative,
     *    du même montant, à un utilisateur qui n'a aucun moyen de savoir que
     *    c'est un doublon.
     *
     *    « push_last_attempt_at » distingue « on sait que ce n'est pas parti »
     *    de « on ne sait pas » — et seul le premier cas justifie une relance.
     *
     * 2. La demande n'est effectivement PAS parvenue à PUSH.
     *
     * Le jour où le passé sera rapproché avec Panelys, ces lignes pourront être
     * datées et redeviendront relançables. D'ici là, elles se traitent par
     * l'écran de réclamation, qui existe déjà pour ça.
     */
    public function peutEtreRelancee(): bool
    {
        return ! is_null($this->push_last_attempt_at)
            && ! $this->push_transmitted;
    }


    public static function getNewAskBank($agribusiness_id)
    {
        $nbreNewRequestBank = Rechargement::orderBy('created_at','DESC')
                                          ->where('type','<>','POS')
                                          ->where('status','=','TOP UP DONE')
                                          ->where('visible','=',1)
                                          ->with('user')
                                          ->whereHas('user', function($query) use($agribusiness_id){
                                            $query->where('agribusiness_id','=',$agribusiness_id);
                                          })
                                          ->get();
        return $nbreNewRequestBank->count();
    }

    public static function getNewAskPos($agribusiness_id)
    {
        $nbreNewRequestPos = Rechargement::orderBy('created_at','DESC')
                                          ->where('type','=','POS')
                                          ->where('visible','=',1)
                                          ->with('user')
                                          ->whereHas('user', function($query) use($agribusiness_id){
                                            $query->where('agribusiness_id','=',$agribusiness_id);
                                          })
                                          ->get();
        return $nbreNewRequestPos->count();
    }
}
