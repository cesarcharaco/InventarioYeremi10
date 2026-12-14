@extends('layouts.login')

@section('css')
<style>
    /* Forzamos a que el body ocupe todo el alto, permitiendo scroll si hace falta */
    html, body {
        height: 100%;
        margin: 0;
        -webkit-text-size-adjust: 100%;
    }

    .login-page {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 100vh;
        min-height: 100dvh; /* Alto real visible en móviles con barra dinámica */
        background-color: #f4f6f9;
        padding: 20px;
        padding-top: calc(20px + env(safe-area-inset-top));
        padding-bottom: calc(20px + env(safe-area-inset-bottom));
        box-sizing: border-box;
    }

    .login-box {
        width: 100%;
        max-width: 400px; /* Tamaño máximo en PC */
        margin: 0 auto;
    }

    .login-logo b {
        letter-spacing: 1px;
    }

    /* Ajustes específicos para Celulares */
    @media (max-width: 576px) {
        .login-page {
            /* En pantallas pequeñas alineamos arriba para que el teclado no tape el formulario */
            align-items: flex-start;
            padding: 24px 16px;
            padding-top: calc(24px + env(safe-area-inset-top));
            padding-bottom: calc(24px + env(safe-area-inset-bottom));
        }

        .login-box {
            max-width: 100%;
        }

        .login-logo {
            margin-bottom: 1rem !important;
        }

        .login-logo b {
            font-size: 2rem;
        }

        .card-body {
            padding: 24px 18px !important;
        }

        .login-box-msg {
            font-size: 0.95rem;
            margin-bottom: 1.25rem !important;
        }

        /* 16px evita el zoom automático de iOS al enfocar un input */
        .form-control {
            height: 48px;
            font-size: 16px;
        }

        .input-group-text {
            min-width: 46px;
            justify-content: center;
        }

        .btn-block {
            height: 50px;
            font-size: 1.05rem;
        }

        .card-footer {
            padding: 20px 18px !important;
        }

        .card-footer .btn-block {
            height: auto;
            min-height: 48px;
            font-size: 0.95rem;
            padding: 10px 12px;
        }
    }
</style>
@endsection

@section('content')
<div class="login-page">
    <div class="login-box">
        <div class="login-logo text-center mb-4">
            <a href="{{ route('login') }}" style="color: #495057; text-decoration: none;">
                <b>SAYER!</b>
            </a>
        </div>

        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert" style="font-size: 0.9rem;">
                <i class="fas fa-check-circle mr-2"></i> {{ session('success') }}
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        @endif

        <div class="card shadow-lg border-0">
            <div class="card-body login-card-body">
                @if (session('error') || session('warning'))
                    <div class="alert alert-danger py-2" style="font-size: 0.9rem;">
                        {{ session('error') ?? session('warning') }}
                    </div>
                @endif

                <p class="login-box-msg text-center text-muted mb-4">Inicia sesión para comenzar</p>

                <form method="POST" action="{{ route('login') }}">
                    @csrf

                    <div class="input-group mb-3">
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror"
                               placeholder="Correo electrónico" value="{{ old('email') }}" required autofocus>
                        <div class="input-group-append">
                            <div class="input-group-text">
                                <span class="fas fa-envelope"></span>
                            </div>
                        </div>
                    </div>

                    <div class="input-group mb-4">
                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror"
                               placeholder="Contraseña" required>
                        <div class="input-group-append">
                            <div class="input-group-text">
                                <span class="fas fa-lock"></span>
                            </div>
                        </div>
                        <input type="hidden" name="debug_session" value="1">
                    </div>

                    <div class="row">
                        <div class="col-12 mb-3">
                            <div class="icheck-primary">
                                <input type="checkbox" id="remember" name="remember">
                                <label for="remember" class="ml-2">Recordarme</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-block shadow-sm">
                                <b>Entrar</b> <i class="fas fa-sign-in-alt ml-1"></i>
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="card-footer text-center bg-light border-0 py-3">
                <p class="mb-1 text-muted" style="font-size: 0.9rem;">¿No tienes cuenta?</p>
                <a href="{{ route('clientes.create') }}" class="btn btn-outline-primary btn-block">
                   <i class="fas fa-user-plus mr-2"></i> Registrarse como Cliente Mayorista
                </a>
            </div>
        </div>
    </div>
</div>
@endsection