<?php

/*
 * Fichiers zip des sacs achetés, téléchargés par l'application mobile
 * (zip:purchasesAll / zip:items).
 */
return [
    /*
     * Passage incrémental toutes les dix minutes.
     *
     * Interrupteur d'exploitation : à false, seule la reconstruction
     * quotidienne de 02:00 subsiste et les fichiers datent au plus de la
     * veille. À couper sans redéploiement quand la base souffre
     * (ZIP_PURCHASES_INCREMENTAL=false puis « php artisan config:cache »).
     */
    'incremental_enabled' => (bool) env('ZIP_PURCHASES_INCREMENTAL', true),
];
