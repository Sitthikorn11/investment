<script setup>
import { onMounted } from 'vue';
import MainLayout from './layouts/MainLayout.vue';
import PriceChart from './components/PriceChart.vue';
import Markets from './components/Markets.vue';
import NewsSentiment from './components/NewsSentiment.vue';
import PredictionWidget from './components/PredictionWidget.vue';
import TradeWidget from './components/TradeWidget.vue';
import PaperTrading from './components/PaperTrading.vue';
import { store } from './store';

onMounted(() => {
  store.loadPreferences();
  store.connectWebSocket();
  if (store.token) {
    store.fetchPortfolio();
  }
});
</script>

<template>
  <MainLayout>
    <div class="dashboard-header" v-if="store.currentView === 'dashboard'">
      <h1 class="page-title">Dashboard</h1>
      <p class="page-subtitle">Track, analyze, and predict cryptocurrency trends</p>
    </div>
    
    <div class="dashboard-grid" v-if="store.currentView === 'dashboard'">
      <div class="chart-section">
        <PriceChart />
      </div>
      <div class="side-section">
        <TradeWidget />
        <PredictionWidget />
        <NewsSentiment />
      </div>
    </div>
    <div class="markets-section" v-else-if="store.currentView === 'markets'">
      <Markets />
    </div>
    <div class="paper-trading-section" v-else-if="store.currentView === 'paper_trading'">
      <PaperTrading />
    </div>
  </MainLayout>
</template>

<style scoped>
.dashboard-header {
  margin-bottom: 2rem;
}

.page-title {
  font-size: 1.875rem;
  font-weight: 800;
  color: #f8fafc; /* slate-50 */
  margin: 0 0 0.5rem 0;
  letter-spacing: -0.025em;
}

.page-subtitle {
  color: #94a3b8; /* slate-400 */
  font-size: 1rem;
  margin: 0;
}

.dashboard-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.5rem;
}

.chart-section {
  min-width: 0;
}

.side-section {
  min-width: 0;
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.5rem;
}

@media (min-width: 1024px) {
  .side-section {
    grid-template-columns: repeat(3, 1fr);
  }
}
</style>
