<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
<link rel="icon" type="image/svg+xml" href="/mark.svg">
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />


        @vite(['resources/css/app.css', 'resources/js/app.ts'])
        <x-inertia::head />
    </head>
    <body class="bg-surface-bg text-on-surface font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
