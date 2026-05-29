<script setup>
import { computed, ref, onMounted } from 'vue';
import { store } from '../store';
import api from '../services/api';
import AiBriefWidget from './AiBriefWidget.vue';
import AiAutoPilot from './AiAutoPilot.vue';

const metrics = ref(null);
const rebalance = ref(null);

const loadAnalytics = async () => {
  if (!store.token) return;
  try {
    const resMetrics = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/metrics', {
      headers: { 'Authorization': `Bearer ${store.token}`, 'Accept': 'application/json' }
    });
    if (resMetrics.ok) metrics.value = await resMetrics.json();

    const resRebalance = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/rebalance-recommendation', {
      headers: { 'Authorization': `Bearer ${store.token}`, 'Accept': 'application/json' }
    });
    if (resRebalance.ok) rebalance.value = await resRebalance.json();
  } catch (e) {
    console.error('Failed to load advanced analytics', e);
  }
};

onMounted(() => {
  if (store.token) {
    loadAnalytics();
  }
});

const portfolio = computed(() => {
  const p = JSON.parse(JSON.stringify(store.paperPortfolio));
  if (!p || !p.positions) return p;

  let totalPositionsEquity = 0;

  p.positions = p.positions.map(pos => {
    // Inject real-time price from websocket for ANY asset in the portfolio
    const livePriceData = store.livePrices[pos.asset.symbol];
    if (livePriceData) {
      const livePrice = parseFloat(livePriceData);
      const investedValue = pos.amount * pos.avg_buy_price;
      const currentValue = pos.amount * livePrice;
      
      let pnl = 0;
      if (pos.type === 'short') {
        pnl = investedValue - currentValue;
      } else {
        pnl = currentValue - investedValue;
      }
      
      // Calculate percent based on USDT invested (margin)
      const pnlPercent = pos.investment_usdt > 0 ? (pnl / pos.investment_usdt) * 100 : 0;
      
      pos.current_price = livePrice;
      pos.current_value = currentValue;
      pos.unrealized_pnl = pnl;
      pos.unrealized_pnl_percent = pnlPercent.toFixed(2);
    }
    
    // Accumulate the real equity of this position (Margin + PnL)
    totalPositionsEquity += parseFloat(pos.investment_usdt || 0) + parseFloat(pos.unrealized_pnl || 0);
    
    return pos;
  });

  if (p.wallet) {
    p.wallet.total_equity = parseFloat(p.wallet.balance_usdt) + totalPositionsEquity;
    p.wallet.total_pnl = p.wallet.total_equity - 10000;
  }

  return p;
});

const closePosition = async (id) => {
  if (confirm("Are you sure you want to close this position?")) {
    const res = await store.closePosition(id);
    if (!res.success) {
      store.addNotification('error', "Error closing position: " + res.error);
    } else {
      store.addNotification('success', "Position closed successfully!");
    }
  }
};

const handleReset = async () => {
  if (confirm("Are you sure you want to reset your Paper Trading account back to $10,000? All positions and history will be lost.")) {
    await store.resetPaperAccount();
    await loadAnalytics();
    store.addNotification('success', "Account has been reset to $10,000.");
  }
};

const formatSymbol = (sym) => {
  if (sym.endsWith('USDT')) return sym.replace('USDT', '');
  if (sym === 'EURUSD=X') return 'EUR/USD';
  if (sym === 'GC=F') return 'Gold';
  return sym;
};
</script>

