<script setup>
import Sidebar from '../components/Sidebar.vue';
import TopBar from '../components/TopBar.vue';
import AuthModal from '../components/AuthModal.vue';
</script>

<template>
  <div class="app-layout">
    <Sidebar />
    <div class="main-wrapper">
      <TopBar />
      <main class="content-area">
        <slot></slot>
      </main>
    </div>
    <AuthModal />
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
</style>
