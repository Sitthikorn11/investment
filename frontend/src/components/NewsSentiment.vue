<script setup>
import { ref, onMounted } from 'vue';
import VueApexCharts from 'vue3-apexcharts';
import api from '../services/api';

const loading = ref(true);
const sentimentData = ref({
  gauge_score: 50,
  signal: 'Neutral',
  news: []
});

const gaugeOptions = ref({
  chart: {
    type: 'radialBar',
    animations: { enabled: false }
  },
  plotOptions: {
    radialBar: {
      startAngle: -90,
      endAngle: 90,
      track: {
        background: '#1e293b',
        strokeWidth: '97%',
        margin: 5,
        dropShadow: {
          enabled: true,
          top: 2,
          left: 0,
          color: '#999',
          opacity: 1,
          blur: 2
        }
      },
      dataLabels: {
        name: {
          show: false
        },
        value: {
          offsetY: -2,
          fontSize: '22px',
          fontWeight: 700,
          color: '#f8fafc',
          formatter: function (val) {
            return val + "%";
          }
        }
      }
    }
  },
  fill: {
    type: 'gradient',
    gradient: {
      shade: 'dark',
      type: 'horizontal',
      gradientToColors: ['#10b981'],
      stops: [0, 100]
    }
  },
  stroke: {
    lineCap: 'round'
  },
  colors: ['#ef4444'], // Red to Green
});

const fetchSentiment = async () => {
  loading.value = true;
  try {
    const res = await api.get('/analytics/sentiment');
    sentimentData.value = res.data;
  } catch (error) {
    console.error('Failed to fetch sentiment', error);
  } finally {
    loading.value = false;
  }
};

const getSignalColor = (signal) => {
  if (signal.includes('Buy')) return 'text-green';
  if (signal.includes('Sell')) return 'text-red';
  return 'text-gray';
};

const getLabelClass = (label) => {
  if (label === 'bullish') return 'badge-bullish';
  if (label === 'bearish') return 'badge-bearish';
  return 'badge-neutral';
};

const triggerFetch = async () => {
  try {
    loading.value = true;
    await api.get('/trigger-news-fetch');
    await fetchSentiment();
  } catch (e) {
    console.error(e);
    loading.value = false;
  }
};

onMounted(() => {
  fetchSentiment();
});
</script>

<template>
  <div class="sentiment-card">
    <div class="card-header">
      <div class="title-group">
        <h3>AI Market Sentiment</h3>
        <button class="refresh-btn" @click="triggerFetch" :disabled="loading">
          <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" width="16" height="16"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
        </button>
      </div>
      <p class="subtitle">Based on NLP analysis of recent news</p>
    </div>

    <div v-if="loading" class="loader-overlay">
      <div class="spinner"></div>
    </div>

    <div v-else class="sentiment-content">
      <div class="gauge-container">
        <VueApexCharts
          type="radialBar"
          height="250"
          :options="gaugeOptions"
          :series="[sentimentData.gauge_score]"
        />
        <div class="signal-display">
          <span class="signal-label">Recommendation:</span>
          <span class="signal-value" :class="getSignalColor(sentimentData.signal)">
            {{ sentimentData.signal }}
          </span>
        </div>
      </div>

      <div class="news-list">
        <h4>Recent Signals</h4>
        <div v-if="sentimentData.news.length === 0" class="empty-news">
          No news data available. Click refresh to fetch.
        </div>
        <div v-for="news in sentimentData.news.slice(0, 5)" :key="news.id" class="news-item">
          <a :href="news.url" target="_blank" class="news-title">{{ news.title }}</a>
          <div class="news-meta">
            <div class="meta-left">
              <span class="source-badge" :class="news.source === 'Cointelegraph' ? 'crypto' : 'stock'">{{ news.source || 'News' }}</span>
              <span class="time">{{ new Date(news.published_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'}) }}</span>
            </div>
            <span class="badge" :class="getLabelClass(news.sentiment_label)">
              {{ news.sentiment_label.toUpperCase() }} ({{ news.sentiment_score > 0 ? '+' : '' }}{{ news.sentiment_score }})
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.sentiment-card {
  background: var(--glass-bg);
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border);
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), inset 0 1px 0 rgba(255, 255, 255, 0.05);
  display: flex;
  flex-direction: column;
  height: 100%;
  position: relative;
}

.card-header h3 {
  color: #f8fafc;
  margin: 0;
  font-size: 1.125rem;
}

.title-group {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.refresh-btn {
  background: transparent;
  border: 1px solid #334155;
  color: #94a3b8;
  border-radius: 0.375rem;
  padding: 0.25rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all 0.2s;
}

.refresh-btn:hover:not(:disabled) {
  color: #fff;
  border-color: #6366f1;
}

.subtitle {
  color: #64748b;
  font-size: 0.75rem;
  margin: 0.25rem 0 1rem 0;
}

.sentiment-content {
  display: flex;
  flex-direction: column;
  gap: 1.5rem;
}

.gauge-container {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-top: -20px;
}

.signal-display {
  display: flex;
  flex-direction: column;
  align-items: center;
  margin-top: -30px;
}

.signal-label {
  font-size: 0.75rem;
  color: #94a3b8;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.signal-value {
  font-size: 1.5rem;
  font-weight: 800;
  text-transform: uppercase;
}

.text-green { color: #10b981; }
.text-red { color: #ef4444; }
.text-gray { color: #94a3b8; }

.news-list {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  flex: 1;
  overflow-y: auto;
}

.news-list h4 {
  color: #e2e8f0;
  font-size: 0.875rem;
  margin: 0 0 0.5rem 0;
  border-bottom: 1px solid #1e293b;
  padding-bottom: 0.5rem;
}

.empty-news {
  font-size: 0.875rem;
  color: #64748b;
  text-align: center;
  padding: 1rem 0;
}

.news-item {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid #1e293b;
}

.news-item:last-child {
  border-bottom: none;
}

.news-title {
  color: #cbd5e1;
  font-size: 0.875rem;
  text-decoration: none;
  line-height: 1.4;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  transition: color 0.2s;
}

.news-title:hover {
  color: #6366f1;
}

.news-meta {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.meta-left {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.source-badge {
  font-size: 0.6rem;
  font-weight: 600;
  padding: 0.125rem 0.375rem;
  border-radius: 0.25rem;
  letter-spacing: 0.5px;
}

.source-badge.crypto {
  background: rgba(245, 158, 11, 0.2);
  color: #f59e0b;
}

.source-badge.stock {
  background: rgba(59, 130, 246, 0.2);
  color: #3b82f6;
}

.time {
  font-size: 0.75rem;
  color: #64748b;
}

.badge {
  font-size: 0.65rem;
  font-weight: 700;
  padding: 0.125rem 0.375rem;
  border-radius: 0.25rem;
}

.badge-bullish {
  background-color: rgba(16, 185, 129, 0.2);
  color: #10b981;
}

.badge-bearish {
  background-color: rgba(239, 68, 68, 0.2);
  color: #ef4444;
}

.badge-neutral {
  background-color: rgba(148, 163, 184, 0.2);
  color: #94a3b8;
}

.loader-overlay {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: rgba(15, 23, 42, 0.8);
  backdrop-filter: blur(2px);
  z-index: 10;
  border-radius: 1rem;
}

.spinner {
  width: 2rem;
  height: 2rem;
  border: 3px solid #1e293b;
  border-top-color: #6366f1;
  border-radius: 50%;
  animation: spin 1s linear infinite;
}

@keyframes spin {
  0% { transform: rotate(0deg); }
  100% { transform: rotate(360deg); }
}
</style>
