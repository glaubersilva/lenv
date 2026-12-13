{{--
    lenv php-react example: a PHP page that mounts a React app, like a plugin screen in the
    WordPress admin. The route is in routes/web.php; the React code is resources/js/screens/example.jsx.
    Copy this pair for each screen.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Example screen · {{ config('app.name') }}</title>
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/screens/example.jsx'])
</head>
<body class="min-h-screen bg-white p-8 text-neutral-900">
    {{-- React mounts here. data-initial plays the part of wp_localize_script. --}}
    <div id="lenv-example" data-initial='@json($initial)'></div>
</body>
</html>
