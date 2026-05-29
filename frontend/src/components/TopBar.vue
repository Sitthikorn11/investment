<script setup>
import { ref, onMounted } from 'vue';
import { Menu } from 'lucide-vue-next';
import { store } from '../store';
import api from '../services/api';

const assets = ref([
  { symbol: 'BTCUSDT', name: 'Bitcoin' },
  { symbol: 'ETHUSDT', name: 'Ethereum' }
]);

const showDropdown = ref(false);

onMounted(async () => {
  try {
    const res = await api.get('/assets');
    let data = res.data;
    if (data) {
      if (!Array.isArray(data) && typeof data === 'object') {
        data = Object.values(data);
      }
      if (Array.isArray(data) && data.length > 0) {
        assets.value = data;
      }
    }
  } catch (e) {
    console.error('Failed to load assets', e);
  }
});

const handleLogout = async () => {
  try {
    await api.post('/user/logout');
  } catch (e) {
    console.error('Logout error', e);
  } finally {
    store.clearAuth();
    showDropdown.value = false;
  }
};
</script>

<template>
  <header class="topbar">
    <div class="left-section">
      <button class="mobile-menu-btn" @click="store.toggleSidebar(true)">
        <Menu class="menu-icon" />
      </button>
      <div class="search-box">
        <svg class="search-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
        <input type="text" placeholder="Search markets..." class="search-input" />
      </div>
    </div>
    
    <div class="right-section">
      <!-- Asset Selector -->
      <div class="asset-selector">
        <select v-model="store.selectedSymbol" class="asset-select" @change="store.setSymbol($event.target.value)">
          <option v-for="asset in assets" :key="asset.symbol" :value="asset.symbol">
            {{ asset.name }} ({{ asset.symbol }})
          </option>
        </select>
      </div>

      <!-- Auth Section -->
      <div v-if="store.user" class="user-menu-container">
        <div class="avatar" @click="showDropdown = !showDropdown">
          {{ store.user.name.substring(0, 2).toUpperCase() }}
        </div>
        
        <div v-if="showDropdown" class="user-dropdown">
          <div class="user-info">
            <p class="user-name">{{ store.user.name }}</p>
            <p class="user-email">{{ store.user.email }}</p>
          </div>
          <div class="dropdown-divider"></div>
          <button class="dropdown-item">Preferences</button>
          <button class="dropdown-item text-red" @click="handleLogout">Sign out</button>
        </div>
      </div>
      
      <button v-else class="login-btn" @click="store.toggleAuthModal(true)">
        Sign In
      </button>
    </div>
  </header>
</template>

<style scoped>
.topbar {
  height: 5rem;
  background: var(--glass-bg);
  backdrop-filter: blur(20px);
  border-bottom: 1px solid var(--glass-border);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 2rem;
  position: sticky;
  top: 0;
  z-index: 10;
  box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.2);
}
.left-section, .right-section {
  display: flex;
  align-items: center;
  gap: 1.5rem;
}
.mobile-menu-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: none;
  color: #f8fafc;
  cursor: pointer;
  padding: 0.5rem;
}
.menu-icon {
  width: 1.5rem;
  height: 1.5rem;
}
@media (min-width: 768px) {
  .mobile-menu-btn { display: none; }
}
.search-box {
  position: relative;
  display: none;
}
@media (min-width: 768px) {
  .search-box { display: block; }
}
@media (max-width: 640px) {
  .topbar { padding: 0 1rem; }
  .left-section, .right-section { gap: 0.5rem; }
  .asset-select { padding: 0.5rem 2rem 0.5rem 0.75rem; font-size: 0.8rem; }
  .login-btn { padding: 0.5rem 1rem; font-size: 0.8rem; }
}
.search-icon {
  width: 1.25rem;
  height: 1.25rem;
  color: #64748b;
  position: absolute;
  left: 1rem;
  top: 50%;
  transform: translateY(-50%);
}
.search-input {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 9999px;
  padding: 0.625rem 1rem 0.625rem 2.75rem;
  font-size: 0.875rem;
  color: #f8fafc;
  outline: none;
  width: 250px;
  transition: all 0.3s ease;
  backdrop-filter: blur(10px);
}
.search-input:focus {
  border-color: #6366f1;
  box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
  background: rgba(255, 255, 255, 0.08);
}
.asset-selector { position: relative; }
.asset-select {
  appearance: none;
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(10px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #f8fafc;
  padding: 0.625rem 2.75rem 0.625rem 1.25rem;
  border-radius: 0.75rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  outline: none;
  transition: all 0.3s ease;
}
.asset-select:hover { border-color: rgba(255, 255, 255, 0.2); background: rgba(255, 255, 255, 0.08); }
.asset-select:focus { border-color: #6366f1; box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15); }
.asset-select option {
  background-color: #0f172a;
  color: #f8fafc;
}
.asset-selector::after {
  content: '▼';
  font-size: 0.7rem;
  color: #94a3b8;
  position: absolute;
  right: 1.25rem;
  top: 50%;
  transform: translateY(-50%);
  pointer-events: none;
}
.login-btn {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  color: white;
  border: none;
  padding: 0.625rem 1.5rem;
  border-radius: 9999px;
  font-size: 0.875rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.3s ease;
  box-shadow: 0 4px 15px -3px rgba(99, 102, 241, 0.4);
}
.login-btn:hover { 
  transform: translateY(-2px);
  box-shadow: 0 8px 20px -3px rgba(99, 102, 241, 0.6);
}
.user-menu-container { position: relative; }
.avatar {
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 50%;
  background: linear-gradient(135deg, #6366f1, #c084fc);
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-weight: 800;
  font-size: 1.125rem;
  cursor: pointer;
  box-shadow: 0 4px 15px -3px rgba(139, 92, 246, 0.5);
  transition: transform 0.2s ease;
}
.avatar:hover { transform: scale(1.05); }
.user-dropdown {
  position: absolute;
  top: calc(100% + 1rem);
  right: 0;
  width: 220px;
  background: rgba(15, 23, 42, 0.8);
  backdrop-filter: blur(16px);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 1rem;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
  padding: 0.5rem 0;
  z-index: 20;
}
.user-info {
  padding: 0.75rem 1.25rem;
}
.user-name {
  color: #f8fafc;
  font-weight: 700;
  font-size: 0.95rem;
  margin: 0;
}
.user-email {
  color: #94a3b8;
  font-size: 0.75rem;
  margin: 0;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.dropdown-divider {
  height: 1px;
  background: rgba(255, 255, 255, 0.1);
  margin: 0.5rem 0;
}
.dropdown-item {
  display: block;
  width: 100%;
  text-align: left;
  background: none;
  border: none;
  padding: 0.625rem 1.25rem;
  color: #cbd5e1;
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
}
.dropdown-item:hover {
  background: rgba(255, 255, 255, 0.05);
  color: #fff;
  padding-left: 1.5rem;
}
.text-red { color: #f87171; }
.text-red:hover { color: #fca5a5; background: rgba(239, 68, 68, 0.1); }
</style>
