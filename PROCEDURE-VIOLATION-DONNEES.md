# Procédure en cas de violation de données

Ce document dit quoi faire quand des données personnelles des membres de YOWL
ont pu être lues, copiées, modifiées, perdues ou rendues indisponibles sans
autorisation. Il applique l'article 427 du Code du numérique du Bénin (loi
n° 2017-20) et la politique de l'APDP, qui demande une notification sans délai,
au plus tard 72 heures après la découverte.

## Ce qui compte comme une violation

- Un accès non autorisé à la base Neon, à Render, à Vercel, au stockage des
  images ou à la boîte d'envoi des emails.
- Une fuite d'un secret : `APP_KEY`, `DB_PASSWORD`, `CRON_TOKEN`, clé R2, clé
  Upstash, mot de passe SMTP, jeton d'un compte d'administration.
- Un export ou une sauvegarde qui sort de l'équipe.
- Un défaut du code qui montre les données d'un membre à un autre (email,
  date de naissance, email du parent, contenu d'un brouillon).
- Une suppression ou une corruption de données sans sauvegarde utilisable.

En cas de doute, on traite comme une violation. On arrête la procédure si
l'analyse montre ensuite qu'aucune donnée n'a été touchée, et on le note.

## Les cinq étapes

### 1. Arrêter la fuite, dans l'heure

- Couper l'accès en cause : faire tourner le secret, révoquer le jeton,
  suspendre le compte d'administration, retirer le déploiement fautif.
- Révoquer les sessions si un jeton Sanctum a pu fuiter :
  `php artisan tinker` puis `DB::table('personal_access_tokens')->delete();`
  (tous les membres devront se reconnecter).
- Ne rien effacer des journaux : ils servent à l'analyse.

### 2. Noter les faits, dès le début

Ouvrir une fiche datée (un fichier privé, hors du dépôt) et y écrire au fil de
l'eau :

- la date et l'heure de la découverte, et qui l'a faite ;
- ce qui s'est passé, ce qui est su et ce qui ne l'est pas encore ;
- les catégories de données touchées et le nombre de membres, même estimé ;
- s'il y a des mineurs parmi eux ;
- chaque mesure prise, avec son heure.

### 3. Évaluer le risque, sous 24 heures

Le risque est élevé si l'une de ces conditions est remplie :

- des mots de passe, même hachés, ou des jetons ont fuité ;
- des données de mineurs ou des emails de parents sont touchés ;
- les données ont été publiées ou envoyées à un tiers ;
- les membres peuvent être identifiés et contactés.

### 4. Notifier l'APDP, sous 72 heures

La notification est faite par le responsable du traitement, pas par un
prestataire. Elle part même si l'analyse n'est pas finie : on complète ensuite.

- Autorité : APDP, www.apdp.bj, contact@apdp.bj.
- Contenu : la nature de la violation, les catégories et le nombre approximatif
  de personnes et d'enregistrements, les conséquences probables, les mesures
  prises ou prévues, et le contact du responsable des données.
- Si le délai de 72 heures est dépassé, la notification dit pourquoi.

### 5. Prévenir les membres, quand le risque est élevé

Un email simple à chaque membre touché, et au parent pour un mineur :

- ce qui s'est passé, en langage clair ;
- les données concernées ;
- ce que YOWL a fait ;
- ce que la personne peut faire (changer son mot de passe, se méfier des
  emails qui se font passer pour YOWL) ;
- l'adresse où poser des questions.

Un bandeau dans le fil peut compléter l'email. Il ne le remplace pas.

## Après l'incident

- Garder la fiche avec les autres décisions : elle peut être demandée par
  l'APDP.
- Écrire en quelques lignes la cause et ce qui change pour qu'elle ne revienne
  pas, puis faire ce changement.
- Mettre à jour cette procédure si une étape a manqué.

## Les contacts à tenir à jour

| Rôle | Qui | Comment le joindre |
|---|---|---|
| Responsable du traitement | [À COMPLÉTER] | [À COMPLÉTER] |
| Responsable des données | [À COMPLÉTER] | [À COMPLÉTER] |
| Accès technique (Render, Neon, Vercel) | [À COMPLÉTER] | [À COMPLÉTER] |
| APDP | | www.apdp.bj, contact@apdp.bj |
