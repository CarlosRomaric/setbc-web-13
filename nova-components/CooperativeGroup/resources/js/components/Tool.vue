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
    <div v-if="showCooperativesView" class="modal-overlay" @click="showCooperativesView = false">
      <div class="modal large" @click.stop>
        <div class="modal-header">
          <div>
            <h2 class="modal-title">{{ selectedGroup && selectedGroup.name }}</h2>
            <p class="modal-subtitle">{{ cooperativeDetails.length }} coopératives assignées</p>
          </div>
          <button @click="showCooperativesView = false" class="modal-close">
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
            <button @click="manageGroup(selectedGroup)" class="btn-primary">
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
              <button @click="manageGroup(selectedGroup)" class="btn-secondary">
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
                  <span class="delegation-name">{{ (coop.delegation && coop.delegation.name) || 'N/A' }}</span>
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
    <div v-if="selectedGroup && !showCooperativesView" class="modal-overlay" @click="selectedGroup = null">
      <div class="modal large" @click.stop>
        <div class="modal-header">
          <div>
            <h2 class="modal-title">{{ selectedGroup.name }}</h2>
            <p class="modal-subtitle">Gestion du groupe</p>
          </div>
          <button @click="selectedGroup = null" class="modal-close">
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
      }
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
      this.activeGroupMenu = null
    },
    
    viewGroupCooperatives: function(group) {
      this.selectedGroup = group
      this.showCooperativesView = true
      this.activeGroupMenu = null
      this.loadCooperativeDetails()
    },
    
    viewAnalytics: function(group) {
      this.selectedGroup = group
      this.activeTab = 'analytics'
      this.showCooperativesView = false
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
      Nova.request().get('/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/analytics')
        .then(function(response) {
          self.analytics = response.data.analytics
        })
        .catch(function(error) {
          self.$toasted.error('Erreur lors du chargement des analyses')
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
  @apply font-sans;
}

/* Header Section */
.header-section {
  @apply bg-white border-b border-gray-200 mb-6;
}

.header-content {
  @apply max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 flex items-center justify-between;
}

.header-info .header-title {
  @apply text-2xl font-bold text-gray-900 flex items-center gap-3;
}

.header-icon {
  @apply w-8 h-8 text-blue-600;
}

.header-subtitle {
  @apply text-sm text-gray-600 mt-1;
}

.btn-primary {
  @apply inline-flex items-center px-4 py-2 bg-blue-600 text-white text-sm font-medium rounded-lg hover:bg-blue-700 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors;
}

.btn-icon {
  @apply w-4 h-4 mr-2;
}

/* Main Content */
.main-content {
  @apply max-w-7xl mx-auto px-4 sm:px-6 lg:px-8;
}

/* Empty State */
.empty-state {
  @apply text-center py-12;
}

.empty-state-content {
  @apply max-w-md mx-auto;
}

.empty-state-icon {
  @apply w-16 h-16 text-gray-400 mx-auto mb-4;
}

.empty-state-title {
  @apply text-lg font-medium text-gray-900 mb-2;
}

.empty-state-description {
  @apply text-gray-600 mb-6;
}

.btn-outline {
  @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 bg-white text-sm font-medium rounded-lg hover:bg-gray-50 focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 transition-colors;
}

/* Groups Grid */
.groups-grid {
  @apply grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6;
}

.group-card {
  @apply bg-white rounded-lg border border-gray-200 hover:shadow-md transition-shadow;
}

.group-card-header {
  @apply p-6 flex items-start justify-between;
}

.group-title {
  @apply text-lg font-semibold text-gray-900 mb-1;
}

.group-description {
  @apply text-sm text-gray-600 mb-3;
}

.group-stats {
  @apply text-xs text-gray-500;
}

.group-actions {
  @apply relative;
}

.btn-menu {
  @apply p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg transition-colors;
}

.btn-menu svg {
  @apply w-5 h-5;
}

.dropdown-menu {
  @apply absolute right-0 mt-2 w-48 bg-white rounded-lg shadow-lg border border-gray-200 py-1 z-50;
}

.dropdown-item {
  @apply block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 transition-colors;
}

.dropdown-item.danger {
  @apply text-red-700 hover:bg-red-50;
}

.group-card-body {
  @apply px-6 pb-6;
}

.btn-secondary {
  @apply inline-flex items-center px-3 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition-colors;
}

.btn-secondary svg {
  @apply w-4 h-4 mr-1;
}

.btn-success {
  @apply inline-flex items-center px-3 py-2 text-sm font-medium text-green-700 bg-green-100 rounded-lg hover:bg-green-200 transition-colors;
}

.btn-success svg {
  @apply w-4 h-4 mr-1;
}

/* Modal */
.modal-overlay {
  @apply fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center p-4 z-50;
}

.modal {
  @apply bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-full overflow-y-auto;
}

.modal.large {
  @apply max-w-4xl;
}

.modal-header {
  @apply flex items-center justify-between p-6 border-b border-gray-200;
}

.modal-title {
  @apply text-xl font-semibold text-gray-900;
}

.modal-subtitle {
  @apply text-sm text-gray-600 mt-1;
}

.modal-close {
  @apply p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg transition-colors;
}

.modal-close svg {
  @apply w-5 h-5;
}

.modal-body {
  @apply p-6;
}

.form-group {
  @apply mb-4;
}

.form-label {
  @apply block text-sm font-medium text-gray-700 mb-2;
}

.form-input {
  @apply block w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors;
}

/* Tabs */
.modal-tabs {
  @apply flex border-b border-gray-200;
}

.tab {
  @apply flex items-center px-6 py-3 text-sm font-medium text-gray-500 hover:text-gray-700 hover:bg-gray-50 border-b-2 border-transparent transition-colors;
}

.tab.active {
  @apply text-blue-600 border-blue-600 bg-blue-50;
}

.tab-icon {
  @apply w-4 h-4 mr-2;
}

/* Upload Section */
.upload-section {
  @apply space-y-6;
}

.upload-info h4 {
  @apply text-lg font-medium text-gray-900 mb-2;
}

.upload-info p {
  @apply text-sm text-gray-600;
}

.upload-area {
  @apply border-2 border-dashed border-gray-300 rounded-lg p-8 text-center hover:border-gray-400 transition-colors;
}

.upload-area.drag-over {
  @apply border-blue-500 bg-blue-50;
}

.hidden {
  @apply hidden;
}

.upload-prompt {
  @apply space-y-4;
}

.upload-icon {
  @apply w-12 h-12 text-gray-400 mx-auto;
}

.upload-title {
  @apply text-lg font-medium text-gray-900;
}

.upload-subtitle {
  @apply text-sm text-gray-600;
}

.file-selected {
  @apply space-y-4;
}

.file-info {
  @apply flex items-center justify-center space-x-3;
}

.file-icon {
  @apply w-8 h-8 text-blue-600;
}

.file-details h5 {
  @apply font-medium text-gray-900;
}

.file-details p {
  @apply text-sm text-gray-600;
}

.file-actions {
  @apply flex justify-center space-x-3;
}

.btn-danger {
  @apply inline-flex items-center px-4 py-2 bg-red-600 text-white text-sm font-medium rounded-lg hover:bg-red-700 focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition-colors;
}

.btn-danger svg {
  @apply w-4 h-4 mr-1;
}

/* Analytics */
.analytics-grid {
  @apply grid grid-cols-1 md:grid-cols-3 gap-6 mb-8;
}

.stat-card {
  @apply bg-gradient-to-r from-blue-500 to-blue-600 rounded-lg p-6 text-white;
}

.stat-value {
  @apply text-3xl font-bold mb-1;
}

.stat-title {
  @apply text-blue-100 text-sm;
}

/* Cooperatives View */
.cooperatives-header {
  @apply mb-6;
}

.search-input {
  @apply block w-full max-w-md px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition-colors;
}

.cooperatives-table {
  @apply bg-white rounded-lg border border-gray-200 overflow-hidden;
}

.table-row {
  @apply grid grid-cols-4 gap-4 p-4 border-b border-gray-100 last:border-b-0;
}

.table-header-row {
  @apply bg-gray-50 font-medium text-gray-700;
}

.table-cell {
  @apply flex items-center;
}

.cooperative-info {
  @apply flex items-center space-x-3;
}

.cooperative-avatar {
  @apply w-8 h-8 bg-blue-600 text-white rounded-full flex items-center justify-center text-sm font-medium;
}

.cooperative-name {
  @apply font-medium text-gray-900;
}

.reference-badge {
  @apply inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-800;
}

.delegation-name {
  @apply text-sm text-gray-600;
}

.btn-danger-small {
  @apply p-1 text-red-600 hover:text-red-800 hover:bg-red-100 rounded transition-colors;
}

.btn-danger-small svg {
  @apply w-4 h-4;
}

/* Alerts */
.alert {
  @apply p-4 rounded-lg mb-4;
}

.alert-success {
  @apply bg-green-50 border border-green-200 text-green-800;
}

.alert-error {
  @apply bg-red-50 border border-red-200 text-red-800;
}

/* Loading and Disabled States */
.loading {
  @apply opacity-50 pointer-events-none;
}

.btn:disabled {
  @apply opacity-50 cursor-not-allowed;
}

/* Responsive Design */
@media (max-width: 768px) {
  .header-content {
    @apply flex-col space-y-4;
  }
  
  .groups-grid {
    @apply grid-cols-1;
  }
  
  .modal {
    @apply m-4;
  }
  
  .table-row {
    @apply grid-cols-2 gap-2;
  }
}
</style>