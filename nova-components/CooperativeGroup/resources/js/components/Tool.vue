<template>
  <div class="cooperative-group-tool">
    <!-- Header Section -->
    <div class="header-section">
      <div class="header-content">
        <div class="header-info">
          <h1 class="header-title">
            <svg class="header-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
            </svg>
            Gestion des Groupes de Coopératives
          </h1>
          <p class="header-subtitle">
            Organisez et analysez vos coopératives par groupes pour un meilleur suivi des performances
          </p>
        </div>
        <div class="header-actions">
          <button @click="showCreateModal = true" class="btn-primary">
            <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Nouveau Groupe
          </button>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
      <!-- Groups Grid -->
      <div v-if="groups.length === 0" class="empty-state">
        <div class="empty-state-content">
          <svg class="empty-state-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" 
                  d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
          </svg>
          <h3 class="empty-state-title">Aucun groupe créé</h3>
          <p class="empty-state-description">Commencez par créer votre premier groupe de coopératives</p>
          <button @click="showCreateModal = true" class="btn-outline">
            Créer un groupe
          </button>
        </div>
      </div>

      <div v-else class="groups-grid">
        <div v-for="group in groups" :key="group.id" class="group-card">
          <div class="group-card-header">
            <div class="group-info">
              <h3 class="group-title">{{ group.name }}</h3>
              <p v-if="group.description" class="group-description">{{ group.description }}</p>
            </div>
            <div class="group-menu">
              <button @click="toggleGroupMenu(group.id)" class="menu-button">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01"/>
                </svg>
              </button>
              <div v-if="activeGroupMenu === group.id" class="menu-dropdown">
                <button @click="viewGroupCooperatives(group)" class="menu-item">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                  </svg>
                  Voir les coopératives
                </button>
                <button @click="manageGroup(group)" class="menu-item">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                  </svg>
                  Gérer
                </button>
                <button @click="viewAnalytics(group)" class="menu-item">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                  </svg>
                  Analyses
                </button>
                <button @click="deleteGroup(group.id)" class="menu-item danger">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                  </svg>
                  Supprimer
                </button>
              </div>
            </div>
          </div>

          <div class="group-stats">
            <div class="stat-item">
              <div class="stat-value">{{ group.cooperatives.length }}</div>
              <div class="stat-label">Coopératives</div>
            </div>
            <div class="stat-item">
              <div class="stat-value">{{ formatDate(group.created_at) }}</div>
              <div class="stat-label">Créé le</div>
            </div>
          </div>

          <div class="group-actions">
            <button @click="manageGroup(group)" class="btn-secondary">
              <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 100 4m0-4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 100 4m0-4v2m0-6V4"/>
              </svg>
              Gérer
            </button>
            <button @click="viewGroupCooperatives(group)" class="btn-outline">
              <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
              </svg>
              Voir ({{ group.cooperatives.length }})
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Create Group Modal -->
    <div v-if="showCreateModal" class="modal-overlay" @click="showCreateModal = false">
      <div class="modal" @click.stop>
        <div class="modal-header">
          <h2 class="modal-title">Créer un nouveau groupe</h2>
          <button @click="showCreateModal = false" class="modal-close">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        
        <form @submit.prevent="createGroup" class="modal-body">
          <div class="form-group">
            <label class="form-label">Nom du groupe</label>
            <input v-model="newGroup.name" type="text" required class="form-input" 
                   placeholder="Ex: Coopératives Zone Nord"/>
          </div>
          
          <div class="form-group">
            <label class="form-label">Description</label>
            <textarea v-model="newGroup.description" class="form-textarea" rows="3" 
                      placeholder="Description optionnelle du groupe..."></textarea>
          </div>
        </form>
        
        <div class="modal-footer">
          <button type="button" @click="showCreateModal = false" class="btn-secondary">
            Annuler
          </button>
          <button @click="createGroup" :disabled="loading" class="btn-primary">
            <span v-if="loading" class="loading-spinner"></span>
            {{ loading ? 'Création...' : 'Créer le groupe' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Group Cooperatives View Modal -->
    <div v-if="showCooperativesView" class="modal-overlay" @click="closeCooperativesView">
      <div class="modal large" @click.stop>
        <div class="modal-header">
          <div>
            <h2 class="modal-title">{{ selectedGroup && selectedGroup.name }}</h2>
            <p class="modal-subtitle">{{ cooperativeDetails.length }} coopératives assignées</p>
          </div>
          <button @click="closeCooperativesView" class="modal-close">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>
        
        <div class="modal-body">
          <div v-if="cooperativeDetails.length === 0" class="empty-state-small">
            <svg class="empty-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/>
            </svg>
            <h3>Aucune coopérative assignée</h3>
            <p>Ce groupe ne contient pas encore de coopératives</p>
            <button @click="closeCooperativesViewAndManage()" class="btn-primary">
              Ajouter des coopératives
            </button>
          </div>

          <div v-else class="cooperatives-table-container">
            <div class="table-header">
              <div class="table-search">
                <svg class="search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input v-model="cooperativeSearch" type="text" placeholder="Rechercher une coopérative..." 
                       class="search-input"/>
              </div>
              <button @click="closeCooperativesViewAndManage()" class="btn-secondary">
                <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                </svg>
                Ajouter
              </button>
            </div>

            <div class="cooperatives-table">
              <div class="table-row table-header-row">
                <div class="table-cell">Nom</div>
                <div class="table-cell">Référence</div>
                <div class="table-cell">Délégation</div>
                <div class="table-cell">Actions</div>
              </div>

              <div v-for="coop in filteredCooperatives" :key="coop.id" class="table-row">
                <div class="table-cell">
                  <div class="cooperative-info">
                    <div class="cooperative-avatar">
                      {{ coop.name.charAt(0).toUpperCase() }}
                    </div>
                    <div>
                      <div class="cooperative-name">{{ coop.name }}</div>
                    </div>
                  </div>
                </div>
                <div class="table-cell">
                  <span class="reference-badge">{{ coop.reference }}</span>
                </div>
                <div class="table-cell">
                  <span class="delegation-name">{{ (coop.delegation && coop.delegation.delegation_name) || 'N/A' }}</span>
                </div>
                <div class="table-cell">
                  <button @click="removeCooperativeFromGroup(coop.id)" class="btn-danger-small">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Management Modal -->
    <div v-if="showManageModal" class="modal-overlay" @click="closeManageModal">
      <div class="modal large" @click.stop>
        <div class="modal-header">
          <div>
            <h2 class="modal-title">{{ selectedGroup.name }}</h2>
            <p class="modal-subtitle">Gestion du groupe</p>
          </div>
          <button @click="closeManageModal" class="modal-close">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <div class="modal-tabs">
          <button @click="activeTab = 'upload'" :class="['tab', { active: activeTab === 'upload' }]">
            <svg class="tab-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
            </svg>
            Import Excel
          </button>
          <button @click="activeTab = 'analytics'" :class="['tab', { active: activeTab === 'analytics' }]">
            <svg class="tab-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            Analyses
          </button>
        </div>

        <!-- Upload Tab -->
        <div v-if="activeTab === 'upload'" class="modal-body">
          <div class="upload-section">
            <div class="upload-info">
              <h4>Importer des coopératives via Excel</h4>
              <p>Le fichier Excel doit contenir les références des coopératives dans la première colonne.</p>
            </div>
            
            <div class="upload-area" :class="{ 'drag-over': isDragOver }" 
                 @dragover.prevent="isDragOver = true" 
                 @dragleave.prevent="isDragOver = false"
                 @drop.prevent="handleFileDrop">
              <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" @change="handleFileSelect" class="hidden" />
              
              <div v-if="!selectedFile" class="upload-prompt">
                <svg class="upload-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
                <p class="upload-title">Glissez votre fichier ici ou cliquez pour sélectionner</p>
                <p class="upload-subtitle">Formats acceptés: .xlsx, .xls, .csv (max 10MB)</p>
                <button @click="$refs.fileInput.click()" class="btn-primary">
                  Sélectionner un fichier
                </button>
              </div>
              
              <div v-else class="file-selected">
                <div class="file-info">
                  <svg class="file-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                  <div>
                    <p class="file-name">{{ selectedFile.name }}</p>
                    <p class="file-size">{{ formatFileSize(selectedFile.size) }}</p>
                  </div>
                </div>
                <div class="file-actions">
                  <button @click="uploadFile" :disabled="uploading" class="btn-primary">
                    <span v-if="uploading" class="loading-spinner"></span>
                    {{ uploading ? 'Upload...' : 'Importer' }}
                  </button>
                  <button @click="selectedFile = null" class="btn-secondary">Annuler</button>
                </div>
              </div>
            </div>
            
            <div v-if="uploadResult" class="upload-result">
              <div v-if="uploadResult.success" class="alert alert-success">
                <svg class="alert-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                {{ uploadResult.message }}
              </div>
              <div v-if="uploadResult.errors && uploadResult.errors.length" class="alert alert-error">
                <svg class="alert-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div>
                  <p>Erreurs détectées:</p>
                  <ul class="error-list">
                    <li v-for="error in uploadResult.errors" :key="error">{{ error }}</li>
                  </ul>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Analytics Tab -->
        <div v-if="activeTab === 'analytics'" class="modal-body">
          <!-- Date Range Controls -->
          <div class="date-controls">
            <div class="date-control-group">
              <label class="date-label">Date de début</label>
              <input v-model="dateRange.from" type="date" class="date-input" 
                     placeholder="Sélectionner une date"/>
            </div>
            <div class="date-control-group">
              <label class="date-label">Date de fin</label>
              <input v-model="dateRange.to" type="date" class="date-input" 
                     placeholder="Sélectionner une date"/>
            </div>
            <button @click="applyDateFilter" class="btn-primary date-apply">
              <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
              </svg>
              Filtrer
            </button>
            <button @click="clearDateFilter" class="btn-secondary date-clear">
              <svg class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
              Effacer
            </button>
          </div>
          
          <div v-if="analytics" class="analytics-section">
            <div class="analytics-grid">
              <div class="metric-card">
                <div class="metric-icon metric-icon-primary">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"/>
                  </svg>
                </div>
                <div class="metric-content">
                  <div class="metric-value">{{ formatCurrency(analytics.total_purchases_cash) }}</div>
                  <div class="metric-label">Achats en Espèces</div>
                </div>
              </div>

              <div class="metric-card">
                <div class="metric-icon metric-icon-success">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                  </svg>
                </div>
                <div class="metric-content">
                  <div class="metric-value">{{ analytics.total_purchases_count }}</div>
                  <div class="metric-label">Nombre d'Achats</div>
                </div>
              </div>

              <div class="metric-card">
                <div class="metric-icon metric-icon-info">
                  <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                  </svg>
                </div>
                <div class="metric-content">
                  <div class="metric-value">{{ analytics.total_cooperatives }}</div>
                  <div class="metric-label">Coopératives</div>
                </div>
              </div>
            </div>

            <!-- Cash Payment Calculation Section -->
            <div class="cash-payment-section">
              <div class="cash-payment-card">
                <div class="cash-payment-header">
                  <h4 class="cash-payment-title">
                    <svg class="cash-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    Calcul des Paiements en Espèces
                  </h4>
                  <p class="cash-payment-description">
                    Calculer le montant total des achats payés en espèces pour toutes les coopératives du groupe
                  </p>
                </div>
                
                <div class="cash-payment-body">
                  <button @click="calculateCashPayments" :disabled="loadingCashPayment" class="btn-primary cash-calculate-btn">
                    <span v-if="loadingCashPayment" class="loading-spinner"></span>
                    <svg v-else class="btn-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    {{ loadingCashPayment ? 'Calcul en cours...' : 'Calculer le Total' }}
                  </button>
                  
                  <div v-if="cashPaymentTotal !== null" class="cash-payment-result">
                    <div class="cash-payment-result-label">Montant Total Payé en Espèces</div>
                    <div class="cash-payment-result-value">{{ formatCurrency(cashPaymentTotal) }}</div>
                    <div v-if="dateRange.from || dateRange.to" class="cash-payment-period">
                      <svg class="period-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                      </svg>
                      <span>
                        {{ dateRange.from ? 'Du ' + formatDate(dateRange.from) : '' }}
                        {{ dateRange.to ? ' au ' + formatDate(dateRange.to) : '' }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div v-if="analytics.cooperative_breakdown && analytics.cooperative_breakdown.length" class="breakdown-section">
              <h4 class="breakdown-title">Répartition par Coopérative</h4>
              <div class="breakdown-table">
                <div v-for="item in analytics.cooperative_breakdown" :key="item.cooperative_id" class="breakdown-row">
                  <div class="breakdown-info">
                    <div class="breakdown-name">{{ item.cooperative_name }}</div>
                    <div class="breakdown-count">{{ item.count }} achats</div>
                  </div>
                  <div class="breakdown-amount">{{ formatCurrency(item.total_amount) }}</div>
                </div>
              </div>
            </div>
          </div>
          
          <div v-else class="analytics-empty">
            <svg class="analytics-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
            <h3>Analyses des performances</h3>
            <p>Cliquez pour charger les données analytiques de ce groupe</p>
            <button @click="loadAnalytics" class="btn-primary">Charger les analyses</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  data: function() {
    return {
      groups: [],
      selectedGroup: null,
      showCreateModal: false,
      showCooperativesView: false,
      showManageModal: false,
      activeTab: 'upload',
      activeGroupMenu: null,
      loading: false,
      uploading: false,
      selectedFile: null,
      uploadResult: null,
      analytics: null,
      cooperativeDetails: [],
      cooperativeSearch: '',
      isDragOver: false,
      newGroup: {
        name: '',
        description: ''
      },
      dateRange: {
        from: '',
        to: ''
      },
      cashPaymentTotal: null,
      loadingCashPayment: false
    }
  },
  
  computed: {
    filteredCooperatives: function() {
      if (!this.cooperativeSearch) {
        return this.cooperativeDetails
      }
      var search = this.cooperativeSearch.toLowerCase()
      return this.cooperativeDetails.filter(function(coop) {
        return coop.name.toLowerCase().includes(search) || 
               coop.reference.toLowerCase().includes(search)
      })
    }
  },
  
  mounted: function() {
    this.loadGroups()
    document.addEventListener('click', this.closeMenus)
  },
  
  beforeDestroy: function() {
    document.removeEventListener('click', this.closeMenus)
  },
  
  methods: {
    loadGroups: function() {
      var self = this
      Nova.request().get('/nova-vendor/cooperative-group/groups')
        .then(function(response) {
          self.groups = response.data.groups
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors du chargement des groupes')
        })
    },
    
    createGroup: function() {
      var self = this
      this.loading = true
      Nova.request().post('/nova-vendor/cooperative-group/groups', this.newGroup)
        .then(function(response) {
          self.$toasted.success('Groupe créé avec succès')
          self.showCreateModal = false
          self.newGroup = { name: '', description: '' }
          self.loadGroups()
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors de la création du groupe')
        })
        .finally(function() {
          self.loading = false
        })
    },
    
    deleteGroup: function(groupId) {
      var self = this
      if (!confirm('Êtes-vous sûr de vouloir supprimer ce groupe ?')) return
      
      Nova.request().delete('/nova-vendor/cooperative-group/groups/' + groupId)
        .then(function(response) {
          self.$toasted.success('Groupe supprimé avec succès')
          self.loadGroups()
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors de la suppression du groupe')
        })
    },
    
    manageGroup: function(group) {
      this.selectedGroup = group
      this.activeTab = 'upload'
      this.analytics = null
      this.showCooperativesView = false
      this.showManageModal = true
      this.activeGroupMenu = null
    },
    
    closeManageModal: function() {
      this.showManageModal = false
      this.selectedGroup = null
    },
    
    viewGroupCooperatives: function(group) {
      this.selectedGroup = group
      this.showCooperativesView = true
      this.activeGroupMenu = null
      this.loadCooperativeDetails()
    },
    
    closeCooperativesView: function() {
      this.showCooperativesView = false
      this.selectedGroup = null
    },
    
    closeCooperativesViewAndManage: function() {
      this.showCooperativesView = false
      this.showManageModal = true
      this.activeTab = 'upload'
      this.analytics = null
      this.activeGroupMenu = null
    },
    
    viewAnalytics: function(group) {
      this.selectedGroup = group
      this.activeTab = 'analytics'
      this.showCooperativesView = false
      this.showManageModal = true
      this.activeGroupMenu = null
      this.loadAnalytics()
    },
    
    loadCooperativeDetails: function() {
      var self = this
      if (!this.selectedGroup.cooperatives.length) {
        this.cooperativeDetails = []
        return
      }
      
      Nova.request().get('/nova-vendor/cooperative-group/cooperatives')
        .then(function(response) {
          var allCooperatives = response.data.cooperatives
          self.cooperativeDetails = allCooperatives.filter(function(coop) {
            return self.selectedGroup.cooperatives.includes(coop.id)
          })
        })
        .catch(function(error) {
          console.error('Error loading cooperative details:', error)
        })
    },
    
    loadAnalytics: function() {
      var self = this
      var params = {}
      if (this.dateRange.from) params.from_date = this.dateRange.from
      if (this.dateRange.to) params.to_date = this.dateRange.to
      
      Nova.request().get('/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/analytics', { params: params })
        .then(function(response) {
          self.analytics = response.data.analytics
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors du chargement des analyses')
        })
    },
    
    applyDateFilter: function() {
      if (!this.dateRange.from && !this.dateRange.to) {
        this.$toasted.error('Veuillez sélectionner au moins une date')
        return
      }
      if (this.dateRange.from && this.dateRange.to && this.dateRange.from > this.dateRange.to) {
        this.$toasted.error('La date de début doit être antérieure à la date de fin')
        return
      }
      this.loadAnalytics()
    },
    
    clearDateFilter: function() {
      this.dateRange.from = ''
      this.dateRange.to = ''
      this.cashPaymentTotal = null
      this.loadAnalytics()
    },
    
    calculateCashPayments: function() {
      var self = this
      this.loadingCashPayment = true
      
      var params = {}
      if (this.dateRange.from) params.from_date = this.dateRange.from
      if (this.dateRange.to) params.to_date = this.dateRange.to
      
      Nova.request().get('/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/cash-payments', { params: params })
        .then(function(response) {
          self.cashPaymentTotal = response.data.total_cash_payments
          self.$toasted.success('Calcul terminé avec succès')
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors du calcul des paiements')
        })
        .finally(function() {
          self.loadingCashPayment = false
        })
    },
    
    removeCooperativeFromGroup: function(cooperativeId) {
      var self = this
      if (!confirm('Retirer cette coopérative du groupe ?')) return
      
      Nova.request().delete('/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/remove-cooperatives', {
        data: { cooperative_ids: [cooperativeId] }
      })
      .then(function(response) {
        self.$toasted.success('Coopérative retirée du groupe')
        self.selectedGroup.cooperatives = self.selectedGroup.cooperatives.filter(function(id) {
          return id !== cooperativeId
        })
        self.loadCooperativeDetails()
        self.loadGroups()
      })
      .catch(function(error) {
        self.$toasted.error('Erreur lors de la suppression')
      })
    },
    
    toggleGroupMenu: function(groupId) {
      this.activeGroupMenu = this.activeGroupMenu === groupId ? null : groupId
    },
    
    closeMenus: function() {
      this.activeGroupMenu = null
    },
    
    handleFileSelect: function(event) {
      this.selectedFile = event.target.files[0]
      this.uploadResult = null
    },
    
    handleFileDrop: function(event) {
      this.isDragOver = false
      var files = event.dataTransfer.files
      if (files.length > 0) {
        this.selectedFile = files[0]
        this.uploadResult = null
      }
    },
    
    uploadFile: function() {
      var self = this
      if (!this.selectedFile) return
      
      this.uploading = true
      var formData = new FormData()
      formData.append('file', this.selectedFile)
      
      Nova.request().post('/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/upload-cooperatives', formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
      .then(function(response) {
        self.uploadResult = response.data
        self.selectedFile = null
        
        return Nova.request().get('/nova-vendor/cooperative-group/groups/' + self.selectedGroup.id)
      })
      .then(function(groupResponse) {
        self.selectedGroup = groupResponse.data.group
        self.loadGroups()
      })
      .catch(function(error) {
        self.uploadResult = {
          success: false,
          message: 'Erreur lors de l\'upload du fichier'
        }
      })
      .finally(function() {
        self.uploading = false
      })
    },
    
    formatDate: function(dateString) {
      return new Date(dateString).toLocaleDateString('fr-FR')
    },
    
    formatCurrency: function(amount) {
      return new Intl.NumberFormat('fr-FR', {
        style: 'currency',
        currency: 'XOF'
      }).format(amount)
    },
    
    formatFileSize: function(bytes) {
      if (bytes === 0) return '0 Bytes'
      var k = 1024
      var sizes = ['Bytes', 'KB', 'MB', 'GB']
      var i = Math.floor(Math.log(bytes) / Math.log(k))
      return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i]
    }
  }
}
</script>

<style scoped>
/* Base Container */
.cooperative-group-tool {
  font-family: system-ui, -apple-system, sans-serif;
}

/* Header Section */
.header-section {
  background-color: white;
  border-bottom: 1px solid #e5e7eb;
  margin-bottom: 1.5rem;
}

.header-content {
  max-width: 80rem;
  margin: 0 auto;
  padding: 1.5rem 1rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 1rem;
}

.header-info .header-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: #111827;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.header-icon {
  width: 2rem;
  height: 2rem;
  color: #2563eb;
}

.header-subtitle {
  font-size: 0.875rem;
  color: #6b7280;
  margin-top: 0.25rem;
}

.btn-primary {
  display: inline-flex;
  align-items: center;
  padding: 0.5rem 1rem;
  background-color: #2563eb;
  color: white;
  font-size: 0.875rem;
  font-weight: 500;
  border-radius: 0.5rem;
  border: none;
  cursor: pointer;
  transition: background-color 0.2s;
}

.btn-primary:hover {
  background-color: #1d4ed8;
}

.btn-icon {
  width: 1rem;
  height: 1rem;
  margin-right: 0.5rem;
}

/* Main Content */
.main-content {
  max-width: 80rem;
  margin: 0 auto;
  padding: 0 1rem;
}

/* Empty State */
.empty-state {
  text-align: center;
  padding: 3rem 0;
}

.empty-state-content {
  max-width: 28rem;
  margin: 0 auto;
}

.empty-state-icon {
  width: 4rem;
  height: 4rem;
  color: #9ca3af;
  margin: 0 auto 1rem;
}

.empty-state-title {
  font-size: 1.125rem;
  font-weight: 500;
  color: #111827;
  margin-bottom: 0.5rem;
}

.empty-state-description {
  color: #6b7280;
  margin-bottom: 1.5rem;
}

.btn-outline {
  display: inline-flex;
  align-items: center;
  padding: 0.5rem 1rem;
  border: 1px solid #d1d5db;
  color: #374151;
  background-color: white;
  font-size: 0.875rem;
  font-weight: 500;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: background-color 0.2s;
}

.btn-outline:hover {
  background-color: #f9fafb;
}

/* Groups Grid */
.groups-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
  gap: 1.5rem;
}

