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
    $('#loading-message-total-weight').html('Chargement en cours...');

    // Faire la requête AJAX
    $.ajax({
        url: '/calculate-total-purchase-weight',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-weight').html(data.result + ' T');

            // Masquer le message de chargement
            $('#loading-message-total-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    // Afficher le message de chargement
    $('#loading-message-bags').html('<button class="class="custom-loader""></button>Chargement en cours...');

    // Faire la requête AJAX
    $.ajax({
        url: '/calculate-number-bags',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('.result-bags-container').html(Number(data.result).toLocaleString('fr-FR'));

            // Masquer le message de chargement
            $('.loading-message-bags').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

     //
     $('.loading-message-bags-purchase-year-active').html('<button class="class="custom-loader""></button>Chargement en cours...');

     // Faire la requête AJAX
     $.ajax({
         url: buildUrlWithAgribusiness('/calculate-number-bags-purchase-year-active'),
         method: 'GET',
         dataType: 'json',
         success: function(data) {
             // Mettre à jour le conteneur du résultat avec les données reçues
             $('.result-bags-container-purchase-year-active').html(data.result);

             // Masquer le message de chargement
             $('.loading-message-bags-purchase-year-active').hide();
         },
         error: function(error) {
             console.error('Erreur :', error);
         }
     });



    $('.loading-messages-total-purchases').html('Chargement en cours...');

    // Faire la requête AJAX

    $.ajax({
        url: buildUrlWithAgribusiness('/calculate-total-purchases'),
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('.result-container-total-purchases').html(Number(data.result).toLocaleString('fr-FR'));

            // Masquer le message de chargement
            $('.loading-messages-total-purchases').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-total-purchases-day-weight').html('Chargement en cours ....');

    $.ajax({
        url: '/calculate-total-purchases-day',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-purchases-day-weight').html(data.result + ' T');

            // Masquer le message de chargement
            $('#loading-messages-total-purchases-day-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-total-purchases-month-weight').html('Chargement en cours ....');

    $.ajax({
        url: '/calculate-total-purchases-month',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Mettre à jour le conteneur du résultat avec les données reçues
            $('#result-container-total-purchases-month-weight').html(data.result + ' T');

            // Masquer le message de chargement
            $('#loading-messages-total-purchases-month-weight').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('#loading-messages-cooperatives-created').html('Chargement en cours ...');
    $('#loading-messages-cooperatives-active').html('Chargement en cours ...');

    $.ajax({
        url: '/calculate-cooperatives',
        method: 'GET',
        dataType: 'json',
        success: function(data) {
            // Coopératives créées
            $('#result-container-cooperatives-created').html(Number(data.created).toLocaleString('fr-FR'));
            $('#loading-messages-cooperatives-created').hide();

            // Coopératives actives
            $('#result-container-cooperatives-active').html(Number(data.active).toLocaleString('fr-FR'));
            $('#loading-messages-cooperatives-active').hide();
        },
        error: function(error) {
            console.error('Erreur :', error);
        }
    });

    $('.loading-messages-total-stock').html('Chargement en Cours ...')
    $.ajax({
        url:'/calculate-total-purchase-weight',
        method: 'GET',
        dataType:'json',
        success: function(data){
            $('.result-container-total-stock').html(data.result + '<small>&nbsp; T</small>');
            $('.loading-messages-total-stock').hide();
        }
    });

    $('.loading-messages-actual-stock').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-actual-stock',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-actual-stock').html(data.result + '<small>&nbsp; T</small>');
                $('.loading-messages-actual-stock').hide();
            }
    });

    $('.loading-messages-stock-paiement-failed').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-stock-paiement-failed',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-stock-paiement-failed').html(data.result + '<small>&nbsp; T</small>');
                $('.loading-messages-stock-paiement-failed').hide();
            }
    });

    $('.loading-messages-amount-paiement-failed').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-amount-paiement-failed',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paiement-failed').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paiement-failed').hide();
            }
    });

    $('.loading-messages-stock-depot-vente').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-stock-depot-vente',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-stock-depot-vente').html(data.result + '<small>&nbsp; T</small>');
                $('.loading-messages-stock-depot-vente').hide();
            }
    });

    $('.loading-messages-amount-depot-vente').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-amount-depot-vente',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-depot-vente').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-depot-vente').hide();
            }
    });

    $('.loading-messages-amount-paid-card').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-amount-paid-card',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paid-card').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paid-card').hide();
            }
    });

    $('.loading-messages-amount-paid-cash').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-amount-paid-cash',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-amount-paid-cash').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-messages-amount-paid-cash').hide();
            }
    });


    $('.loading-messages-amount-paid-cash').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-weight-offline',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.loading-message-offline').html(data.result + '<small>  T</small>');
            }
    });

    // Appel AJAX pour le stock total chargé
    $('.loading-message-total-loaded-stock').html('Chargement en cours... <small>&nbsp; T</small>');
    $.ajax({
            url:'/calculate-total-stock-loaded',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-total-loaded-stock').html(data.result + '<small>&nbsp; T</small>');
                $('.loading-message-total-loaded-stock').hide();
            }
    });

    // Appel AJAX pour le nombre de chargements
    $('.loading-message-number-of-chargements').html('Chargement en cours...');
    $.ajax({
            url:'/calculate-number-of-chargements',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-number-of-chargements').html(data.result);
                $('.loading-message-number-of-chargements').hide();
            }
    });

    // Appel AJAX pour le volume total des chargements
    console.log('Début appel AJAX volume chargement...');
    $('.loading-message-total-chargement-weight').html('Chargement en cours...');
    $.ajax({
            url:'/calculate-total-chargement-weight',
            method: 'GET',
            dataType:'json',
            success: function(data){
                console.log('Succès! Données reçues:', data);
                console.log('Element result-container:', $('.result-container-total-chargement-weight').length);
                $('.result-container-total-chargement-weight').html(data.result + '<small>&nbsp; T</small>');
                $('.loading-message-total-chargement-weight').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur chargement volume:', status, error);
                console.error('Réponse:', xhr.responseText);
            }
    });


    // Appel AJAX pour le montant total des paiements en attente
    $('.loading-message-pending-payment-amount').html('Chargement en cours...');
    $.ajax({
            url:'/calculate-total-pending-payment-amount',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-pending-payment-amount').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-message-pending-payment-amount').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur paiements en attente:', status, error);
            }
    });

    // Appel AJAX pour le montant total des dépôts vente non réglés
    $('.loading-message-unpaid-depot-vente-amount').html('Chargement en cours...');
    $.ajax({
            url:'/calculate-total-unpaid-depot-vente-amount',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-unpaid-depot-vente-amount').html(data.result + '<small class="text-xs"> FCFA</small>');
                $('.loading-message-unpaid-depot-vente-amount').hide();
            },
            error: function(xhr, status, error) {
                console.error('Erreur dépôts vente non réglés:', status, error);
            }
    });

    $('.loading-messages-impacted-farmers').html('Chargement en Cours ...')
    $.ajax({
            url:'/calculate-impacted-farmers',
            method: 'GET',
            dataType:'json',
            success: function(data){
                $('.result-container-impacted-farmers').html(data.unique_transacted);
                $('.result-container-impacted-with-card').html(data.with_card);
                $('.result-container-impacted-pre-registered').html(data.pre_registered);
                 // Cache ou vide le message de chargement
                $('.loading-messages-impacted-farmers').hide();
            },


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
