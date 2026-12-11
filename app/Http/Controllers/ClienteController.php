<?php

  namespace App\Http\Controllers;

use App\Models\Local;
use App\Models\Cliente;
use App\Models\User;
use App\Models\Venta;
use App\Models\Credito;
use App\Models\AbonoCredito;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Notifications\AlertaSistemaNotification;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClienteController extends Controller
{
    public function __construct()
    {
        // Esto aplica auth a todo, excepto al registro y al store
        $this->middleware('auth')->except(['create', 'store']);
    }

    /**
     * Muestra la lista de clientes.
     */
    public function index()
    {
        Gate::authorize('gestionar-clientes');

        $clientes = Cliente::with('local')->orderBy('nombre', 'asc')->get();
        return view('clientes.index', compact('clientes'));
    }

    /**
     * Formulario para crear un nuevo cliente.
     */
    public function create()
    {
        if (auth()->check()) {
            Gate::authorize('gestionar-clientes');
            $locales = Local::where('tipo', 'LOCAL')->get();
        } else {
            $locales = Local::where('tipo', 'OFICINA')->get();
        }

        return view('clientes.create', compact('locales'));
    }

    /**
     * Guarda el cliente en la base de datos.
     */
    public function store(Request $request)
    {
        $esInvitado = !auth()->check();

        $rules = [
            'identificacion' => ['required', 'string', 'max:20'],
            'nombre'         => 'required|string|max:255',
            'alias'          => 'nullable|string|max:255',
            'telefono'       => 'required|string',
            'id_local'       => 'required|exists:local,id',
            'direccion'      => 'nullable|string',
        ];

        if ($esInvitado) {
            $rules['email']          = 'required|email|unique:users,email';
            $rules['password']       = 'required|string|min:8|confirmed';
            $rules['identificacion'][] = 'unique:users,cedula';
        } else {
            Gate::authorize('gestionar-clientes');
            $rules['identificacion'][] = 'unique:clientes,identificacion';
            $rules['limite_credito'] = 'nullable|numeric|min:0';
        }
        $datos = $request->validate($rules);

        $datosCliente = Arr::only($datos, ['identificacion', 'nombre', 'alias', 'telefono', 'id_local', 'direccion']);

        try {
            DB::beginTransaction();

            if (!$esInvitado) {
                $datosCliente['activo'] = 'activo';
                $datosCliente['limite_credito'] = auth()->user()->can('gestionar-creditos-avanzado')
                    ? (float) ($datos['limite_credito'] ?? 0) : 0;

                Cliente::create($datosCliente);
                DB::commit();
                return redirect()->route('clientes.index')->with('success', 'Cliente registrado exitosamente.');
            }

            // Registro público de mayorista
            $existente = Cliente::where('identificacion', $datos['identificacion'])->lockForUpdate()->first();

            if ($existente && ($existente->user_id || $existente->activo === 'suspendido')) {
                throw ValidationException::withMessages([
                    'identificacion' => 'Esta identificación ya está registrada. Contacta a la tienda.',
                ]);
            }

            $user = User::create([
                'name'     => $datos['nombre'],
                'alias'    => $datos['alias'] ?? null,
                'cedula'   => $datos['identificacion'],
                'telefono' => $datos['telefono'],
                'email'    => $datos['email'],
                'password' => Hash::make($datos['password']),
                'role'     => User::ROLE_CMAYORISTA,
                'activo'   => false,
            ]);
            $user->locales()->attach($datos['id_local'], ['status' => 'activo']);

            if ($existente) {
                // Cliente existente: conserva sus datos, historial y límite. Solo se vincula.
                $existente->update(['user_id' => $user->id]);
            } else {
                Cliente::create($datosCliente + [
                    'user_id'        => $user->id,
                    'activo'         => 'pendiente',
                    'limite_credito' => 0,
                ]);
            }

            $detalles = [
                'titulo'  => '🆕 Nuevo Mayorista Pendiente',
                'mensaje' => $existente
                    ? "{$datos['nombre']} (cliente existente con historial) solicita acceso como mayorista. Verifica su identidad antes de activar."
                    : "El cliente {$datos['nombre']} se ha registrado y espera activación.",
                'url'     => route('clientes.pendientes'),
                'icono'   => 'fas fa-user-clock text-info',
            ];
            foreach (User::whereIn('role', [User::ROLE_SUPERADMIN, User::ROLE_ENCARGADO])->get() as $gerente) {
                $gerente->notify(new AlertaSistemaNotification($detalles));
            }

            DB::commit();
            auth()->logout();
            return redirect()->route('login')
                ->with('success', 'Tu registro ha sido enviado. Un administrador lo revisará pronto.');

        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error($e);
            return back()->withErrors(['error' => 'No se pudo completar el registro.'])->withInput();
        }
    }

    /**
     * Registro rápido vía AJAX para el módulo de ventas.
     */
    public function storeRapido(Request $request)
    {
        Gate::authorize('gestionar-clientes');

        $validator = \Validator::make($request->all(), [
            'identificacion' => 'required|string|unique:clientes,identificacion',
            'nombre'         => 'required|string|max:255',
            'alias'          => 'nullable|string|max:255',
            'telefono'       => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $cliente = Cliente::create([
            'identificacion' => $request->identificacion,
            'nombre'         => $request->nombre,
            'alias'          => $request->alias,
            'telefono'       => $request->telefono,
            'id_local'       => auth()->user()->localActual()->id,
            'limite_credito' => 0
        ]);

        return response()->json(['success' => true, 'cliente' => $cliente]);
    }

    /**
     * Ver perfil del cliente y sus deudas.
     */
    public function show($id)
    {
        Gate::authorize('gestionar-clientes');

        $cliente = Cliente::with('local')->findOrFail($id);
        return view('clientes.show', compact('cliente'));
    }

    /**
     * Formulario de edición.
     */
    public function edit($id)
    {
        Gate::authorize('gestionar-clientes');

        $cliente = Cliente::findOrFail($id);
        $locales = Local::all();
        return view('clientes.edit', compact('cliente', 'locales'));
    }

    /**
     * Actualiza los datos del cliente.
     */
    public function update(Request $request, $id)
    {
        Gate::authorize('gestionar-clientes');

        $cliente = Cliente::with('user')->findOrFail($id);

        $rules = [
            'identificacion' => ['required', 'string', 'max:20',
                Rule::unique('clientes', 'identificacion')->ignore($cliente->id)],
            'nombre'    => 'required|string|max:255',
            'alias'     => 'nullable|string|max:255',
            'telefono'  => 'nullable|string',
            'id_local'  => 'required|exists:local,id',
            'direccion' => 'nullable|string',
        ];

        if ($cliente->user_id) {
            $rules['identificacion'][] = Rule::unique('users', 'cedula')->ignore($cliente->user_id);
        }

        $puedeEditarLimite = auth()->user()->can('gestionar-creditos-avanzado');
        if ($puedeEditarLimite) {
            $rules['limite_credito'] = 'required|numeric|min:0';
        }

        $request->validate($rules);

        $datos = $request->only(['identificacion', 'nombre', 'alias', 'telefono', 'id_local', 'direccion']);
        if ($puedeEditarLimite) {
            $datos['limite_credito'] = $request->input('limite_credito');
        }

        try {
            DB::transaction(function () use ($cliente, $datos) {
                $cliente->update($datos);
                if ($cliente->user) {
                    $cliente->user->update(['cedula' => $datos['identificacion']]);
                }
            });
        } catch (\Exception $e) {
            \Log::error($e);
            return back()->withInput()->with('error', 'No se pudo actualizar el cliente.');
        }

        return redirect()->route('clientes.index')->with('success', 'Datos del cliente actualizados.');
    }

    /**
     * Elimina cliente limpiando créditos, ventas y regresando inventario a existencias.
     */
    public function destroy($id)
    {
        Gate::authorize('eliminar-clientes');

        $cliente = Cliente::findOrFail($id);
        
        try {

        $tieneRegistros =
            Venta::where('id_cliente', $cliente->id)->exists()
            || Credito::where('id_cliente', $cliente->id)->exists()
            || AbonoCredito::where('id_cliente', $cliente->id)->exists();

        if ($tieneRegistros) {
            return back()->with('error', 'No se puede eliminar: el cliente tiene ventas, créditos o abonos registrados.');
        }

        if ($cliente->user_id) {
            return back()->with('error', 'No se puede eliminar: el cliente tiene un usuario mayorista vinculado.');
        }

            $cliente->delete();
            return redirect()->route('clientes.index')->with('success', 'Cliente eliminado correctamente.');
        } catch (\Exception $e) {
            \Log::error($e);
            return back()->with('error', 'No se pudo eliminar el cliente.');
        }
    }

    public function storeAjax(Request $request)
    {
        Gate::authorize('gestionar-clientes');

        $validator = \Validator::make($request->all(), [
            'identificacion' => 'required|string|max:20|unique:clientes,identificacion',
            'nombre'         => 'required|string|max:255',
            'alias'          => 'nullable|string|max:255',
            'telefono'       => 'nullable|string',
            'id_local'       => 'required|exists:local,id',
            'limite_credito' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'El cliente ya existe o los datos son inválidos.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        $limite = auth()->user()->can('gestionar-creditos-avanzado')
            ? (float) ($request->limite_credito ?? 0) : 0;

        try {
            $cliente = DB::transaction(fn () => Cliente::create([
                'identificacion' => trim($request->identificacion),
                'nombre'         => trim($request->nombre),
                'alias'          => trim((string) $request->alias),
                'telefono'       => $request->telefono,
                'limite_credito' => $limite,
                'id_local'       => $request->id_local,
                'activo'         => 'activo',
            ]));

            return response()->json(['success' => true, 'cliente' => $cliente], 200);

        } catch (\Exception $e) {
            \Log::error($e);
            return response()->json([
                'success' => false,
                'message' => 'No se pudo guardar el cliente.',
            ], 500);
        }
    }

    public function listaActivar()
    {
        Gate::authorize('gestionar-clientes');

        $clientes = Cliente::with('user')
            ->where('activo', 'pendiente')
            ->orWhereHas('user', fn($q) => $q->where('activo', false))
            ->get();

        return view('clientes.lista_activar', compact('clientes'));
    }

    public function activar($id)
    {
        Gate::authorize('gestionar-clientes');

        $cliente = Cliente::with('user')->findOrFail($id);

        try {
            DB::transaction(function () use ($cliente) {
                $cliente->update(['activo' => 'activo']);
                if ($cliente->user) {
                    $cliente->user->update(['activo' => true]);
                }
            });
            return redirect()->route('clientes.pendientes')
                ->with('success', 'Cliente y usuario activados correctamente.');
        } catch (\Exception $e) {
            \Log::error($e);
            return back()->withErrors(['error' => 'No se pudo activar al cliente.']);
        }
    }

    /**
     * Verifica si ya existe un cliente con la cédula indicada (para el registro rápido del POS).
     */
    public function verificarCedula(Request $request)
    {
        Gate::authorize('gestionar-clientes');

        $request->validate([
            'identificacion' => 'required|string',
        ]);

        $cliente = Cliente::where('identificacion', trim($request->identificacion))->first();

        if (!$cliente) {
            return response()->json(['existe' => false]);
        }

        return response()->json([
            'existe' => true,
            'cliente' => [
                'id'              => $cliente->id,
                'nombre'          => $cliente->nombre,
                'identificacion'  => $cliente->identificacion,
                'limite_credito'  => $cliente->limite_credito,
                'saldo_pendiente' => $cliente->saldo_pendiente ?? 0,
            ],
        ]);
    }
}