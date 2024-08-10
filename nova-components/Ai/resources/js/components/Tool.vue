<template>
  <card class="custom-panel">
    <div class="custom-panel-content">
      <div v-if="!responseReceived" class="button-container">
        <button class="consult-ai-button" @click="consultAI">Consult AI</button>
      </div>
      <div v-if="responseReceived" class="response-container">
        <p v-html="animatedResponse"></p>
      </div>
    </div>
  </card>
</template>

<script>
import axios from 'axios';

export default {
  props: ['resourceName', 'resourceId', 'panel'],
  data() {
    return {
      responseReceived: false,
      aiResponse: '',
      animatedResponse: '',
    };
  },
  methods: {
    consultAI() {
      // Prepare the data to be sent in the POST request
      const requestData = {
        resourceName: this.resourceName,
        resourceId: this.resourceId,
        panel: this.panel,
      };

      // Send POST request to /askai
      axios.post('/askai', requestData)
        .then(response => {
          // Handle the response here
          this.aiResponse = response.data; // Store the response data
          this.responseReceived = true; // Set flag to true to show the response and hide the button
          this.animateText(); // Start animating the text
        })
        .catch(error => {
          // Handle any errors here
          console.error('Error consulting AI:', error);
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

.consult-ai-button:hover {
  background-color: #2779bd;
}

.response-container {
  text-align: left; /* Align text to the left */
  margin-top: 20px;
  font-size: 16px;
  color: #333;
  white-space: pre-wrap; /* To keep line breaks */
}
</style>