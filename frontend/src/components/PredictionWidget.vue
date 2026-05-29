<script setup>
import { ref, watch, onMounted } from 'vue';
import api from '../services/api';
import { store } from '../store';

const loading = ref(true);
const prediction = ref(null);
const errorMsg = ref('');

const fetchPrediction = async () => {
  if (!store.selectedSymbol) return;
  
  loading.value = true;
  errorMsg.value = '';
  try {
    const res = await api.get('/analytics/predict', {
      params: { symbol: store.selectedSymbol }
    });
    prediction.value = res.data;
  } catch (error) {
    console.error('Failed to fetch prediction:', error);
    errorMsg.value = 'Failed to load predictive analytics.';
  } finally {
    loading.value = false;
  }
};

watch(() => store.selectedSymbol, fetchPrediction);

onMounted(() => {
  fetchPrediction();
});

const getSignalColor = (signal) => {
  if (signal?.includes('Buy')) return 'color-buy';
  if (signal?.includes('Sell')) return 'color-sell';
  return 'color-neutral';
};

// Removed getTrendIcon as we'll use inline SVGs
</script>

<template>
  <div class="prediction-card">
    <div class="card-header">
      <div class="title-with-icon">
        <span class="pulse-dot"></span>
        <h3>AI Advance Predictor</h3>
      </div>
      <p class="subtitle">24-48H Forecasting for {{ store.selectedSymbol.replace('USDT', '') }}</p>
    </div>

    <div v-if="loading" class="loader-overlay">
      <div class="spinner"></div>
    </div>
    <div v-else-if="errorMsg" class="error-msg">
      {{ errorMsg }}
    </div>
    <div v-else-if="prediction" class="prediction-content">
      
      <div class="forecast-banner" :class="getSignalColor(prediction.signal)">
        <div class="forecast-main">
          <span class="forecast-label">AI Signal:</span>
          <span class="forecast-value">{{ prediction.signal }}</span>
        </div>
        <div class="forecast-prob">
          {{ prediction.probability }}% Confidence
        </div>
      </div>

      <div class="insight-box">
        <div class="insight-row">
          <span class="label">Expected Trend:</span>
          <span class="value trend-value">
            <svg v-if="prediction.trend?.includes('Upward')" class="trend-icon text-green" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
            <svg v-else-if="prediction.trend?.includes('Downward')" class="trend-icon text-red" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0v-8m0 8l-8-8-4 4-6-6"></path></svg>
            <svg v-else class="trend-icon text-gray" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path></svg>
            {{ prediction.trend }}
          </span>
        </div>
        <div class="insight-row">
          <span class="label">RSI (14) Momentum:</span>
          <span class="value">{{ prediction.rsi }}</span>
        </div>
        
        <div class="reasoning-text">
          <p>{{ prediction.reasoning }}</p>
        </div>
      </div>

    </div>
  </div>
</template>

<style scoped>
.prediction-card {
  background: var(--glass-bg);
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border);
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.05);
  position: relative;
  overflow: hidden;
  margin-bottom: 1.5rem;
}

/* Glassmorphism accent */
.prediction-card::before {
  content: '';
  position: absolute;
  top: -50px;
  right: -50px;
  width: 150px;
  height: 150px;
  background: radial-gradient(circle, rgba(99,102,241,0.15) 0%, rgba(0,0,0,0) 70%);
  border-radius: 50%;
  pointer-events: none;
}

.card-header {
  margin-bottom: 1.25rem;
}

.title-with-icon {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.pulse-dot {
  width: 10px;
  height: 10px;
  background-color: #6366f1;
  border-radius: 50%;
  box-shadow: 0 0 0 0 rgba(99, 102, 241, 0.7);
  animation: pulse 2s infinite;
}

@keyframes pulse {
  0% { box-shadow: 0 0 0 0 rgba(99, 102, 241, 0.7); }
  70% { box-shadow: 0 0 0 10px rgba(99, 102, 241, 0); }
  100% { box-shadow: 0 0 0 0 rgba(99, 102, 241, 0); }
}

.card-header h3 {
  color: #f8fafc;
  margin: 0;
  font-size: 1.125rem;
  font-weight: 700;
  letter-spacing: 0.025em;
}

.subtitle {
  color: #94a3b8;
  font-size: 0.75rem;
  margin: 0.25rem 0 0 1.125rem;
}

.prediction-content {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.forecast-banner {
  display: flex;
  flex-direction: column;
  padding: 1rem;
  border-radius: 0.75rem;
  border: 1px solid rgba(255, 255, 255, 0.1);
  background: rgba(255, 255, 255, 0.03);
  backdrop-filter: blur(10px);
}

.forecast-banner.color-buy {
  background: linear-gradient(90deg, rgba(16, 185, 129, 0.15), rgba(16, 185, 129, 0.05));
  border-left: 4px solid #10b981;
}

.forecast-banner.color-sell {
  background: linear-gradient(90deg, rgba(239, 68, 68, 0.15), rgba(239, 68, 68, 0.05));
  border-left: 4px solid #ef4444;
}

.forecast-banner.color-neutral {
  background: linear-gradient(90deg, rgba(148, 163, 184, 0.15), rgba(148, 163, 184, 0.05));
  border-left: 4px solid #94a3b8;
}

.forecast-main {
  display: flex;
  align-items: baseline;
  gap: 0.5rem;
  margin-bottom: 0.25rem;
}

.forecast-label {
  font-size: 0.75rem;
  text-transform: uppercase;
  color: #cbd5e1;
  font-weight: 600;
}

.forecast-value {
  font-size: 1.25rem;
  font-weight: 800;
  color: #f8fafc;
}

.color-buy .forecast-value { color: #10b981; }
.color-sell .forecast-value { color: #ef4444; }

.forecast-prob {
  font-size: 0.875rem;
  font-weight: 600;
  color: #f8fafc;
  opacity: 0.9;
}

.insight-box {
  background-color: rgba(15, 23, 42, 0.6);
  border-radius: 0.5rem;
  padding: 1rem;
}

.insight-row {
  display: flex;
  justify-content: space-between;
  margin-bottom: 0.5rem;
  font-size: 0.875rem;
}

.insight-row .label {
  color: #94a3b8;
}

.insight-row .value {
  color: #f1f5f9;
  font-weight: 600;
}

.trend-value {
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.trend-icon {
  width: 1.25rem;
  height: 1.25rem;
}

.text-green { color: #10b981; }
.text-red { color: #ef4444; }
.text-gray { color: #94a3b8; }

.reasoning-text {
  margin-top: 1rem;
  padding-top: 1rem;
  border-top: 1px dashed #334155;
}

.reasoning-text p {
  margin: 0;
  font-size: 0.875rem;
  line-height: 1.5;
  color: #cbd5e1;
  font-style: italic;
}

.loader-overlay {
  display: flex;
  justify-content: center;
  padding: 2rem;
}

.spinner {
  width: 2rem;
  height: 2rem;
  border: 3px solid #1e293b;
  border-top-color: #6366f1;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

.error-msg {
  color: #ef4444;
  font-size: 0.875rem;
  text-align: center;
  padding: 1rem;
}
</style>
