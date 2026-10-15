<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0B1F3A">
    <meta name="description" content="Dashboard Analitik Bantul Flood Intelligence - Diskominfo Kabupaten Bantul. Integrasi Curah Hujan, Tingkat Risiko Banjir, dan Permukiman Rawan.">
    <title>Bantul Flood Intelligence | Diskominfo Kabupaten Bantul</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@500;600;700&family=Sora:wght@600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="dashboard-app"
         data-logo="{{ asset('images/' . rawurlencode('Logo Kabupaten Bantul.png')) }}"
         data-wallpaper="{{ asset('images/' . rawurlencode('Wallpaper Wisata Bantul.jpg')) }}"
         data-landscape="{{ asset('images/sidebar-landscape.svg') }}">
    </div>
</body>
</html>
