{{--
    Overrides opcodesio/log-viewer's page. The package's inline script has no CSP nonce, so an
    enforced Content-Security-Policy (see SecurityHeaders) blocks it and the page stays blank.
    Compare with vendor/opcodesio/log-viewer/resources/views/index.blade.php when upgrading.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="shortcut icon" href="{{ asset(mix('img/log-viewer-32.png', config('log-viewer.assets_path'))) }}">

    <title>Log Viewer{{ config('app.name') ? ' - ' . config('app.name') : '' }}</title>

    <link href="{{ asset(mix('app.css', config('log-viewer.assets_path'))) }}" rel="stylesheet">
</head>

<body class="h-full px-3 lg:px-5 bg-gray-100 dark:bg-gray-900">
<div id="log-viewer" class="flex h-full max-h-screen max-w-full">
    <router-view></router-view>
</div>

<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    window.LogViewer = @json($logViewerScriptVariables);
</script>
<script src="{{ asset(mix('app.js', config('log-viewer.assets_path'))) }}" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
</body>
</html>
