<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'YERMOTORS RESPUESTOS C.A.')</title>
    <meta name="description" content="@yield('meta_description', 'Repuestos y accesorios automotrices de calidad. Catálogo en línea.')">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
</head>
@include('layouts.partials.landing-css')
<body>

	<header class="site-header">
	    <div class="container nav">
	        <a href="{{ route('landing') }}" class="brand">
	            <img src="{{ asset('images/logo_reporte22.png') }}"
	                 alt="YERMOTORS RESPUESTOS C.A."
	                 class="brand-logo" title="YERMOTORS RESPUESTOS C.A.">
	        </a>
	        <nav class="nav-links">
	            <a href="{{ route('landing') }}" class="{{ request()->routeIs('landing') ? 'active' : '' }}">Inicio</a>
	            <a href="{{ route('landing.catalogo') }}" class="{{ request()->routeIs('landing.catalogo') ? 'active' : '' }}">Catálogo</a>
	            <a href="#contacto">Contacto</a>
	        <!--    <a href="{{ route('login') }}" class="nav-cta">Iniciar sesión</a> -->
	        </nav>
	        <button class="menu-toggle"><i class="fas fa-bars"></i></button>
	    </div>
	</header>

@yield('content')

<footer class="site-footer" id="contacto">
    <div class="container">
        <div class="footer-grid">
            <div>
                <h4>YERMOTORS RESPUESTOS C.A.</h4>
                <p>Repuestos y accesorios automotrices con la calidad que tu vehículo necesita.</p>
            </div>
            <div>
                <h4>Enlaces</h4>
                <a href="{{ route('landing') }}">Inicio</a>
                <a href="{{ route('landing.catalogo') }}">Catálogo</a>
                <a href="{{ route('login') }}">Acceso interno</a>
            </div>
            <div>
                <h4>Contacto</h4>
                <p><i class="fas fa-phone mr-1"></i> +58 414-086 31 07</p>
                <p><i class="fas fa-envelope mr-1"></i> repuestosyermotorsca@gmail.com</p>
            </div>
        </div>
        <div class="footer-bottom">
            &copy; {{ date('Y') }} YERMOTORS RESPUESTOS C.A. Todos los derechos reservados.
        </div>
    </div>
</footer>

</body>
</html>