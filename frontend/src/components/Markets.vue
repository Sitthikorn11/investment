<script setup>
import { ref, onMounted } from 'vue';
import api from '../services/api';
import { store } from '../store';

const loading = ref(true);
const assets = ref([]);
const correlationMatrix = ref([]);

const fetchData = async () => {
  loading.value = true;
  try {
    // 1. Fetch Assets list
    const assetsRes = await api.get('/assets');
    let assetsList = assetsRes.data;
    if (!Array.isArray(assetsList)) {
      assetsList = typeof assetsList === 'object' && assetsList !== null ? Object.values(assetsList) : [];
    }

    // 2. Fetch Volatility for each asset
    const assetsWithVol = await Promise.all(assetsList.map(async (asset) => {
      try {
        const volRes = await api.get('/analytics/volatility', { params: { symbol: asset.symbol } });
        return {
          ...asset,
          volatility: volRes.data.annualized_volatility_pct 
                        ? parseFloat(volRes.data.annualized_volatility_pct).toFixed(2) 
                        : 'N/A'
        };
      } catch (e) {
        return { ...asset, volatility: 'Error' };
      }
    }));
    
    assets.value = assetsWithVol;

    // 3. Fetch Correlation Matrix
    const corrRes = await api.get('/analytics/correlation');
    correlationMatrix.value = corrRes.data;

  } catch (error) {
    console.error("Failed to load market data", error);
  } finally {
    loading.value = false;
  }
};

onMounted(() => {
  fetchData();
});
</script>

