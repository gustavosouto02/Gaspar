{{-- Ícone para "adicionar à tela inicial" e CSS dos cards post-it do Kanban. Ver public/css/gaspar.css --}}
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
<link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
<link rel="stylesheet" href="{{ asset('css/gaspar.css') }}?v={{ @filemtime(public_path('css/gaspar.css')) }}">
