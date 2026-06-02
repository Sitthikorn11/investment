import { mount } from '@vue/test-utils';
import { describe, it, expect, beforeEach, vi } from 'vitest';
import PaperTrading from '../../src/components/PaperTrading.vue';
import { store } from '../../src/store';

// Mock child components
vi.mock('../../src/components/AiBriefWidget.vue', () => ({
  default: { template: '<div>AiBriefWidget</div>' }
}));
vi.mock('../../src/components/AiAutoPilot.vue', () => ({
  default: { template: '<div>AiAutoPilot</div>' }
}));

describe('PaperTrading.vue', () => {
  beforeEach(() => {
    store.token = 'test-token';
    store.paperPortfolio = {
      wallet: { balance_usdt: 10000 },
      positions: [],
      recent_trades: []
    };
    store.livePrices = {};
    store.resetPaperAccount = vi.fn().mockResolvedValue();
    store.addNotification = vi.fn();
    
    // Mock global fetch for analytics
    global.fetch = vi.fn().mockResolvedValue({
      ok: true,
      json: () => Promise.resolve({ win_rate_percent: 60 })
    });
  });

  it('shows unauthenticated state if no token', () => {
    store.token = null;
    const wrapper = mount(PaperTrading);
    expect(wrapper.find('.unauth-state').exists()).toBe(true);
    expect(wrapper.text()).toContain('Test the AI\'s predictions without risking real money');
  });

  it('renders dashboard content when authenticated', async () => {
    const wrapper = mount(PaperTrading);
    await wrapper.vm.$nextTick(); // Wait for fetch
    
    expect(wrapper.find('.dashboard-content').exists()).toBe(true);
    expect(wrapper.text()).toContain('Virtual Portfolio');
    expect(wrapper.text()).toContain('Available Cash (USDT)');
  });

  it('renders empty positions correctly', () => {
    const wrapper = mount(PaperTrading);
    expect(wrapper.find('.positions-section .empty-state').exists()).toBe(true);
  });

  it('renders open positions correctly', async () => {
    store.paperPortfolio.positions = [
      {
        id: 1,
        asset: { symbol: 'BTCUSDT' },
        type: 'long',
        amount: 1,
        avg_buy_price: 50000,
        investment_usdt: 50000
      }
    ];
    store.livePrices['BTCUSDT'] = 55000;
    
    const wrapper = mount(PaperTrading);
    await wrapper.vm.$nextTick();
    
    expect(wrapper.find('.positions-section .empty-state').exists()).toBe(false);
    expect(wrapper.find('.data-table').exists()).toBe(true);
    
    // Check if the symbol is rendered correctly
    expect(wrapper.text()).toContain('BTC');
    expect(wrapper.text()).toContain('LONG');
  });
});