<template>
  <div class="markets-page">
    <div class="header">
      <h2>Market Overview</h2>
      <p>Analyze volatility and asset correlations in real-time</p>
    </div>

    <div v-if="loading" class="loader-overlay">
      <div class="spinner"></div>
    </div>

    <div v-else class="content-grid">
      <!-- Volatility Table -->
      <div class="card overflow-x-auto">
        <h3>Asset Volatility (Annualized)</h3>
        <p class="subtitle">Higher percentage indicates higher price fluctuation risk.</p>
        
        <table class="data-table">
          <thead>
            <tr>
              <th>Asset</th>
              <th>Symbol</th>
              <th class="text-right">Volatility (30D)</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="asset in assets" :key="asset.id">
              <td>
                <div class="asset-info">
                  <span v-if="asset.symbol === 'BTCUSDT'" class="crypto-icon btc">₿</span>
                  <span v-else-if="asset.symbol === 'ETHUSDT'" class="crypto-icon eth">Ξ</span>
                  <span v-else-if="asset.symbol === 'SOLUSDT'" class="crypto-icon sol">◎</span>
                  <span v-else-if="asset.symbol === 'BNBUSDT'" class="crypto-icon bnb">B</span>
                  <span v-else-if="asset.symbol === 'XRPUSDT'" class="crypto-icon xrp">✕</span>
                  <span v-else-if="asset.symbol === 'DOGEUSDT'" class="crypto-icon doge">Ð</span>
                  <span v-else-if="asset.symbol === 'ADAUSDT'" class="crypto-icon ada">₳</span>
                  <span v-else-if="asset.symbol === 'PAXGUSDT'" class="crypto-icon paxg">G</span>
                  <span v-else class="crypto-icon default">{{ asset.symbol.charAt(0) }}</span>
                  <div class="asset-names">
                    <span class="symbol">{{ asset.symbol.replace('USDT', '') }}</span>
                    <span class="name">{{ asset.name }}</span>
                  </div>
                </div>
              </td>
              <td><span class="badge">{{ asset.symbol }}</span></td>
              <td class="text-right">
                <span class="volatility-score" :class="{'high-risk': asset.volatility > 80, 'med-risk': asset.volatility > 50 && asset.volatility <= 80}">
                  {{ asset.volatility }}%
                </span>
              </td>
              <td>
                <button class="action-btn" @click="store.setSymbol(asset.symbol); store.setView('dashboard')">
                  View Chart
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Correlation Matrix -->
      <div class="card">
        <h3>Cross-Asset Correlation</h3>
        <p class="subtitle">Values from -1.0 to 1.0 (1.0 means perfect positive correlation).</p>
        
        <div class="matrix-container" v-if="correlationMatrix.length > 0">
          <div v-for="corr in correlationMatrix" :key="corr.id" class="correlation-item">
            <div class="pair-names">
              <span class="pair1">{{ corr.asset1.symbol }}</span>
              <svg class="swap-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
              <span class="pair2">{{ corr.asset2.symbol }}</span>
            </div>
            
            <div class="score-container">
              <div class="score-bar-bg">
                <div class="score-bar-fill" :style="`width: ${(parseFloat(corr.correlation_coefficient) + 1) * 50}%`" :class="corr.correlation_coefficient > 0 ? 'positive' : 'negative'"></div>
              </div>
              <span class="score-text" :class="corr.correlation_coefficient > 0 ? 'text-positive' : 'text-negative'">
                {{ parseFloat(corr.correlation_coefficient).toFixed(4) }}
              </span>
            </div>
          </div>
        </div>
        <div v-else class="empty-state">
          No correlation data available. Run <code>php artisan analytics:calculate</code> in the backend.
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.markets-page {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
  padding-bottom: 2rem;
}
.header h2 {
  font-size: 1.5rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0 0 0.5rem 0;
}
.header p {
  color: #94a3b8;
  margin: 0;
}
.content-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.5rem;
}
@media (min-width: 1024px) {
  .content-grid {
    grid-template-columns: 3fr 2fr;
  }
}
.card {
  background-color: #0f172a;
  border: 1px solid #1e293b;
  border-radius: 1rem;
  padding: 1.5rem;
  box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
}
.overflow-x-auto {
  overflow-x: auto;
}
.card h3 {
  color: #f8fafc;
  margin: 0 0 0.25rem 0;
  font-size: 1.125rem;
}
.subtitle {
  color: #64748b;
  font-size: 0.875rem;
  margin: 0 0 1.5rem 0;
}
.data-table {
  width: 100%;
  border-collapse: collapse;
}
.data-table th {
  text-align: left;
  padding: 0.75rem 1rem;
  color: #94a3b8;
  font-size: 0.75rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  border-bottom: 1px solid #1e293b;
}
.data-table td {
  padding: 1rem;
  border-bottom: 1px solid #1e293b;
  color: #e2e8f0;
}
.text-right {
  text-align: right !important;
}
.asset-cell {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  font-weight: 600;
}
.icon {
  width: 2rem;
  height: 2rem;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
}
.icon.btc {
  background-color: rgba(249, 115, 22, 0.15);
  color: #f97316;
}
.icon.eth {
  background-color: rgba(99, 102, 241, 0.15);
  color: #818cf8;
}
.asset-names {
  display: flex;
  flex-direction: column;
  line-height: 1.2;
}
.asset-names .name {
  font-size: 0.75rem;
  color: #94a3b8;
  font-weight: 500;
}
.badge {
  background-color: #1e293b;
  color: #cbd5e1;
  padding: 0.25rem 0.5rem;
  border-radius: 0.375rem;
  font-size: 0.75rem;
  font-weight: 600;
}
.volatility-score {
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}
.high-risk { color: #ef4444; }
.med-risk { color: #f59e0b; }

.action-btn {
  background-color: transparent;
  border: 1px solid #3b82f6;
  color: #3b82f6;
  padding: 0.375rem 0.75rem;
  border-radius: 0.375rem;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}
.action-btn:hover {
  background-color: #3b82f6;
  color: white;
}

/* Correlation */
.matrix-container {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
}
.correlation-item {
  background-color: #020617;
  border: 1px solid #1e293b;
  padding: 1rem;
  border-radius: 0.75rem;
}
.pair-names {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1rem;
  margin-bottom: 1rem;
  font-weight: 600;
  color: #e2e8f0;
}
.swap-icon {
  width: 1.25rem;
  height: 1.25rem;
  color: #64748b;
}
.score-container {
  display: flex;
  align-items: center;
  gap: 1rem;
}
.score-bar-bg {
  flex: 1;
  height: 0.5rem;
  background-color: #1e293b;
  border-radius: 9999px;
  overflow: hidden;
  position: relative;
}
.score-bar-fill {
  height: 100%;
  border-radius: 9999px;
  transition: width 0.5s ease;
}
.score-bar-fill.positive { background-color: #10b981; }
.score-bar-fill.negative { background-color: #ef4444; }

.score-text {
  font-weight: 700;
  min-width: 3rem;
  text-align: right;
}
.text-positive { color: #10b981; }
.text-negative { color: #ef4444; }

.empty-state {
  padding: 2rem;
  text-align: center;
  color: #64748b;
  background-color: #020617;
  border-radius: 0.75rem;
  border: 1px dashed #334155;
}
code {
  background-color: #1e293b;
  padding: 0.125rem 0.25rem;
  border-radius: 0.25rem;
  font-family: monospace;
}

.loader-overlay {
  display: flex;
  justify-content: center;
  padding: 4rem;
}
.spinner {
  width: 2.5rem;
  height: 2.5rem;
  border: 4px solid #1e293b;
  border-top-color: #6366f1;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}
@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}
</style>
