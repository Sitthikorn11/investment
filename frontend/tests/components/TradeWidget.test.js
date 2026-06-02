import { mount } from '@vue/test-utils';
import { describe, it, expect, beforeEach, vi } from 'vitest';
import TradeWidget from '../../src/components/TradeWidget.vue';
import { store } from '../../src/store';
import api from '../../src/services/api';

vi.mock('../../src/services/api');

describe('TradeWidget.vue', () => {
  beforeEach(() => {
    store.token = 'test-token';
    store.selectedSymbol = 'BTCUSDT';
    store.livePrice = 50000;
    store.paperPortfolio = {
      wallet: { balance_usdt: 10000 }
    };
    
    // Mock store methods
    store.executeTrade = vi.fn().mockResolvedValue({ success: true });
    store.addNotification = vi.fn();
    store.toggleAuthModal = vi.fn();
    
    api.get.mockResolvedValue({ data: [{ symbol: 'BTCUSDT', name: 'Bitcoin' }] });
  });

  it('renders trade widget correctly', () => {
    const wrapper = mount(TradeWidget);
    expect(wrapper.find('h3').text()).toBe('Trade');
    expect(wrapper.text()).toContain('Current Price');
  });

  it('shows login hint when not authenticated', async () => {
    store.token = null;
    const wrapper = mount(TradeWidget);
    await wrapper.vm.$nextTick();
    expect(wrapper.find('.login-hint').exists()).toBe(true);
    expect(wrapper.find('.execute-btn').attributes('disabled')).toBeDefined();
  });

  it('can submit a trade', async () => {
    const wrapper = mount(TradeWidget);
    
    // Set amount
    const input = wrapper.find('input[type="number"]');
    await input.setValue(500);
    
    // Select Sell (Short)
    const sellBtn = wrapper.findAll('.tab-btn')[1];
    await sellBtn.trigger('click');
    
    // Submit form
    await wrapper.find('form').trigger('submit.prevent');
    
    expect(store.executeTrade).toHaveBeenCalledWith('BTCUSDT', 'sell', 500, null, null);
    expect(wrapper.vm.successMsg).toContain('Successfully executed SELL');
  });

  it('can use quick amount buttons', async () => {
    const wrapper = mount(TradeWidget);
    
    const quickBtns = wrapper.findAll('.quick-btns button');
    
    // Click 50%
    await quickBtns[1].trigger('click');
    
    // 50% of 10000 is 5000
    expect(wrapper.vm.amountUsdt).toBe(5000);
  });
});
