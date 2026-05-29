<script setup>
import Sidebar from '../components/Sidebar.vue';
import TopBar from '../components/TopBar.vue';
import AuthModal from '../components/AuthModal.vue';
import AiChatbot from '../components/AiChatbot.vue';
import ToastNotification from '../components/ToastNotification.vue';
import { store } from '../store';
</script>

<template>
  <div class="app-layout">
    <Sidebar />
    <div v-if="store.sidebarOpen" class="sidebar-backdrop" @click="store.toggleSidebar(false)"></div>
    <div class="main-wrapper">
      <TopBar />
      <main class="content-area">
        <slot></slot>
      </main>
    </div>
    <AuthModal />
    <AiChatbot />
    <ToastNotification />
  </div>
</template>

<style scoped>
.app-layout {
  display: flex;
  height: 100vh;
  color: #e2e8f0;
  font-family: 'Inter', system-ui, sans-serif;
  overflow: hidden;
  background: transparent;
}
.sidebar-backdrop {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  backdrop-filter: blur(4px);
  z-index: 40;
}
@media (max-width: 768px) {
  .sidebar-backdrop {
    display: block;
  }
}
.main-wrapper {
  flex: 1;
  display: flex;
  flex-direction: column;
  height: 100vh;
  overflow: hidden;
}
.content-area {
  flex: 1;
  overflow-y: auto;
  padding: 1.5rem;
  scroll-behavior: smooth;
}

@media (max-width: 768px) {
  .content-area {
    padding: 1rem;
  }
}
</style>
