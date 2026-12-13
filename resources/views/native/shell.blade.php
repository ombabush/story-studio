{{--
    The Reader for a native shell (docs/story-reader MACOS): the same reader view, no Livewire, no
    network. Everything it loads sits next to it in the app bundle; Alpine is the shell's own copy.
    'unsafe-eval' is Alpine evaluating this template's own expressions — story content only ever
    reaches the page as JSON data rendered with x-text.
--}}
<!DOCTYPE html>
<html lang="{{ $payload['catalog']['uiLang'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'self' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'none'; frame-src 'none'; base-uri 'none'; form-action 'none'">
    <title>Story Reader</title>
    <link rel="stylesheet" href="story-studio.css">
    <script src="story-studio.js"></script>
    <script src="alpine.min.js" defer></script>
    <style>html,body{margin:0;height:100%;background:#050506}</style>
</head>
<body>
    @include('story-studio::reader.reader')
</body>
</html>
