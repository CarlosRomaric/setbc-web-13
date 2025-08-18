<template>
    <div>
        <heading class="mb-6">Export Excel Cooperative</heading>

        <card class="px-6 py-8">
            <div class="max-w-2xl mx-auto">
                <h2 class="text-2xl font-bold mb-6 text-90">Générer un rapport Excel des coopératives</h2>
                
                <p class="text-90 mb-8">
                    Sélectionnez une période pour générer un rapport détaillé des données des coopératives. 
                    Le rapport sera envoyé à votre adresse email une fois généré.
                </p>

                <form @submit.prevent="exportData" class="space-y-6">
                    <!-- Date de début -->
                    <div>
                        <label for="start_date" class="block text-sm font-medium text-90 mb-2">
                            Date de début <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="date" 
                            id="start_date"
                            v-model="form.start_date"
                            class="w-full form-control form-input form-input-bordered"
                            :class="{'border-danger': errors.start_date}"
                            required
                        />
                        <p v-if="errors.start_date" class="text-danger text-sm mt-1">
                            {{ errors.start_date[0] }}
                        </p>
                    </div>

                    <!-- Date de fin -->
                    <div>
                        <label for="end_date" class="block text-sm font-medium text-90 mb-2">
                            Date de fin <span class="text-red-500">*</span>
                        </label>
                        <input 
                            type="date" 
                            id="end_date"
                            v-model="form.end_date"
                            class="w-full form-control form-input form-input-bordered"
                            :class="{'border-danger': errors.end_date}"
                            :min="form.start_date"
                            required
                        />
                        <p v-if="errors.end_date" class="text-danger text-sm mt-1">
                            {{ errors.end_date[0] }}
                        </p>
                    </div>

                    <!-- Email (optionnel) -->
                    <div>
                        <label for="email" class="block text-sm font-medium text-90 mb-2">
                            Email de destination (optionnel)
                        </label>
                        <input 
                            type="email" 
                            id="email"
                            v-model="form.email"
                            class="w-full form-control form-input form-input-bordered"
                            :class="{'border-danger': errors.email}"
                            placeholder="Laissez vide pour utiliser votre email"
                        />
                        <p class="text-80 text-sm mt-1">
                            Si vide, le rapport sera envoyé à votre adresse email enregistrée
                        </p>
                        <p v-if="errors.email" class="text-danger text-sm mt-1">
                            {{ errors.email[0] }}
                        </p>
                    </div>

                    <!-- Informations sur le rapport -->
                    <div class="bg-30 rounded-lg p-4 border border-60">
                        <h3 class="font-semibold text-90 mb-2">Ce rapport contiendra :</h3>
                        <ul class="list-disc list-inside text-80 space-y-1">
                            <li>Code et dénomination de la coopérative</li>
                            <li>Quantité totale achetée (en Kg)</li>
                            <li>Nombre de chargements constitués</li>
                            <li>Volume des chargements (en Kg)</li>
                            <li>Délégation régionale</li>
                            <li>Nombre de producteurs uniques</li>
                            <li>Montants des rechargements (Banque et POS)</li>
                        </ul>
                    </div>

                    <!-- Boutons -->
                    <div class="flex items-center justify-between pt-6">
                        <button 
                            type="button"
                            @click="resetForm"
                            class="btn btn-link dim font-normal h-9 px-4"
                            :disabled="loading"
                        >
                            Réinitialiser
                        </button>
                        
                        <button 
                            type="submit"
                            class="btn btn-default btn-primary"
                            :disabled="loading || !isFormValid"
                        >
                            <loader v-if="loading" class="text-white" />
                            <span v-else>
                                <svg class="inline-block w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                Générer le rapport
                            </span>
                        </button>
                    </div>
                </form>

                <!-- Message de succès -->
                <div v-if="successMessage" class="mt-6">
                    <div class="bg-success-light border border-success text-success px-4 py-3 rounded-lg">
                        <div class="flex items-start">
                            <svg class="w-5 h-5 mr-2 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                            </svg>
                            <div>
                                <p class="font-semibold">Export lancé avec succès!</p>
                                <p class="text-sm mt-1">{{ successMessage }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Message d'erreur -->
                <div v-if="errorMessage" class="mt-6">
                    <div class="bg-danger-light border border-danger text-danger px-4 py-3 rounded-lg">
                        <div class="flex items-start">
                            <svg class="w-5 h-5 mr-2 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd" />
                            </svg>
                            <div>
                                <p class="font-semibold">Erreur lors de l'export</p>
                                <p class="text-sm mt-1">{{ errorMessage }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </card>
    </div>
</template>

<script>
export default {
    metaInfo() {
        return {
            title: 'Export Excel Cooperative',
        }
    },
    
    data() {
        return {
            form: {
                start_date: '',
                end_date: '',
                email: ''
            },
            errors: {},
            loading: false,
            successMessage: '',
            errorMessage: ''
        }
    },
    
    computed: {
        isFormValid() {
            return this.form.start_date && this.form.end_date;
        }
    },
    
    mounted() {
        // Set default dates (current month)
        const now = new Date();
        const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
        const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        
        this.form.start_date = this.formatDate(firstDay);
        this.form.end_date = this.formatDate(lastDay);
    },
    
    methods: {
        formatDate(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        },
        
        async exportData() {
            this.loading = true;
            this.errors = {};
            this.successMessage = '';
            this.errorMessage = '';
            
            try {
                const response = await Nova.request().post('/nova-vendor/export-cooperative/export', this.form);
                
                if (response.data.success) {
                    this.successMessage = response.data.message;
                    // Reset form after 5 seconds
                    setTimeout(() => {
                        this.resetForm();
                    }, 5000);
                }
            } catch (error) {
                if (error.response && error.response.status === 422) {
                    this.errors = error.response.data.errors || {};
                    this.errorMessage = 'Veuillez corriger les erreurs dans le formulaire.';
                } else {
                    this.errorMessage = error.response?.data?.message || 'Une erreur est survenue lors de l\'export.';
                }
            } finally {
                this.loading = false;
            }
        },
        
        resetForm() {
            const now = new Date();
            const firstDay = new Date(now.getFullYear(), now.getMonth(), 1);
            const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            
            this.form = {
                start_date: this.formatDate(firstDay),
                end_date: this.formatDate(lastDay),
                email: ''
            };
            this.errors = {};
            this.successMessage = '';
            this.errorMessage = '';
        }
    }
}
</script>

<style scoped>
.bg-success-light {
    background-color: #f0fdf4;
}

.border-success {
    border-color: #10b981;
}

.text-success {
    color: #047857;
}

.bg-danger-light {
    background-color: #fef2f2;
}

.border-danger {
    border-color: #ef4444;
}

.text-danger {
    color: #b91c1c;
}
</style>