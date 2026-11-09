/* ============================================================================
 *  LE FORMATAGE DES NOMBRES DU TABLEAU DE BORD
 * ============================================================================
 *
 * ⚠️ UN SEUL ENDROIT, POUR TOUT L'ÉCRAN. Les valeurs arrivaient jusqu'ici
 * telles quelles du serveur, et celui-ci ne les met pas toutes en forme de la
 * même façon : certaines passent par format_amount() (espaces, point décimal),
 * d'autres par number_format(…, 3), d'autres sont des nombres bruts. Résultat à
 * l'écran, sur la même page : « 114500 » à côté de « 1 234.567 ».
 *
 * formatNombre() accepte les trois formes, les ramène à un nombre, puis les
 * présente à la française. C'est ce qui permet d'uniformiser sans avoir à
 * corriger d'abord les vingt points d'entrée côté serveur — et sans risquer
 * d'en oublier un.
 *
 * ⚠️ NE PAS « SIMPLIFIER » EN Number(data.result). Une valeur déjà mise en forme
 * (« 1 234.567 ») y devient NaN, et la carte affiche « NaN » au lieu d'un
 * chiffre. C'est pour cela que nombreDepuis() retire d'abord les séparateurs —
 * y compris l'espace insécable et l'espace fine insécable, que toLocaleString
 * produit et qu'un simple \s ne couvre pas partout.
 */
function nombreDepuis(valeur) {
    if (typeof valeur === 'number') {
        return valeur;
    }

    if (valeur === null || valeur === undefined) {
        return NaN;
    }

    var texte = String(valeur).replace(/[\s\u00A0\u202F]/g, '');

    // Une virgule décimale (présentation française) devient un point, seul
    // séparateur que parseFloat comprend.
    if (texte.indexOf(',') !== -1 && texte.indexOf('.') === -1) {
        texte = texte.replace(',', '.');
    }

    var nombre = parseFloat(texte);

    return isNaN(nombre) ? NaN : nombre;
}

/**
 * Le nombre, séparateurs de milliers compris.
 *
 * @param valeur     un nombre, ou une chaîne déjà mise en forme
 * @param decimales  le nombre de décimales à afficher (0 par défaut)
 */
function formatNombre(valeur, decimales) {
    var nombre = nombreDepuis(valeur);

    if (isNaN(nombre)) {
        // ⚠️ On rend la valeur d'origine plutôt que « NaN » ou un tiret : si le
        // serveur a renvoyé autre chose qu'un nombre, mieux vaut que ça se voie.
        return valeur;
    }

    decimales = decimales || 0;

    return nombre.toLocaleString('fr-FR', {
        minimumFractionDigits: decimales,
        maximumFractionDigits: decimales
    });
}

/** Un poids en tonnes : trois décimales, comme le reste de l'application. */
function formatTonnes(valeur) {
    return formatNombre(valeur, 3);
}

/**
 * Le marqueur d'attente d'une carte, le temps que la valeur arrive.
 *
 * C'était auparavant le texte « Chargement en cours... », écrit à vingt-six
 * endroits d'ici et trente et un du gabarit, avec sept orthographes différentes
 * (« Chargement en Cours », « Chargment »...). Deux défauts, au-delà du
 * désordre :
 *
 *   - dans les cartes étroites, le texte passait sur deux ou trois lignes et
 *     débordait ;
 *   - il faisait sauter la mise en page au moment où la valeur le remplaçait,
 *     puisqu'il est beaucoup plus large qu'un nombre.
 *
 * Un disque d'un cadratin ne bouge pas, quelle que soit la largeur de la carte.
 *
 * ⚠️ Le style vit dans le gabarit du tableau de bord (.spinner-chargement), et
 * NON dans une classe Tailwind : Tailwind est purgé ici, une classe inédite
 * resterait sans effet tant que « npm run prod » n'a pas été relancé.
 *
 * Le texte reste présent pour les lecteurs d'écran, dans un élément sr-only :
 * un disque qui tourne ne dit rien à qui ne voit pas l'écran.
 *
 * @param unites  le « <small>T</small> » éventuel à conserver à côté
 */
function marqueurChargement(unites) {
    return '<span class="spinner-chargement" aria-hidden="true"></span>'
        + '<span class="sr-only">Chargement en cours…</span>'
        + (unites || '');
}

