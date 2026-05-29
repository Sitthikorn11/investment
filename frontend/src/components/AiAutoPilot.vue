<script setup>
import { computed } from 'vue';
import { store } from '../store';
import { Bot, Power } from 'lucide-vue-next';

const isAutoPilotActive = computed(() => store.isAutoPilotActive);
const logs = computed(() => store.autoPilotLogs);

const toggleBot = () => {
  store.toggleAutoPilot(store.selectedSymbol);
};
</script>

<template>
  <div class="auto-pilot-widget glass-card" :class="{ 'is-active': isAutoPilotActive }">
    <div class="header">
      <div class="title">
        <Bot class="w-6 h-6" :class="{ 'text-green': isAutoPilotActive, 'text-gray': !isAutoPilotActive }" />
        <h3>AI Auto-Pilot</h3>
      </div>
      <button 
        @click="toggleBot" 
        class="power-btn"
        :class="isAutoPilotActive ? 'active' : ''"
      >
        <Power class="w-5 h-5" />
        {{ isAutoPilotActive ? 'STOP' : 'START' }}
      </button>
    </div>

    <div class="status-panel">
      <div class="status-indicator">
        <div class="pulse-ring" v-if="isAutoPilotActive"></div>
        <div class="dot" :class="isAutoPilotActive ? 'bg-green' : 'bg-red'"></div>
        <span class="status-text">{{ isAutoPilotActive ? 'Scanning Market (Target: ' + store.selectedSymbol + ')' : 'System Offline' }}</span>
      </div>
      <p class="desc">
        AI will automatically execute margin trades (500 USDT) based on MA50 crossovers and Market Sentiment.
      </p>
    </div>

    <div class="terminal">
      <div class="terminal-header">
        <span>sys_log_v2.1.0</span>
      </div>
      <div class="terminal-body">
        <div v-if="logs.length === 0" class="log-line empty">
          Ready to initialize sequence...
        </div>
        <transition-group name="list">
          <div 
            v-for="log in logs" 
            :key="log.id" 
            class="log-line"
            :class="[log.action]"
          >
            <span class="prompt">root@investpro:~$</span> {{ log.message }}
          </div>
        </transition-group>
      </div>
    </div>
  </div>
</template>

<style scoped>
.auto-pilot-widget {
  background: var(--glass-bg);
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border);
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
  transition: all 0.3s ease;
}

.auto-pilot-widget.is-active {
  border-color: rgba(16, 185, 129, 0.4);
  box-shadow: 0 0 30px rgba(16, 185, 129, 0.1), inset 0 0 10px rgba(16, 185, 129, 0.05);
}

.header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.title {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.title h3 {
  margin: 0;
  font-weight: 800;
  background: linear-gradient(135deg, #f8fafc, #94a3b8);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
}

.text-green { color: #10b981; }
.text-gray { color: #64748b; }
.bg-green { background-color: #10b981; }
.bg-red { background-color: #ef4444; }

.power-btn {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  background: rgba(255,255,255,0.05);
  border: 1px solid rgba(255,255,255,0.1);
  color: #cbd5e1;
  padding: 0.5rem 1rem;
  border-radius: 999px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
}

.power-btn:hover {
  background: rgba(255,255,255,0.1);
}

.power-btn.active {
  background: rgba(239, 68, 68, 0.1);
  border-color: rgba(239, 68, 68, 0.4);
  color: #ef4444;
  box-shadow: 0 0 15px rgba(239, 68, 68, 0.2);
}

.status-panel {
  margin-bottom: 1.5rem;
}

.status-indicator {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-bottom: 0.5rem;
  position: relative;
}

.dot {
  width: 10px;
  height: 10px;
  border-radius: 50%;
  z-index: 2;
}

.pulse-ring {
  position: absolute;
  left: -3px;
  top: 50%;
  transform: translateY(-50%);
  width: 16px;
  height: 16px;
  background-color: #10b981;
  border-radius: 50%;
  animation: pulse 2s infinite;
  z-index: 1;
}

@keyframes pulse {
  0% { transform: translateY(-50%) scale(1); opacity: 0.6; }
  100% { transform: translateY(-50%) scale(2.5); opacity: 0; }
}

.status-text {
  font-size: 0.9rem;
  font-weight: 600;
  color: #e2e8f0;
}

.desc {
  font-size: 0.85rem;
  color: #94a3b8;
  margin: 0;
}

.terminal {
  background: #020617;
  border-radius: 0.5rem;
  border: 1px solid #1e293b;
  overflow: hidden;
  font-family: 'Fira Code', 'Courier New', Courier, monospace;
}

.terminal-header {
  background: #0f172a;
  padding: 0.25rem 0.75rem;
  font-size: 0.7rem;
  color: #64748b;
  border-bottom: 1px solid #1e293b;
}

.terminal-body {
  padding: 0.75rem;
  height: 200px;
  overflow-y: auto;
  display: flex;
  flex-direction: column-reverse; /* Newest logs at bottom/top depending on structure. unshift pushes to array start, so we render from array start */
  /* If we unshift, index 0 is newest. So default order shows newest at top. Let's make newest at top */
  flex-direction: column; 
}

.terminal-body::-webkit-scrollbar {
  width: 6px;
}
.terminal-body::-webkit-scrollbar-thumb {
  background: #334155;
  border-radius: 3px;
}

.log-line {
  font-size: 0.8rem;
  line-height: 1.4;
  margin-bottom: 0.25rem;
  color: #a3a8b4;
}

.log-line.empty {
  color: #64748b;
  font-style: italic;
}

.prompt {
  color: #3b82f6;
  margin-right: 0.5rem;
}

.log-line.buy, .log-line.long { color: #10b981; font-weight: bold; }
.log-line.sell, .log-line.short { color: #ef4444; font-weight: bold; }
.log-line.error { color: #f59e0b; }
.log-line.info { color: #38bdf8; }

.list-enter-active,
.list-leave-active {
  transition: all 0.3s ease;
}
.list-enter-from {
  opacity: 0;
  transform: translateY(-10px);
}
.list-leave-to {
  opacity: 0;
}
</style>
