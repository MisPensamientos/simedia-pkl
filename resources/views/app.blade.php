<!DOCTYPE html>
<html lang="en" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="color-scheme" content="light dark">
        <meta name="theme-color" content="#f7f7f5" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#0a0a0a" media="(prefers-color-scheme: dark)">
        <title inertia>simedia — Instagram newsroom</title>
        <meta name="description" content="simedia is an Instagram newsroom for regional publishers: plan the post, generate the copy and slides, then publish from one workspace.">
        <link rel="canonical" href="{{ url()->current() }}">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
        <link rel="icon" href="/favicon.ico?v=2" sizes="48x48 32x32 16x16">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="simedia">
        <meta property="og:title" content="simedia — Instagram newsroom">
        <meta property="og:description" content="Plan the post, generate the copy and slides, then publish from one workspace.">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ url('/og.png') }}">
        <meta property="og:image:type" content="image/png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="SIMEDIA — Instagram newsroom for regional publishers">
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="simedia — Instagram newsroom">
        <meta name="twitter:description" content="Plan the post, generate the copy and slides, then publish from one workspace.">
        <meta name="twitter:image" content="{{ url('/og.png') }}">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fredoka:wght@400;500;600;700&family=Merriweather:wght@400;700;900&family=Montserrat:wght@400;500;600;700;800&family=Oswald:wght@400;500;600;700&family=Playfair+Display:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&family=Space+Grotesk:wght@400;500;600;700&display=swap" crossorigin="anonymous">
        <script>
            (function () {
                try {
                    var stored = localStorage.getItem('theme');
                    var dark = stored === 'dark' || (stored !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                    document.documentElement.classList.toggle('dark', dark);
                    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
                } catch (e) {}
            })();
        </script>

        @viteReactRefresh
        @vite('resources/js/app.tsx')
        @inertiaHead
    </head>
    <body class="h-full">
        @inertia
    </body>
</html>
