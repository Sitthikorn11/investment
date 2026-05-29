<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue';
import { createChart, CandlestickSeries, LineSeries } from 'lightweight-charts';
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
const showBB = computed({
  get: () => store.preferences.showBB,
  set: (val) => store.setShowBB(val)
});
const loading = ref(true);
const errorMsg = ref('');
const showAiSR = ref(false);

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

const chartContainer = ref(null);
let chart = null;
let candleSeries = null;
let ma20Series = null;
let ma50Series = null;
let bbUpperSeries = null;
let bbLowerSeries = null;
let resizeObserver = null;
let lastCandle = null;
let supportLine = null;
let resistanceLine = null;

const initChart = () => {
  if (chart) return;
  
  chart = createChart(chartContainer.value, {
    layout: {
      background: { type: 'solid', color: 'transparent' },
      textColor: '#94a3b8',
      fontFamily: 'Inter, sans-serif'
    },
    grid: {
      vertLines: { color: 'rgba(30, 41, 59, 0.5)' },
      horzLines: { color: 'rgba(30, 41, 59, 0.5)' },
    },
    crosshair: {
      mode: 0,
      vertLine: { color: '#64748b', labelBackgroundColor: '#1e293b' },
      horzLine: { color: '#64748b', labelBackgroundColor: '#1e293b' }
    },
    timeScale: {
      borderColor: 'rgba(30, 41, 59, 1)',
      timeVisible: true,
      secondsVisible: false,
    },
    rightPriceScale: {
      borderColor: 'rgba(30, 41, 59, 1)',
      autoScale: true,
    },
  });

  candleSeries = chart.addSeries(CandlestickSeries, {
    upColor: '#10b981',
    downColor: '#ef4444',
    borderVisible: false,
    wickUpColor: '#10b981',
    wickDownColor: '#ef4444',
  });

  resizeObserver = new ResizeObserver(entries => {
    if (entries.length === 0 || entries[0].target !== chartContainer.value) { return; }
    const newRect = entries[0].contentRect;
    chart.applyOptions({ height: newRect.height, width: newRect.width });
  });

  resizeObserver.observe(chartContainer.value);
};

const fetchChartData = async () => {
  loading.value = true;
  errorMsg.value = '';
  try {
    if (!chart) initChart();

    const response = await api.get('/analytics/indicators', {
      params: { symbol: store.selectedSymbol, limit: 500 }
    });

    const data = response.data;
    if (!data || data.length === 0) throw new Error('No data');

    // Format for Lightweight Charts (Time in seconds)
    const formattedData = data.map(item => ({
      time: Math.floor(new Date(item.timestamp).getTime() / 1000),
      open: parseFloat(item.open),
      high: parseFloat(item.high),
      low: parseFloat(item.low),
      close: parseFloat(item.close)
    }));

    // Ensure unique times and sorted
    const uniqueData = Array.from(new Map(formattedData.map(item => [item.time, item])).values())
      .sort((a, b) => a.time - b.time);

    candleSeries.setData(uniqueData);
    lastCandle = uniqueData[uniqueData.length - 1];

    if (store.livePrice === 0) {
      store.updateLivePrice(lastCandle.close, 0);
    }

    // Moving Averages
    if (ma20Series) chart.removeSeries(ma20Series);
    if (ma50Series) chart.removeSeries(ma50Series);
    
    if (showMA.value) {
      ma20Series = chart.addSeries(LineSeries, { color: '#f59e0b', lineWidth: 2, crosshairMarkerVisible: false });
      const ma20Data = data.map(item => ({
        time: Math.floor(new Date(item.timestamp).getTime() / 1000),
        value: item.ma_1 ? parseFloat(item.ma_1) : null
      })).filter(d => d.value !== null)
        .sort((a, b) => a.time - b.time);
      // Ensure uniqueness
      const uniqueMa20 = Array.from(new Map(ma20Data.map(item => [item.time, item])).values());
      ma20Series.setData(uniqueMa20);

      ma50Series = chart.addSeries(LineSeries, { color: '#8b5cf6', lineWidth: 2, crosshairMarkerVisible: false });
      const ma50Data = data.map(item => ({
        time: Math.floor(new Date(item.timestamp).getTime() / 1000),
        value: item.ma_2 ? parseFloat(item.ma_2) : null
      })).filter(d => d.value !== null)
        .sort((a, b) => a.time - b.time);
      const uniqueMa50 = Array.from(new Map(ma50Data.map(item => [item.time, item])).values());
      ma50Series.setData(uniqueMa50);
    }

    // Bollinger Bands
    if (bbUpperSeries) chart.removeSeries(bbUpperSeries);
    if (bbLowerSeries) chart.removeSeries(bbLowerSeries);

    if (showBB.value) {
      bbUpperSeries = chart.addSeries(LineSeries, { color: 'rgba(59, 130, 246, 0.6)', lineWidth: 1, lineStyle: 2, crosshairMarkerVisible: false });
      const bbUpperData = data.map(item => ({
        time: Math.floor(new Date(item.timestamp).getTime() / 1000),
        value: item.bb_upper ? parseFloat(item.bb_upper) : null
      })).filter(d => d.value !== null)
        .sort((a, b) => a.time - b.time);
      const uniqueBbUpper = Array.from(new Map(bbUpperData.map(item => [item.time, item])).values());
      bbUpperSeries.setData(uniqueBbUpper);

      bbLowerSeries = chart.addSeries(LineSeries, { color: 'rgba(59, 130, 246, 0.6)', lineWidth: 1, lineStyle: 2, crosshairMarkerVisible: false });
      const bbLowerData = data.map(item => ({
        time: Math.floor(new Date(item.timestamp).getTime() / 1000),
        value: item.bb_lower ? parseFloat(item.bb_lower) : null
      })).filter(d => d.value !== null)
        .sort((a, b) => a.time - b.time);
      const uniqueBbLower = Array.from(new Map(bbLowerData.map(item => [item.time, item])).values());
      bbLowerSeries.setData(uniqueBbLower);
    }

    // AI Support/Resistance Lines
    if (supportLine) { candleSeries.removePriceLine(supportLine); supportLine = null; }
    if (resistanceLine) { candleSeries.removePriceLine(resistanceLine); resistanceLine = null; }

    if (showAiSR.value) {
      try {
        const aiRes = await api.get('/analytics/ai-levels', { params: { symbol: store.selectedSymbol } });
        if (aiRes.data && aiRes.data.support) {
          supportLine = candleSeries.createPriceLine({
            price: aiRes.data.support,
            color: '#10b981',
            lineWidth: 2,
            lineStyle: 2, // Dashed
            axisLabelVisible: true,
            title: 'Support',
          });
          resistanceLine = candleSeries.createPriceLine({
            price: aiRes.data.resistance,
            color: '#ef4444',
            lineWidth: 2,
            lineStyle: 2, // Dashed
            axisLabelVisible: true,
            title: 'Resistance',
          });
        }
      } catch (e) {
        console.error('Error fetching AI S/R:', e);
      }
    }

    zoomChart();

  } catch (error) {
    console.error('Error fetching chart data:', error);
    errorMsg.value = 'Failed to load chart data. Please try again.';
  } finally {
    loading.value = false;
  }
};

