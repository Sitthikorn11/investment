<script setup>
import { ref, onMounted } from 'vue';
import api from '../services/api';
import { Sparkles, TrendingUp, TrendingDown, Minus, Lightbulb } from 'lucide-vue-next';

const loading = ref(true);
const errorMsg = ref('');
const aiData = ref(null);

const fetchAiBrief = async () => {
  loading.value = true;
  errorMsg.value = '';
  try {
    const response = await api.get('/user/paper-trading/ai-brief');
    aiData.value = response.data;
  } catch (error) {
    console.error('Error fetching AI brief:', error);
    errorMsg.value = 'Failed to load AI Insights. Please try again later.';
  } finally {
    loading.value = false;
  }
};

onMounted(() => {
  fetchAiBrief();
});
</script>

<template>
  <div class="ai-widget-card">
    <div class="ai-glow-bg"></div>
    <div class="content">
      <div class="header">
        <div class="title-group">
          <div class="icon-wrapper">
            <Sparkles class="icon" :size="20" />
          </div>
          <h2 class="title">AI Portfolio Insights</h2>
        </div>
        
        <div v-if="aiData && !loading" class="sentiment-badge" :class="[
          aiData.sentiment_score > 0.2 ? 'positive' : 
          aiData.sentiment_score < -0.2 ? 'negative' : 'neutral'
        ]">
          <TrendingUp v-if="aiData.sentiment_score > 0.2" :size="14" />
          <TrendingDown v-else-if="aiData.sentiment_score < -0.2" :size="14" />
          <Minus v-else :size="14" />
          <span>Sentiment: {{ aiData.sentiment_score > 0 ? '+' : '' }}{{ aiData.sentiment_score.toFixed(2) }}</span>
        </div>
      </div>

      <div v-if="loading" class="loading-state">
        <div class="skeleton text-line"></div>
        <div class="skeleton text-line"></div>
        <div class="skeleton text-line short"></div>
      </div>

      <div v-else-if="errorMsg" class="error-state">
        {{ errorMsg }}
      </div>

      <div v-else-if="aiData" class="insight-body">
        <p class="brief-text">{{ aiData.brief }}</p>
        <div class="recommendation-box">
          <strong class="rec-title"><Lightbulb :size="16" /> Recommendation:</strong>
          <p>{{ aiData.recommendation }}</p>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ai-widget-card {
  position: relative;
  background-color: rgba(15, 23, 42, 0.6);
  border: 1px solid rgba(139, 92, 246, 0.3);
  border-radius: 1rem;
  padding: 1.5rem;
  overflow: hidden;
  backdrop-filter: blur(12px);
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5), 0 0 20px -5px rgba(139, 92, 246, 0.15);
}

.ai-glow-bg {
  position: absolute;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: radial-gradient(circle at 50% 0%, rgba(139, 92, 246, 0.15) 0%, transparent 50%);
  pointer-events: none;
  z-index: 0;
}

.content {
  position: relative;
  z-index: 1;
}

.header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.25rem;
  flex-wrap: wrap;
  gap: 1rem;
}

.title-group {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.icon-wrapper {
  background: linear-gradient(135deg, #8b5cf6, #c084fc);
  padding: 0.5rem;
  border-radius: 0.5rem;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  box-shadow: 0 4px 10px rgba(139, 92, 246, 0.4);
  animation: pulse-glow 2s infinite alternate;
}

@keyframes pulse-glow {
  0% { box-shadow: 0 0 5px rgba(139, 92, 246, 0.4); }
  100% { box-shadow: 0 0 15px rgba(139, 92, 246, 0.8); }
}

.title {
  font-size: 1.125rem;
  font-weight: 700;
  color: #f8fafc;
  margin: 0;
  letter-spacing: 0.5px;
}

.sentiment-badge {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  padding: 0.25rem 0.75rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 600;
  border: 1px solid transparent;
}

.sentiment-badge.positive {
  background-color: rgba(16, 185, 129, 0.15);
  color: #34d399;
  border-color: rgba(16, 185, 129, 0.3);
}

.sentiment-badge.negative {
  background-color: rgba(239, 68, 68, 0.15);
  color: #f87171;
  border-color: rgba(239, 68, 68, 0.3);
}

.sentiment-badge.neutral {
  background-color: rgba(148, 163, 184, 0.15);
  color: #94a3b8;
  border-color: rgba(148, 163, 184, 0.3);
}

.insight-body {
  color: #cbd5e1;
  font-size: 0.95rem;
  line-height: 1.5;
}

.brief-text {
  margin-bottom: 1rem;
}

.recommendation-box {
  background-color: rgba(0, 0, 0, 0.2);
  border-left: 4px solid #8b5cf6;
  padding: 0.875rem;
  border-radius: 0 0.5rem 0.5rem 0;
}

.rec-title {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  color: #fbbf24;
}

.recommendation-box p {
  margin-top: 0.375rem;
  margin-bottom: 0;
  color: #e2e8f0;
}

.loading-state {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.skeleton {
  background: linear-gradient(90deg, #1e293b 25%, #334155 50%, #1e293b 75%);
  background-size: 200% 100%;
  animation: loading 1.5s infinite;
  border-radius: 0.25rem;
}

.text-line {
  height: 1rem;
  width: 100%;
}

.text-line.short {
  width: 70%;
}

@keyframes loading {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}

.error-state {
  color: #ef4444;
  background-color: rgba(239, 68, 68, 0.1);
  padding: 1rem;
  border-radius: 0.5rem;
  border: 1px solid rgba(239, 68, 68, 0.2);
  text-align: center;
}
</style>