/**
 * L'indicateur n'a pas pu être récupéré : on le DIT.
 *
 * Sans cela, une requête en échec laisse la carte sur « Chargement en cours... »
 * pour toujours. C'est le pire des affichages : il annonce un travail en cours
 * qui n'aura jamais lieu, et personne ne va regarder la console du navigateur.
 * Un tiret est honnête — la valeur est indisponible, et ça se voit.
 *
 * @param selecteurAttente  le sélecteur du message d'attente de la carte
 */
function signalerIndisponible(selecteurAttente) {
    $(selecteurAttente).html('—').attr('title', 'Valeur indisponible : la requête a échoué.');
}

// Function to get agribusiness_id from URL query parameter
function getAgribusinessIdFromUrl() {
    const urlParams = new URLSearchParams(window.location.search);
    return urlParams.get('agribusiness_id');
}

// Function to build URL with agribusiness_id if present
function buildUrlWithAgribusiness(baseUrl) {
    const agribusinessId = getAgribusinessIdFromUrl();
    if (agribusinessId) {
        return baseUrl + '?agribusiness_id=' + encodeURIComponent(agribusinessId);
    }
    return baseUrl;
}

// Function to load all stats data
function loadStatsData() {
    // Afficher le message de chargement
    $('#loading-message-total-weight').html(marqueurChargement());

    // Faire la requête AJAX
    $.ajax({
        url: '/calculate-total-purchase-weight',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-weight').html(formatTonnes(data.result) + ' T');

            // Masquer le message de chargement
            $('#loading-message-total-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    // Afficher le message de chargement
    $('#loading-message-bags').html(marqueurChargement());

    // Faire la requête AJAX
    $.ajax({
        url: '/calculate-number-bags',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('.result-bags-container').html(formatNombre(data.result));

            // Masquer le message de chargement
            $('.loading-message-bags').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

     //
     $('.loading-message-bags-purchase-year-active').html(marqueurChargement());

     // Faire la requête AJAX
     $.ajax({
         url: buildUrlWithAgribusiness('/calculate-number-bags-purchase-year-active'),
         method: 'GET',
         dataType: 'json',
         success: function(data) {
             // Mettre à jour le conteneur du résultat avec les données reçues
             $('.result-bags-container-purchase-year-active').html(formatNombre(data.result));

             // Masquer le message de chargement
             $('.loading-message-bags-purchase-year-active').hide();
         },
         error: function(error) {
             console.error('Erreur :', error);
         }
     });



    $('.loading-messages-total-purchases').html(marqueurChargement());

    // Faire la requête AJAX

    $.ajax({
        url: buildUrlWithAgribusiness('/calculate-total-purchases'),
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('.result-container-total-purchases').html(formatNombre(data.result));

            // Masquer le message de chargement
            $('.loading-messages-total-purchases').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-total-purchases-day-weight').html(marqueurChargement());

    $.ajax({
        url: '/calculate-total-purchases-day',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-purchases-day-weight').html(formatTonnes(data.result) + ' T');

            // Masquer le message de chargement
            $('#loading-messages-total-purchases-day-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-total-purchases-month-weight').html(marqueurChargement());

    $.ajax({
        url: '/calculate-total-purchases-month',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-purchases-month-weight').html(formatTonnes(data.result) + ' T');

            // Masquer le message de chargement
            $('#loading-messages-total-purchases-month-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-messages-cooperatives-created').html(marqueurChargement());
    $('#loading-messages-cooperatives-active').html(marqueurChargement());

    $.ajax({
        url: '/calculate-cooperatives',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Coopératives créées
            $('#result-container-cooperatives-created').html(formatNombre(data.created));
            $('#loading-messages-cooperatives-created').hide();

            // Coopératives actives
            $('#result-container-cooperatives-active').html(formatNombre(data.active));
            $('#loading-messages-cooperatives-active').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('.loading-messages-total-stock').html(marqueurChargement())
    $.ajax({
        url:'/calculate-total-purchase-weight',
        method: 'GET',
        dataType:'json',
        success: function(data){
            $('.result-container-total-stock').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
            $('.loading-messages-total-stock').hide();
        }
    });

    $('.loading-messages-actual-stock').html(marqueurChargement())
    $.ajax({
            url:'/calculate-actual-stock',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-actual-stock').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
                $('.loading-messages-actual-stock').hide();
            }
    });

    $('.loading-messages-stock-paiement-failed').html(marqueurChargement())
    $.ajax({
            url:'/calculate-stock-paiement-failed',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-stock-paiement-failed').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
                $('.loading-messages-stock-paiement-failed').hide();
            }
    });

    $('.loading-messages-amount-paiement-failed').html(marqueurChargement())
    $.ajax({
            url:'/calculate-amount-paiement-failed',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paiement-failed').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paiement-failed').hide();
            }
    });

    $('.loading-messages-stock-depot-vente').html(marqueurChargement())
    $.ajax({
            url:'/calculate-stock-depot-vente',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-stock-depot-vente').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
                $('.loading-messages-stock-depot-vente').hide();
            }
    });

    $('.loading-messages-amount-depot-vente').html(marqueurChargement())
    $.ajax({
            url:'/calculate-amount-depot-vente',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-depot-vente').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-depot-vente').hide();
            }
    });

    $('.loading-messages-amount-paid-card').html(marqueurChargement())
    $.ajax({
            url:'/calculate-amount-paid-card',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paid-card').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paid-card').hide();
            }
    });

    $('.loading-messages-amount-paid-cash').html(marqueurChargement())
    $.ajax({
            url:'/calculate-amount-paid-cash',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paid-cash').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paid-cash').hide();
            }
    });


    $('.loading-messages-amount-paid-cash').html(marqueurChargement())
    $.ajax({
            url:'/calculate-weight-offline',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.loading-message-offline').html(formatTonnes(data.result) + '<small>  T</small>');
            }
    });

    // Appel AJAX pour le stock total chargé
    $('.loading-message-total-loaded-stock').html(marqueurChargement('<small>&nbsp; T</small>'));
    $.ajax({
            url:'/calculate-total-stock-loaded',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-total-loaded-stock').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
                $('.loading-message-total-loaded-stock').hide();
            }
    });

    // Appel AJAX pour le nombre de chargements
    $('.loading-message-number-of-chargements').html(marqueurChargement());
    $.ajax({
            url:'/calculate-number-of-chargements',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-number-of-chargements').html(formatNombre(data.result));
                $('.loading-message-number-of-chargements').hide();
            }
    });

    // Appel AJAX pour le volume total des chargements
    console.log('Début appel AJAX volume chargement...');
    $('.loading-message-total-chargement-weight').html(marqueurChargement());
    $.ajax({
            url:'/calculate-total-chargement-weight',
            method: 'GET',
            dataType:'json',
            success: function(data){
                console.log('Succès! Données reçues:', data);
                console.log('Element result-container:', $('.result-container-total-chargement-weight').length);
                $('.result-container-total-chargement-weight').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
                $('.loading-message-total-chargement-weight').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur chargement volume:', status, error);
                console.error('Réponse:', xhr.responseText);
            }
    });


    // Appel AJAX pour le montant total des paiements en attente
    $('.loading-message-pending-payment-amount').html(marqueurChargement());
    $.ajax({
            url:'/calculate-total-pending-payment-amount',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-pending-payment-amount').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-message-pending-payment-amount').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur paiements en attente:', status, error);
            }
    });

    // Appel AJAX pour le montant total des dépôts vente non réglés
    $('.loading-message-unpaid-depot-vente-amount').html(marqueurChargement());
    $.ajax({
            url:'/calculate-total-unpaid-depot-vente-amount',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-unpaid-depot-vente-amount').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
                $('.loading-message-unpaid-depot-vente-amount').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur dépôts vente non réglés:', status, error);
            }
    });

    $('.loading-messages-impacted-farmers').html(marqueurChargement())
    $.ajax({
            url:'/calculate-impacted-farmers',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-impacted-farmers').html(formatNombre(data.unique_transacted));
                $('.result-container-impacted-with-card').html(formatNombre(data.with_card));
                $('.result-container-impacted-pre-registered').html(formatNombre(data.pre_registered));
                 // Cache ou vide le message de chargement
                $('.loading-messages-impacted-farmers').hide();
            },
            // Ce bloc n'avait AUCUN gestionnaire d'erreur : une requête en échec
            // laissait la carte sur « Chargement en Cours ... » pour toujours,
            // sans la moindre trace.
            error: function (error) {
                console.error('Erreur producteurs actifs :', error);
                // Les deux valeurs portent désormais un indicateur qui tourne : sans
                // cette ligne, il tournerait pour toujours sur un échec.
                signalerIndisponible('.result-container-impacted-with-card, .result-container-impacted-pre-registered, .loading-messages-impacted-farmers');
            }
    });

    /* ========================================================================
     *  LES INDICATEURS AJOUTÉS POUR LE CONSEIL
     * ======================================================================== */

    // Total chargé du jour — la troisième ligne du bloc PRODUITS.
    $('.loading-message-chargement-day').html(marqueurChargement());
    $.ajax({
        url: '/calculate-total-chargement-day',
        method: 'GET',
        dataType: 'json',
        success: function (data) {
            $('.result-container-chargement-day').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
            $('.loading-message-chargement-day').hide();
        },
        error: function (error) {
            console.error('Erreur :', error);
            signalerIndisponible('.loading-message-chargement-day');
        }
    });

    // Total chargé du mois.
    $('.loading-message-chargement-month').html(marqueurChargement());
    $.ajax({
        url: '/calculate-total-chargement-month',
        method: 'GET',
        dataType: 'json',
        success: function (data) {
            $('.result-container-chargement-month').html(formatTonnes(data.result) + '<small>&nbsp; T</small>');
            $('.loading-message-chargement-month').hide();
        },
        error: function (error) {
            console.error('Erreur :', error);
            signalerIndisponible('.loading-message-chargement-month');
        }
    });

    /*
     * Le montant total acheté, en FCFA.
     *
     * ⚠️ C'est la valeur de RÉFÉRENCE des trois autres cartes financières :
     * « espèces » et « Push » en montrent la répartition du règlement, « dépôt »
     * ce qui reste dû. Les trois ne s'additionnent pas nécessairement au franc
     * près — il reste ce qui n'est pas encore réglé.
     */
    $('.loading-message-purchase-amount').html(marqueurChargement());
    $.ajax({
        url: '/calculate-total-purchase-amount',
        method: 'GET',
        dataType: 'json',
        success: function (data) {
            $('.result-container-purchase-amount').html(formatNombre(data.result) + '<small class="text-xs"> FCFA</small>');
            $('.loading-message-purchase-amount').hide();
        },
        error: function (error) {
            console.error('Erreur :', error);
            signalerIndisponible('.loading-message-purchase-amount');
        }
    });
}

