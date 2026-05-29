<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import api from '../services/api';
import { store } from '../store';

import { computed } from 'vue';

const limit = computed({
  get: () => store.preferences.limit,
  set: (val) => store.setLimit(val)
});

const showMA = computed({
  get: () => store.preferences.showMA,
  set: (val) => store.setShowMA(val)
});
const loading = ref(true);
const errorMsg = ref('');
const showAiSR = ref(false);

let ws = null;

const assetDetails = {
  'BTCUSDT': { name: 'Bitcoin', icon: '₿', class: 'btc-icon' },
  'ETHUSDT': { name: 'Ethereum', icon: 'Ξ', class: 'eth-icon' },
  'SOLUSDT': { name: 'Solana', icon: 'S', class: 'sol-icon' },
  'BNBUSDT': { name: 'Binance Coin', icon: 'B', class: 'bnb-icon' },
  'XRPUSDT': { name: 'Ripple', icon: '✕', class: 'xrp-icon' },
  'DOGEUSDT': { name: 'Dogecoin', icon: 'Ð', class: 'doge-icon' },
  'ADAUSDT': { name: 'Cardano', icon: '₳', class: 'ada-icon' },
  'PAXGUSDT': { name: 'Gold (PAXG)', icon: 'Au', class: 'gold-icon' },
  'AAPL': { name: 'Apple Inc.', icon: 'A', class: 'aapl-icon' },
  'TSLA': { name: 'Tesla Inc.', icon: 'T', class: 'tsla-icon' },
  'EURUSD=X': { name: 'EUR/USD', icon: '€', class: 'eur-icon' },
  'GC=F': { name: 'Gold (COMEX)', icon: 'Au', class: 'gold-icon' },
};

const currentAsset = computed(() => assetDetails[store.selectedSymbol] || { name: store.selectedSymbol.replace('USDT', ''), icon: '?', class: 'default-icon' });

const formatSymbol = (sym) => {
  if (sym.endsWith('USDT')) return sym.replace('USDT', ' / USDT');
  if (sym === 'EURUSD=X') return 'EUR / USD';
  if (sym === 'GC=F') return 'Gold Futures';
  return sym;
};

const chartRef = ref(null);

const zoomedMin = ref(null);
const zoomedMax = ref(null);
const series = ref([]);

const chartOptions = ref({
  chart: {
    type: 'candlestick',
    height: '100%',
    background: 'transparent',
    events: {
      zoomed: function(chartContext, { xaxis }) {
        zoomedMin.value = xaxis.min;
        zoomedMax.value = xaxis.max;
      },
      scrolled: function(chartContext, { xaxis }) {
        zoomedMin.value = xaxis.min;
        zoomedMax.value = xaxis.max;
      }
    },
    toolbar: { 
      show: true,
      autoSelected: 'zoom',
      tools: {
        download: false,
        pan: true,
        zoom: true,
        zoomin: true,
        zoomout: true,
        reset: true
      }
    },
    zoom: {
      enabled: true,
      type: 'x',
      autoScaleYaxis: true
    },
    animations: { 
      enabled: false 
    }
  },
  theme: { mode: 'dark' },
  xaxis: {
    type: 'datetime',
    labels: { style: { colors: '#94a3b8', fontFamily: 'Inter' } },
    axisBorder: { show: false },
    axisTicks: { show: false },
    tooltip: { enabled: false }
  },
  yaxis: {
    tooltip: { enabled: true },
    labels: {
      style: { colors: '#94a3b8', fontFamily: 'Inter' },
      formatter: (value) => value ? value.toFixed(2) : ''
    }
  },
  grid: {
    borderColor: '#1e293b',
    strokeDashArray: 4,
    padding: { left: 10, right: 10 }
  },
  plotOptions: {
    candlestick: {
      colors: {
        upward: '#10b981', /* emerald-500 */
        downward: '#ef4444' /* red-500 */
      },
      wick: { useFillColor: true }
    }
  },
  stroke: {
    width: [1, 2, 2, 1, 1], // Candlestick, MA1, MA2, BB_Upper, BB_Lower
    curve: 'smooth',
    dashArray: [0, 0, 0, 4, 4] // Dashed lines for BB
  },
  tooltip: {
    theme: 'dark',
    style: { fontSize: '14px', fontFamily: 'Inter' },
    x: { format: 'dd MMM yyyy' }
  }
});

