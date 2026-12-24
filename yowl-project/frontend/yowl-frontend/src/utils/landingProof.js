/**
 * Ce que l'accueil peut montrer de la communauté sans rien inventer.
 *
 * L'accueil affichait trois cartes d'activité et trois témoignages écrits à
 * la main, et un compteur gonflé par les comptes de démonstration. Il ne
 * montre plus que des avis réellement publiés, et les chiffres seulement
 * quand ils parlent en faveur du site.
 */

/** En dessous, les chiffres de la communauté desservent plus qu'ils ne rassurent. */
export const SEUIL_MEMBRES = 100;

/** Nombre d'avis réels nécessaires pour remplir la colonne de l'accueil. */
export const CARTES_ACCUEIL = 3;

const COULEURS = ['#7C5CFC', '#12B886', '#cc4a15'];

const POSITIONS = [
  { top: '0px', left: '0px', animationDelay: '0s', zIndex: 3 },
  { top: '185px', left: '60px', animationDelay: '1.2s', zIndex: 2 },
  { top: '370px', left: '10px', animationDelay: '2.4s', zIndex: 1 },
];

export function showCommunityFigures(nbUsers) {
  return Number(nbUsers) >= SEUIL_MEMBRES;
}

export function relativeDate(value, now = Date.now()) {
  const minutes = Math.max(0, Math.floor((now - new Date(value).getTime()) / 60000));
  if (minutes < 1) return "à l'instant";
  if (minutes < 60) return `il y a ${minutes} min`;
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return `il y a ${hours} h`;
  const days = Math.floor(hours / 24);
  if (days < 30) return `il y a ${days} j`;
  return new Date(value).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
}

function excerpt(html, max = 150) {
  const text = String(html ?? '')
    .replace(/<[^>]*>/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
  return text.length > max ? `${text.slice(0, max - 1).trimEnd()}…` : text;
}

/**
 * Transforme des avis publiés en cartes pour l'accueil.
 *
 * Renvoie une liste vide s'il n'y en a pas assez : mieux vaut une colonne
 * absente qu'une colonne à moitié vide.
 */
export function toHeroCards(reviews, now = Date.now()) {
  const avis = (reviews ?? []).filter((r) => r && r.user && excerpt(r.content));
  if (avis.length < CARTES_ACCUEIL) return [];

  return avis.slice(0, CARTES_ACCUEIL).map((review, i) => {
    const pseudo = review.user.username ?? '';
    return {
      id: review.id,
      author: pseudo,
      initials: pseudo.slice(0, 2).toUpperCase(),
      color: COULEURS[i],
      time: relativeDate(review.created_at, now),
      tag: review.tags?.[0]?.name ?? null,
      content: excerpt(review.content),
      likes: review.nb_like ?? 0,
      comments: review.comments?.length ?? 0,
      views: new Intl.NumberFormat('fr-FR').format(review.nb_views ?? 0),
      style: POSITIONS[i],
    };
  });
}