// Execute on document ready
$(document).ready(function() {
    loadStatsData();
});

// Listen to Livewire events to refresh stats when speculation changes
document.addEventListener('livewire:load', function () {
    Livewire.on('refreshList', function () {
        // Reload all stats data when speculation selector changes
        loadStatsData();
    });
});

// ============================================================================
//  FRAÎCHEUR DES CARTES — « Chiffres calculés à HH:MM » + « Actualiser »
// ============================================================================
//
// Pour les profils nationaux et DELEGATION, les cartes sont calculées d'avance
// toutes les 10 minutes (dashboard:warm-kpis) et servies depuis le cache. Le
// serveur joint alors à chaque réponse l'heure de son calcul (en-tête
// X-Kpi-Calcule-A). On affiche la plus ancienne : un chiffre en cache ne doit
// JAMAIS paraître plus frais qu'il ne l'est (raison du retrait du cache le
// 16/10/2026, commit 439e6203). Sans en-tête (profil coopérative, calcul
// direct), rien ne s'affiche.
var kpiForcerRecalcul = false;
var kpiPlusAncien = null;

$.ajaxPrefilter(function (options) {
    if (kpiForcerRecalcul && /^\/(calculate-|purchase-stats)/.test(options.url)) {
        options.url += (options.url.indexOf('?') === -1 ? '?' : '&') + 'fresh=1';
    }
});

