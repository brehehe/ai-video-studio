<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title inertia>AI Video Studio — Animasi 3D dari Satu Prompt</title>
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.jsx'])
    @inertiaHead
</head>
<body class="bg-slate-950 text-slate-100 antialiased selection:bg-amber-500/30 selection:text-amber-200" style="margin:0">
    @inertia
</body>
</html>
