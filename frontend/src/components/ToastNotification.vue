<script setup>
import { store } from '../store';
import { CheckCircle, AlertCircle, Info, X } from 'lucide-vue-next';
</script>

<template>
  <div class="toast-container">
    <TransitionGroup name="toast">
      <div 
        v-for="notification in store.notifications" 
        :key="notification.id" 
        class="toast-item"
        :class="notification.type"
      >
        <div class="toast-icon">
          <CheckCircle v-if="notification.type === 'success'" />
          <AlertCircle v-else-if="notification.type === 'error'" />
          <Info v-else />
        </div>
        <div class="toast-content">
          <p>{{ notification.message }}</p>
        </div>
        <button class="close-btn" @click="store.removeNotification(notification.id)">
          <X class="w-4 h-4" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.toast-container {
  position: fixed;
  top: 5rem; /* Below top bar */
  right: 1.5rem;
  z-index: 9999;
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  pointer-events: none; /* Let clicks pass through empty space */
}

.toast-item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  background: rgba(15, 23, 42, 0.9);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 0.75rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
  color: #f8fafc;
  pointer-events: auto; /* Re-enable clicks for the toast itself */
  min-width: 300px;
  max-width: 400px;
}

.toast-item.success {
  border-left: 4px solid #10b981;
}

.toast-item.error {
  border-left: 4px solid #ef4444;
}

.toast-item.info {
  border-left: 4px solid #3b82f6;
}

.toast-icon {
  width: 1.5rem;
  height: 1.5rem;
  display: flex;
  align-items: center;
  justify-content: center;
}

.toast-item.success .toast-icon { color: #10b981; }
.toast-item.error .toast-icon { color: #ef4444; }
.toast-item.info .toast-icon { color: #3b82f6; }

.toast-content {
  flex: 1;
}

.toast-content p {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 500;
}

.close-btn {
  background: transparent;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 0.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: color 0.2s;
}

.close-btn:hover {
  color: #f8fafc;
}

/* Transitions */
.toast-enter-active,
.toast-leave-active {
  transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}

.toast-enter-from {
  opacity: 0;
  transform: translateX(100%);
}

.toast-leave-to {
  opacity: 0;
  transform: translateX(100%);
}

@media (max-width: 640px) {
  .toast-container {
    top: 4rem;
    right: 1rem;
    left: 1rem;
  }
  .toast-item {
    min-width: 0;
    width: 100%;
  }
}
</style>
