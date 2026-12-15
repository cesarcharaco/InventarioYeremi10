<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'YERMOTORS RESPUESTOS C.A.')</title>
    <meta name="description" content="@yield('meta_description', 'Repuestos y accesorios automotrices de calidad. Catálogo en línea.')">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        :root {
            --bg: #F6F7F9;
            --surface: #FFFFFF;
            --surface-soft: #EEF1F5;
            --header-bg: #161A20;
            --border: #E2E6ED;
            --red: #C81E2B;
            --red-hover: #A61621;
            --amber: #E88318;
            --amber-soft: #FFF4E5;
            --amber-text: #9A4E04;
            --gold: #E88318;
            --text: #111827;
            --muted: #5B6678;
            --on-dark: #F8FAFC;
            --on-dark-muted: #A9B4C4;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
        }
        a { color: inherit; text-decoration: none; }
        img { display: block; max-width: 100%; }
        .container { width: 100%; max-width: 1200px; margin: 0 auto; padding: 0 20px; }

        /* Header */
        .site-header {
            position: sticky; top: 0; z-index: 100;
            background: rgba(22, 26, 32, 0.97);
            backdrop-filter: blur(8px);
            border-bottom: 2px solid var(--amber);
            color: var(--on-dark);
        }
        .nav {
            display: flex; align-items: center; justify-content: space-between;
            height: 65px; gap: 20px;
        }
        .brand { display: flex; align-items: center; }
        .brand-logo {
            width: 320px;          /* proporción 5:1, alto aprox. 46px */
            height: auto;
            display: block;
        }
        .nav-links { display: flex; gap: 25px; align-items: center; }
        .nav-links a { color: var(--on-dark-muted); font-weight: 600; font-size: 0.95rem; transition: color .2s; }
        .nav-links a:hover, .nav-links a.active { color: var(--on-dark); }
        .nav-cta {
            background: var(--red); color: #fff !important; padding: 10px 20px;
            border-radius: 6px; font-weight: 700; font-size: 0.9rem; transition: background .2s;
        }
        .nav-cta:hover { background: var(--red-hover); }
        .menu-toggle { display: none; background: none; border: none; color: var(--on-dark); font-size: 1.5rem; cursor: pointer; }

        /* Hero */
        .hero {
            padding: 80px 0 66px;
            background:
                radial-gradient(circle at 85% 25%, rgba(232, 131, 24, 0.16), transparent 45%),
                linear-gradient(135deg, #161A20 0%, #202630 100%);
            color: var(--on-dark);
            border-bottom: 1px solid #2A313D;
        }
        .hero h1 { font-size: clamp(2rem, 5vw, 3.2rem); line-height: 1.15; font-weight: 800; margin-bottom: 18px; }
        .hero h1 span { color: #F59E0B; }
        .hero p { color: var(--on-dark-muted); font-size: 1.1rem; max-width: 600px; margin-bottom: 30px; }
        .search-bar {
            display: flex; max-width: 560px; background: #FFFFFF;
            border: 2px solid transparent; border-radius: 10px; overflow: hidden;
            box-shadow: 0 12px 28px rgba(0, 0, 0, 0.22);
            transition: border-color .2s;
        }
        .search-bar:focus-within { border-color: var(--amber); }
        .search-bar input {
            flex: 1; background: transparent; border: none; padding: 16px 18px;
            color: var(--text); font-size: 1rem; outline: none;
        }
        .search-bar input::placeholder { color: #64748B; }
        .search-bar button {
            background: var(--red); color: #fff; border: none; padding: 0 26px;
            font-weight: 700; cursor: pointer; font-size: 1rem; transition: background .2s;
        }
        .search-bar button:hover { background: var(--red-hover); }

        /* Secciones */
        .section { padding: 60px 0; }
        .section-title { font-size: 1.6rem; font-weight: 800; margin-bottom: 8px; color: var(--text); }
        .section-title span { color: var(--red); }
        .section-sub { color: var(--muted); margin-bottom: 35px; }

        /* Grid de productos */
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 22px; }
        .card {
            background: var(--surface); border: 1px solid var(--border); border-radius: 12px;
            overflow: hidden; transition: transform .2s, border-color .2s, box-shadow .2s;
            display: flex; flex-direction: column;
            box-shadow: 0 2px 8px rgba(17, 24, 39, 0.04);
        }
        .card:hover {
            transform: translateY(-4px);
            border-color: var(--amber);
            box-shadow: 0 12px 24px rgba(17, 24, 39, 0.09);
        }
        .card-media {
            position: relative; height: 210px; background: var(--surface-soft);
            display: flex; align-items: center; justify-content: center; overflow: hidden;
            border-bottom: 1px solid var(--border);
        }
        .card-media img { width: 100%; height: 100%; object-fit: cover; }
        .placeholder-img { text-align: center; color: var(--muted); padding: 20px; }
        .placeholder-img i { font-size: 2.4rem; color: #94A3B8; margin-bottom: 10px; display: block; }
        .placeholder-img span { font-size: 0.8rem; letter-spacing: 0.5px; }
        .badge-off {
            position: absolute; top: 12px; left: 12px; background: var(--red);
            color: #fff; font-size: 0.7rem; font-weight: 700; padding: 4px 10px;
            border-radius: 4px; letter-spacing: 0.5px;
        }
        .badge-out {
            position: absolute; top: 12px; left: 12px; background: #334155;
            color: #fff; font-size: 0.7rem; font-weight: 700; padding: 4px 10px;
            border-radius: 4px;
        }
        .card-body { padding: 16px; display: flex; flex-direction: column; flex: 1; }
        .card-cat {
            display: inline-block; align-self: flex-start;
            font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.8px;
            background: var(--amber-soft); color: var(--amber-text);
            padding: 3px 8px; border-radius: 4px; font-weight: 700;
        }
        .card-title { font-size: 1rem; font-weight: 700; margin: 8px 0 4px; color: var(--text); }
        .card-sku { font-size: 0.75rem; color: var(--muted); margin-bottom: 12px; }
        .card-price {
            margin-top: auto; padding-top: 10px;
            border-top: 1px solid #F1F4F8;
        }
        .card-price .usd { font-size: 1.15rem; font-weight: 800; color: var(--text); }
        .card-price .bs { font-size: 0.8rem; color: var(--muted); display: block; }

        /* Botones */
        .btn {
            display: inline-block; padding: 12px 24px; border-radius: 8px;
            font-weight: 700; font-size: 0.95rem; cursor: pointer; border: none; transition: all .2s;
        }
        .btn-primary { background: var(--red); color: #fff; }
        .btn-primary:hover { background: var(--red-hover); }
        .btn-outline { border: 2px solid var(--amber); color: var(--text); background: var(--surface); }
        .btn-outline:hover { background: var(--amber); color: #111827; }
        .btn-block { display: block; width: 100%; text-align: center; }

        /* Footer */
        .site-footer {
            background: var(--header-bg);
            border-top: 3px solid var(--red);
            padding: 50px 0 25px;
            margin-top: 40px;
            color: var(--on-dark);
        }
        .footer-grid { display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 40px; margin-bottom: 35px; }
        .footer-grid h4 { font-size: 0.9rem; text-transform: uppercase; letter-spacing: 1px; color: var(--amber); margin-bottom: 15px; }
        .footer-grid p, .footer-grid a { color: var(--on-dark-muted); font-size: 0.9rem; display: block; margin-bottom: 8px; }
        .footer-grid a:hover { color: var(--on-dark); }
        .footer-bottom { border-top: 1px solid #2A313D; padding-top: 20px; text-align: center; color: var(--on-dark-muted); font-size: 0.82rem; }

        /* Paginación */
        .pagination { display: flex; gap: 8px; justify-content: center; margin-top: 40px; flex-wrap: wrap; }
        .pagination a, .pagination span {
            padding: 8px 14px; border-radius: 6px; border: 1px solid var(--border);
            background: var(--surface); color: var(--muted); font-size: 0.9rem;
        }
        .pagination .active span, .pagination a:hover { background: var(--red); color: #fff; border-color: var(--red); }

        @media (max-width: 992px) {
            .grid { grid-template-columns: repeat(3, 1fr); }
            .footer-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 768px) {
            .nav-links { display: none; }
            .menu-toggle { display: block; }
            .grid { grid-template-columns: repeat(2, 1fr); gap: 14px; }
            .card-media { height: 150px; }
            .hero { padding: 55px 0 45px; }
            .footer-grid { grid-template-columns: 1fr; gap: 25px; }
            .brand-logo { width: 170px; }
        }
        @media (max-width: 480px) {
            .grid { grid-template-columns: 1fr 1fr; gap: 10px; }
            .card-body { padding: 12px; }
            .card-title { font-size: 0.9rem; }
            .search-bar input { padding: 14px; font-size: 16px; }
            .brand-logo { width: 140px; }
        }
    </style>
</head>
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
	            <a href="{{ route('login') }}" class="nav-cta">Iniciar sesión</a>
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