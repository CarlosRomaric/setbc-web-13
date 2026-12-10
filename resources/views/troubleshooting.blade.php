<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Troubleshooting Guide</title>
    <!-- Include Bootstrap CSS -->
    <link href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
        }
        .container {
            background: #ffffff;
            padding: 2rem;
            border-radius: 8px;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
        }
        h1 {
            color: #343a40;
        }
        input {
            width: 100%;
            padding: 10px;
            margin: 20px 0;
            border: 1px solid #ced4da;
            border-radius: 4px;
        }
        .spinner-border {
            width: 3rem;
            height: 3rem;
            color: #007bff;
        }
        .card-header button {
            font-size: 1.1rem;
            color: #007bff;
        }
        .card-header button:hover {
            text-decoration: none;
        }
        .card {
            margin-bottom: 1rem;
        }
        .card-body {
            background-color: #f8f9fa;
        }
        .loading-text {
            color: #007bff;
        }
        .delete-button {
            background: transparent;
            border: none;
            color: red;
            cursor: pointer;
            font-size: 1rem;
        }
        .delete-button:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div id="app" class="container">
        <h1 class="my-4">FAQ de Dépannage</h1>
        <input v-model="query" placeholder="Tapez votre question ici..." @input="debouncedSearch" @keyup.enter="searchSolution" />

        <div v-if="loading" class="mt-4 text-center">
            <h3 class="loading-text">Chargement...</h3>
            <div class="spinner-border" role="status">
                <span class="sr-only">Chargement...</span>
            </div>
        </div>

        <div v-if="gptResponse && !loading" class="mt-4">
            <h3>Réponse Trouvée :</h3>
            <p style="white-space: pre-line">@{{ gptResponse }}</p>
        </div>

        <div v-if="!loading && !filteredKnowledge.length && !gptResponse && query" class="mt-4">
            <h3>Nous approfondissons notre recherche...</h3>
            <p>Veuillez patienter pendant que nous trouvons une réponse plus précise à votre question.</p>
        </div>

        <div v-if="!query || filteredKnowledge.length" class="accordion" id="accordionExample">
            <div class="card" v-for="(item, index) in (filteredKnowledge.length ? filteredKnowledge : knowledge)" :key="index">
                <div class="card-header d-flex justify-content-between" :id="'heading' + index">
                    <h2 class="mb-0">
                        <button class="btn btn-link" type="button" data-toggle="collapse" :data-target="'#collapse' + index" aria-expanded="true" :aria-controls="'collapse' + index">
                            @{{ item.question }}
                        </button>
                    </h2>
                </div>
                <div :id="'collapse' + index" class="collapse" :aria-labelledby="'heading' + index" data-parent="#accordionExample">
                    <div class="card-body" style="white-space: pre-line">@{{ item.solution }}</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Include Vue.js from CDN -->
    <script src="https://cdn.jsdelivr.net/npm/vue@2.6.14"></script>
    <!-- Include jQuery and Bootstrap JS -->
    <script src="https://code.jquery.com/jquery-3.5.1.slim.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.5.4/dist/umd/popper.min.js"></script>
    <script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.min.js"></script>
    <!-- Include the knowledge base -->
    <script type="module">

        new Vue({
            el: '#app',
            data: {
                query: '',
                knowledge: [],
                gptResponse: '',
                loading: false,
                timeout: null
            },
            created() {
                this.fetchKnowledgeBase();
            },
            computed: {
                filteredKnowledge() {
                    if (this.query) {
                        return this.knowledge.filter(item => 
                            item.question.toLowerCase().includes(this.query.toLowerCase())
                        );
                    }
                    return [];
                },
                formattedResponse() {
                    return this.gptResponse.replace(/\n/g, '<br>');
                }
            },
            methods: {
                fetchKnowledgeBase() {
                    fetch('/api/knowledge-base')
                        .then(response => response.json())
                        .then(data => {
                            this.knowledge = data;
                        })
                        .catch(error => {
                            console.error('Error fetching knowledge base:', error);
                        });
                },
                debouncedSearch() {
                    clearTimeout(this.timeout);
                    this.timeout = setTimeout(() => {
                        this.searchSolution();
                    }, 1500);
                },
                searchSolution() {
                    if (this.query && this.filteredKnowledge.length === 0) {
                        this.askOpenAI();
                    } else {
                        this.gptResponse = '';
                    }
                },
                askOpenAI() {
                    this.loading = true;
                    const knowledgeText = this.knowledge.map(item => `Question: ${item.question}\nSolution: ${item.solution}`).join('\n\n');
                    const data = {
                        question: this.query,
                        knowledge: knowledgeText
                    };

                    fetch('/api/openai', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(data)
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.choices && data.choices.length > 0) {
                            this.gptResponse = data.choices[0].message.content;
                            this.saveToKnowledgeBase(this.query, this.gptResponse); // Save response to knowledge base
                        } else {
                            this.gptResponse = 'Aucune réponse trouvée par GPT.';
                        }
                        this.loading = false;
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        this.gptResponse = 'Erreur lors de la communication avec GPT.';
                        this.loading = false;
                    });
                },
                saveToKnowledgeBase(question, solution) {
                    const data = {
                        question: question,
                        solution: solution
                    };

                    fetch('/api/knowledge-base', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(data)
                    })
                    .then(response => response.json())
                    .then(data => {
                        console.log('Knowledge base entry saved:', data);
                        this.fetchKnowledgeBase(); // Refresh the local knowledge base
                    })
                    .catch(error => {
                        console.error('Error saving to knowledge base:', error);
                    });
                }
            }
        });
    </script>