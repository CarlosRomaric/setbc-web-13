<!-- resources/views/troubleshooting.blade.php -->
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Troubleshooting Guide</title>
    <!-- Include Bootstrap CSS -->
    <link href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css" rel="stylesheet">
    <style>
        input {
            width: 100%;
            padding: 10px;
            margin: 10px 0;
            box-sizing: border-box;
        }
        .spinner-border {
            width: 3rem;
            height: 3rem;
        }
    </style>
</head>
<body>
    <div id="app" class="container">
        <h1 class="my-4">FAQ de Dépannage</h1>
        <input v-model="query" placeholder="Type your question" @input="debouncedSearch" />

        <div v-if="loading" class="mt-4 text-center">
            <h3>Loading...</h3>
            <div class="spinner-border" role="status">
                <span class="sr-only">Loading...</span>
            </div>
        </div>

        <div v-if="gptResponse && !loading" class="mt-4">
            <h3>Reponse Trouvée:</h3>
            <p v-html="formattedResponse"></p>
        </div>

        <div v-if="!loading && !filteredKnowledge.length && !gptResponse && query" class="mt-4">
            <h3>Aucune réponse trouvée.</h3>
            <p>Veuillez vérifier votre question ou reformuler.</p>
        </div>

        <div v-if="!query || filteredKnowledge.length" class="accordion" id="accordionExample">
            <div class="card" v-for="(item, index) in (filteredKnowledge.length ? filteredKnowledge : knowledge)" :key="index">
                <div class="card-header" :id="'heading' + index">
                    <h2 class="mb-0">
                        <button class="btn btn-link" type="button" data-toggle="collapse" :data-target="'#collapse' + index" aria-expanded="true" :aria-controls="'collapse' + index">
                            @{{ item.question }}
                        </button>
                    </h2>
                </div>
                <div :id="'collapse' + index" class="collapse" :aria-labelledby="'heading' + index" data-parent="#accordionExample">
                    <div class="card-body" v-html="item.solution"></div>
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
        import { knowledge } from '/js/knowledge.js';

        new Vue({
            el: '#app',
            data: {
                query: '',
                knowledge: knowledge,
                gptResponse: '',
                loading: false,
                timeout: null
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
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify(data)
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.choices && data.choices.length > 0) {
                            this.gptResponse = data.choices[0].message.content;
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
                }
            }
        });
    </script>
</body>
</html>