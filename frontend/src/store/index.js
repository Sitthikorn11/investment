import { reactive } from 'vue';

const storedUser = localStorage.getItem('user');
const storedToken = localStorage.getItem('token');

export const store = reactive({
  currentView: 'dashboard',
  selectedSymbol: localStorage.getItem('selectedSymbol') || 'BTCUSDT',
  livePrice: 0,
  livePrices: {},
  priceChangePercent: 0,
  isPriceUp: true,
  
  // Mobile UI State
  sidebarOpen: false,

  // Notifications
  notifications: [],

  // WebSocket reference
  ws: null,
  mockTickInterval: null,
  
  // Auto-Pilot
  autoPilotInterval: null,
  autoPilotLogs: [],
  isAutoPilotActive: false,
  
  // Auth State
  user: storedUser ? JSON.parse(storedUser) : null,
  token: storedToken || null,
  showAuthModal: false,

  // Preferences State
  preferences: {
    limit: 100,
    showMA: true,
    showBB: false,
  },
  
  // Paper Trading State
  paperPortfolio: {
    wallet: { balance_usdt: 0, total_equity: 0, total_pnl: 0 },
    positions: [],
    recent_trades: []
  },
  
  setView(view) {
    this.currentView = view;
    // Auto-close sidebar when navigating on mobile
    this.sidebarOpen = false;
  },

  addNotification(type, message) {
    const id = Date.now();
    this.notifications.push({ id, type, message });
    setTimeout(() => {
      this.removeNotification(id);
    }, 3000);

    // Play Sound Effect (UX Feedback)
    try {
      const AudioContext = window.AudioContext || window.webkitAudioContext;
      if (AudioContext) {
        const ctx = new AudioContext();
        if (type === 'success') {
          // "Cash Register / Ding" sound
          const osc1 = ctx.createOscillator();
          const gain1 = ctx.createGain();
          osc1.type = 'sine';
          osc1.frequency.setValueAtTime(987.77, ctx.currentTime); // B5
          gain1.gain.setValueAtTime(0, ctx.currentTime);
          gain1.gain.linearRampToValueAtTime(0.2, ctx.currentTime + 0.05);
          gain1.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.2);
          osc1.connect(gain1); gain1.connect(ctx.destination);
          osc1.start(ctx.currentTime); osc1.stop(ctx.currentTime + 0.2);

          const osc2 = ctx.createOscillator();
          const gain2 = ctx.createGain();
          osc2.type = 'sine';
          osc2.frequency.setValueAtTime(1318.51, ctx.currentTime + 0.1); // E6
          gain2.gain.setValueAtTime(0, ctx.currentTime + 0.1);
          gain2.gain.linearRampToValueAtTime(0.2, ctx.currentTime + 0.15);
          gain2.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.5);
          osc2.connect(gain2); gain2.connect(ctx.destination);
          osc2.start(ctx.currentTime + 0.1); osc2.stop(ctx.currentTime + 0.5);
        } else if (type === 'error') {
          // Low buzz for error
          const osc = ctx.createOscillator();
          const gain = ctx.createGain();
          osc.type = 'sawtooth';
          osc.frequency.setValueAtTime(150, ctx.currentTime);
          gain.gain.setValueAtTime(0, ctx.currentTime);
          gain.gain.linearRampToValueAtTime(0.1, ctx.currentTime + 0.05);
          gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.3);
          osc.connect(gain); gain.connect(ctx.destination);
          osc.start(ctx.currentTime); osc.stop(ctx.currentTime + 0.3);
        }
      }
    } catch(e) {
      console.error('Audio error', e);
    }
  },

  removeNotification(id) {
    this.notifications = this.notifications.filter(n => n.id !== id);
  },

  toggleSidebar(show) {
    if (show !== undefined) {
      this.sidebarOpen = show;
    } else {
      this.sidebarOpen = !this.sidebarOpen;
    }
  },

  async setSymbol(symbol) {
    this.selectedSymbol = symbol;
    localStorage.setItem('selectedSymbol', symbol);
    this.livePrice = this.livePrices[symbol] || 0;
    
    if (this.mockTickInterval) {
      clearInterval(this.mockTickInterval);
      this.mockTickInterval = null;
    }

    // Fetch initial price instantly to avoid waiting for WebSocket tick
    if (symbol.endsWith('USDT')) {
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
      
      // Reconnect WebSocket to the new symbol stream
      this.connectWebSocket();
    } else {
      // Mock assets (AAPL, GC=F, etc.) will just use the last candle from historical data
      // which is handled in PriceChart.vue's fetchChartData
      this.updateLivePrice(this.livePrices[symbol] || 0, 0);

      // Setup mock ticker for non-crypto assets
      this.mockTickInterval = setInterval(() => {
        if (this.livePrice > 0) {
          // Jiggle price between -0.05% and +0.05%
          const change = 1 + ((Math.random() - 0.5) * 0.001);
          const newPrice = this.livePrice * change;
          // Randomly fluctuate the percentage as well
          const mockPercent = this.priceChangePercent + ((Math.random() - 0.5) * 0.1);
          this.updateLivePrice(newPrice, mockPercent);
        }
      }, 2000);
    }
  },

  connectWebSocket() {
    this.disconnectWebSocket();
    
    // Only connect WebSocket for Binance pairs
    if (!this.selectedSymbol || !this.selectedSymbol.endsWith('USDT')) {
      return;
    }

    const stream = this.selectedSymbol.toLowerCase() + '@ticker';
    this.ws = new WebSocket(`wss://stream.binance.com:9443/ws/${stream}`);
    
    this.ws.onmessage = (event) => {
      const ticker = JSON.parse(event.data);
      if (ticker.s === this.selectedSymbol) {
        this.livePrices[ticker.s] = parseFloat(ticker.c);
        this.updateLivePrice(parseFloat(ticker.c), parseFloat(ticker.P));
      }
    };
    
    this.ws.onerror = (error) => {
      console.error('WebSocket Error:', error);
    };
  },

  disconnectWebSocket() {
    if (this.ws) {
      this.ws.close();
      this.ws = null;
    }
    if (this.mockTickInterval) {
      clearInterval(this.mockTickInterval);
      this.mockTickInterval = null;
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

  setShowBB(show) {
    this.preferences.showBB = show;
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
    this.preferences = { limit: 100, showMA: true, showBB: false };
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
          this.preferences.showBB = data.settings.show_bb ?? false;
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
            show_ma: this.preferences.showMA,
            show_bb: this.preferences.showBB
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
  },

  async executeAutoPilot(symbol) {
    if (!this.token) return { success: false, error: 'Unauthenticated' };
    try {
      const res = await fetch('http://127.0.0.1:8000/api/v1/user/paper-trading/auto-pilot/execute', {
        method: 'POST',
        headers: { 
          'Authorization': `Bearer ${this.token}`, 
          'Content-Type': 'application/json',
          'Accept': 'application/json'
        },
        body: JSON.stringify({ symbol })
      });
      const data = await res.json();
      
      const time = new Date().toLocaleTimeString();
      let logMsg = `[${time}] ${data.reason || data.error}`;
      
      this.autoPilotLogs.unshift({
        id: Date.now(),
        message: logMsg,
        action: data.action || 'error'
      });
      
      // Keep only last 20 logs
      if (this.autoPilotLogs.length > 20) {
        this.autoPilotLogs.pop();
      }

      if (data.success && (data.action === 'buy' || data.action === 'sell')) {
        this.fetchPortfolio();
        this.addNotification('success', `AI Auto-Pilot executed ${data.action.toUpperCase()} on ${symbol}`);
      }

      return data;
    } catch (e) {
      console.error('AI Auto-Pilot Error', e);
      return { success: false, error: e.message };
    }
  },
  
  toggleAutoPilot(symbol) {
    this.isAutoPilotActive = !this.isAutoPilotActive;
    
    if (this.isAutoPilotActive) {
      this.autoPilotLogs.unshift({
        id: Date.now(),
        message: `[${new Date().toLocaleTimeString()}] System initialized. Target asset: ${symbol}`,
        action: 'info'
      });
      
      this.autoPilotInterval = setInterval(() => {
        this.executeAutoPilot(symbol);
      }, 5000);
      
    } else {
      if (this.autoPilotInterval) {
        clearInterval(this.autoPilotInterval);
        this.autoPilotInterval = null;
      }
      this.autoPilotLogs.unshift({
        id: Date.now(),
        message: `[${new Date().toLocaleTimeString()}] System shutting down. Auto-Pilot OFF.`,
        action: 'info'
      });
    }
  }
});
