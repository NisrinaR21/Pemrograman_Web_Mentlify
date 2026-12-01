import { api } from './client.js';

export function getWallet(mode) {
  return api('/api/wallet', { query: mode ? { mode } : undefined });
}

export function getWalletPackages() {
  return api('/api/wallet/packages');
}

export function getWalletTransactions(type) {
  return api('/api/wallet/transactions', { query: type && type !== 'Semua' ? { type } : undefined });
}

export function createTopup(packageId) {
  return api('/api/wallet/topups', { method: 'POST', body: { package_id: packageId } });
}

export function simulatePayTopup(topupId) {
  return api(`/api/wallet/topups/${topupId}/simulate-pay`, { method: 'POST' });
}
