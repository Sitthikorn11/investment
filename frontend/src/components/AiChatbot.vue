<script setup>
import { ref, onMounted, nextTick } from 'vue';
import { MessageSquare, X, Send, Bot, Mic } from 'lucide-vue-next';
import api from '../services/api';
import { store } from '../store';

const isOpen = ref(false);
const message = ref('');
const messages = ref([
  { id: 1, text: "Hello! I'm your AI Trading Assistant. Ask me about your portfolio or specific assets like BTC, TSLA, etc.", sender: 'ai' }
]);
const isTyping = ref(false);
const messagesContainer = ref(null);
const isListening = ref(false);
let recognition = null;

onMounted(() => {
  if ('webkitSpeechRecognition' in window || 'SpeechRecognition' in window) {
    const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    recognition = new SpeechRecognition();
    recognition.lang = 'th-TH'; // support Thai by default, will also pick up english usually
    recognition.continuous = false;
    recognition.interimResults = false;

    recognition.onstart = () => {
      isListening.value = true;
    };

    recognition.onresult = (event) => {
      const transcript = event.results[0][0].transcript;
      message.value = transcript;
      sendMessage();
    };

    recognition.onerror = (event) => {
      console.error('Speech recognition error', event.error);
      isListening.value = false;
    };

    recognition.onend = () => {
      isListening.value = false;
    };
  }
});

const startListening = () => {
  if (recognition) {
    if (isListening.value) {
      recognition.stop();
    } else {
      recognition.start();
    }
  } else {
    alert("Your browser does not support the Web Speech API. Please try Google Chrome.");
  }
};

const toggleChat = () => {
  isOpen.value = !isOpen.value;
  if (isOpen.value) {
    scrollToBottom();
  }
};

const scrollToBottom = async () => {
  await nextTick();
  if (messagesContainer.value) {
    messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
  }
};

const sendMessage = async () => {
  if (!message.value.trim() || !store.token) return;

  const userMsg = message.value.trim();
  messages.value.push({ id: Date.now(), text: userMsg, sender: 'user' });
  message.value = '';
  isTyping.value = true;
  scrollToBottom();

  try {
    const res = await api.post('/user/paper-trading/chat', { message: userMsg });
    
    // Simulate natural typing delay based on message length (min 800ms)
    setTimeout(() => {
      isTyping.value = false;
      messages.value.push({ id: Date.now() + 1, text: res.data.reply, sender: 'ai' });
      scrollToBottom();
      
      // If action requires portfolio reload
      if (res.data.action === 'reload_portfolio') {
        store.fetchPortfolio();
        store.addNotification('success', 'J.A.R.V.I.S Order Executed Successfully');
      }
    }, 800);

  } catch (error) {
    console.error('Chat error:', error);
    isTyping.value = false;
    messages.value.push({ id: Date.now() + 1, text: "Sorry, I'm having trouble connecting to the server right now. Please try again later.", sender: 'ai' });
    scrollToBottom();
  }
};

// Format markdown bold text (**text**) to HTML <strong>
const formatMessage = (text) => {
  return text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
};
</script>