.group-card {
  background-color: white;
  border-radius: 0.5rem;
  border: 1px solid #e5e7eb;
  transition: box-shadow 0.2s;
}

.group-card:hover {
  box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
}

.group-card-header {
  padding: 1.5rem 1.5rem 1rem;
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
}

.group-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #111827;
  margin-bottom: 0.25rem;
}

.group-description {
  font-size: 0.875rem;
  color: #6b7280;
  margin-bottom: 0.75rem;
}

.group-stats {
  font-size: 0.75rem;
  color: #9ca3af;
  display: flex;
  gap: 2rem;
  padding: 0 1.5rem 1rem;
  border-bottom: 1px solid #f3f4f6;
}

.stat-item {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}

.stat-value {
  font-weight: 600;
  color: #111827;
  font-size: 1rem;
  margin-bottom: 0.125rem;
}

.stat-label {
  color: #6b7280;
  font-size: 0.75rem;
  margin: 0;
}

.group-menu {
  position: relative;
}

.menu-button {
  padding: 0.5rem;
  color: #9ca3af;
  background: none;
  border: none;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: all 0.2s;
}

.menu-button:hover {
  color: #6b7280;
  background-color: #f3f4f6;
}

.menu-button svg {
  width: 1.25rem;
  height: 1.25rem;
}

