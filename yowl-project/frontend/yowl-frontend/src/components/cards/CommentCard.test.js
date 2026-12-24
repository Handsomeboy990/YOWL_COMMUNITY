import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { i18n } from '@/i18n';
import { useUserStore } from '@/stores/user';
import CommentCard from './CommentCard.vue';

vi.mock('@/services/apiService', () => ({
  default: { get: vi.fn(async () => ({ data: {} })), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}));

/**
 * Les boutons Modifier et Supprimer s'affichaient sur chaque commentaire pour
 * un visiteur : l'auteur manquait dans la réponse de l'API, et deux valeurs
 * absentes se comparaient comme égales.
 */
describe('CommentCard', () => {
  let pinia;

  beforeEach(() => {
    localStorage.clear();
    pinia = createPinia();
    setActivePinia(pinia);
  });

  function monter(comment) {
    return mount(CommentCard, {
      props: { comment },
      global: {
        plugins: [pinia, i18n],
        stubs: { CommentForm: true, ReportModal: true, RichContent: true, Icon: true },
      },
    });
  }

  const commentaire = (extra = {}) => ({
    id: 1,
    review_id: 3,
    parent_id: null,
    content: 'Bonjour',
    created_at: '2026-08-21T10:00:00Z',
    ...extra,
  });

  it("ne montre ni Modifier ni Supprimer à un visiteur, même sans auteur connu", () => {
    const wrapper = monter(commentaire());
    expect(wrapper.find('[aria-label="Modifier le commentaire"]').exists()).toBe(false);
    expect(wrapper.find('[aria-label="Supprimer le commentaire"]').exists()).toBe(false);
  });

  it("montre Modifier et Supprimer à l'auteur", () => {
    useUserStore().user = { id: 7, username: 'moi' };
    const wrapper = monter(commentaire({ user_id: 7, user: { id: 7, username: 'moi' } }));
    expect(wrapper.find('[aria-label="Modifier le commentaire"]').exists()).toBe(true);
  });

  it("ne les montre pas à un autre membre, qui peut signaler", () => {
    useUserStore().user = { id: 8, username: 'autre' };
    const wrapper = monter(commentaire({ user_id: 7, user: { id: 7, username: 'moi' } }));
    expect(wrapper.find('[aria-label="Modifier le commentaire"]').exists()).toBe(false);
    expect(wrapper.find('[aria-label="Signaler le commentaire"]').exists()).toBe(true);
  });

  it("affiche le nom de l'auteur", () => {
    const wrapper = monter(commentaire({ user_id: 7, user: { id: 7, username: 'auteur_vu' } }));
    expect(wrapper.text()).toContain('auteur_vu');
  });
});
