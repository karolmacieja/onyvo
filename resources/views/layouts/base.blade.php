<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'OVYLY') · {{ $titleSuffix ?? 'OVYLY' }}</title>
    <link rel="stylesheet" href="/css/ovyly.css?v=5">
    @stack('head')
</head>
<body>
@yield('body')
@stack('scripts')
</body>
</html>
