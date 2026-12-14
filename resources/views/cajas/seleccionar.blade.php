@extends('layouts.app')

@section('title', 'Seleccionar Caja')

@section('content')
<main class="app-content">
    <div class="app-title">
        <div>
            <h1><i class="fa fa-cash-register"></i> Seleccionar Caja</h1>
            <p>Elija la caja abierta en la que desea operar</p>
        </div>
        <div>
            <a href="{{ route('cajas.create') }}" class="btn btn-primary">
                <i class="fa fa-plus mr-1"></i> Abrir nueva caja
            </a>
        </div>
    </div>

    @include('layouts.partials.flash-messages')

    @if($cajas->isEmpty())
        <div class="tile text-center py-5">
            <i class="fa fa-inbox fa-4x text-muted mb-3"></i>
            <h5 class="text-muted">No hay cajas abiertas en este momento.</h5>
            <p class="text-muted mb-3">Debe iniciar una jornada para poder vender.</p>
            <a href="{{ route('cajas.create') }}" class="btn btn-primary">
                <i class="fa fa-plus mr-1"></i> Abrir una caja
            </a>
        </div>
    @else
        <div class="tile">
            <h3 class="tile-title"><i class="fa fa-list"></i> Cajas abiertas</h3>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle">
                    <thead class="bg-primary text-white">
                        <tr>
                            <th>Local</th>
                            <th>Abierta por</th>
                            <th>Fecha de apertura</th>
                            <th class="text-right">Apertura USD</th>
                            <th class="text-right">Apertura Bs</th>
                            <th class="text-center" style="width: 220px;">Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cajas as $caja)
                            <tr>
                                <td>
                                    <strong>{{ optional($caja->local)->nombre ?? 'Sin local' }}</strong>
                                    @if($caja->local && $caja->local->tipo)
                                        <span class="badge badge-secondary ml-1">{{ $caja->local->tipo }}</span>
                                    @endif
                                </td>
                                <td>
                                    <i class="fa fa-user text-muted mr-1"></i>
                                    {{ optional($caja->user)->name ?? 'N/A' }}
                                </td>
                                <td>
                                    {{ $caja->fecha_apertura ? \Carbon\Carbon::parse($caja->fecha_apertura)->format('d/m/Y h:i A') : 'N/A' }}
                                </td>
                                <td class="text-right">$ {{ number_format($caja->monto_apertura_usd, 2) }}</td>
                                <td class="text-right">{{ number_format($caja->monto_apertura_bs, 2) }} Bs</td>
                                <td class="text-center">
                                    <form action="{{ route('cajas.entrar') }}" method="POST" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="id_caja" value="{{ $caja->id }}">
                                        <button type="submit" class="btn btn-success btn-sm"
                                            {{ (int) $cajaActiva === (int) $caja->id ? 'disabled' : '' }}>
                                            <i class="fa fa-sign-in-alt mr-1"></i>
                                            {{ (int) $cajaActiva === (int) $caja->id ? 'En uso' : 'Entrar' }}
                                        </button>
                                    </form>

                                    <a href="{{ route('cajas.edit', $caja->id) }}" class="btn btn-outline-secondary btn-sm">
                                        <i class="fa fa-lock"></i> Cerrar
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</main>
@endsection