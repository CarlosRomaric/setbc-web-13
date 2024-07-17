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
    </style>
</head>
<body>
    <div id="app" class="container">
        <h1 class="my-4">Guide de Dépannage</h1>
        <input v-model="query" placeholder="Type your question" @input="searchSolution" />

        <div class="accordion" id="accordionExample">
            <div class="card" v-for="(item, index) in filteredKnowledge" :key="index">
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
            },
            computed: {
                filteredKnowledge() {
                    if (this.query) {
                        return this.knowledge.filter(item => 
                            item.question.toLowerCase().includes(this.query.toLowerCase())
                        );
                    }
                    return this.knowledge;
                }
            },
            methods: {
                searchSolution() {
                    // This method is left intentionally empty to trigger the computed property
                }
            }
        });
    </script>
</body>
</html>