@if($slides->count())
<section class="hero-carousel">
    <div class="hc-track" id="hcTrack">
        @foreach($slides as $slide)
            @php $insumo = $slide->insumo; @endphp
            <div class="hc-slide">
                <div class="hc-bg" style="background-image:url('{{ $slide->imagen }}')"></div>

                <div class="hc-inner container">
                    <div class="hc-text">
                        <span class="hc-cat">{{ optional($insumo->categoria)->categoria ?? 'Repuestos' }}</span>
                        <h1>{{ $slide->titulo ?: $insumo->producto }}</h1>
                        @if($slide->subtitulo)
                            <p>{{ $slide->subtitulo }}</p>
                        @endif
                        <a href="{{ route('landing.producto', $insumo->id) }}" class="btn btn-primary">Ver producto</a>
                    </div>

                    <div class="hc-media">
                        <img src="{{ $slide->imagen }}" alt="{{ $slide->titulo ?: $insumo->producto }}">
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if($slides->count() > 1)
        <button type="button" class="hc-arrow hc-prev" aria-label="Anterior">&#8249;</button>
        <button type="button" class="hc-arrow hc-next" aria-label="Siguiente">&#8250;</button>
        <div class="hc-dots" id="hcDots"></div>
    @endif
</section>
<section style="background:#161A20; padding: 28px 0 32px; border-top: 3px solid var(--amber);">
    <div class="container">
        <form action="{{ route('landing.catalogo') }}" method="GET" class="search-bar" style="margin: 0 auto; max-width: 640px;">
            <input type="text" name="q" placeholder="Busca por producto, marca o serial...">
            <button type="submit"><i class="fas fa-search"></i></button>
        </form>
    </div>
</section>
<style>
    .hero-carousel { position: relative; overflow: hidden; background: #161A20; }
    .hc-track { display: flex; transition: transform .5s ease; }

    .hc-slide {
        position: relative; min-width: 100%;
        height: clamp(380px, 60vh, 520px);
        overflow: hidden; background: #161A20;
    }

    .hc-bg {
        position: absolute; inset: -30px;
        background-size: cover; background-position: center;
        filter: blur(28px) brightness(0.38) saturate(1.1);
    }

    .hc-inner {
        position: relative; height: 100%;
        display: grid; grid-template-columns: 1fr 1fr;
        align-items: center; gap: 40px;
        padding: 30px 70px;
    }

    .hc-text { color: var(--on-dark); }
    .hc-cat {
        display: inline-block; background: var(--amber); color: #111827;
        font-size: 0.7rem; font-weight: 800; text-transform: uppercase;
        letter-spacing: 1px; padding: 4px 10px; border-radius: 4px; margin-bottom: 14px;
    }
    .hc-text h1 {
        font-size: clamp(1.6rem, 3.6vw, 2.6rem); line-height: 1.15; font-weight: 800;
        margin-bottom: 12px;
        display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
    }
    .hc-text p {
        color: var(--on-dark-muted); font-size: 1.05rem; margin-bottom: 24px;
        display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
    }

    .hc-media {
        height: 100%; max-height: 400px;
        display: flex; align-items: center; justify-content: center;
    }
    .hc-media img {
        width: 100%; height: 100%;
        object-fit: contain;
        filter: drop-shadow(0 12px 28px rgba(0,0,0,0.55));
    }

    .hc-arrow {
        position: absolute; top: 50%; transform: translateY(-50%);
        background: rgba(0,0,0,0.45); border: none; color: #fff;
        width: 44px; height: 44px; border-radius: 50%; font-size: 1.6rem;
        cursor: pointer; display: flex; align-items: center; justify-content: center;
        z-index: 5; transition: background .2s;
    }
    .hc-arrow:hover { background: var(--red); }
    .hc-prev { left: 18px; }
    .hc-next { right: 18px; }
    .hc-dots {
        position: absolute; bottom: 14px; left: 0; right: 0;
        display: flex; gap: 8px; justify-content: center; z-index: 5;
    }
    .hc-dot {
        width: 10px; height: 10px; border-radius: 50%;
        background: rgba(255,255,255,0.4); border: none; cursor: pointer; padding: 0;
        transition: background .2s, transform .2s;
    }
    .hc-dot.active { background: var(--amber); transform: scale(1.2); }

    @media (max-width: 768px) {
        .hc-slide { height: auto; min-height: 460px; }
        .hc-inner {
            grid-template-columns: 1fr; grid-template-rows: 220px auto;
            gap: 16px; padding: 22px 20px 44px; text-align: center;
        }
        .hc-media { order: -1; max-height: 220px; }
        .hc-text h1 { font-size: 1.35rem; -webkit-line-clamp: 2; }
        .hc-text p { font-size: 0.92rem; -webkit-line-clamp: 2; margin-bottom: 16px; }
        .hc-arrow { display: none; }
    }
</style>

<script>
    (function () {
        const track = document.getElementById('hcTrack');
        if (!track) return;
        const slides = track.children.length;
        if (slides <= 1) return;

        let index = 0;
        const dotsWrap = document.getElementById('hcDots');
        let timer;

        for (let i = 0; i < slides; i++) {
            const b = document.createElement('button');
            b.className = 'hc-dot' + (i === 0 ? ' active' : '');
            b.addEventListener('click', () => go(i));
            dotsWrap.appendChild(b);
        }

        function render() {
            track.style.transform = `translateX(-${index * 100}%)`;
            document.querySelectorAll('.hc-dot').forEach((d, i) =>
                d.classList.toggle('active', i === index));
        }

        function go(i) {
            index = (i + slides) % slides;
            render();
            restart();
        }

        function restart() {
            clearInterval(timer);
            timer = setInterval(() => go(index + 1), 5000);
        }

        document.querySelector('.hc-prev')?.addEventListener('click', () => go(index - 1));
        document.querySelector('.hc-next')?.addEventListener('click', () => go(index + 1));

        let startX = 0;
        track.addEventListener('touchstart', e => startX = e.touches[0].clientX);
        track.addEventListener('touchend', e => {
            const diff = e.changedTouches[0].clientX - startX;
            if (Math.abs(diff) > 50) go(diff < 0 ? index + 1 : index - 1);
        });

        restart();
    })();
</script>
@endif