$(document).ajaxComplete(function (event, xhr) {
    var calculeA = xhr.getResponseHeader('X-Kpi-Calcule-A');
    if (!calculeA) {
        return;
    }
    var date = new Date(calculeA);
    if (isNaN(date.getTime())) {
        return;
    }
    if (!kpiPlusAncien || date < kpiPlusAncien) {
        kpiPlusAncien = date;
    }
    afficherFraicheurKpis();
});

function afficherFraicheurKpis() {
    var bloc = document.getElementById('kpi-fraicheur');
    var texte = document.getElementById('kpi-fraicheur-texte');
    if (!bloc || !texte || !kpiPlusAncien) {
        return;
    }
    var heure = kpiPlusAncien.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
    var minutes = Math.max(0, Math.floor((Date.now() - kpiPlusAncien.getTime()) / 60000));
    texte.textContent = 'Chiffres calculés à ' + heure
        + (minutes > 0 ? ' (il y a ' + minutes + ' min)' : '');
    bloc.style.display = '';
}

// Recalcule toutes les cartes tout de suite, sans passer par le cache.
function actualiserKpis() {
    kpiForcerRecalcul = true;
    kpiPlusAncien = null;
    try {
        loadStatsData();
    } finally {
        kpiForcerRecalcul = false;
    }
}

// « il y a N min » avance tout seul si l'écran reste ouvert.
setInterval(afficherFraicheurKpis, 60000);