watch(() => store.livePrice, (newPrice) => {
  // Update the last candle on the chart for real-time visual
  if (newPrice && series.value.length > 0 && series.value[0].data.length > 0) {
    const newSeries = [...series.value];
    const newData = [...newSeries[0].data];
    const lastCandle = newData[newData.length - 1];
    
    const newY = [...lastCandle.y];
    newY[3] = newPrice; // Update close
    if (newPrice > newY[1]) newY[1] = newPrice; // Update high
    if (newPrice < newY[2]) newY[2] = newPrice; // Update low
    
    newData[newData.length - 1] = { ...lastCandle, y: newY };
    newSeries[0] = { ...newSeries[0], data: newData };
    
    // Update Vue state directly so the component reacts naturally
    series.value = newSeries;
    
    // To preserve zoom, apply the current zoom bounds to chartOptions
    if (zoomedMin.value && zoomedMax.value) {
      chartOptions.value = {
        ...chartOptions.value,
        xaxis: {
          ...chartOptions.value.xaxis,
          min: zoomedMin.value,
          max: zoomedMax.value
        }
      };
    }
  }
});

const fetchChartData = async () => {
  loading.value = true;
  errorMsg.value = '';
  try {
    const response = await api.get('/analytics/indicators', {
      params: {
        symbol: store.selectedSymbol,
        limit: limit.value
      }
    });

    const data = response.data;
    
    // Candlestick series
    const candleData = data.map(item => ({
      x: new Date(item.timestamp).getTime(),
      y: [item.open, item.high, item.low, item.close]
    }));
    
    const newSeries = [
      { name: 'Candles', type: 'candlestick', data: candleData }
    ];

    // Fallback for live price if websocket hasn't ticked yet
    if (candleData.length > 0 && store.livePrice === 0) {
      const lastCandle = candleData[candleData.length - 1];
      store.updateLivePrice(parseFloat(lastCandle.y[3]), 0);
    }

    if (showMA.value) {
      // MA20 series
      const ma1Data = data.map(item => ({
        x: new Date(item.timestamp).getTime(),
        y: item.ma_1 ? parseFloat(item.ma_1).toFixed(2) : null
      }));
      
      // MA50 series
      const ma2Data = data.map(item => ({
        x: new Date(item.timestamp).getTime(),
        y: item.ma_2 ? parseFloat(item.ma_2).toFixed(2) : null
      }));
      
      newSeries.push({ name: 'MA (20)', type: 'line', data: ma1Data, color: '#f59e0b' });
      newSeries.push({ name: 'MA (50)', type: 'line', data: ma2Data, color: '#8b5cf6' });

      // Bollinger Bands
      if (data[0] && 'bb_upper' in data[0]) {
        const bbUpperData = data.map(item => ({
          x: new Date(item.timestamp).getTime(),
          y: item.bb_upper ? parseFloat(item.bb_upper).toFixed(2) : null
        }));
        const bbLowerData = data.map(item => ({
          x: new Date(item.timestamp).getTime(),
          y: item.bb_lower ? parseFloat(item.bb_lower).toFixed(2) : null
        }));
        newSeries.push({ name: 'BB Upper', type: 'line', data: bbUpperData, color: '#38bdf8' });
        newSeries.push({ name: 'BB Lower', type: 'line', data: bbLowerData, color: '#38bdf8' });
      }

      // Calculate MA Crossovers for Buy/Sell Signals
      let annotations = [];
      for (let i = 1; i < data.length; i++) {
        const prev = data[i - 1];
        const curr = data[i];
        if (prev.ma_1 && prev.ma_2 && curr.ma_1 && curr.ma_2) {
          const p1 = parseFloat(prev.ma_1);
          const p2 = parseFloat(prev.ma_2);
          const c1 = parseFloat(curr.ma_1);
          const c2 = parseFloat(curr.ma_2);
          
          if (p1 <= p2 && c1 > c2) {
            annotations.push({
              x: new Date(curr.timestamp).getTime(),
              y: parseFloat(curr.low) * 0.99,
              marker: { size: 0 },
              label: {
                borderColor: '#10b981',
                style: { color: '#fff', background: '#10b981', fontSize: '10px', fontWeight: 600, padding: { left: 4, right: 4, top: 2, bottom: 2 } },
                text: 'BUY ▲'
              }
            });
          } else if (p1 >= p2 && c1 < c2) {
            annotations.push({
              x: new Date(curr.timestamp).getTime(),
              y: parseFloat(curr.high) * 1.01,
              marker: { size: 0 },
              label: {
                borderColor: '#ef4444',
                style: { color: '#fff', background: '#ef4444', fontSize: '10px', fontWeight: 600, padding: { left: 4, right: 4, top: 2, bottom: 2 } },
                text: 'SELL ▼'
              }
            });
          }
        }
      }
      chartOptions.value = { ...chartOptions.value, annotations: { points: annotations } };

      // Clear annotations if MA is off
      chartOptions.value = { ...chartOptions.value, annotations: { ...chartOptions.value.annotations, points: [] } };
    }

    let yaxisAnnotations = [];
    if (showAiSR.value) {
      try {
        const aiRes = await api.get('/analytics/ai-levels', { params: { symbol: store.selectedSymbol } });
        if (aiRes.data && aiRes.data.support) {
          yaxisAnnotations.push({
            y: aiRes.data.support,
            borderColor: '#10b981',
            strokeDashArray: 2,
            label: { borderColor: '#10b981', style: { color: '#fff', background: '#10b981', fontSize: '10px', fontWeight: 600, padding: { left: 4, right: 4, top: 2, bottom: 2 } }, text: 'AI Support' }
          });
          yaxisAnnotations.push({
            y: aiRes.data.resistance,
            borderColor: '#ef4444',
            strokeDashArray: 2,
            label: { borderColor: '#ef4444', style: { color: '#fff', background: '#ef4444', fontSize: '10px', fontWeight: 600, padding: { left: 4, right: 4, top: 2, bottom: 2 } }, text: 'AI Resistance' }
          });
        }
      } catch (e) {
        console.error('Error fetching AI S/R:', e);
      }
    }
    
    chartOptions.value = { 
      ...chartOptions.value, 
      annotations: { 
        ...chartOptions.value.annotations, 
        yaxis: yaxisAnnotations 
      } 
    };

    series.value = newSeries;
  } catch (error) {
    console.error('Error fetching chart data:', error);
    errorMsg.value = 'Failed to load chart data. Please try again.';
  } finally {
    loading.value = false;
  }
};

