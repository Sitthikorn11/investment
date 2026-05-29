<script setup>
import { ref, onMounted, computed } from 'vue';
import { store } from '../store';
import api from '../services/api';

const assets = ref([]);
const amountUsdt = ref(100);
const tradeType = ref('buy');
const stopLoss = ref(null);
const takeProfit = ref(null);
const loading = ref(false);
const errorMsg = ref('');
const successMsg = ref('');

const walletBalance = computed(() => {
  return store.paperPortfolio?.wallet?.balance_usdt || 0;
});

onMounted(async () => {
  try {
    const res = await api.get('/assets');
    if (res.data && Array.isArray(res.data)) {
      assets.value = res.data;
    } else if (res.data && typeof res.data === 'object') {
      assets.value = Object.values(res.data);
    }
  } catch (e) {
    console.error('Failed to load assets for trade widget', e);
  }
});

const submitTrade = async () => {
  if (!store.token) {
    store.toggleAuthModal(true);
    return;
  }
  
  loading.value = true;
  errorMsg.value = '';
  successMsg.value = '';
  
  const res = await store.executeTrade(store.selectedSymbol, tradeType.value, amountUsdt.value, stopLoss.value, takeProfit.value);
  
  if (res.success) {
    const msg = `Successfully executed ${tradeType.value.toUpperCase()} for $${amountUsdt.value} of ${store.selectedSymbol}`;
    successMsg.value = msg;
    store.addNotification('success', msg);
    amountUsdt.value = 100; // reset
    stopLoss.value = null;
    takeProfit.value = null;
  } else {
    errorMsg.value = res.error;
    store.addNotification('error', res.error);
  }
  
  loading.value = false;
  
  setTimeout(() => {
    successMsg.value = '';
    errorMsg.value = '';
  }, 5000);
};

const setQuickAmount = (percentage) => {
  amountUsdt.value = Math.max(10, Math.floor((walletBalance.value * percentage) / 100));
};

const formatSymbol = (sym) => {
  if (sym.endsWith('USDT')) return sym.replace('USDT', '');
  if (sym === 'EURUSD=X') return 'EUR/USD';
  if (sym === 'GC=F') return 'Gold';
  return sym;
};
</script>

<template>
  <div class="trade-section glass-card">
    <div class="trade-header">
      <h3>Trade</h3>
      <select v-model="store.selectedSymbol" class="asset-select" @change="store.setSymbol($event.target.value)">
        <option v-for="asset in assets" :key="asset.symbol" :value="asset.symbol">
          {{ asset.name }} ({{ asset.symbol }})
        </option>
        <option v-if="assets.length === 0" :value="store.selectedSymbol">{{ store.selectedSymbol }}</option>
      </select>
    </div>
    
    <p class="live-price">Current Price: <strong>${{ store.livePrice ? Number(store.livePrice).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Loading...' }}</strong></p>
    
    <div class="trade-tabs">
      <button :class="['tab-btn', tradeType === 'buy' ? 'buy-active' : '']" @click="tradeType = 'buy'">Long (Buy)</button>
      <button :class="['tab-btn', tradeType === 'sell' ? 'sell-active' : '']" @click="tradeType = 'sell'">Short (Sell)</button>
    </div>

    <form @submit.prevent="submitTrade" class="trade-form">
      <div class="form-group">
        <label>Margin Amount (USDT) - <span class="avail-bal">Avail: ${{ walletBalance.toLocaleString(undefined, {minimumFractionDigits: 2}) }}</span></label>
        <div class="quick-input-wrapper">
          <input type="number" v-model="amountUsdt" min="10" step="any" required />
          <span class="currency-badge">USDT</span>
        </div>
        <div class="quick-btns">
          <button type="button" @click="setQuickAmount(25)">25%</button>
          <button type="button" @click="setQuickAmount(50)">50%</button>
          <button type="button" @click="setQuickAmount(75)">75%</button>
          <button type="button" @click="setQuickAmount(100)">MAX</button>
        </div>
      </div>
      
      <div class="risk-management">
        <div class="input-group">
          <label>Stop Loss (Optional)</label>
          <input type="number" v-model="stopLoss" step="any" min="0" placeholder="Price" />
        </div>
        <div class="input-group">
          <label>Take Profit (Optional)</label>
          <input type="number" v-model="takeProfit" step="any" min="0" placeholder="Price" />
        </div>
      </div>

      <div v-if="errorMsg" class="alert error">{{ errorMsg }}</div>
      <div v-if="successMsg" class="alert success">{{ successMsg }}</div>

      <button type="submit" class="execute-btn" :class="tradeType" :disabled="loading || !store.token">
        <span v-if="loading" class="spinner"></span>
        <span v-else>OPEN {{ tradeType.toUpperCase() === 'BUY' ? 'LONG' : 'SHORT' }} ({{ formatSymbol(store.selectedSymbol) }})</span>
      </button>
      
      <p v-if="!store.token" class="login-hint">Please sign in to trade.</p>
    </form>
  </div>
</template>

<style scoped>
.glass-card {
  background: var(--glass-bg);
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border);
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.05);
}

