<template>
  <card class="custom-panel">
    <div class="custom-panel-content">
      <div v-if="!responseReceived" class="button-container">
        <button class="consult-ai-button" @click="consultAI" :disabled="loading">Consult AI</button>
      </div>
      <div v-if="loading" class="loader-container">
        <div class="loader"></div>
      </div>
      <div v-if="responseReceived" class="response-container">
        <vue-markdown-render :source="animatedResponse" :latex="true" :options="markdownOptions"></vue-markdown-render>
      </div>
    </div>
  </card>
</template>

<script>
import VueMarkdownRender from 'vue-markdown-render';
import katex from 'katex';
import 'katex/dist/katex.min.css'; // Import KaTeX CSS

export default {
  components: {
    VueMarkdownRender,
  },
  props: ['resourceName', 'resourceId', 'panel'],
  data() {
    return {
      loading: false,
      responseReceived: false,
      aiResponse: '',
      animatedResponse: '',
    };
  },
  methods: {
    consultAI() {
      this.loading = true; // Start loading
      // Prepare the data to be sent in the POST request
      const requestData = {
        resourceName: this.resourceName,
        resourceId: this.resourceId,
        panel: this.panel,
      };

      // Send POST request to /askai
      // Nova.request() : le client HTTP de Nova (jeton CSRF déjà posé). Pentest
      // V16 : plus d'axios 0.21 embarqué dans ce composant.
      Nova.request().post('/askai', requestData)
        .then(response => {
          // Store the response data as Markdown with LaTeX
          this.aiResponse = response.data;
          this.loading = false; // Stop loading
          this.responseReceived = true; // Set flag to true to show the response and hide the button
          this.animateText(); // Start animating the text
        })
        .catch(error => {
          // Handle any errors here
          console.error('Error consulting AI:', error);
          this.loading = false; // Stop loading in case of error
        });
    },
    animateText() {
      let index = 0;
      const fullText = this.aiResponse;
      this.animatedResponse = '';

      const interval = setInterval(() => {
        if (index < fullText.length) {
          this.animatedResponse += fullText.charAt(index);
          index++;
        } else {
          clearInterval(interval);
        }
      }, 20); // Faster typing speed (20ms intervals)
    }
  },
  computed: {
    markdownOptions() {
      return {
        html: true,
        breaks: true,
        typographer: true,
        linkify: true,
        katex: katex, // Enable KaTeX processing
        plugins: [
          // Add other plugins if necessary
        ],
        highlight: function (str, lang) {
          if (lang && hljs.getLanguage(lang)) {
            try {
              return hljs.highlight(lang, str).value;
            } catch (__) {}
          }
          return ''; // use external default escaping
        },
      };
    }
  }
}
</script>

<style scoped>
.custom-panel-content {
  padding: 20px;
  background-color: #ffffff;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.button-container {
  display: flex;
  justify-content: center;
  align-items: center;
  height: 100%;
}

.consult-ai-button {
  background-color: #3490dc;
  color: white;
  padding: 10px 20px;
  border: none;
  border-radius: 5px;
  font-size: 16px;
  cursor: pointer;
}

.consult-ai-button:disabled {
  background-color: #b0c4de;
  cursor: not-allowed;
}

.consult-ai-button:hover:not(:disabled) {
  background-color: #2779bd;
}

.loader-container {
  display: flex;
  justify-content: center;
  align-items: center;
  height: 100%;
}

.loader {
  border: 4px solid #f3f3f3; /* Light grey */
  border-top: 4px solid #3490dc; /* Blue */
  border-radius: 50%;
  width: 24px;
  height: 24px;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}

.response-container {
  text-align: left; /* Align text to the left */
  margin-top: 20px;
  font-size: 16px;
  color: #333;
  white-space: pre-wrap; /* To keep line breaks */
}
</style>