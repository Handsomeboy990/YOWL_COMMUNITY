<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Accord enregistré</title>
    <style>body { font-family: Arial, sans-serif; line-height: 1.5; }</style>
</head>
<body>
    <p>Bonjour,</p>
    <p>Votre accord pour le compte {{ $community }} de {{ $fullname }} est enregistré. Le compte peut maintenant publier.</p>
    <p>Gardez cet email. Vous pouvez retirer votre accord à tout moment depuis cette page, et le compte sera alors supprimé avec ses publications :</p>
    <p><a href="{{ $url }}">{{ $url }}</a></p>
    <p>L'équipe {{ $community }}</p>
</body>
</html>