const zoomChart = () => {
  if (!chart || !candleSeries) return;
  const data = candleSeries.data();
  if (!data || data.length === 0) return;
  
  const totalPoints = data.length;
  // If limit is 30, we want the last 30 points.
  // Logical index starts at 0 for the oldest point.
  const fromIndex = Math.max(0, totalPoints - limit.value);
  const toIndex = totalPoints - 1;
  
  chart.timeScale().setVisibleLogicalRange({
    from: fromIndex,
    to: toIndex
  });
};

watch(() => store.livePrice, (newPrice) => {
  if (newPrice && candleSeries && lastCandle) {
    // Determine new high/low
    const currentHigh = Math.max(lastCandle.high, newPrice);
    const currentLow = Math.min(lastCandle.low, newPrice);
    
    const updatedCandle = {
      time: lastCandle.time,
      open: lastCandle.open,
      high: currentHigh,
      low: currentLow,
      close: newPrice
    };
    
    // Smoothly update the last candle
    candleSeries.update(updatedCandle);
    // Keep reference
    lastCandle = updatedCandle;
  }
});

onMounted(() => {
  fetchChartData();
});

onUnmounted(() => {
  if (resizeObserver) resizeObserver.disconnect();
  if (chart) {
    chart.remove();
    chart = null;
  }
});

watch([limit], () => {
  zoomChart();
});

watch([showMA, showBB, showAiSR, () => store.selectedSymbol], ([newShowMA, newShowBB, newAiSR, newSymbol], [oldShowMA, oldShowBB, oldAiSR, oldSymbol]) => {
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
          <span class="toggle-label">MA</span>
        </label>
        
        <label class="toggle-switch">
          <input type="checkbox" v-model="showBB" />
          <span class="slider"></span>
          <span class="toggle-label">BB</span>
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

    <div class="chart-container-wrapper">
      <div v-if="loading" class="loader-overlay">
        <div class="spinner"></div>
      </div>
      <div ref="chartContainer" class="lw-chart-container"></div>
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

.chart-container-wrapper {
  flex: 1;
  width: 100%;
  position: relative;
  display: flex;
  flex-direction: column;
}

.lw-chart-container {
  flex: 1;
  width: 100%;
  height: 100%;
  min-height: 400px;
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
