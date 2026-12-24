<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Votre accord est demandé</title>
    <style>body { font-family: Arial, sans-serif; line-height: 1.5; }</style>
</head>
<body>
    <p>Bonjour,</p>
    <p>{{ $fullname }} ({{ '@'.$username }}) vient de créer un compte sur {{ $community }} et a indiqué votre adresse comme celle d'un parent.</p>
    <p>{{ $community }} est une communauté où les membres publient des avis et en discutent. Comme {{ $fullname }} a moins de 18 ans, le compte reste en lecture seule tant que vous n'avez pas donné votre accord.</p>
    <p>Sur la page suivante, vous verrez les données gardées et pourrez accepter ou refuser :</p>
    <p><a href="{{ $url }}">{{ $url }}</a></p>
    <p>Ce lien est valable {{ $days }} jours. Sans réponse au bout de 30 jours, le compte est supprimé.</p>
    <p>Si vous ne connaissez pas cette personne, refusez sur la page : le compte sera supprimé.</p>
    <p>L'équipe {{ $community }}</p>
</body>
</html>