<template>
  <div class="paper-trading">
    <div v-if="!store.token" class="unauth-state">
      <h2>Virtual Paper Trading</h2>
      <p>Test the AI's predictions without risking real money.</p>
      <button class="login-btn" @click="store.toggleAuthModal(true)">Sign In to Start Trading</button>
    </div>
    
    <div v-else class="dashboard-content">
      <div class="header-actions">
        <h2>Virtual Portfolio</h2>
        <button class="reset-btn" @click="handleReset">Reset Account</button>
      </div>

      <AiBriefWidget class="mb-6" />
      <AiAutoPilot class="mb-6" />

      <div v-if="metrics" class="summary-cards">
        <div class="card glass-card">
          <span class="label">Win Rate</span>
          <h3 class="value" :class="metrics.win_rate_percent >= 50 ? 'text-green' : 'text-red'">
            {{ metrics.win_rate_percent }}%
          </h3>
          <p class="subtitle">From {{ metrics.total_closed_trades }} trades</p>
        </div>
        <div class="card glass-card">
          <span class="label">Max Drawdown</span>
          <h3 class="value text-red">
            -{{ metrics.max_drawdown_percent }}%
          </h3>
        </div>
        <div class="card glass-card">
          <span class="label">Sharpe Ratio</span>
          <h3 class="value text-green">
            {{ metrics.sharpe_ratio }}
          </h3>
        </div>
      </div>

      <div class="summary-cards">
        <div class="card glass-card">
          <span class="label">Total Equity</span>
          <h3 class="value">${{ portfolio.wallet.total_equity?.toLocaleString(undefined, {minimumFractionDigits: 2}) || '0.00' }}</h3>
        </div>
        <div class="card glass-card">
          <span class="label">Available Cash (USDT)</span>
          <h3 class="value">${{ portfolio.wallet.balance_usdt?.toLocaleString(undefined, {minimumFractionDigits: 2}) || '0.00' }}</h3>
        </div>
        <div class="card glass-card">
          <span class="label">Total PnL</span>
          <h3 class="value" :class="portfolio.wallet.total_pnl >= 0 ? 'text-green' : 'text-red'">
            {{ portfolio.wallet.total_pnl >= 0 ? '+' : '' }}${{ portfolio.wallet.total_pnl?.toLocaleString(undefined, {minimumFractionDigits: 2}) || '0.00' }}
          </h3>
        </div>
      </div>
      <div v-if="rebalance" class="rebalance-widget glass-card mb-6">
        <div class="rebalance-header">
          <h3>Portfolio Rebalancing <span>({{ rebalance.profile }} Profile)</span></h3>
        </div>
        <div class="rebalance-bars">
          <div v-for="rec in rebalance.recommendations" :key="rec.asset_category" class="rec-item">
            <div class="rec-info">
              <span>{{ rec.asset_category }}</span>
              <span>{{ rec.current_weight_percent }}% &rarr; {{ rec.target_weight_percent }}%</span>
            </div>
            <div class="progress-bar">
              <div class="progress-fill" :class="rec.action.toLowerCase()" :style="{ width: Math.min(100, (rec.current_weight_percent / rec.target_weight_percent) * 100) + '%' }"></div>
            </div>
            <div class="rec-action" :class="rec.action.toLowerCase()">
              {{ rec.action }} {{ rec.action !== 'Hold' ? '$' + Math.abs(rec.difference_usdt).toLocaleString(undefined, {minimumFractionDigits: 2}) : '' }}
            </div>
          </div>
        </div>
      </div>

      <div class="main-grid">
        <div class="positions-section glass-card overflow-x-auto">
          <h3>Open Positions</h3>
          <div v-if="portfolio.positions.length === 0" class="empty-state">No open positions.</div>
          <table v-else class="data-table">
            <thead>
              <tr>
                <th>Asset</th>
                <th>Type</th>
                <th>Margin</th>
                <th>Avg Price</th>
                <th>SL / TP</th>
                <th>Current Value</th>
                <th>PnL</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="pos in portfolio.positions" :key="pos.id">
                <td><strong>{{ formatSymbol(pos.asset.symbol) }}</strong></td>
                <td>
                  <span :class="['type-badge', pos.type]">{{ pos.type.toUpperCase() }}</span>
                </td>
                <td>${{ parseFloat(pos.investment_usdt || 0).toLocaleString(undefined, {minimumFractionDigits: 2}) }}</td>
                <td>${{ parseFloat(pos.avg_buy_price).toLocaleString(undefined, {minimumFractionDigits: 2}) }}</td>
                <td>
                  <div class="sl-tp">
                    <span v-if="pos.stop_loss" class="text-red">SL: {{ parseFloat(pos.stop_loss) }}</span>
                    <span v-if="pos.take_profit" class="text-green">TP: {{ parseFloat(pos.take_profit) }}</span>
                    <span v-if="!pos.stop_loss && !pos.take_profit" class="text-muted">-</span>
                  </div>
                </td>
                <td>${{ pos.current_value.toLocaleString(undefined, {minimumFractionDigits: 2}) }}</td>
                <td :class="pos.unrealized_pnl >= 0 ? 'text-green' : 'text-red'">
                  {{ pos.unrealized_pnl >= 0 ? '+' : '' }}${{ pos.unrealized_pnl.toLocaleString(undefined, {minimumFractionDigits: 2}) }}
                  ({{ pos.unrealized_pnl_percent }}%)
                </td>
                <td>
                  <button class="close-btn" @click="closePosition(pos.id)">Close</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      
      <div class="history-section glass-card overflow-x-auto">
        <h3>Recent Trades</h3>
        <div v-if="portfolio.recent_trades.length === 0" class="empty-state">No recent trades.</div>
        <table v-else class="data-table">
          <thead>
            <tr>
              <th>Date</th>
              <th>Type</th>
              <th>Asset</th>
              <th>Amount (Asset)</th>
              <th>Value (USDT)</th>
              <th>Price</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="trade in portfolio.recent_trades" :key="trade.id">
              <td>{{ new Date(trade.created_at).toLocaleString() }}</td>
              <td :class="trade.type === 'buy' ? 'text-green' : 'text-red'">{{ trade.type.toUpperCase() }}</td>
              <td>{{ formatSymbol(trade.asset.symbol) }}</td>
              <td>{{ parseFloat(trade.amount_asset).toFixed(6) }}</td>
              <td>${{ parseFloat(trade.amount_usdt).toLocaleString(undefined, {minimumFractionDigits: 2}) }}</td>
              <td>${{ parseFloat(trade.price).toLocaleString(undefined, {minimumFractionDigits: 2}) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<style scoped>
.paper-trading {
  animation: fadeIn 0.3s ease;
}

.mb-6 {
  margin-bottom: 1.5rem;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateY(10px); }
  to { opacity: 1; transform: translateY(0); }
}

.unauth-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  height: 60vh;
  text-align: center;
}