.menu-dropdown {
  position: absolute;
  right: 0;
  top: 100%;
  margin-top: 0.5rem;
  width: 12rem;
  background-color: white;
  border-radius: 0.5rem;
  box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
  border: 1px solid #e5e7eb;
  padding: 0.25rem 0;
  z-index: 50;
}

.menu-item {
  display: flex;
  align-items: center;
  width: 100%;
  text-align: left;
  padding: 0.5rem 1rem;
  font-size: 0.875rem;
  color: #374151;
  background: none;
  border: none;
  cursor: pointer;
  transition: background-color 0.2s;
}

.menu-item:hover {
  background-color: #f3f4f6;
}

.menu-item.danger {
  color: #dc2626;
}

.menu-item.danger:hover {
  background-color: #fef2f2;
}

.menu-item svg {
  width: 1rem;
  height: 1rem;
  margin-right: 0.5rem;
}

.group-actions {
  padding: 1rem 1.5rem 1.5rem;
  display: flex;
  gap: 0.75rem;
  justify-content: flex-start;
}

.btn-secondary {
  display: inline-flex;
  align-items: center;
  padding: 0.5rem 0.75rem;
  font-size: 0.875rem;
  font-weight: 500;
  color: #374151;
  background-color: #f3f4f6;
  border-radius: 0.5rem;
  border: none;
  cursor: pointer;
  transition: background-color 0.2s;
}

