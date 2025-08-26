<div>
    <div class="container-fluid">
        <div class="row mb-4">
            <div class="col-12">
                <h2 class="h3 mb-3">Tableau de Bord - Monitoring des Activités</h2>
                
                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label for="dateFrom" class="form-label">Date Début</label>
                                <input type="date" wire:model="dateFrom" id="dateFrom" class="form-control">
                            </div>
                            <div class="col-md-3">
                                <label for="dateTo" class="form-label">Date Fin</label>
                                <input type="date" wire:model="dateTo" id="dateTo" class="form-control">
                            </div>
                            <div class="col-md-2">
                                <label for="departement" class="form-label">Département</label>
                                <select wire:model="selectedDepartement" id="departement" class="form-select">
                                    <option value="">Tous</option>
                                    <option value="ABIDJAN">Abidjan</option>
                                    <option value="BOUAKE">Bouaké</option>
                                    <option value="YAMOUSSOUKRO">Yamoussoukro</option>
                                    <option value="SAN_PEDRO">San-Pédro</option>
                                    <option value="KORHOGO">Korhogo</option>
                                    <option value="DALOA">Daloa</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="status" class="form-label">Status</label>
                                <select wire:model="selectedStatus" id="status" class="form-select">
                                    <option value="">Tous</option>
                                    <option value="success">Succès</option>
                                    <option value="failed">Échec</option>
                                    <option value="pending">En attente</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">&nbsp;</label>
                                <button wire:click="resetFilters" class="btn btn-outline-secondary d-block">
                                    Reset Filtres
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-xl-3 col-md-6 mb-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold mb-1">Total Activités</div>
                                <div class="h5 mb-0">{{ number_format($stats['total_activities']) }}</div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-chart-line fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold mb-1">Succès</div>
                                <div class="h5 mb-0">{{ number_format($stats['successful_activities']) }}</div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-check-circle fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-3">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold mb-1">Échecs</div>
                                <div class="h5 mb-0">{{ number_format($stats['failed_activities']) }}</div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-times-circle fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 mb-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <div class="row no-gutters align-items-center">
                            <div class="col mr-2">
                                <div class="text-xs font-weight-bold mb-1">Taux de Succès</div>
                                <div class="h5 mb-0">{{ $stats['success_rate'] }}%</div>
                            </div>
                            <div class="col-auto">
                                <i class="fas fa-percentage fa-2x text-white-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <!-- Activity by Type -->
            <div class="col-xl-6 col-lg-6">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Activités par Type</h6>
                    </div>
                    <div class="card-body">
                        @if($activityByType->count() > 0)
                            @foreach($activityByType->take(10) as $activity)
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between">
                                        <span class="small">{{ $activityLabels[$activity->activity_type] ?? $activity->activity_type }}</span>
                                        <span class="small font-weight-bold">{{ $activity->count }}</span>
                                    </div>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-primary" style="width: {{ ($activity->count / $activityByType->max('count')) * 100 }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <p class="text-center text-muted">Aucune activité trouvée pour la période sélectionnée</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Top Users -->
            <div class="col-xl-6 col-lg-6">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Utilisateurs les Plus Actifs</h6>
                    </div>
                    <div class="card-body">
                        @if($topUsers->count() > 0)
                            @foreach($topUsers->take(10) as $userActivity)
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between">
                                        <span class="small">
                                            {{ $userActivity->user->firstname ?? 'N/A' }} {{ $userActivity->user->lastname ?? '' }}
                                            <small class="text-muted">({{ $userActivity->user->username ?? 'N/A' }})</small>
                                        </span>
                                        <span class="small font-weight-bold">{{ $userActivity->activity_count }}</span>
                                    </div>
                                    <div class="progress progress-sm">
                                        <div class="progress-bar bg-success" style="width: {{ ($userActivity->activity_count / $topUsers->max('activity_count')) * 100 }}%"></div>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <p class="text-center text-muted">Aucune activité utilisateur trouvée</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Hourly Activity Chart -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Activité par Heure</h6>
                    </div>
                    <div class="card-body">
                        @if($hourlyActivity->count() > 0)
                            <div class="row">
                                @for($hour = 0; $hour < 24; $hour++)
                                    @php
                                        $hourData = $hourlyActivity->firstWhere('hour', $hour);
                                        $count = $hourData ? $hourData->count : 0;
                                        $maxCount = $hourlyActivity->max('count') ?: 1;
                                        $heightPercent = ($count / $maxCount) * 100;
                                    @endphp
                                    <div class="col-1 text-center">
                                        <div style="height: 100px; position: relative; display: flex; align-items: end;">
                                            <div class="bg-primary w-100" style="height: {{ $heightPercent }}%; min-height: {{ $count > 0 ? '5px' : '0px' }};"></div>
                                        </div>
                                        <small class="text-muted">{{ sprintf('%02d', $hour) }}h</small>
                                        @if($count > 0)
                                            <br><small class="font-weight-bold">{{ $count }}</small>
                                        @endif
                                    </div>
                                @endfor
                            </div>
                        @else
                            <p class="text-center text-muted">Aucune donnée d'activité horaire disponible</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Activities Table -->
        <div class="row">
            <div class="col-12">
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">Activités Récentes</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped">
                                <thead>
                                    <tr>
                                        <th>Date/Heure</th>
                                        <th>Utilisateur</th>
                                        <th>Type d'Activité</th>
                                        <th>Status</th>
                                        <th>Département</th>
                                        <th>IP</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($recentActivities as $activity)
                                        <tr>
                                            <td>{{ $activity->created_at->format('d/m/Y H:i:s') }}</td>
                                            <td>
                                                {{ $activity->user->firstname ?? 'N/A' }} {{ $activity->user->lastname ?? '' }}
                                                <br><small class="text-muted">{{ $activity->user->username ?? 'N/A' }}</small>
                                            </td>
                                            <td>
                                                <span class="badge badge-info">
                                                    {{ $activityLabels[$activity->activity_type] ?? $activity->activity_type }}
                                                </span>
                                            </td>
                                            <td>
                                                @if($activity->status === 'success')
                                                    <span class="badge badge-success">Succès</span>
                                                @elseif($activity->status === 'failed')
                                                    <span class="badge badge-danger">Échec</span>
                                                @else
                                                    <span class="badge badge-warning">En attente</span>
                                                @endif
                                            </td>
                                            <td>{{ $activity->departement ?? 'N/A' }}</td>
                                            <td><small>{{ $activity->ip_address ?? 'N/A' }}</small></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">Aucune activité récente trouvée</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        
                        <!-- Pagination -->
                        @if($recentActivities->hasPages())
                            <div class="d-flex justify-content-center">
                                {{ $recentActivities->links() }}
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .progress-sm {
            height: 0.5rem;
        }
        .text-xs {
            font-size: 0.7rem;
        }
        .badge-info {
            background-color: #17a2b8;
        }
        .badge-success {
            background-color: #28a745;
        }
        .badge-danger {
            background-color: #dc3545;
        }
        .badge-warning {
            background-color: #ffc107;
            color: #212529;
        }
    </style>
</div>