.login-btn {
  margin-top: 1.5rem;
  padding: 0.75rem 2rem;
  background-color: #6366f1;
  color: white;
  border: none;
  border-radius: 9999px;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.2s;
}

.login-btn:hover {
  background-color: #4f46e5;
  transform: translateY(-2px);
}

.header-actions {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 2rem;
}

.header-actions h2 { margin: 0; }

.reset-btn {
  background: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  border: 1px solid rgba(239, 68, 68, 0.2);
  padding: 0.5rem 1rem;
  border-radius: 0.5rem;
  cursor: pointer;
  transition: all 0.2s;
}
.reset-btn:hover {
  background: rgba(239, 68, 68, 0.2);
}

.summary-cards {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 1.5rem;
  margin-bottom: 2rem;
}

@media (max-width: 768px) {
  .summary-cards {
    grid-template-columns: 1fr;
  }
}

.glass-card {
  background: var(--glass-bg, rgba(15, 23, 42, 0.4));
  backdrop-filter: blur(16px);
  border: 1px solid var(--glass-border, rgba(255, 255, 255, 0.08));
  border-radius: 1.25rem;
  padding: 1.5rem;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.03), 0 10px 25px -5px rgba(0, 0, 0, 0.5);
  transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}
.glass-card:hover {
  border-color: rgba(255, 255, 255, 0.15);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.03), 0 20px 25px -5px rgba(0, 0, 0, 0.6);
}
.overflow-x-auto {
  overflow-x: auto;
}

.card .label {
  color: #94a3b8;
  font-size: 0.875rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.card .value {
  margin: 0.5rem 0 0 0;
  font-size: 2rem;
  font-weight: 700;
}
.subtitle {
  margin: 0.25rem 0 0 0;
  font-size: 0.8rem;
  color: #64748b;
}

.rebalance-widget {
  padding: 1.5rem;
}
.rebalance-header h3 { margin-top: 0; margin-bottom: 1.5rem; }
.rebalance-header span { color: #64748b; font-weight: normal; font-size: 0.9em; }

.rec-item { margin-bottom: 1rem; }
.rec-info { display: flex; justify-content: space-between; font-size: 0.85rem; margin-bottom: 0.25rem; font-weight: 600;}
.progress-bar { background: #0f172a; height: 8px; border-radius: 4px; overflow: hidden; margin-bottom: 0.25rem; }
.progress-fill { height: 100%; transition: width 0.3s; }
.progress-fill.buy { background: #10b981; }
.progress-fill.sell { background: #ef4444; }
.progress-fill.hold { background: #6366f1; }
.rec-action { font-size: 0.8rem; font-weight: 700; text-align: right; }
.rec-action.buy { color: #10b981; }
.rec-action.sell { color: #ef4444; }
.rec-action.hold { color: #6366f1; }

.text-green { color: #10b981 !important; }
.text-red { color: #ef4444 !important; }

.main-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 1.5rem;
  margin-bottom: 1.5rem;
}

.data-table {
  width: 100%;
  border-collapse: collapse;
}
.data-table th, .data-table td {
  padding: 1rem;
  text-align: left;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}
.data-table th {
  color: #94a3b8;
  font-weight: 600;
  font-size: 0.875rem;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}
.data-table tbody tr {
  transition: all 0.2s;
}
.data-table tbody tr:hover {
  background: rgba(255, 255, 255, 0.03);
}
.data-table td {
  color: #f8fafc;
}
.sl-tp { display: flex; flex-direction: column; font-size: 0.8rem; font-weight: 600; }
.text-muted { color: #64748b; }
.type-badge {
  padding: 0.25rem 0.5rem;
  border-radius: 0.25rem;
  font-size: 0.75rem;
  font-weight: 700;
}
.type-badge.long {
  background: rgba(16, 185, 129, 0.2);
  color: #10b981;
}
.type-badge.short {
  background: rgba(239, 68, 68, 0.2);
  color: #ef4444;
}
.close-btn {
  background: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  border: 1px solid rgba(239, 68, 68, 0.2);
  padding: 0.375rem 0.75rem;
  border-radius: 0.5rem;
  font-weight: 600;
  font-size: 0.75rem;
  cursor: pointer;
  transition: all 0.2s;
}
.close-btn:hover {
  background: rgba(239, 68, 68, 0.2);
  transform: translateY(-1px);
}
.empty-state {
  text-align: center;
  padding: 2rem;
  color: #64748b;
}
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