.btn-secondary:hover {
  background-color: #e5e7eb;
}

.btn-secondary svg {
  width: 1rem;
  height: 1rem;
  margin-right: 0.25rem;
}

/* Modal */
.modal-overlay {
  position: fixed;
  inset: 0;
  background-color: rgba(0, 0, 0, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  z-index: 50;
}

.modal {
  background-color: white;
  border-radius: 0.5rem;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
  max-width: 32rem;
  width: 100%;
  max-height: 100%;
  overflow-y: auto;
}

.modal.large {
  max-width: 56rem;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.5rem;
  border-bottom: 1px solid #e5e7eb;
}

.modal-title {
  font-size: 1.25rem;
  font-weight: 600;
  color: #111827;
}

.modal-subtitle {
  font-size: 0.875rem;
  color: #6b7280;
  margin-top: 0.25rem;
}

.modal-close {
  padding: 0.5rem;
  color: #9ca3af;
  background: none;
  border: none;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: all 0.2s;
}

.modal-close:hover {
  color: #6b7280;
  background-color: #f3f4f6;
}

.modal-close svg {
  width: 1.25rem;
  height: 1.25rem;
}

.modal-body {
  padding: 1.5rem;
}

.form-group {
  margin-bottom: 1rem;
}

.form-label {
  display: block;
  font-size: 0.875rem;
  font-weight: 500;
  color: #374151;
  margin-bottom: 0.5rem;
}

.form-input, .form-textarea {
  display: block;
  width: 100%;
  padding: 0.5rem 0.75rem;
  border: 1px solid #d1d5db;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  transition: all 0.2s;
}

.form-input:focus, .form-textarea:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
}

