import { describe, it, expect, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

vi.mock('@/services/apiService', () => ({
  default: { get: vi.fn(async () => ({ data: {} })), post: vi.fn() },
}));

/**
 * Ces pages portent leur propre en-tête. Montées dans la coquille de l'app,
 * les deux navigations se superposaient sur l'accueil.
 */
describe('pages sans coquille', () => {
  it("l'accueil et les pages de connexion sortent de la coquille, le fil y reste", async () => {
    setActivePinia(createPinia());
    const { default: router } = await import('./index.js');
    const meta = (path) => router.resolve(path).meta;

    for (const path of ['/', '/login', '/signup', '/forgot-password', '/share']) {
      expect(meta(path).bare, path).toBe(true);
    }
    for (const path of ['/feed', '/reviews/1', '/about', '/sujets']) {
      expect(meta(path).bare, path).toBeFalsy();
    }
  });
});
