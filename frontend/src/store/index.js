import { reactive } from 'vue';

const storedUser = localStorage.getItem('user');
const storedToken = localStorage.getItem('token');

export const store = reactive({
  currentView: 'dashboard',
  selectedSymbol: 'BTCUSDT',
  livePrice: 0,
  livePrices: {},
  priceChangePercent: 0,
  isPriceUp: true,
  
  // WebSocket reference
  ws: null,
  
  // Auth State
  user: storedUser ? JSON.parse(storedUser) : null,
  token: storedToken || null,
  showAuthModal: false,

  // Preferences State
  preferences: {
    limit: 100,
    showMA: true
  },
  
  // Paper Trading State
  paperPortfolio: {
    wallet: { balance_usdt: 0, total_equity: 0, total_pnl: 0 },
    positions: [],
    recent_trades: []
  },
  
  setView(view) {
    this.currentView = view;
  },

  async setSymbol(symbol) {
    this.selectedSymbol = symbol;
    this.livePrice = this.livePrices[symbol] || 0; 
    
    // Fetch initial price instantly to avoid waiting for WebSocket tick
    try {
      const res = await fetch(`https://api.binance.com/api/v3/ticker/price?symbol=${symbol}`);
      if (res.ok) {
        const data = await res.json();
        this.updateLivePrice(parseFloat(data.price), this.priceChangePercent);
        this.livePrices[symbol] = parseFloat(data.price);
      }
    } catch (e) {
      console.warn('Failed to fetch initial symbol price', e);
    }
  },

  connectWebSocket() {
    this.disconnectWebSocket();
    this.ws = new WebSocket('wss://stream.binance.com/ws/!ticker@arr');
    
    this.ws.onmessage = (event) => {
      const data = JSON.parse(event.data);
      if (Array.isArray(data)) {
        const watchedSymbols = new Set();
        watchedSymbols.add(this.selectedSymbol);
        if (this.paperPortfolio && this.paperPortfolio.positions) {
          this.paperPortfolio.positions.forEach(p => {
            if (p.asset && p.asset.symbol) {
              watchedSymbols.add(p.asset.symbol);
            }
          });
        }
        
        data.forEach(ticker => {
          if (watchedSymbols.has(ticker.s)) {
            this.livePrices[ticker.s] = parseFloat(ticker.c);
            if (ticker.s === this.selectedSymbol) {
              this.updateLivePrice(parseFloat(ticker.c), parseFloat(ticker.P));
            }
          }
        });
      }
    };
    
    this.ws.onerror = (error) => {
      console.error('Global WebSocket Error:', error);
    };
  },

  disconnectWebSocket() {
    if (this.ws) {
      this.ws.close();
      this.ws = null;
    }
  },

  setLimit(newLimit) {
    this.preferences.limit = newLimit;
    this.savePreferences();
  },

  setShowMA(show) {
    this.preferences.showMA = show;
    this.savePreferences();
  },
  
  updateLivePrice(price, changePercent) {
    if (this.livePrice !== 0) {
      this.isPriceUp = price >= this.livePrice;
    }
    this.livePrice = price;
    this.priceChangePercent = changePercent;
  },

  // Auth Methods
  setAuth(user, token) {
    this.user = user;
    this.token = token;
    localStorage.setItem('user', JSON.stringify(user));
    localStorage.setItem('token', token);
    this.loadPreferences();
  },

  clearAuth() {
    this.user = null;
    this.token = null;
    localStorage.removeItem('user');
    localStorage.removeItem('token');
    // Reset to defaults
    this.preferences = { limit: 100, showMA: true };
  },

  toggleAuthModal(show = true) {
    this.showAuthModal = show;
  },

  // Cloud Sync Methods
  async loadPreferences() {
    if (!this.token) return;
    try {
      // Import api dynamically or rely on it being available.
      // Better to use window.axios if configured, or just fetch.
      // Since we can't easily import api.js here without circular dependency issues,
      // we'll fetch using raw fetch API + token.
      const res = await fetch('http://127.0.0.1:8000/api/v1/user/preferences', {
        headers: { 'Authorization': `Bearer ${this.token}`, 'Accept': 'application/json' }
      });
      if (res.ok) {
        const data = await res.json();
        if (data.settings) {
          this.preferences.limit = data.settings.default_limit || 100;
          this.preferences.showMA = data.settings.show_ma ?? true;
        }
      }
    } catch (e) {
      console.error('Failed to load preferences', e);
    }
  },

  async savePreferences() {
    if (!this.token) return;
    try {
      await fetch('http://127.0.0.1:8000/api/v1/user/preferences', {
        method: 'POST',
        headers: { 
          'Authorization': `Bearer ${this.token}`, 
          'Accept': 'application/json',
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({
          settings: {
            default_limit: this.preferences.limit,
            show_ma: this.preferences.showMA
          }
        })
      });
    } catch (e) {
      console.error('Failed to save preferences', e);
    }
  },

  // Paper Trading Methods
  async fetchPortfolio() {
    if (!this.token) return;
    try {
      const res = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/portfolio', {
        headers: { 'Authorization': `Bearer ${this.token}`, 'Accept': 'application/json' }
      });
      if (res.ok) {
        this.paperPortfolio = await res.json();
      }
    } catch (e) {
      console.error('Failed to fetch paper portfolio', e);
    }
  },

  async executeTrade(symbol, type, amountUsdt, stopLoss = null, takeProfit = null) {
    if (!this.token) return { success: false, error: 'Unauthenticated' };
    try {
      const res = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/trade', {
        method: 'POST',
        headers: { 
          'Authorization': `Bearer ${this.token}`, 
          'Accept': 'application/json',
          'Content-Type': 'application/json'
        },
        body: JSON.stringify({ 
          symbol, 
          type, 
          amount_usdt: amountUsdt,
          stop_loss: stopLoss,
          take_profit: takeProfit
        })
      });
      const data = await res.json();
      if (res.ok) {
        await this.fetchPortfolio(); // Refresh
        return { success: true, data };
      }
      return { success: false, error: data.error || 'Trade failed' };
    } catch (e) {
      return { success: false, error: e.message };
    }
  },

  async closePosition(positionId) {
    if (!this.token) return { success: false, error: 'Unauthenticated' };
    try {
      const res = await fetch(`http://127.0.0.1:8000/api/v1/user/paper-trading/close/${positionId}`, {
        method: 'POST',
        headers: { 
          'Authorization': `Bearer ${this.token}`, 
          'Accept': 'application/json'
        }
      });
      const data = await res.json();
      if (res.ok) {
        await this.fetchPortfolio();
        return { success: true, data };
      }
      return { success: false, error: data.error || 'Failed to close position' };
    } catch (e) {
      return { success: false, error: e.message };
    }
  },

  async resetPaperAccount() {
    if (!this.token) return;
    try {
      const res = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/reset', {
        method: 'POST',
        headers: { 
          'Authorization': `Bearer ${this.token}`,
          'Accept': 'application/json'
        }
      });
      if (res.ok) {
        await this.fetchPortfolio();
      }
    } catch (e) {
      console.error('Failed to reset account', e);
    }
  }
});
