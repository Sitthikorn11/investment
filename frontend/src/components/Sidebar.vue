<script setup>
import { store } from '../store';
</script>

<template>
  <aside class="sidebar" :class="{ 'is-open': store.sidebarOpen }">
    <div class="logo">
      <svg class="logo-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
      <h1>InvestPro</h1>
    </div>
    
    <nav class="nav-menu">
      <a href="#" @click.prevent="store.setView('dashboard')" class="nav-item" :class="{ active: store.currentView === 'dashboard' }">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
        <span>Dashboard</span>
      </a>
      
      <a href="#" @click.prevent="store.setView('markets')" class="nav-item" :class="{ active: store.currentView === 'markets' }">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
        <span>Markets</span>
      </a>

      <a href="#" @click.prevent="store.setView('paper_trading')" class="nav-item" :class="{ active: store.currentView === 'paper_trading' }">
        <svg class="nav-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <span>Paper Trading</span>
      </a>
    </nav>
  </aside>
</template>

<style scoped>
.sidebar {
  width: 16rem;
  background: var(--glass-bg);
  backdrop-filter: blur(20px);
  border-right: 1px solid var(--glass-border);
  display: flex;
  flex-direction: column;
  box-shadow: 5px 0 25px -5px rgba(0, 0, 0, 0.5);
  z-index: 50;
  transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

@media (max-width: 768px) {
  .sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    transform: translateX(-100%);
  }
  .sidebar.is-open {
    transform: translateX(0);
  }
}

.logo {
  height: 5rem;
  display: flex;
  align-items: center;
  padding: 0 1.5rem;
  color: #fff;
  border-bottom: 1px solid var(--glass-border);
  margin-bottom: 1rem;
}
.logo-icon {
  width: 1.75rem;
  height: 1.75rem;
  color: #818cf8;
  margin-right: 0.75rem;
  filter: drop-shadow(0 0 8px rgba(129, 140, 248, 0.6));
}
.logo h1 {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0;
  background: linear-gradient(135deg, #fff, #818cf8);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  letter-spacing: -0.5px;
}
.nav-menu {
  padding: 0 1rem;
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}
.nav-item {
  display: flex;
  align-items: center;
  padding: 0.875rem 1.25rem;
  border-radius: 0.75rem;
  color: #94a3b8;
  text-decoration: none;
  font-weight: 600;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  border: 1px solid transparent;
}
.nav-item:hover {
  background: rgba(255, 255, 255, 0.05);
  color: #f8fafc;
  transform: translateX(4px);
  border-color: rgba(255, 255, 255, 0.1);
}
.nav-item.active {
  background: linear-gradient(90deg, rgba(99, 102, 241, 0.2), transparent);
  color: #818cf8;
  border-left: 3px solid #6366f1;
  border-radius: 0 0.75rem 0.75rem 0;
  box-shadow: inset 10px 0 20px -10px rgba(99, 102, 241, 0.3);
}
.nav-icon {
  width: 1.25rem;
  height: 1.25rem;
  margin-right: 1rem;
  transition: color 0.3s ease;
}
.nav-item.active .nav-icon {
  filter: drop-shadow(0 0 5px rgba(129, 140, 248, 0.6));
}
</style>
