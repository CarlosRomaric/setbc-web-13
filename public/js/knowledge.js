// public/js/knowledge.js
export const knowledge = [
    {
        question: "Suppression d’un paiement en attente",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/paiement-faileds" target="_blank">Cliquer sur “Paiements Échoués”</a>. <br>
        3. Rechercher par la référence du paiement. <br>
        4. Supprimer le paiement. <br>
        5. Mettre à jour le statut ou le montant de l’achat dans “Purchases”.`
    },
    {
        question: "Paiement bien payé sur Push mais dans SETBC reste toujours en attente",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/paiement-faileds" target="_blank">Cliquer sur “Paiements Échoués”</a>. <br>
        3. Rechercher par la référence du paiement. <br>
        4. Supprimer le paiement. <br>
        5. Mettre à jour le statut ou le montant de l’achat dans “Purchases”.`
    },
    {
        question: "Modifier un chargement",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/chargements" target="_blank">Cliquer sur “Chargements”</a>. <br>
        3. Rechercher un chargement par sa référence. <br>
        4. Ouvrir le chargement. <br>
        5. Modifier son statut. <br>
        6. Cliquer sur “Save”.`
    },
    {
        question: "Validation d’une coopérative n’apparaît pas dans SETBC",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/agribusiness-signs" target="_blank">Menu Demande de création de coopérative</a>. <br>
        3. Rechercher la coopérative. <br>
        4. Cliquer sur “Select Action”. <br>
        5. Sélectionner “Validate Cooperative”. <br>
        6. Cliquer sur le bouton “Play”. <br>
        7. Saisir l’ID POS de la coopérative.`
    },
    {
        question: "Validation d’un délégué n’apparaît pas dans SETBC",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/delegue-saves" target="_blank">Menu Demande de création de délégué</a>. <br>
        3. Rechercher le délégué. <br>
        4. Cliquer sur “Select Action”. <br>
        5. Sélectionner “Validate Delegue”. <br>
        6. Cliquer sur le bouton “Play”.`
    },
    {
        question: "Producteurs n’apparaissent pas dans le périmètre d’achat",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/farmers" target="_blank">Cliquer sur “Producteurs”</a>. <br>
        3. Rechercher le producteur. <br>
        4. Si le producteur n’existe pas, cela signifie que son KYC n’est pas encore synchronisé. <br>
        5. Si le producteur existe et son numéro de téléphone commence par 99, et que son KYC est bien effectué et son numéro est à jour dans Push : <br>
            a. Modifier son numéro de téléphone pour qu’il corresponde au numéro dans Push. <br>
            b. Copier sa délégation régionale. <br>
            c. <a href="/admin/resources/delegation-regionals" target="_blank">Cliquer sur “Délégations Régionales”</a> dans la barre latérale. <br>
            d. Rechercher la délégation régionale du producteur. <br>
            e. Cliquer sur “Select Action”. <br>
            f. Cliquer sur “Zip Farmers”.`
    },
    {
        question: "Suppression d’un dépôt vente",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/depot-ventes" target="_blank">Cliquer sur “Dépôt Ventes”</a>. <br>
        3. Rechercher par la référence du dépôt. <br>
        4. Supprimer le dépôt. <br>
        5. Mettre à jour le statut ou le montant du dépôt dans “Purchases”.`
    },
    {
        question: "Modification des sacs chargés",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/chargement-items" target="_blank">Cliquer sur “Chargement Items”</a>. <br>
        3. Rechercher le sac par son code. <br>
        4. Modifier les informations du sac. <br>
        5. Cliquer sur “Save”.`
    },
    {
        question: "Mise à jour des coopératives (Modification du Matricule, du Numéro de téléphone)",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/agribusinesses" target="_blank">Cliquer sur “Coopératives”</a>. <br>
        3. Rechercher la coopérative par sa référence. <br>
        4. Modifier les informations de la coopérative. <br>
        5. Cliquer sur “Save”. <br>
            a. Si vous modifiez le numéro de rechargement de la Coopérative : <br>
                i. <a href="/admin/resources/users" target="_blank">Cliquer sur “Utilisateurs”</a>. <br>
                ii. Changer “panelys_username” pour les utilisateurs Admin de la coopérative. <br>
                iii. Cliquer sur “Save”.`
    },
    {
        question: "Mise à jour des utilisateurs",
        solution: `Solution : <br>
        1. <a href="/admin" target="_blank">Ouvrir Nova</a>. <br>
        2. <a href="/admin/resources/users" target="_blank">Cliquer sur “Utilisateurs”</a>. <br>
        3. Rechercher l’utilisateur par sa référence. <br>
        4. Modifier les informations de l’utilisateur. <br>
        5. Cliquer sur “Save”.`
    }
];