.trade-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.trade-header h3 {
  margin: 0;
}

.asset-select {
  background: #0f172a;
  color: white;
  border: 1px solid #334155;
  padding: 0.5rem;
  border-radius: 0.5rem;
  outline: none;
  font-family: inherit;
  font-weight: 600;
  cursor: pointer;
}

.live-price {
  font-size: 1.1rem;
  margin-bottom: 1rem;
}

.trade-tabs {
  display: flex;
  margin-bottom: 1.5rem;
  background: rgba(0, 0, 0, 0.2);
  border-radius: 0.75rem;
  border: 1px solid rgba(255, 255, 255, 0.05);
  padding: 0.25rem;
}

.tab-btn {
  flex: 1;
  padding: 0.75rem;
  background: none;
  border: none;
  color: #94a3b8;
  font-weight: 600;
  cursor: pointer;
}

.buy-active {
  background: linear-gradient(135deg, #10b981, #059669);
  color: white;
  border-radius: 0.5rem;
  box-shadow: 0 4px 10px rgba(16, 185, 129, 0.4);
}
.sell-active {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  color: white;
  border-radius: 0.5rem;
  box-shadow: 0 4px 10px rgba(239, 68, 68, 0.4);
}

.trade-form .form-group { margin-bottom: 1.5rem; }
.trade-form label { display: block; margin-bottom: 0.5rem; color: #cbd5e1; font-weight: 500; font-size: 0.9rem; }

.avail-bal {
  float: right;
  color: #94a3b8;
  font-size: 0.8rem;
}

.quick-input-wrapper {
  position: relative;
  display: flex;
  align-items: center;
  margin-bottom: 0.75rem;
}
.trade-form input {
  width: 100%;
  padding: 0.875rem;
  padding-right: 4rem;
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 0.75rem;
  color: white;
  font-size: 1.2rem;
  font-weight: 600;
  transition: all 0.3s;
  backdrop-filter: blur(10px);
}
.trade-form input:focus {
  border-color: #6366f1;
  outline: none;
  box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
  background: rgba(255, 255, 255, 0.05);
}
.currency-badge {
  position: absolute;
  right: 1rem;
  color: #64748b;
  font-weight: 600;
  font-size: 0.875rem;
}
.quick-btns {
  display: flex;
  gap: 0.5rem;
}
.quick-btns button {
  flex: 1;
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #cbd5e1;
  padding: 0.5rem 0;
  border-radius: 0.375rem;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}
.quick-btns button:hover {
  background: rgba(255, 255, 255, 0.1);
  color: white;
}

.risk-management {
  display: flex;
  gap: 1rem;
  margin-bottom: 1.5rem;
}

.risk-management .input-group {
  flex: 1;
}

.execute-btn {
  width: 100%;
  padding: 1rem;
  border: none;
  border-radius: 0.75rem;
  font-weight: 800;
  font-size: 1.1rem;
  color: white;
  cursor: pointer;
  margin-top: 1rem;
  text-transform: uppercase;
  letter-spacing: 0.5px;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.execute-btn.buy {
  background: linear-gradient(135deg, #10b981, #059669);
  box-shadow: 0 4px 15px -3px rgba(16, 185, 129, 0.4);
}
.execute-btn.buy:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 8px 20px -3px rgba(16, 185, 129, 0.6);
}
.execute-btn.sell {
  background: linear-gradient(135deg, #ef4444, #dc2626);
  box-shadow: 0 4px 15px -3px rgba(239, 68, 68, 0.4);
}
.execute-btn.sell:hover:not(:disabled) {
  transform: translateY(-2px);
  box-shadow: 0 8px 20px -3px rgba(239, 68, 68, 0.6);
}
.execute-btn:disabled {
  background: rgba(148, 163, 184, 0.1);
  color: #64748b;
  cursor: not-allowed;
  box-shadow: none;
  transform: none;
}

.login-hint {
  text-align: center;
  margin-top: 1rem;
  font-size: 0.85rem;
  color: #94a3b8;
}

.alert {
  padding: 0.75rem;
  border-radius: 0.5rem;
  margin-bottom: 1rem;
  font-size: 0.875rem;
}
.alert.error { background: rgba(239, 68, 68, 0.1); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.2); }
.alert.success { background: rgba(16, 185, 129, 0.1); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.2); }

.spinner {
  display: inline-block;
  width: 1.25rem;
  height: 1.25rem;
  border: 2px solid rgba(255,255,255,0.3);
  border-radius: 50%;
  border-top-color: #fff;
  animation: spin 1s ease-in-out infinite;
}
@keyframes spin { to { transform: rotate(360deg); } }
</style>