<template>
  <div class="chatbot-container">
    <!-- Floating Action Button -->
    <button class="chat-fab" :class="{ 'is-open': isOpen }" @click="toggleChat">
      <X v-if="isOpen" class="fab-icon" />
      <MessageSquare v-else class="fab-icon" />
    </button>

    <!-- Chat Window -->
    <Transition name="slide-up">
      <div v-if="isOpen" class="chat-window glass-panel">
        
        <!-- Header -->
        <div class="chat-header">
          <div class="header-info">
            <div class="ai-avatar">
              <Bot class="bot-icon" />
              <span class="status-dot"></span>
            </div>
            <div>
              <h3>AI Assistant</h3>
              <p>Online</p>
            </div>
          </div>
        </div>

        <!-- Warning if not logged in -->
        <div v-if="!store.token" class="auth-warning">
          Please log in to use the AI Assistant.
        </div>

        <!-- Messages Area -->
        <div class="chat-messages" ref="messagesContainer">
          <div v-for="msg in messages" :key="msg.id" class="message-wrapper" :class="msg.sender">
            <div class="message-bubble" :class="msg.sender" v-html="formatMessage(msg.text)"></div>
          </div>
          
          <!-- Typing Indicator -->
          <div v-if="isTyping" class="message-wrapper ai">
            <div class="typing-indicator message-bubble ai">
              <span></span>
              <span></span>
              <span></span>
            </div>
          </div>
        </div>

        <!-- Input Area -->
        <form class="chat-input-area" @submit.prevent="sendMessage">
          <button 
            type="button" 
            class="mic-btn" 
            :class="{ 'listening': isListening }" 
            @click="startListening"
            :disabled="!store.token || isTyping"
            title="Voice Command"
          >
            <Mic class="mic-icon" />
            <span v-if="isListening" class="pulse-ring"></span>
          </button>
          
          <input 
            v-model="message" 
            type="text" 
            placeholder="Ask or say 'ซื้อ BTC 5000'..." 
            :disabled="!store.token || isTyping"
          />
          <button type="submit" :disabled="!message.trim() || !store.token || isTyping" class="send-btn">
            <Send class="send-icon" />
          </button>
        </form>

      </div>
    </Transition>
  </div>
</template>

<style scoped>
.chatbot-container {
  position: fixed;
  bottom: 2rem;
  right: 2rem;
  z-index: 1000;
  display: flex;
  flex-direction: column;
  align-items: flex-end;
}
@media (max-width: 768px) {
  .chatbot-container {
    bottom: 1rem;
    right: 1rem;
  }
}

.chat-fab {
  width: 3.5rem;
  height: 3.5rem;
  border-radius: 50%;
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  border: none;
  color: white;
  cursor: pointer;
  box-shadow: 0 10px 25px -5px rgba(99, 102, 241, 0.5);
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
  z-index: 1001;
}

.chat-fab:hover {
  transform: scale(1.1);
  box-shadow: 0 15px 30px -5px rgba(99, 102, 241, 0.6);
}

.chat-fab.is-open {
  background: rgba(30, 41, 59, 0.8);
  backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
}

.fab-icon {
  width: 1.5rem;
  height: 1.5rem;
}

.chat-window {
  position: absolute;
  bottom: 4.5rem;
  right: 0;
  width: 350px;
  height: 500px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  /* Reusing global .glass-panel styles via class, but adding specific overrides */
  background: rgba(15, 23, 42, 0.75) !important;
  border-radius: 1.25rem;
  transform-origin: bottom right;
}

@media (max-width: 768px) {
  .chat-window {
    width: calc(100vw - 2rem);
    height: calc(100dvh - 7rem);
    bottom: 4rem;
    right: 1rem;
    border-radius: 1rem;
    z-index: 1002;
  }
}

