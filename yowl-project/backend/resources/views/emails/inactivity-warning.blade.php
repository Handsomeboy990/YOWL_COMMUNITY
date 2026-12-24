<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Compte inactif</title>
    <style>body { font-family: Arial, sans-serif; line-height: 1.5; }</style>
</head>
<body>
    <p>Bonjour {{ $username }},</p>
    <p>Vous ne vous êtes pas connecté à {{ $community }} depuis {{ $months }} mois. Pour ne pas garder vos données sans raison, votre compte et vos publications seront supprimés le {{ $deadline }}.</p>
    <p>Pour garder votre compte, il suffit de vous connecter avant cette date :</p>
    <p><a href="{{ $loginUrl }}">{{ $loginUrl }}</a></p>
    <p>L'équipe {{ $community }}</p>
</body>
</html>