onMounted(() => {
  fetchChartData();
});

watch([limit, showMA, showAiSR, () => store.selectedSymbol], ([newLimit, newShowMA, newAiSR, newSymbol], [oldLimit, oldShowMA, oldAiSR, oldSymbol]) => {
  if (newSymbol !== oldSymbol) {
    store.livePrice = 0;
    store.priceChangePercent = 0;
  }
  fetchChartData();
});
</script>

<template>
  <div class="chart-card">
    <div class="card-header">
      <div class="asset-info">
        <div class="asset-icon" :class="currentAsset.class">
          {{ currentAsset.icon }}
        </div>
        <div>
          <div class="asset-title-row">
            <h2 class="asset-name">{{ currentAsset.name }}</h2>
            <div v-if="store.livePrice > 0" class="live-ticker" :class="store.isPriceUp ? 'text-up' : 'text-down'">
              ${{ store.livePrice.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}
              <span class="pct-change">({{ store.priceChangePercent > 0 ? '+' : '' }}{{ store.priceChangePercent.toFixed(2) }}%)</span>
            </div>
          </div>
          <span class="asset-symbol">{{ formatSymbol(store.selectedSymbol) }}</span>
        </div>
      </div>
      
      <div class="controls">
        <div class="timeframe-group">
          <button @click="store.setLimit(30)" :class="['tf-btn', limit === 30 ? 'active' : '']">1M</button>
          <button @click="store.setLimit(90)" :class="['tf-btn', limit === 90 ? 'active' : '']">3M</button>
          <button @click="store.setLimit(180)" :class="['tf-btn', limit === 180 ? 'active' : '']">6M</button>
        </div>
        
        <div class="divider"></div>
        
        <label class="toggle-switch">
          <input type="checkbox" v-model="showMA" />
          <span class="slider"></span>
          <span class="toggle-label">Ind.</span>
        </label>

        <div class="divider"></div>
        
        <label class="toggle-switch ai-toggle">
          <input type="checkbox" v-model="showAiSR" />
          <span class="slider ai-slider"></span>
          <span class="toggle-label ai-label">AI S/R</span>
        </label>
      </div>
    </div>
    
    <div v-if="errorMsg" class="error-msg">
      {{ errorMsg }}
    </div>

    <div class="chart-container">
      <div v-if="loading" class="loader-overlay">
        <div class="spinner"></div>
      </div>
      <VueApexCharts
        v-if="series.length > 0"
        ref="chartRef"
        type="candlestick"
        height="100%"
        :options="chartOptions"
        :series="series"
      />
    </div>
  </div>
</template>

<style scoped>
.chart-card {
  background: var(--glass-bg);
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border);
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.05);
  display: flex;
  flex-direction: column;
  min-height: 600px;
  height: 100%;
}

