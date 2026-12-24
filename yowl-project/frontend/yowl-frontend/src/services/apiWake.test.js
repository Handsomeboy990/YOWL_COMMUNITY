import { describe, it, expect, beforeEach } from 'vitest';
import axios from 'axios';
import { apiWaking, installWakeRetry, setWakeDelays, shouldRetry } from './apiWake';

/**
 * Une API endormie répondait par une erreur réseau à la première lecture, et
 * le fil s'affichait en erreur alors qu'il suffisait d'attendre.
 */
function instance(answers) {
  let calls = 0;
  const api = axios.create({
    adapter: async (config) => {
      const answer = answers[Math.min(calls, answers.length - 1)];
      calls += 1;
      if (answer === 'network') {
        const error = new Error('Network Error');
        error.config = config;
        error.code = 'ERR_NETWORK';
        throw error;
      }
      if (answer >= 400) {
        const error = new Error('status ' + answer);
        error.config = config;
        error.response = { status: answer, data: {}, config };
        throw error;
      }
      return { data: { ok: true }, status: 200, statusText: 'OK', headers: {}, config };
    },
  });
  installWakeRetry(api);
  return { api, calls: () => calls };
}

describe('relance au réveil de l’API', () => {
  beforeEach(() => {
    setWakeDelays([1, 1, 1]);
    apiWaking.value = false;
  });

  it('retente une lecture tombée en erreur réseau, puis réussit', async () => {
    const { api, calls } = instance(['network', 503, 200]);
    const reponse = await api.get('/reviews');
    expect(reponse.data.ok).toBe(true);
    expect(calls()).toBe(3);
    expect(apiWaking.value).toBe(false);
  });

  it('signale le réveil pendant les relances', async () => {
    const { api } = instance(['network', 200]);
    const promesse = api.get('/reviews');
    await new Promise((r) => setTimeout(r, 0));
    expect(apiWaking.value).toBe(true);
    await promesse;
    expect(apiWaking.value).toBe(false);
  });

  it('abandonne après le dernier délai et rend l’erreur', async () => {
    const { api, calls } = instance(['network']);
    await expect(api.get('/reviews')).rejects.toThrow('Network Error');
    expect(calls()).toBe(4);
    expect(apiWaking.value).toBe(false);
  });

  it('ne retente jamais une écriture ni une erreur métier', () => {
    expect(shouldRetry({ config: { method: 'post' } })).toBe(false);
    expect(shouldRetry({ config: { method: 'get' }, response: { status: 422 } })).toBe(false);
    expect(shouldRetry({ config: { method: 'get' }, response: { status: 401 } })).toBe(false);
  });
});
