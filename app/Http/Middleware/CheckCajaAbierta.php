<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Caja;
use Illuminate\Support\Facades\Auth;

class CheckCajaAbierta
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        // ---------------- ADMIN ----------------
        // El admin no tiene un local fijo: opera en la caja que elija en sesión.
        if ($user->role === 'admin') {
            $idCaja = session('id_caja_activa');

            $caja = $idCaja
                ? Caja::where('id', $idCaja)->where('estado', 'abierta')->first()
                : null;

            if (!$caja) {
                return redirect()->route('cajas.seleccionar')
                    ->with('error', 'Seleccione la caja en la que desea operar.');
            }

            session([
                'id_caja_activa'  => $caja->id,
                'id_local_activo' => $caja->id_local,
            ]);

            return $next($request);
        }

        // ---------------- VENDEDOR / ENCARGADO ----------------
        $local = $user->localActual();

        if (!$local) {
            return redirect()->route('home')
                ->with('error', 'No tienes un local activo asignado.');
        }

        $caja = Caja::where('id_local', $local->id)
            ->where('estado', 'abierta')
            ->first();

        if (!$caja) {
            return redirect()->route('cajas.create')
                ->with('error', 'No hay ninguna caja abierta en este local. Debe iniciar jornada.');
        }

        session([
            'id_caja_activa'  => $caja->id,
            'id_local_activo' => $local->id,
        ]);

        return $next($request);
    }
}