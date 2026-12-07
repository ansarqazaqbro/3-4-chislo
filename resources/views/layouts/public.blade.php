<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Опрос')</title>
    <link rel="stylesheet" href="{{ asset('css/public.css') }}">
</head>
<body>
<main class="public-container">
    @yield('content')
</main>
</body>
</html>
