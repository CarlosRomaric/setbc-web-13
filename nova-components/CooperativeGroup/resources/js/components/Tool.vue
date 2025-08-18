<template>
  <div class="cooperative-group-tool">
    <div class="card">
      <div class="card-header">
        <h1 class="text-xl font-bold">Groupes de Coopératives</h1>
        <button @click="showCreateModal = true" class="btn btn-default btn-primary">
          Créer un Groupe
        </button>
      </div>

      <div class="card-body">
        <div v-if="groups.length === 0" class="text-center py-8">
          <p class="text-gray-500">Aucun groupe créé</p>
        </div>

        <div v-else class="space-y-4">
          <div v-for="group in groups" :key="group.id" class="border rounded-lg p-4">
            <div class="flex justify-between items-start">
              <div>
                <h3 class="font-semibold text-lg">{{ group.name }}</h3>
                <p v-if="group.description" class="text-gray-600 mt-1">{{ group.description }}</p>
                <div class="mt-2 text-sm text-gray-500">
                  <span>{{ group.cooperatives.length }} coopératives</span>
                  <span class="ml-4">Créé le {{ formatDate(group.created_at) }}</span>
                </div>
              </div>
              <div class="flex space-x-2">
                <button @click="viewGroup(group)" class="btn btn-sm btn-default">Voir</button>
                <button @click="deleteGroup(group.id)" class="btn btn-sm btn-danger">Supprimer</button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Create Group Modal -->
    <div v-if="showCreateModal" class="modal-overlay" @click="showCreateModal = false">
      <div class="modal-content" @click.stop>
        <h2 class="text-lg font-semibold mb-4">Créer un Nouveau Groupe</h2>
        
        <form @submit.prevent="createGroup">
          <div class="mb-4">
            <label class="block text-sm font-medium mb-2">Nom du Groupe</label>
            <input v-model="newGroup.name" type="text" required class="form-control w-full" />
          </div>
          
          <div class="mb-4">
            <label class="block text-sm font-medium mb-2">Description</label>
            <textarea v-model="newGroup.description" class="form-control w-full" rows="3"></textarea>
          </div>
          
          <div class="flex justify-end space-x-2">
            <button type="button" @click="showCreateModal = false" class="btn btn-default">Annuler</button>
            <button type="submit" :disabled="loading" class="btn btn-primary">
              {{ loading ? 'Création...' : 'Créer' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Group Details Modal -->
    <div v-if="selectedGroup" class="modal-overlay" @click="selectedGroup = null">
      <div class="modal-content large" @click.stop>
        <div class="flex justify-between items-start mb-4">
          <h2 class="text-lg font-semibold">{{ selectedGroup.name }}</h2>
          <button @click="selectedGroup = null" class="text-gray-500 hover:text-gray-700">×</button>
        </div>

        <div class="tabs">
          <button @click="activeTab = 'upload'" class="tab" :class="{ active: activeTab === 'upload' }">
            Import Excel
          </button>
          <button @click="activeTab = 'analytics'" class="tab" :class="{ active: activeTab === 'analytics' }">
            Analyses
          </button>
        </div>

        <!-- Upload Tab -->
        <div v-if="activeTab === 'upload'" class="tab-content">
          <div class="space-y-4">
            <div>
              <h4 class="font-semibold mb-2">Importer des Coopératives via Excel</h4>
              <p class="text-sm text-gray-600 mb-4">
                Le fichier Excel doit contenir les codes ou IDs des coopératives dans la première colonne.
              </p>
            </div>
            
            <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center">
              <input ref="fileInput" type="file" accept=".xlsx,.xls,.csv" @change="handleFileSelect" class="hidden" />
              
              <div v-if="!selectedFile">
                <button @click="$refs.fileInput.click()" class="btn btn-primary">
                  Choisir un fichier Excel
                </button>
                <p class="text-sm text-gray-500 mt-2">Formats acceptés: .xlsx, .xls, .csv</p>
              </div>
              
              <div v-else>
                <p class="mb-2">Fichier sélectionné: {{ selectedFile.name }}</p>
                <div class="space-x-2">
                  <button @click="uploadFile" :disabled="uploading" class="btn btn-primary">
                    {{ uploading ? 'Upload...' : 'Importer' }}
                  </button>
                  <button @click="selectedFile = null" class="btn btn-default">Annuler</button>
                </div>
              </div>
            </div>
            
            <div v-if="uploadResult" class="mt-4">
              <div v-if="uploadResult.success" class="alert alert-success">{{ uploadResult.message }}</div>
              <div v-if="uploadResult.errors && uploadResult.errors.length" class="mt-2">
                <h5 class="font-semibold text-red-600">Erreurs:</h5>
                <ul class="text-sm text-red-600 mt-1">
                  <li v-for="error in uploadResult.errors" :key="error">{{ error }}</li>
                </ul>
              </div>
            </div>
          </div>
        </div>

        <!-- Analytics Tab -->
        <div v-if="activeTab === 'analytics'" class="tab-content">
          <div v-if="analytics" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div class="stat-card">
                <h3 class="stat-title">Achats en Espèces</h3>
                <p class="stat-value">{{ formatCurrency(analytics.total_purchases_cash) }}</p>
              </div>
              <div class="stat-card">
                <h3 class="stat-title">Nombre d'Achats</h3>
                <p class="stat-value">{{ analytics.total_purchases_count }}</p>
              </div>
              <div class="stat-card">
                <h3 class="stat-title">Coopératives</h3>
                <p class="stat-value">{{ analytics.total_cooperatives }}</p>
              </div>
            </div>

            <div v-if="analytics.cooperative_breakdown && analytics.cooperative_breakdown.length">
              <h4 class="font-semibold mb-3">Répartition par Coopérative</h4>
              <div class="space-y-2">
                <div v-for="item in analytics.cooperative_breakdown" :key="item.cooperative_id"
                     class="flex justify-between items-center p-3 bg-gray-50 rounded">
                  <span>{{ item.cooperative_name }}</span>
                  <div class="text-right">
                    <div class="font-medium">{{ formatCurrency(item.total_amount) }}</div>
                    <div class="text-sm text-gray-500">{{ item.count }} achats</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          
          <div v-else class="text-center py-8">
            <button @click="loadAnalytics" class="btn btn-primary">Charger les Analyses</button>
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
      activeTab: 'upload',
      loading: false,
      uploading: false,
      selectedFile: null,
      uploadResult: null,
      analytics: null,
      newGroup: {
        name: '',
        description: ''
      }
    }
  },
  
  mounted: function() {
    this.loadGroups()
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
    
    viewGroup: function(group) {
      this.selectedGroup = group
      this.activeTab = 'upload'
      this.analytics = null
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
    
    handleFileSelect: function(event) {
      this.selectedFile = event.target.files[0]
      this.uploadResult = null
    },
    
    uploadFile: function() {
      var self = this
      if (!this.selectedFile) return
      
      this.uploading = true
      var formData = new FormData()
      formData.append('file', this.selectedFile)
      
      Nova.request().post(
        '/nova-vendor/cooperative-group/groups/' + this.selectedGroup.id + '/upload-cooperatives',
        formData,
        {
          headers: {
            'Content-Type': 'multipart/form-data'
          }
        }
      )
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
    }
  }
}
</script>