{{-- Logo do GASPAR. As barras do painel são escuras nos dois temas (marinho no claro, zinco no escuro),
     então usam o texto branco; a tela de login no tema claro usa o texto escuro. Quem escolhe é o CSS
     (public/css/gaspar.css, seção "Logo"). --}}
<span class="gaspar-logo">
    <img src="{{ asset('images/gaspar-logo.svg') }}" alt="GASPAR" class="gaspar-logo__on-dark">
    <img src="{{ asset('images/gaspar-logo-texto-escuro.svg') }}" alt="GASPAR" class="gaspar-logo__on-light">
</span>
