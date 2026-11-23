<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord développeur | SETBC</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">

    <!-- Custom CSS -->
    <style>
        :root {
            --primary-color: #2c5aa0;
            --secondary-color: #f8f9fa;
            --success-color: #198754;
            --warning-color: #ffc107;
            --danger-color: #dc3545;
            --info-color: #0dcaf0;
            --dark-bg: #1a1d29;
            --card-bg: #242730;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
            box-shadow: 0 2px 20px rgba(0, 0, 0, 0.2);
        }

        .developer-card {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
        }

        .developer-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 40px rgba(0, 0, 0, 0.15);
        }

        .tool-icon {
            font-size: 3rem;
            margin-bottom: 20px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .btn-developer {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 12px 30px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-developer:hover {
            transform: scale(1.05);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }

        .page-header {
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 40px;
            color: white;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
        }

        .page-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .page-header p {
            font-size: 1.1rem;
            opacity: 0.9;
        }

        .quick-link {
            display: block;
            padding: 15px 20px;
            background: rgba(255, 255, 255, 0.9);
            border-radius: 10px;
            color: #333;
            text-decoration: none;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }

        .quick-link:hover {
            background: white;
            transform: translateX(5px);
            color: #667eea;
        }

        .quick-link i {
            margin-right: 10px;
            width: 20px;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="mb-4 navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-code me-2"></i>
                Tableau de bord développeur SETBC
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.dashboard') }}">
                            <i class="fas fa-home me-1"></i> Tableau de bord principal
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="{{ route('backend.auth.logout') }}">
                            <i class="fas fa-sign-out-alt me-1"></i> Déconnexion
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="px-4 container-fluid">
        <!-- Page Header -->
        <div class="text-center page-header">
            <h1>
                <i class="fas fa-terminal me-3"></i>
                Outils et ressources développeur
            </h1>
            <p>Accès aux outils de développement avancés et utilitaires système</p>
        </div>

        <!-- Interrupteur des paiements Push -->
        <div class="mb-5 row">
            <div class="mx-auto col-lg-8">
                <div class="developer-card" style="border: 2px solid {{ $pushPayments['enabled'] ? '#27ae60' : '#e74c3c' }};">
                    <div class="mb-3 text-center">
                        <i class="fas fa-power-off tool-icon" style="color: {{ $pushPayments['enabled'] ? '#27ae60' : '#e74c3c' }};"></i>
                        <h3>Paiements Push</h3>
                        @if($pushPayments['enabled'])
                            <span class="badge bg-success fs-6">ACTIVÉS</span>
                        @else
                            <span class="badge bg-danger fs-6">DÉSACTIVÉS</span>
                        @endif
                    </div>

                    @if(session('push_payments_status'))
                        <div class="alert alert-info">{{ session('push_payments_status') }}</div>
                    @endif
                    @error('reason')
                        <div class="alert alert-danger">{{ $message }}</div>
                    @enderror

                    @if(! $pushPayments['enabled'])
                        <div class="alert alert-danger">
                            <strong>Aucun paiement Push ne peut être effectué.</strong>
                            Les paiements total, mixte, Mobile Money et les relances échouent et sont
                            enregistrés dans les paiements échoués. Le dépôt-vente (création et règlement)
                            est bloqué, sans enregistrement dans les paiements échoués.
                        </div>
                    @endif

                    @if($pushPayments['updated_at'])
                        <p class="text-muted small">
                            Dernière bascule le {{ \Carbon\Carbon::parse($pushPayments['updated_at'])->format('d/m/Y à H:i') }}
                            @if($pushPayments['updated_by'])
                                par {{ $pushPayments['updated_by']->firstname }} {{ $pushPayments['updated_by']->lastname }}
                            @endif
                            @if($pushPayments['reason'])
                                — motif : « {{ $pushPayments['reason'] }} »
                            @endif
                        </p>
                    @endif

                    <form method="POST" action="{{ route('developer.push-payments.update') }}"
                          onsubmit="return confirm('{{ $pushPayments['enabled'] ? 'Désactiver TOUS les paiements Push ? Ils échoueront et le dépôt-vente sera bloqué.' : 'Réactiver les paiements Push ?' }}');">
                        @csrf
                        <input type="hidden" name="enabled" value="{{ $pushPayments['enabled'] ? 0 : 1 }}">
                        @if($pushPayments['enabled'])
                            <div class="row align-items-end">
                                <div class="col-md-8">
                                    <label for="pushPaymentsReason" class="form-label fw-bold">Motif de la coupure :</label>
                                    <input type="text" class="form-control" id="pushPaymentsReason" name="reason"
                                           maxlength="500" required placeholder="Ex. : incident Panelys en cours" value="{{ old('reason') }}">
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-danger btn-lg w-100">
                                        <i class="fas fa-ban me-2"></i> Désactiver
                                    </button>
                                </div>
                            </div>
                        @else
                            <button type="submit" class="btn btn-success btn-lg w-100">
                                <i class="fas fa-check me-2"></i> Réactiver les paiements Push
                            </button>
                        @endif
                    </form>
                </div>
            </div>
        </div>

        <!-- Zip Farmer Tool -->
        <div class="mb-5 row">
            <div class="mx-auto col-lg-8">
                <div class="developer-card">
                    <div class="mb-4 text-center">
                        <i class="fas fa-file-archive tool-icon"></i>
                        <h3>Archiver les producteurs par délégation</h3>
                        <p class="text-muted">Créer des fichiers zip des producteurs par délégation</p>
                    </div>

                    <form id="zipForm">
                        @csrf
                        <div class="row align-items-end">
                            <div class="col-md-8">
                                <label for="delegationSelect" class="form-label fw-bold">Sélectionner une délégation :</label>
                                <select class="form-select form-select-lg" id="delegationSelect" name="delegation" required>
                                    <option value="">-- Choisir une délégation --</option>
                                    @foreach($delegations as $delegation)
                                        <option value="{{ $delegation->delegation_name }}">{{ $delegation->delegation_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-developer btn-lg w-100" id="zipBtn">
                                    <i class="fas fa-play me-2"></i> Démarrer l'archivage
                                </button>
                            </div>
                        </div>
                    </form>

                    <!-- Output Console -->
                    <div id="outputContainer" class="mt-4" style="display: none;">
                        <div class="mb-2 d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-terminal me-2"></i>
                                Sortie de la commande
                            </h5>
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="clearOutput()">
                                <i class="fas fa-trash me-1"></i> Effacer
                            </button>
                        </div>
                        <div id="outputConsole" style="background: #1a1d29; color: #00ff00; padding: 20px; border-radius: 10px; font-family: 'Courier New', monospace; height: 400px; overflow-y: auto; white-space: pre-wrap; word-wrap: break-word;">
                            <div id="outputText"></div>
                            <div id="statusIndicator" class="mt-2">
                                <span class="badge bg-info">
                                    <i class="fas fa-spinner fa-spin me-1"></i> En cours...
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Developer Tools Grid -->
        <div class="row g-4">
            <!-- Lanceur de tests -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-flask-vial tool-icon"></i>
                    <h3>Lanceur de tests</h3>
                    <p class="text-muted">Lancer la suite de tests, suivre son évolution et comprendre ce que chaque test protège</p>
                    <a href="{{ route('developer.tests') }}" class="btn btn-developer">
                        Ouvrir
                    </a>
                </div>
            </div>

            <!-- Identifiants Panelys partagés -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-fingerprint tool-icon"></i>
                    <h3>Identifiants Panelys</h3>
                    <p class="text-muted">Repérer les comptes COOPERATIVE dont le numéro PUSH appartient à une autre coopérative, et les régulariser</p>
                    <a href="{{ route('developer.username-panelys') }}" class="btn btn-developer">
                        Ouvrir
                    </a>
                </div>
            </div>

            <!-- Délégations régionales des producteurs -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-map-location-dot tool-icon"></i>
                    <h3>Délégations des producteurs</h3>
                    <p class="text-muted">Attribuer une délégation régionale aux producteurs qui n'en ont pas, suivre ceux déjà régularisés et les exporter en Excel</p>
                    <a href="{{ route('developer.delegations-producteurs') }}" class="btn btn-developer">
                        Ouvrir
                    </a>
                </div>
            </div>

            <!-- System Information -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-server tool-icon"></i>
                    <h3>Informations système</h3>
                    <p class="text-muted">Voir la configuration système et les détails de l'environnement</p>
                    <button class="btn btn-developer" data-bs-toggle="modal" data-bs-target="#systemInfoModal" onclick="loadSystemInfo()">
                        Voir les détails
                    </button>
                </div>
            </div>

            <!-- Database Tools -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-database tool-icon"></i>
                    <h3>Outils de base de données</h3>
                    <p class="text-muted">Outils d'inspection et de requêtes de base de données</p>
                    <a href="/nova" class="btn btn-developer">
                        Ouvrir Nova
                    </a>
                </div>
            </div>

            <!-- API Testing -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-plug tool-icon"></i>
                    <h3>Tests API</h3>
                    <p class="text-muted">Tester et déboguer les points de terminaison API</p>
                    <button class="btn btn-developer" onclick="alert('Fonctionnalité à venir !')">
                        Lancer le testeur
                    </button>
                </div>
            </div>

            <!-- Log Viewer -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-file-alt tool-icon"></i>
                    <h3>Visualiseur de journaux</h3>
                    <p class="text-muted">Voir et analyser les journaux de l'application</p>
                    <a href="/telescope" class="btn btn-developer">
                        Ouvrir Telescope
                    </a>
                </div>
            </div>

            <!-- Cache Management -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-bolt tool-icon"></i>
                    <h3>Gestion du cache</h3>
                    <p class="text-muted">Effacer et gérer le cache de l'application</p>
                    <button class="btn btn-developer" onclick="alert('Fonctionnalité à venir !')">
                        Gérer le cache
                    </button>
                </div>
            </div>

            <!-- Queue Monitor -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-tasks tool-icon"></i>
                    <h3>Moniteur de files d'attente</h3>
                    <p class="text-muted">Surveiller les tâches en arrière-plan et les files d'attente</p>
                    <a href="/horizon" class="btn btn-developer">
                        Ouvrir Horizon
                    </a>
                </div>
            </div>

            <!-- Duplicate Purchase Checker -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-scale-balanced tool-icon"></i>
                    <h3>État des agréments CCC</h3>
                    <p class="text-muted">Confronter SYDORE, le miroir et SETBC pour repérer les désaccords</p>
                    <a href="{{ route('developer.ccc.agrements') }}" class="btn btn-developer">
                        Consulter les agréments
                    </a>
                </div>
            </div>

            <!-- Vérificateur de doublons -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-copy tool-icon"></i>
                    <h3>Vérificateur de doublons</h3>
                    <p class="text-muted">Détecter les achats en double pour les coopératives</p>
                    <a href="{{ route('developer.duplicate.checker') }}" class="btn btn-developer">
                        Vérifier les doublons
                    </a>
                </div>
            </div>

            <!-- Duplicate Purchase Items Checker -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-barcode tool-icon"></i>
                    <h3>Vérificateur d'articles en double</h3>
                    <p class="text-muted">Détecter les codes en double dans les articles d'achat</p>
                    <a href="{{ route('developer.duplicate.items') }}" class="btn btn-developer">
                        Vérifier les articles
                    </a>
                </div>
            </div>

            <!-- Real Stock Validator -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-box-open tool-icon"></i>
                    <h3>Validateur de stock réel</h3>
                    <p class="text-muted">Valider les calculs de stock réel et enquêter sur les écarts</p>
                    <a href="{{ route('developer.real-stock.validator') }}" class="btn btn-developer">
                        Valider le stock
                    </a>
                </div>
            </div>

            <!-- Agribusiness List Manager -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-building tool-icon"></i>
                    <h3>Gestionnaire d'agribusiness</h3>
                    <p class="text-muted">Gérer les listes d'agribusiness pour Duekoué, Agboville et Soubré</p>
                    <a href="{{ route('developer.agribusiness.manager') }}" class="btn btn-developer">
                        Gérer les listes
                    </a>
                </div>
            </div>

            <!-- Chargement Duplicate Remover -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-truck-loading tool-icon"></i>
                    <h3>Doublons de chargement</h3>
                    <p class="text-muted">Supprimer les éléments en double des chargements par sealed_id et poids</p>
                    <a href="{{ route('developer.chargement.duplicates') }}" class="btn btn-developer">
                        Supprimer les doublons
                    </a>
                </div>
            </div>

            <!-- Retrait de scellés -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-box-open tool-icon"></i>
                    <h3>Retrait de scellés</h3>
                    <p class="text-muted">Retirer des scellés d'un chargement ou les supprimer de leur achat, par sélection ou fichier Excel</p>
                    <a href="{{ route('developer.retrait-scelles') }}" class="btn btn-developer">
                        Retirer des scellés
                    </a>
                </div>
            </div>

            <!-- Chargement Item Migration -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-exchange-alt tool-icon"></i>
                    <h3>Migration Elements Chargement</h3>
                    <p class="text-muted">Deplacer des elements d'un chargement vers un autre par plage de dates</p>
                    <a href="{{ route('developer.chargement-item-migration.index') }}" class="btn btn-developer">
                        Migrer des elements
                    </a>
                </div>
            </div>

            <!-- Duplicate Sealed Analyzer -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-clone tool-icon"></i>
                    <h3>Analyseur de doublons scellés</h3>
                    <p class="text-muted">Analyser et visualiser les entrées sealed_id en double dans chargement_items</p>
                    <a href="{{ route('developer.sealed-duplicates') }}" class="btn btn-developer">
                        Analyser les doublons
                    </a>
                </div>
            </div>

            <!-- Depot-Vente Checker -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-hand-holding-usd tool-icon"></i>
                    <h3>Vérificateur Dépôt-Vente</h3>
                    <p class="text-muted">Consulter les dépôts-ventes impayés d'une coopérative et leurs échéances</p>
                    <a href="{{ route('developer.depot-vente.checker') }}" class="btn btn-developer">
                        Vérifier les dépôts-ventes
                    </a>
                </div>
            </div>

            <!-- Paiement Failed Checker -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-exclamation-triangle tool-icon" style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%); -webkit-background-clip: text;"></i>
                    <h3>Vérificateur Paiements Échoués</h3>
                    <p class="text-muted">Consulter les paiements échoués d'une coopérative et leurs raisons</p>
                    <a href="{{ route('developer.paiement-failed.checker') }}" class="btn btn-developer" style="background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);">
                        Vérifier les paiements échoués
                    </a>
                </div>
            </div>

            <!-- Sealed Range Mass Import -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-file-import tool-icon"></i>
                    <h3>Import massif des scellés</h3>
                    <p class="text-muted">Importer des plages de scellés en masse à partir de fichiers Excel</p>
                    <a href="{{ route('developer.sealed-range.import.index') }}" class="btn btn-developer">
                        Importer les scellés
                    </a>
                </div>
            </div>

            <!-- Sealed Range Visualization -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-chart-bar tool-icon"></i>
                    <h3>Plages de scellés</h3>
                    <p class="text-muted">Visualiser les plages de scellés disponibles par délégation et par année</p>
                    <a href="{{ route('developer.sealed-range.visualization') }}" class="btn btn-developer">
                        Voir les plages
                    </a>
                </div>
            </div>

            <!-- Agribusiness Dashboard Snapshot -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-history tool-icon"></i>
                    <h3>Snapshot coopérative</h3>
                    <p class="text-muted">Consulter le tableau de bord d'une coopérative à une date donnée (achats, chargements, stocks)</p>
                    <a href="{{ route('developer.agribusiness-snapshot.index') }}" class="btn btn-developer">
                        Voir le snapshot
                    </a>
                </div>
            </div>

            <!-- Data Extraction -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-file-export tool-icon"></i>
                    <h3>Extraction des achats depot-vente </h3>
                    <p class="text-muted">Extraire les achats depot-vente par délégation, campagne et statut de paiement</p>
                    <a href="{{ route('developer.data-extraction.index') }}" class="btn btn-developer">
                        Extraire les données
                    </a>
                </div>
            </div>

            <!-- Cooperative Extraction -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-building tool-icon"></i>
                    <h3>Extraction des coopératives</h3>
                    <p class="text-muted">Extraire la liste des coopératives avec statistiques (toutes ou par période)</p>
                    <a href="{{ route('developer.cooperative-extraction.index') }}" class="btn btn-developer">
                        Extraire les coopératives
                    </a>
                </div>
            </div>

            <!-- Farmer Extraction -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-users tool-icon"></i>
                    <h3>Extraction des producteurs pré-enregistrés</h3>
                    <p class="text-muted">Extraire la liste des producteurs pré-enregistrés (tous, par coopérative ou délégation)</p>
                    <a href="{{ route('developer.farmer-extraction.index') }}" class="btn btn-developer">
                        Extraire les producteurs
                    </a>
                </div>
            </div>

            <!-- Payment Extraction -->
            <div class="col-md-6 col-lg-4">
                <div class="text-center developer-card">
                    <i class="fas fa-money-bill-wave tool-icon"></i>
                    <h3>Extraction des paiements en attente </h3>
                    <p class="text-muted">Extraire la liste des paiements en attente (IMPAYE) par coopérative ou délégation</p>
                    <a href="{{ route('developer.payment-extraction.index') }}" class="btn btn-developer">
                        Extraire les paiements
                    </a>
                </div>
            </div>
        </div>

        <!-- Quick Links Section -->
        <div class="mt-5 row">
            <div class="col-lg-6">
                <div class="developer-card">
                    <h4 class="mb-4">
                        <i class="fas fa-link me-2"></i>
                        Accès rapide
                    </h4>
                    <a href="{{ route('dev.password.reset') }}" class="quick-link" target="_self">
                        <i class="fas fa-key"></i> Outil de réinitialisation de mot de passe
                    </a>
                    <a href="{{ route('agribusiness.stats') }}" class="quick-link" target="_self">
                        <i class="fas fa-chart-bar"></i> Statistiques d'agribusiness
                    </a>
                    <a href="{{ route('support.tickets.visualization') }}" class="quick-link" target="_self">
                        <i class="fas fa-ticket-alt"></i> Visualisation des tickets de support
                    </a>
                    <a href="{{ route('backend.logs.authentification') }}" class="quick-link" target="_self">
                        <i class="fas fa-sign-in-alt"></i> Journaux d'authentification
                    </a>
                    <a href="{{ route('developer.ccc.agrements') }}" class="quick-link" target="_self">
                        <i class="fas fa-scale-balanced"></i> État des agréments CCC
                    </a>
                    <a href="{{ route('developer.duplicate.checker') }}" class="quick-link" target="_self">
                        <i class="fas fa-copy"></i> Vérificateur d'achats en double
                    </a>
                    <a href="{{ route('developer.duplicate.items') }}" class="quick-link" target="_self">
                        <i class="fas fa-barcode"></i> Vérificateur d'articles d'achat en double
                    </a>
                    <a href="{{ route('developer.retrait-scelles') }}" class="quick-link" target="_self">
                        <i class="fas fa-box-open"></i> Retrait de scellés
                    </a>
                    <a href="{{ route('developer.sealed-duplicates') }}" class="quick-link" target="_self">
                        <i class="fas fa-clone"></i> Analyseur de doublons scellés
                    </a>
                    <a href="{{ route('developer.depot-vente.checker') }}" class="quick-link" target="_self">
                        <i class="fas fa-hand-holding-usd"></i> Vérificateur Dépôt-Vente
                    </a>
                    <a href="{{ route('developer.paiement-failed.checker') }}" class="quick-link" target="_self">
                        <i class="fas fa-exclamation-triangle"></i> Vérificateur Paiements Échoués
                    </a>
                    <a href="{{ route('developer.sealed-range.import.index') }}" class="quick-link" target="_self">
                        <i class="fas fa-file-import"></i> Import massif des scellés
                    </a>
                    <a href="{{ route('developer.sealed-range.visualization') }}" class="quick-link" target="_self">
                        <i class="fas fa-chart-bar"></i> Plages de scellés par délégation
                    </a>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="developer-card">
                    <h4 class="mb-4">
                        <i class="fas fa-info-circle me-2"></i>
                        Informations sur l'environnement
                    </h4>
                    <table class="table table-sm">
                        <tbody>
                            <tr>
                                <td><strong>Version PHP :</strong></td>
                                <td>{{ phpversion() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Version Laravel :</strong></td>
                                <td>{{ app()->version() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Environnement :</strong></td>
                                <td>{{ app()->environment() }}</td>
                            </tr>
                            <tr>
                                <td><strong>Mode débogage :</strong></td>
                                <td>{{ config('app.debug') ? 'Activé' : 'Désactivé' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- System Information Modal -->
    <div class="modal fade" id="systemInfoModal" tabindex="-1" aria-labelledby="systemInfoModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                    <h5 class="modal-title" id="systemInfoModalLabel">
                        <i class="fas fa-server me-2"></i>
                        Informations système
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="systemInfoContent">
                    <div class="py-5 text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Chargement...</span>
                        </div>
                        <p class="mt-3">Chargement des informations système...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
                    <button type="button" class="btn btn-primary" onclick="loadSystemInfo()">
                        <i class="fas fa-sync-alt me-1"></i> Actualiser
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="px-4 pb-4 mt-5 container-fluid">
        <div class="text-center text-white">
            <p class="mb-0">
                <i class="fas fa-code me-2"></i>
                Tableau de bord développeur SETBC - {{ date('Y') }}
            </p>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Zip Functionality Script -->
    <script>
        let pollingInterval = null;
        let currentProcessId = null;

        document.getElementById('zipForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const delegation = document.getElementById('delegationSelect').value;
            if (!delegation) {
                alert('Veuillez sélectionner une délégation');
                return;
            }

            // Show output container
            document.getElementById('outputContainer').style.display = 'block';
            document.getElementById('outputText').innerHTML = '';
            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-info"><i class="fas fa-spinner fa-spin me-1"></i> Running...</span>';

            // Disable form
            document.getElementById('zipBtn').disabled = true;
            document.getElementById('delegationSelect').disabled = true;
            document.getElementById('zipBtn').innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Traitement...';

            // Get CSRF token
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // Start the zip process
            fetch('{{ route("developer.zip.execute") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ delegation: delegation })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    currentProcessId = data.process_id;
                    appendOutput('> Starting zip process for delegation: ' + delegation + '\n');
                    appendOutput('> Process ID: ' + data.process_id + '\n\n');

                    // Start polling for output
                    startPolling();
                } else {
                    appendOutput('Error: ' + data.message + '\n');
                    resetForm();
                }
            })
            .catch(error => {
                appendOutput('Error: ' + error.message + '\n');
                resetForm();
            });
        });

        function startPolling() {
            if (pollingInterval) {
                clearInterval(pollingInterval);
            }

            pollingInterval = setInterval(function() {
                if (!currentProcessId) return;

                fetch('{{ route("developer.zip.output") }}?process_id=' + currentProcessId, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                })
                .then(response => response.json())
                .then(data => {
                    // Update output regardless of success status
                    if (data.output) {
                        document.getElementById('outputText').innerHTML = data.output;
                    }

                    // Show debug info in console (only in development)
                    if (data.debug) {
                        console.log('Debug info:', data.debug);
                    }

                    // Auto scroll to bottom
                    const outputConsole = document.getElementById('outputConsole');
                    outputConsole.scrollTop = outputConsole.scrollHeight;

                    // Check if completed
                    if (data.completed) {
                        clearInterval(pollingInterval);

                        // Determine status based on output content
                        const hasError = data.output && (data.output.includes('Error:') || data.output.includes('error') || data.output.includes('failed'));

                        if (hasError) {
                            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-danger"><i class="fas fa-times me-1"></i> Échec</span>';
                        } else if (!data.success) {
                            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-warning"><i class="fas fa-exclamation-triangle me-1"></i> ' + (data.message || 'Unknown error') + '</span>';
                        } else {
                            document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-success"><i class="fas fa-check me-1"></i> Terminé</span>';
                        }

                        resetForm();
                    }
                })
                .catch(error => {
                    console.error('Polling error:', error);
                    appendOutput('\n\nConnection error: ' + error.message);
                    clearInterval(pollingInterval);
                    document.getElementById('statusIndicator').innerHTML = '<span class="badge bg-danger"><i class="fas fa-times me-1"></i> Erreur de connexion</span>';
                    resetForm();
                });
            }, 1000); // Poll every 1 second
        }

        function appendOutput(text) {
            const outputText = document.getElementById('outputText');
            outputText.innerHTML += text;

            // Auto scroll to bottom
            const outputConsole = document.getElementById('outputConsole');
            outputConsole.scrollTop = outputConsole.scrollHeight;
        }

        function resetForm() {
            document.getElementById('zipBtn').disabled = false;
            document.getElementById('delegationSelect').disabled = false;
            document.getElementById('zipBtn').innerHTML = '<i class="fas fa-play me-2"></i> Démarrer l\'archivage';
        }

        function clearOutput() {
            document.getElementById('outputText').innerHTML = '';
            document.getElementById('outputContainer').style.display = 'none';

            if (pollingInterval) {
                clearInterval(pollingInterval);
                pollingInterval = null;
            }

            currentProcessId = null;
        }

        // System Information Functions
        function loadSystemInfo() {
            const content = document.getElementById('systemInfoContent');
            content.innerHTML = `
                <div class="py-5 text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-3">Chargement des informations système...</p>
                </div>
            `;

            fetch('{{ route("developer.system.info") }}', {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displaySystemInfo(data.system_info);
                } else {
                    content.innerHTML = '<div class="alert alert-danger">Échec du chargement des informations système</div>';
                }
            })
            .catch(error => {
                content.innerHTML = '<div class="alert alert-danger">Error: ' + error.message + '</div>';
            });
        }

        function displaySystemInfo(info) {
            const content = document.getElementById('systemInfoContent');

            let html = '';

            // CPU Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-primary">
                        <i class="fas fa-microchip me-2"></i> CPU Information
                    </div>
                    <div class="card-body">
                        <div class="mb-3 row">
                            <div class="col-md-4">
                                <strong>Model:</strong> ${info.cpu.model}
                            </div>
                            <div class="col-md-4">
                                <strong>Cores:</strong> ${info.cpu.cores}
                            </div>
                            <div class="col-md-4">
                                <strong>Usage:</strong> ${info.cpu.usage_percent}%
                            </div>
                        </div>
                        ${info.cpu.usage_percent > 0 ? `
                        <div class="mb-3 progress" style="height: 25px;">
                            <div class="progress-bar ${info.cpu.usage_percent > 80 ? 'bg-danger' : info.cpu.usage_percent > 60 ? 'bg-warning' : 'bg-success'}"
                                 role="progressbar"
                                 style="width: ${info.cpu.usage_percent}%"
                                 aria-valuenow="${info.cpu.usage_percent}"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                                ${info.cpu.usage_percent}%
                            </div>
                        </div>
                        ` : ''}
                        ${info.cpu.core_usage && Object.keys(info.cpu.core_usage).length > 0 ? `
                        <div class="mb-2 row">
                            <div class="col-12">
                                <small><strong>Breakdown:</strong> User: ${info.cpu.core_usage.user}%, System: ${info.cpu.core_usage.system}%, Idle: ${info.cpu.core_usage.idle}%</small>
                            </div>
                        </div>
                        ` : ''}
                        ${info.cpu.load_average && typeof info.cpu.load_average === 'object' ? `
                        <div class="row">
                            <div class="col-12">
                                <strong>Load Average:</strong>
                                1 min: ${info.cpu.load_average['1_min']},
                                5 min: ${info.cpu.load_average['5_min']},
                                15 min: ${info.cpu.load_average['15_min']}
                            </div>
                        </div>
                        ` : ''}
                    </div>
                </div>
            `;

            // Memory Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-success">
                        <i class="fas fa-memory me-2"></i> Memory Information
                    </div>
                    <div class="card-body">
                        ${info.memory.system && Object.keys(info.memory.system).length > 0 ? `
                        <h6 class="mb-3">System Memory</h6>
                        <div class="mb-2 row">
                            <div class="col-md-3">
                                <strong>Total:</strong> ${info.memory.system.total || 'N/A'}
                            </div>
                            <div class="col-md-3">
                                <strong>Used:</strong> ${info.memory.system.used || 'N/A'}
                            </div>
                            <div class="col-md-3">
                                <strong>Free:</strong> ${info.memory.system.free || 'N/A'}
                            </div>
                            <div class="col-md-3">
                                <strong>Usage:</strong> ${info.memory.system.usage_percent || 0}%
                            </div>
                        </div>
                        ${info.memory.system.usage_percent ? `
                        <div class="mb-3 progress" style="height: 25px;">
                            <div class="progress-bar ${info.memory.system.usage_percent > 80 ? 'bg-danger' : info.memory.system.usage_percent > 60 ? 'bg-warning' : 'bg-success'}"
                                 role="progressbar"
                                 style="width: ${info.memory.system.usage_percent}%"
                                 aria-valuenow="${info.memory.system.usage_percent}"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                                ${info.memory.system.usage_percent}%
                            </div>
                        </div>
                        ` : ''}
                        <hr>
                        <h6 class="mb-3">PHP Memory</h6>
                        ` : ''}
                        <div class="row">
                            <div class="col-md-4">
                                <strong>Current Usage:</strong> ${info.memory.php_current_usage}
                            </div>
                            <div class="col-md-4">
                                <strong>Peak Usage:</strong> ${info.memory.php_peak_usage}
                            </div>
                            <div class="col-md-4">
                                <strong>Limit:</strong> ${info.memory.php_limit}
                            </div>
                        </div>
                    </div>
                </div>
            `;

            // Disk Information
            html += `
                <div class="mb-3 card">
                    <div class="card-header bg-warning text-dark">
                        <i class="fas fa-hdd me-2"></i> Disk Information
                    </div>
                    <div class="card-body">
                        <div class="mb-2 row">
                            <div class="col-md-3">
                                <strong>Total:</strong> ${info.disk.total}
                            </div>
                            <div class="col-md-3">
                                <strong>Used:</strong> ${info.disk.used}
                            </div>
                            <div class="col-md-3">
                                <strong>Free:</strong> ${info.disk.free}
                            </div>
                            <div class="col-md-3">
                                <strong>Usage:</strong> ${info.disk.usage_percent}%
                            </div>
                        </div>
                        <div class="progress" style="height: 25px;">
                            <div class="progress-bar ${info.disk.usage_percent > 80 ? 'bg-danger' : info.disk.usage_percent > 60 ? 'bg-warning' : 'bg-success'}"
                                 role="progressbar"
                                 style="width: ${info.disk.usage_percent}%"
                                 aria-valuenow="${info.disk.usage_percent}"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                                ${info.disk.usage_percent}%
                            </div>
                        </div>
                        <small class="text-muted">Path: ${info.disk.path}</small>
                    </div>
                </div>
            `;

            // Storage Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-info">
                        <i class="fas fa-database me-2"></i> Storage Information
                    </div>
                    <div class="card-body">
                        <div class="mb-2 row">
                            <div class="col-md-3">
                                <strong>Total:</strong> ${info.storage.total}
                            </div>
                            <div class="col-md-3">
                                <strong>Used:</strong> ${info.storage.used}
                            </div>
                            <div class="col-md-3">
                                <strong>Free:</strong> ${info.storage.free}
                            </div>
                            <div class="col-md-3">
                                <strong>Usage:</strong> ${info.storage.usage_percent}%
                            </div>
                        </div>
                        <div class="progress" style="height: 25px;">
                            <div class="progress-bar ${info.storage.usage_percent > 80 ? 'bg-danger' : info.storage.usage_percent > 60 ? 'bg-warning' : 'bg-success'}"
                                 role="progressbar"
                                 style="width: ${info.storage.usage_percent}%"
                                 aria-valuenow="${info.storage.usage_percent}"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                                ${info.storage.usage_percent}%
                            </div>
                        </div>
                        <small class="text-muted">Path: ${info.storage.path}</small>
                    </div>
                </div>
            `;

            // PHP Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-secondary">
                        <i class="fab fa-php me-2"></i> PHP Configuration
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-striped">
                            <tbody>
                                <tr>
                                    <td><strong>Version:</strong></td>
                                    <td>${info.php.version}</td>
                                </tr>
                                <tr>
                                    <td><strong>Memory Limit:</strong></td>
                                    <td>${info.php.memory_limit}</td>
                                </tr>
                                <tr>
                                    <td><strong>Max Execution Time:</strong></td>
                                    <td>${info.php.max_execution_time}s</td>
                                </tr>
                                <tr>
                                    <td><strong>Upload Max Filesize:</strong></td>
                                    <td>${info.php.upload_max_filesize}</td>
                                </tr>
                                <tr>
                                    <td><strong>Post Max Size:</strong></td>
                                    <td>${info.php.post_max_size}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            // Laravel Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-danger">
                        <i class="fab fa-laravel me-2"></i> Laravel Configuration
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-striped">
                            <tbody>
                                <tr>
                                    <td><strong>Version:</strong></td>
                                    <td>${info.laravel.version}</td>
                                </tr>
                                <tr>
                                    <td><strong>Environment:</strong></td>
                                    <td><span class="badge ${info.laravel.environment === 'production' ? 'bg-danger' : 'bg-success'}">${info.laravel.environment}</span></td>
                                </tr>
                                <tr>
                                    <td><strong>Debug Mode:</strong></td>
                                    <td><span class="badge ${info.laravel.debug_mode === 'Enabled' ? 'bg-warning' : 'bg-success'}">${info.laravel.debug_mode}</span></td>
                                </tr>
                                <tr>
                                    <td><strong>Timezone:</strong></td>
                                    <td>${info.laravel.timezone}</td>
                                </tr>
                                <tr>
                                    <td><strong>Locale:</strong></td>
                                    <td>${info.laravel.locale}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            // Database Information
            html += `
                <div class="mb-3 card">
                    <div class="text-white card-header bg-dark">
                        <i class="fas fa-database me-2"></i> Database Information
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-striped">
                            <tbody>
                                <tr>
                                    <td><strong>Connection:</strong></td>
                                    <td>${info.database.connection}</td>
                                </tr>
                                <tr>
                                    <td><strong>Driver:</strong></td>
                                    <td>${info.database.driver}</td>
                                </tr>
                                <tr>
                                    <td><strong>Host:</strong></td>
                                    <td>${info.database.host}</td>
                                </tr>
                                <tr>
                                    <td><strong>Database:</strong></td>
                                    <td>${info.database.database}</td>
                                </tr>
                                ${info.database.size ? `
                                <tr>
                                    <td><strong>Size:</strong></td>
                                    <td>${info.database.size}</td>
                                </tr>
                                ` : ''}
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            // Server Information
            html += `
                <div class="mb-3 card">
                    <div class="card-header" style="background: #667eea; color: white;">
                        <i class="fas fa-server me-2"></i> Server Information
                    </div>
                    <div class="card-body">
                        <table class="table table-sm table-striped">
                            <tbody>
                                <tr>
                                    <td><strong>Software:</strong></td>
                                    <td>${info.server.software}</td>
                                </tr>
                                <tr>
                                    <td><strong>Protocol:</strong></td>
                                    <td>${info.server.protocol}</td>
                                </tr>
                                <tr>
                                    <td><strong>Operating System:</strong></td>
                                    <td>${info.server.os}</td>
                                </tr>
                                <tr>
                                    <td><strong>Hostname:</strong></td>
                                    <td>${info.server.hostname}</td>
                                </tr>
                                <tr>
                                    <td><strong>Server Time:</strong></td>
                                    <td>${info.uptime.server_time}</td>
                                </tr>
                                <tr>
                                    <td><strong>Timezone:</strong></td>
                                    <td>${info.uptime.timezone}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            `;

            content.innerHTML = html;
        }
    </script>
</body>
</html>
