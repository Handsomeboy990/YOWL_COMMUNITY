import { describe, expect, it } from 'vitest';
import { showCommunityFigures, toHeroCards, relativeDate, SEUIL_MEMBRES } from './landingProof';

const now = new Date('2026-12-24T12:00:00Z').getTime();

function review(id, extra = {}) {
  return {
    id,
    content: `<p>Avis numéro ${id}</p>`,
    created_at: '2026-12-24T11:30:00Z',
    nb_like: 2,
    nb_views: 1500,
    user: { username: `membre${id}` },
    tags: [{ name: 'tech' }],
    comments: [{}, {}],
    ...extra,
  };
}

describe('showCommunityFigures', () => {
  it('cache les chiffres tant que la communauté est petite', () => {
    expect(showCommunityFigures(3)).toBe(false);
    expect(showCommunityFigures(SEUIL_MEMBRES - 1)).toBe(false);
    expect(showCommunityFigures(SEUIL_MEMBRES)).toBe(true);
  });
});

describe('toHeroCards', () => {
  it('ne montre rien sans trois vrais avis', () => {
    expect(toHeroCards([])).toEqual([]);
    expect(toHeroCards([review(1), review(2)], now)).toEqual([]);
  });

  it('construit les cartes à partir des avis publiés', () => {
    const cartes = toHeroCards([review(1), review(2), review(3), review(4)], now);
    expect(cartes).toHaveLength(3);
    expect(cartes[0]).toMatchObject({
      author: 'membre1',
      initials: 'ME',
      time: 'il y a 30 min',
      tag: 'tech',
      content: 'Avis numéro 1',
      likes: 2,
      comments: 2,
    });
  });

  it('ignore un avis sans texte ou sans auteur', () => {
    const cartes = toHeroCards([review(1), review(2, { content: '<p> </p>' }), review(3, { user: null }), review(4), review(5)], now);
    expect(cartes.map((c) => c.id)).toEqual([1, 4, 5]);
  });
});

describe('relativeDate', () => {
  it('dit le temps écoulé en français', () => {
    expect(relativeDate('2026-12-24T09:00:00Z', now)).toBe('il y a 3 h');
    expect(relativeDate('2026-12-21T12:00:00Z', now)).toBe('il y a 3 j');
  });
});