.modal-footer {
  padding: 1.5rem;
  border-top: 1px solid #e5e7eb;
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
}

/* Tabs */
.modal-tabs {
  display: flex;
  border-bottom: 1px solid #e5e7eb;
}

.tab {
  display: flex;
  align-items: center;
  padding: 0.75rem 1.5rem;
  font-size: 0.875rem;
  font-weight: 500;
  color: #6b7280;
  background: none;
  border: none;
  border-bottom: 2px solid transparent;
  cursor: pointer;
  transition: all 0.2s;
}

.tab:hover {
  color: #374151;
  background-color: #f9fafb;
}

.tab.active {
  color: #2563eb;
  border-bottom-color: #2563eb;
  background-color: #eff6ff;
}

.tab-icon {
  width: 1rem;
  height: 1rem;
  margin-right: 0.5rem;
}

/* Upload Section */
.upload-section {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.upload-info h4 {
  font-size: 1.125rem;
  font-weight: 500;
  color: #111827;
  margin-bottom: 0.5rem;
}

.upload-info p {
  font-size: 0.875rem;
  color: #6b7280;
}

.upload-area {
  border: 2px dashed #d1d5db;
  border-radius: 0.5rem;
  padding: 2rem;
  text-align: center;
  cursor: pointer;
  transition: all 0.2s;
}

.upload-area:hover {
  border-color: #9ca3af;
}

.upload-area.drag-over {
  border-color: #2563eb;
  background-color: #eff6ff;
}

.hidden {
  display: none;
}

.upload-prompt {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1rem;
}

.upload-icon {
  width: 3rem;
  height: 3rem;
  color: #9ca3af;
}

.upload-title {
  font-size: 1.125rem;
  font-weight: 500;
  color: #111827;
}

.upload-subtitle {
  font-size: 0.875rem;
  color: #6b7280;
}

.file-selected {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 1rem;
}

.file-info {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.file-icon {
  width: 2rem;
  height: 2rem;
  color: #2563eb;
}

.file-name {
  font-weight: 500;
  color: #111827;
}

.file-size {
  font-size: 0.875rem;
  color: #6b7280;
}

.file-actions {
  display: flex;
  justify-content: center;
  gap: 0.75rem;
}

.btn-danger {
  display: inline-flex;
  align-items: center;
  padding: 0.5rem 1rem;
  background-color: #dc2626;
  color: white;
  font-size: 0.875rem;
  font-weight: 500;
  border-radius: 0.5rem;
  border: none;
  cursor: pointer;
  transition: background-color 0.2s;
}

.btn-danger:hover {
  background-color: #b91c1c;
}

/* Tables */
.cooperatives-table-container {
  background-color: white;
  border-radius: 0.5rem;
  border: 1px solid #e5e7eb;
  overflow: hidden;
}

.table-header {
  padding: 1rem 1.5rem;
  border-bottom: 1px solid #e5e7eb;
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 1rem;
}

.table-search {
  position: relative;
  flex: 1;
  max-width: 20rem;
}

.search-icon {
  position: absolute;
  left: 0.75rem;
  top: 50%;
  transform: translateY(-50%);
  width: 1rem;
  height: 1rem;
  color: #9ca3af;
}

.search-input {
  width: 100%;
  padding: 0.5rem 0.75rem 0.5rem 2.5rem;
  border: 1px solid #d1d5db;
  border-radius: 0.5rem;
  font-size: 0.875rem;
}

.cooperatives-table {
  overflow-x: auto;
}

.table-row {
  display: grid;
  grid-template-columns: 2fr 1fr 1fr auto;
  gap: 1rem;
  padding: 1rem 1.5rem;
  border-bottom: 1px solid #f3f4f6;
  align-items: center;
}

.table-row:last-child {
  border-bottom: none;
}

.table-header-row {
  background-color: #f9fafb;
  font-weight: 500;
  color: #374151;
}

.cooperative-info {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.cooperative-avatar {
  width: 2rem;
  height: 2rem;
  background-color: #2563eb;
  color: white;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.875rem;
  font-weight: 500;
}

.cooperative-name {
  font-weight: 500;
  color: #111827;
}

.reference-badge {
  display: inline-flex;
  align-items: center;
  padding: 0.25rem 0.625rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 500;
  background-color: #f3f4f6;
  color: #1f2937;
}

.delegation-name {
  font-size: 0.875rem;
  color: #6b7280;
}

.btn-danger-small {
  padding: 0.25rem;
  color: #dc2626;
  background: none;
  border: none;
  border-radius: 0.25rem;
  cursor: pointer;
  transition: all 0.2s;
}

.btn-danger-small:hover {
  color: #b91c1c;
  background-color: #fef2f2;
}

.btn-danger-small svg {
  width: 1rem;
  height: 1rem;
}

/* Empty state for tables */
.empty-state-small {
  text-align: center;
  padding: 3rem 1.5rem;
}

.empty-icon {
  width: 3rem;
  height: 3rem;
  color: #9ca3af;
  margin: 0 auto 1rem;
}

.empty-state-small h3 {
  font-size: 1.125rem;
  font-weight: 500;
  color: #111827;
  margin-bottom: 0.5rem;
}

.empty-state-small p {
  color: #6b7280;
  margin-bottom: 1.5rem;
}

/* Alerts */
.upload-result {
  margin-top: 1rem;
}

.alert {
  padding: 1rem;
  border-radius: 0.5rem;
  margin-bottom: 1rem;
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
}

.alert-success {
  background-color: #f0fdf4;
  border: 1px solid #bbf7d0;
  color: #166534;
}

.alert-error {
  background-color: #fef2f2;
  border: 1px solid #fecaca;
  color: #dc2626;
}

.alert-icon {
  width: 1.25rem;
  height: 1.25rem;
  flex-shrink: 0;
}

.error-list {
  margin-top: 0.5rem;
  padding-left: 1.25rem;
}

.error-list li {
  margin-bottom: 0.25rem;
}

/* Analytics */
.analytics-section {
  display: flex;
  flex-direction: column;
  gap: 2rem;
}

.analytics-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}

.metric-card {
  background: linear-gradient(135deg, #2563eb, #1d4ed8);
  border-radius: 0.5rem;
  padding: 1.5rem;
  color: white;
  display: flex;
  align-items: center;
  gap: 1rem;
}

.metric-icon {
  width: 3rem;
  height: 3rem;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.metric-icon-primary {
  background-color: rgba(255, 255, 255, 0.2);
}

.metric-icon-success {
  background-color: rgba(34, 197, 94, 0.2);
}

.metric-icon-info {
  background-color: rgba(59, 130, 246, 0.2);
}

.metric-icon svg {
  width: 1.5rem;
  height: 1.5rem;
}

.metric-content {
  flex: 1;
}

.metric-value {
  font-size: 1.875rem;
  font-weight: 700;
  margin-bottom: 0.25rem;
}

.metric-label {
  font-size: 0.875rem;
  opacity: 0.9;
}

.breakdown-section {
  background-color: white;
  border-radius: 0.5rem;
  border: 1px solid #e5e7eb;
  overflow: hidden;
}

.breakdown-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #111827;
  padding: 1.5rem 1.5rem 0;
  margin-bottom: 1rem;
}

.breakdown-table {
  padding: 0 1.5rem 1.5rem;
}

.breakdown-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.75rem 0;
  border-bottom: 1px solid #f3f4f6;
}

.breakdown-row:last-child {
  border-bottom: none;
}

.breakdown-name {
  font-weight: 500;
  color: #111827;
}

.breakdown-count {
  font-size: 0.875rem;
  color: #6b7280;
}

.breakdown-amount {
  font-weight: 600;
  color: #111827;
}

/* Date Controls */
.date-controls {
  display: flex;
  gap: 1rem;
  align-items: flex-end;
  padding: 1rem;
  background-color: #f9fafb;
  border-radius: 0.5rem;
  margin-bottom: 1.5rem;
  flex-wrap: wrap;
}

.date-control-group {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-width: 150px;
}

.date-label {
  font-size: 0.875rem;
  font-weight: 500;
  color: #374151;
  margin-bottom: 0.5rem;
}

.date-input {
  padding: 0.5rem 0.75rem;
  border: 1px solid #d1d5db;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  transition: all 0.2s;
  background-color: white;
}

.date-input:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
}

.date-apply, .date-clear {
  height: fit-content;
  align-self: flex-end;
}

/* Cash Payment Section */
.cash-payment-section {
  margin-top: 2rem;
  margin-bottom: 2rem;
}

.cash-payment-card {
  background-color: white;
  border-radius: 0.5rem;
  border: 1px solid #e5e7eb;
  overflow: hidden;
}

.cash-payment-header {
  padding: 1.5rem;
  background: linear-gradient(135deg, #f9fafb, #f3f4f6);
  border-bottom: 1px solid #e5e7eb;
}

.cash-payment-title {
  font-size: 1.125rem;
  font-weight: 600;
  color: #111827;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.5rem;
}

.cash-icon {
  width: 1.5rem;
  height: 1.5rem;
  color: #2563eb;
}

.cash-payment-description {
  font-size: 0.875rem;
  color: #6b7280;
  margin: 0;
}

.cash-payment-body {
  padding: 1.5rem;
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  align-items: center;
}

.cash-calculate-btn {
  padding: 0.75rem 1.5rem;
  font-size: 1rem;
}

.cash-payment-result {
  text-align: center;
  padding: 1.5rem;
  background: linear-gradient(135deg, #eff6ff, #dbeafe);
  border-radius: 0.5rem;
  width: 100%;
  max-width: 400px;
}

.cash-payment-result-label {
  font-size: 0.875rem;
  color: #6b7280;
  margin-bottom: 0.5rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.cash-payment-result-value {
  font-size: 2.5rem;
  font-weight: 700;
  color: #1e40af;
  margin-bottom: 1rem;
}

.cash-payment-period {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  color: #64748b;
  padding-top: 1rem;
  border-top: 1px solid #cbd5e1;
}

.period-icon {
  width: 1rem;
  height: 1rem;
}

.analytics-empty {
  text-align: center;
  padding: 3rem;
}

.analytics-icon {
  width: 4rem;
  height: 4rem;
  color: #9ca3af;
  margin: 0 auto 1rem;
}

.analytics-empty h3 {
  font-size: 1.25rem;
  font-weight: 600;
  color: #111827;
  margin-bottom: 0.5rem;
}

.analytics-empty p {
  color: #6b7280;
  margin-bottom: 1.5rem;
}

/* Loading and Disabled States */
.loading, .btn:disabled {
  opacity: 0.5;
  pointer-events: none;
}

.loading-spinner {
  display: inline-block;
  width: 1rem;
  height: 1rem;
  border: 2px solid transparent;
  border-top: 2px solid currentColor;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}

/* Responsive Design */
@media (max-width: 768px) {
  .header-content {
    flex-direction: column;
    align-items: stretch;
  }
  
  .groups-grid {
    grid-template-columns: 1fr;
  }
  
  .modal {
    margin: 1rem;
  }
  
  .table-row {
    grid-template-columns: 1fr;
    gap: 0.5rem;
  }
  
  .table-header {
    flex-direction: column;
    align-items: stretch;
  }
  
  .analytics-grid {
    grid-template-columns: 1fr;
  }
}
</style>