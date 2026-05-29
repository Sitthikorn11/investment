<script setup>
import { ref } from 'vue';
import { store } from '../store';
import api from '../services/api';

const isLogin = ref(true);
const loading = ref(false);
const errorMsg = ref('');

const formData = ref({
  name: '',
  email: '',
  password: '',
  password_confirmation: ''
});

const submitForm = async () => {
  loading.value = true;
  errorMsg.value = '';
  
  try {
    if (isLogin.value) {
      const res = await api.post('/auth/login', {
        email: formData.value.email,
        password: formData.value.password
      });
      store.setAuth(res.data.user, res.data.access_token);
      store.toggleAuthModal(false);
    } else {
      const res = await api.post('/auth/register', {
        name: formData.value.name,
        email: formData.value.email,
        password: formData.value.password,
        password_confirmation: formData.value.password_confirmation
      });
      store.setAuth(res.data.user, res.data.access_token);
      store.toggleAuthModal(false);
    }
  } catch (err) {
    if (err.response && err.response.data && err.response.data.errors) {
      const errors = err.response.data.errors;
      errorMsg.value = Object.values(errors).flat().join(' ');
    } else if (err.response && err.response.data && err.response.data.message) {
      errorMsg.value = err.response.data.message;
    } else {
      errorMsg.value = 'An error occurred. Please try again.';
    }
  } finally {
    loading.value = false;
  }
};

const closeModal = () => {
  store.toggleAuthModal(false);
  errorMsg.value = '';
  formData.value = { name: '', email: '', password: '', password_confirmation: '' };
};
</script>

<template>
  <div v-if="store.showAuthModal" class="modal-overlay" @click.self="closeModal">
    <div class="modal-content">
      <button class="close-btn" @click="closeModal">
        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
      </button>

      <div class="tabs">
        <button class="tab-btn" :class="{ active: isLogin }" @click="isLogin = true; errorMsg = ''">Login</button>
        <button class="tab-btn" :class="{ active: !isLogin }" @click="isLogin = false; errorMsg = ''">Register</button>
      </div>

      <div class="form-container">
        <h2 class="form-title">{{ isLogin ? 'Welcome Back' : 'Create Account' }}</h2>
        <p class="form-subtitle">
          {{ isLogin ? 'Enter your credentials to access your account.' : 'Sign up to personalize your experience.' }}
        </p>

        <div v-if="errorMsg" class="error-msg">
          {{ errorMsg }}
        </div>

        <form @submit.prevent="submitForm">
          <div v-if="!isLogin" class="form-group">
            <label>Name</label>
            <input type="text" v-model="formData.name" required placeholder="John Doe" />
          </div>
          
          <div class="form-group">
            <label>Email Address</label>
            <input type="email" v-model="formData.email" required placeholder="john@example.com" />
          </div>
          
          <div class="form-group">
            <label>Password</label>
            <input type="password" v-model="formData.password" required placeholder="••••••••" />
          </div>
          
          <div v-if="!isLogin" class="form-group">
            <label>Confirm Password</label>
            <input type="password" v-model="formData.password_confirmation" required placeholder="••••••••" />
          </div>

          <button type="submit" class="submit-btn" :disabled="loading">
            <span v-if="loading" class="spinner"></span>
            <span v-else>{{ isLogin ? 'Sign In' : 'Sign Up' }}</span>
          </button>
        </form>
      </div>
    </div>
  </div>
</template>

<style scoped>
.modal-overlay {
  position: fixed;
  inset: 0;
  background-color: rgba(2, 6, 23, 0.7);
  backdrop-filter: blur(8px);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  padding: 1rem;
}

.modal-content {
  background-color: #0f172a;
  border: 1px solid #1e293b;
  border-radius: 1rem;
  width: 100%;
  max-width: 400px;
  position: relative;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
  overflow: hidden;
}

.close-btn {
  position: absolute;
  top: 1rem;
  right: 1rem;
  background: none;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 0.25rem;
  border-radius: 0.5rem;
  transition: all 0.2s;
}

.close-btn:hover {
  background-color: #1e293b;
  color: #f8fafc;
}

.close-btn svg {
  width: 1.5rem;
  height: 1.5rem;
}

.tabs {
  display: flex;
  background-color: #1e293b;
}

.tab-btn {
  flex: 1;
  padding: 1rem;
  background: none;
  border: none;
  color: #94a3b8;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
  border-bottom: 2px solid transparent;
}

.tab-btn:hover {
  color: #cbd5e1;
}

.tab-btn.active {
  color: #818cf8;
  border-bottom-color: #6366f1;
  background-color: rgba(99, 102, 241, 0.05);
}

.form-container {
  padding: 2rem;
}

.form-title {
  color: #f8fafc;
  margin: 0 0 0.5rem 0;
  font-size: 1.5rem;
}

.form-subtitle {
  color: #94a3b8;
  font-size: 0.875rem;
  margin: 0 0 1.5rem 0;
}

.form-group {
  margin-bottom: 1rem;
}

.form-group label {
  display: block;
  color: #cbd5e1;
  font-size: 0.875rem;
  font-weight: 500;
  margin-bottom: 0.5rem;
}

.form-group input {
  width: 100%;
  background-color: #1e293b;
  border: 1px solid #334155;
  color: #f8fafc;
  padding: 0.75rem 1rem;
  border-radius: 0.5rem;
  font-family: inherit;
  font-size: 0.875rem;
  outline: none;
  transition: border-color 0.2s;
  box-sizing: border-box;
}

.form-group input:focus {
  border-color: #6366f1;
}

.submit-btn {
  width: 100%;
  background-color: #6366f1;
  color: white;
  border: none;
  padding: 0.75rem;
  border-radius: 0.5rem;
  font-weight: 600;
  font-size: 1rem;
  cursor: pointer;
  margin-top: 1rem;
  transition: background-color 0.2s;
  display: flex;
  justify-content: center;
  align-items: center;
  height: 3rem;
}

.submit-btn:hover:not(:disabled) {
  background-color: #4f46e5;
}

.submit-btn:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.error-msg {
  background-color: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  padding: 0.75rem;
  border-radius: 0.5rem;
  border: 1px solid rgba(239, 68, 68, 0.2);
  margin-bottom: 1rem;
  font-size: 0.875rem;
}

.spinner {
  width: 1.25rem;
  height: 1.25rem;
  border: 2px solid rgba(255, 255, 255, 0.3);
  border-top-color: white;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  to { transform: rotate(360deg); }
}
</style>