/* Vue Transition */
.slide-up-enter-active,
.slide-up-leave-active {
  transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.slide-up-enter-from,
.slide-up-leave-to {
  opacity: 0;
  transform: scale(0.9) translateY(20px);
}

.chat-header {
  padding: 1rem 1.25rem;
  border-bottom: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(0, 0, 0, 0.2);
}

.header-info {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.ai-avatar {
  position: relative;
  width: 2.5rem;
  height: 2.5rem;
  border-radius: 50%;
  background: linear-gradient(135deg, #6366f1, #c084fc);
  display: flex;
  align-items: center;
  justify-content: center;
}

.bot-icon {
  width: 1.25rem;
  height: 1.25rem;
  color: white;
}

.status-dot {
  position: absolute;
  bottom: 0;
  right: 0;
  width: 10px;
  height: 10px;
  background: #10b981;
  border: 2px solid #0f172a;
  border-radius: 50%;
}

.header-info h3 {
  margin: 0;
  font-size: 1rem;
  font-weight: 700;
  color: #f8fafc;
}

.header-info p {
  margin: 0;
  font-size: 0.75rem;
  color: #10b981;
  font-weight: 500;
}

.auth-warning {
  padding: 0.75rem;
  background: rgba(239, 68, 68, 0.1);
  color: #f87171;
  font-size: 0.8rem;
  text-align: center;
  border-bottom: 1px solid rgba(239, 68, 68, 0.2);
}

.chat-messages {
  flex: 1;
  padding: 1.25rem;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.message-wrapper {
  display: flex;
  width: 100%;
}

.message-wrapper.user {
  justify-content: flex-end;
}

.message-wrapper.ai {
  justify-content: flex-start;
}

.message-bubble {
  max-width: 80%;
  padding: 0.75rem 1rem;
  border-radius: 1rem;
  font-size: 0.875rem;
  line-height: 1.4;
  word-wrap: break-word;
}

.message-bubble :deep(strong) {
  color: #fff;
  font-weight: 700;
}

.message-bubble.user {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  color: white;
  border-bottom-right-radius: 0.25rem;
  box-shadow: 0 4px 10px rgba(99, 102, 241, 0.2);
}

.message-bubble.ai {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #e2e8f0;
  border-bottom-left-radius: 0.25rem;
}

/* Typing Indicator */
.typing-indicator {
  display: flex;
  gap: 0.25rem;
  align-items: center;
  padding: 0.875rem 1rem;
}

.typing-indicator span {
  width: 6px;
  height: 6px;
  background: #94a3b8;
  border-radius: 50%;
  animation: typing 1.4s infinite both;
}

.typing-indicator span:nth-child(1) { animation-delay: 0s; }
.typing-indicator span:nth-child(2) { animation-delay: 0.2s; }
.typing-indicator span:nth-child(3) { animation-delay: 0.4s; }

@keyframes typing {
  0%, 80%, 100% { transform: scale(0); opacity: 0.5; }
  40% { transform: scale(1); opacity: 1; }
}

.chat-input-area {
  padding: 1rem;
  background: rgba(15, 23, 42, 0.6);
  border-top: 1px solid rgba(255, 255, 255, 0.05);
  display: flex;
  gap: 0.5rem;
  align-items: center;
}

.chat-input-area input {
  flex: 1;
  background: rgba(30, 41, 59, 0.8);
  border: 1px solid rgba(255, 255, 255, 0.1);
  padding: 0.75rem 1rem;
  border-radius: 999px;
  color: #f8fafc;
  font-size: 0.95rem;
  outline: none;
  transition: all 0.3s ease;
}

.chat-input-area input:focus {
  border-color: #3b82f6;
  box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
}

.chat-input-area input:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.send-btn {
  background: #3b82f6;
  color: white;
  border: none;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.3s ease;
}

.send-btn:hover:not(:disabled) {
  background: #2563eb;
  transform: scale(1.05);
}

.send-btn:disabled {
  background: #475569;
  cursor: not-allowed;
  opacity: 0.5;
}

.send-icon {
  width: 18px;
  height: 18px;
  margin-left: -2px; /* optical alignment for send icon */
}

.mic-btn {
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #94a3b8;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.3s ease;
  position: relative;
}

.mic-btn:hover:not(:disabled) {
  background: rgba(255, 255, 255, 0.1);
  color: #e2e8f0;
}

.mic-btn.listening {
  background: rgba(239, 68, 68, 0.2);
  border-color: rgba(239, 68, 68, 0.5);
  color: #ef4444;
}

.mic-icon {
  width: 18px;
  height: 18px;
  z-index: 2;
}

.pulse-ring {
  position: absolute;
  top: 0; left: 0; right: 0; bottom: 0;
  border-radius: 50%;
  background: rgba(239, 68, 68, 0.4);
  z-index: 1;
  animation: pulse-mic 1.5s infinite ease-out;
}

@keyframes pulse-mic {
  0% { transform: scale(1); opacity: 1; }
  100% { transform: scale(1.5); opacity: 0; }
}

/* Custom Scrollbar for Chat */
.chat-messages::-webkit-scrollbar {
  width: 4px;
}
.chat-messages::-webkit-scrollbar-track {
  background: transparent;
}
.chat-messages::-webkit-scrollbar-thumb {
  background: rgba(255, 255, 255, 0.1);
  border-radius: 10px;
}
</style>