.card-header {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  margin-bottom: 1.5rem;
}

@media (min-width: 640px) {
  .card-header {
    flex-direction: row;
    justify-content: space-between;
    align-items: center;
  }
}

.asset-info {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.asset-icon {
  width: 3rem;
  height: 3rem;
  border-radius: 50%;
  background-color: rgba(249, 115, 22, 0.15);
  color: #f97316;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
  font-size: 1.5rem;
  box-shadow: inset 0 2px 4px 0 rgba(255, 255, 255, 0.05);
  flex-shrink: 0;
}

.asset-icon.btc-icon { background: linear-gradient(135deg, rgba(249, 115, 22, 0.2), transparent); color: #f97316; box-shadow: 0 0 15px rgba(249, 115, 22, 0.4); }
.asset-icon.eth-icon { background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), transparent); color: #818cf8; box-shadow: 0 0 15px rgba(99, 102, 241, 0.4); }
.asset-icon.sol-icon { background: linear-gradient(135deg, rgba(20, 241, 149, 0.2), transparent); color: #14f195; box-shadow: 0 0 15px rgba(20, 241, 149, 0.4); }
.asset-icon.bnb-icon { background: linear-gradient(135deg, rgba(243, 186, 47, 0.2), transparent); color: #f3ba2f; box-shadow: 0 0 15px rgba(243, 186, 47, 0.4); }
.asset-icon.xrp-icon { background: linear-gradient(135deg, rgba(255, 255, 255, 0.1), transparent); color: #ffffff; box-shadow: 0 0 15px rgba(255, 255, 255, 0.3); }
.asset-icon.doge-icon { background: linear-gradient(135deg, rgba(194, 166, 51, 0.2), transparent); color: #c2a633; box-shadow: 0 0 15px rgba(194, 166, 51, 0.4); }
.asset-icon.ada-icon { background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), transparent); color: #3b82f6; box-shadow: 0 0 15px rgba(59, 130, 246, 0.4); }
.asset-icon.gold-icon { background: linear-gradient(135deg, rgba(255, 215, 0, 0.2), transparent); color: #ffd700; box-shadow: 0 0 15px rgba(255, 215, 0, 0.4); }
.asset-icon.aapl-icon { background: linear-gradient(135deg, rgba(255, 255, 255, 0.15), transparent); color: #ffffff; box-shadow: 0 0 15px rgba(255, 255, 255, 0.3); }
.asset-icon.tsla-icon { background: linear-gradient(135deg, rgba(239, 68, 68, 0.2), transparent); color: #ef4444; box-shadow: 0 0 15px rgba(239, 68, 68, 0.4); }
.asset-icon.eur-icon { background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), transparent); color: #3b82f6; box-shadow: 0 0 15px rgba(59, 130, 246, 0.4); }
.asset-icon.default-icon { background: linear-gradient(135deg, rgba(148, 163, 184, 0.2), transparent); color: #94a3b8; box-shadow: 0 0 15px rgba(148, 163, 184, 0.4); }

.asset-title-row {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.75rem;
}

.asset-name {
  font-size: 1.25rem;
  font-weight: 800;
  color: #f8fafc;
  margin: 0;
  line-height: 1.2;
}

.live-ticker {
  font-size: 1.125rem;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
  transition: color 0.3s ease;
}

.text-up { color: #10b981; }
.text-down { color: #ef4444; }

.pct-change {
  font-size: 0.875rem;
  opacity: 0.9;
  margin-left: 0.25rem;
}

.asset-symbol {
  color: #94a3b8;
  font-size: 0.875rem;
  font-weight: 500;
}

.controls {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  background: rgba(0, 0, 0, 0.2);
  padding: 0.375rem;
  border-radius: 0.75rem;
  border: 1px solid rgba(255, 255, 255, 0.05);
  flex-wrap: wrap;
}

.timeframe-group {
  display: flex;
  gap: 0.25rem;
}

.tf-btn {
  background: transparent;
  border: none;
  color: #64748b;
  padding: 0.375rem 0.75rem;
  border-radius: 0.5rem;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s ease;
}

@media (min-width: 640px) {
  .tf-btn { padding: 0.375rem 1rem; }
}

.tf-btn:hover {
  color: #e2e8f0;
  background-color: #1e293b;
}

.tf-btn.active {
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  color: white;
  box-shadow: 0 4px 10px rgba(99, 102, 241, 0.4);
}

.divider {
  width: 1px;
  height: 1.5rem;
  background-color: #334155;
  margin: 0 0.25rem;
}

.toggle-switch {
  display: flex;
  align-items: center;
  cursor: pointer;
  padding: 0 0.5rem;
}

.toggle-switch input {
  display: none;
}

.slider {
  position: relative;
  width: 2.25rem;
  height: 1.25rem;
  background-color: #1e293b;
  border: 1px solid #334155;
  border-radius: 9999px;
  transition: .3s;
}

.slider:before {
  content: "";
  position: absolute;
  height: 0.875rem;
  width: 0.875rem;
  left: 0.125rem;
  bottom: 0.125rem;
  background-color: white;
  border-radius: 50%;
  transition: .3s;
}

input:checked + .slider {
  background-color: #6366f1;
  border-color: #6366f1;
}

input:checked + .slider:before {
  transform: translateX(1rem);
}

.toggle-label {
  margin-left: 0.5rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: #cbd5e1;
}

.ai-toggle input:checked + .ai-slider {
  background-color: #8b5cf6;
  border-color: #8b5cf6;
}

.ai-label {
  background: linear-gradient(135deg, #a78bfa, #e879f9);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  font-weight: 700;
}

.error-msg {
  background-color: rgba(239, 68, 68, 0.1);
  border: 1px solid #ef4444;
  color: #ef4444;
  padding: 1rem;
  border-radius: 0.5rem;
  text-align: center;
  margin-bottom: 1rem;
}

.chart-container {
  flex: 1;
  min-height: 400px;
  width: 100%;
  position: relative;
}

.loader-overlay {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: rgba(15, 23, 42, 0.8);
  backdrop-filter: blur(4px);
  z-index: 10;
  border-radius: 0.5rem;
}

.spinner {
  width: 2.5rem;
  height: 2.5rem;
  border: 4px solid #334155;
  border-top-color: #6366f1;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}
</style>
