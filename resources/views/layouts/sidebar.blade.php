<aside class="main-sidebar sidebar-dark-primary elevation-4">
    <a href="{{ url('home') }}" class="brand-link">
        <img src="{{ asset('images/logo1Yerem.png') }}" alt="Logo SAY ER" class="brand-image img-circle elevation-3" style="opacity: .8">
        <span class="brand-text font-weight-light">SAYER System</span>
    </a>

    <div class="sidebar">
        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
                @auth
                {{-- INICIO: Visible para todos --}}
                <li class="nav-item">
                    <a href="{{ url('home') }}" class="nav-link {{ Request::is('home') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-tachometer-alt"></i>
                        <p>Inicio</p>
                    </a>
                </li>
                {{-- NOTIFICACIONES DEL SISTEMA --}}
                @can('ver-notificaciones')
                <li class="nav-item">
                    <a href="{{ route('notifications.index') }}" class="nav-link {{ Request::is('notifications*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-bell text-warning"></i>
                        <p>
                            Notificaciones
                            @php 
                                $notifCount = auth()->user()->unreadNotifications->count() ?? 0; 
                            @endphp
                            @if($notifCount > 0)
                                <span class="right badge badge-danger">{{ $notifCount }}</span>
                            @endif
                        </p>
                    </a>
                </li>
                @endcan

                {{-- MÓDULO INVENTARIO: Visible para personal interno con permisos de insumos --}}
                @can('gestionar-insumos')
                <li class="nav-item has-treeview {{ Request::is('insumos*') || Request::is('precios*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('insumos*') || Request::is('precios*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-box"></i>
                        <p>SAYER <i class="right fas fa-angle-left"></i></p>
                    </a>

                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="{{ route('insumos.index') }}" class="nav-link {{ Request::is('insumos') ? 'active' : '' }}">
                                <i class="far fa-circle nav-icon"></i>
                                <p>Inventario</p>
                            </a>
                        </li>
                        {{-- NUEVO ENLACE: Historial de Vida del Insumo (Timeline) --}}
                        @can('ver-logistica')
                        <li class="nav-item">
                            <a href="{{ route('insumos.historial_vida.index') }}" class="nav-link {{ Request::routeIs('insumos.historial_vida.*') ? 'active' : '' }}">
                                <i class="fas fa-history nav-icon text-info"></i>
                                <p>Historial de Vida</p>
                            </a>
                        </li>
                        @endcan
                        {{-- NUEVO ENLACE: Carrito de Etiquetas --}}
                        <li class="nav-item">
                            <a href="{{ route('insumos.etiquetas') }}" class="nav-link {{ Request::routeIs('insumos.etiquetas') ? 'active' : '' }}">
                                <i class="fas fa-barcode nav-icon"></i>
                                <p>Impresión de Etiquetas</p>
                            </a>
                        </li>
                        {{-- NUEVO ENLACE: Portada de la Tienda (Carrusel) - Solo admin --}}
                        @if(auth()->user()->esAdmin())
                        <li class="nav-item">
                            <a href="{{ route('landing.carrusel.index') }}" class="nav-link {{ Request::routeIs('landing.carrusel.*') ? 'active' : '' }}">
                                <i class="fas fa-images nav-icon text-warning"></i>
                                <p>Portada de la Tienda</p>
                            </a>
                        </li>
                        @endif
                        {{-- Solo perfiles autorizados para ver costos --}}
                        @can('gestion-costos')
                        <li class="nav-item">
                            <a href="{{ route('insumos.precios') }}" class="nav-link {{ Request::is('*precios*') ? 'active' : '' }}">
                                <i class="far fa-circle nav-icon"></i>
                                <p>Gestión de Precios</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcan

                {{-- MÓDULO ABASTECIMIENTO: Proveedores y Entradas --}}
                @if(auth()->user()->can('gestionar-proveedores') || auth()->user()->can('gestionar-entradas'))
                <li class="nav-item has-treeview {{ Request::is('proveedores*') || Request::is('entradas*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('proveedores*') || Request::is('entradas*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-truck-loading text-info"></i>
                        <p>
                            Abastecimiento
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        @can('gestionar-proveedores')
                        <li class="nav-item">
                            <a href="{{ route('proveedores.index') }}" class="nav-link {{ Request::is('proveedores') ? 'active' : '' }}">
                                <i class="fas fa-address-card nav-icon"></i>
                                <p>Proveedores</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('proveedores.create') }}" class="nav-link {{ Request::is('proveedores/crear') ? 'active' : '' }}">
                                <i class="fas fa-user-plus nav-icon"></i>
                                <p>Nuevo Proveedor</p>
                            </a>
                        </li>
                        @endcan
                        @can('gestionar-entradas')
                        <li class="nav-item">
                            <a href="{{ route('entradas.index') }}" class="nav-link {{ Request::is('entradas') ? 'active' : '' }}">
                                <i class="fas fa-file-import nav-icon"></i>
                                <p>Historial de Entradas</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('entradas.create') }}" class="nav-link {{ Request::is('entradas/crear') ? 'active' : '' }}">
                                <i class="fas fa-cart-plus nav-icon text-success"></i>
                                <p>Nueva Entrada (Carga)</p>
                            </a>
                        </li>
                        {{-- NUEVA OPCIÓN DE BANDEJA DE CUARENTENA / RECEPCIÓN --}}
                        <li class="nav-item">
                            <a href="{{ route('entradas.recepcion') }}" class="nav-link {{ Request::is('entradas/recepcion*') ? 'active' : '' }}">
                                <i class="fas fa-boxes nav-icon text-warning"></i>
                                <p>Recepción / Cuarentena</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endif

                {{-- INCIDENCIAS: Registro general y auditoría avanzada --}}
                @can('registrar-incidencia')
                <li class="nav-item has-treeview {{ Request::is('incidencias*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('incidencias*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-exclamation-triangle text-warning"></i>
                        <p>Incidencias <i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="{{ route('incidencias.index') }}" class="nav-link {{ Request::is('incidencias') ? 'active' : '' }}">
                                <i class="fas fa-plus-circle nav-icon"></i>
                                <p>Registrar / Ver</p>
                            </a>
                        </li>
                        @can('anular-historial')
                        <li class="nav-item">
                            <a href="{{ route('incidencias.historial') }}" class="nav-link {{ Request::is('incidencias/historial*') ? 'active' : '' }}">
                                <i class="fas fa-history nav-icon"></i>
                                <p>Auditoría (Admin)</p>
                            </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endcan

               {{-- LOGÍSTICA --}}
               @can('ver-logistica')
               <li class="nav-item has-treeview {{ Request::is('despacho*') ? 'menu-open' : '' }}">
                   <a href="#" class="nav-link {{ Request::is('despacho*') ? 'active' : '' }}">
                       <i class="nav-icon fas fa-truck"></i>
                       <p>
                           Logística 
                           <i class="right fas fa-angle-left"></i>
                       </p>
                   </a>
                   <ul class="nav nav-treeview">
                       
                       {{-- Opción exclusiva para el Encargado / Quien solicita pedidos --}}
                       @can('crear-solicitud')
                       <li class="nav-item">
                           <a href="{{ route('despacho.solicitud.create') }}" class="nav-link {{ Request::is('despacho/solicitud*') ? 'active' : '' }}">
                               <i class="fas fa-file-alt nav-icon text-warning"></i>
                               <p>Solicitar Pedido</p>
                           </a>
                       </li>
                       @endcan

                       {{-- Opción para Despachos Directos (Almacén Central / Admin) --}}
                       @can('crear-despacho')
                       <li class="nav-item">
                           <a href="{{ route('despacho.create') }}" class="nav-link {{ Request::is('despacho/create') ? 'active' : '' }}">
                               <i class="fas fa-plus-circle nav-icon text-primary"></i>
                               <p>Nuevo Despacho Directo</p>
                           </a>
                       </li>
                       @endcan

                       {{-- Historial General de Envíos y Solicitudes Pendientes --}}
                       <li class="nav-item">
                           <a href="{{ route('despacho.index') }}" class="nav-link {{ Request::is('despacho') ? 'active' : '' }}">
                               <i class="fas fa-history nav-icon"></i>
                               <p>Historial y Solicitudes</p>
                           </a>
                       </li>
                   </ul>
               </li>
               @endcan

                {{-- MÓDULO CLIENTES --}}
                @can('gestionar-clientes')
                <li class="nav-item has-treeview {{ Request::is('clientes*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('clientes*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-address-book"></i>
                        <p>Cartera de Clientes <i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="{{ route('clientes.index') }}" class="nav-link {{ Request::is('clientes') ? 'active' : '' }}">
                                <i class="fas fa-list nav-icon"></i>
                                <p>Listado General</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('clientes.create') }}" class="nav-link {{ Request::is('clientes/create') ? 'active' : '' }}">
                                <i class="fas fa-plus-circle nav-icon text-success"></i>
                                <p>Nuevo Cliente</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('clientes.pendientes') }}" class="nav-link {{ Request::is('clientes/pendientes') ? 'active' : '' }}">
                                <i class="fas fa-user-check nav-icon text-warning"></i>
                                <p>Por Activar 
                                    @php $pendientes = \App\Models\Cliente::where('activo', 'pendiente')->count(); @endphp
                                    @if($pendientes > 0)
                                        <span class="right badge badge-danger">{{ $pendientes }}</span>
                                    @endif
                                </p>
                            </a>
                        </li>
                    </ul>
                </li>
                @endcan

                {{-- MÓDULO CRÉDITOS / CUENTAS POR COBRAR --}}
                @can('ver-creditos')
                <li class="nav-item has-treeview {{ Request::is('creditos*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('creditos*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-university text-success"></i>
                        <p>
                            Cuentas por Cobrar
                            <i class="right fas fa-angle-left"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="{{ route('creditos.index') }}" class="nav-link {{ Request::is('creditos') ? 'active' : '' }}">
                                <i class="fas fa-hand-holding-usd nav-icon"></i>
                                <p>Deudores y Abonos</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('creditos.cobranza_alertas') }}" class="nav-link {{ Request::routeIs('creditos.cobranza_alertas') ? 'active' : '' }}">
                                <i class="fas fa-bell nav-icon text-warning"></i>
                                <p>Alertas de Cobranza</p>
                            </a>
                        </li>
                    </ul>
                </li>
                @endcan

                <li class="nav-header">OPERACIONES DE VENTA</li>

                {{-- Caja operativa --}}
                @can('operar-caja')
                <li class="nav-item">
                    <a href="{{ route('cajas.create') }}" class="nav-link {{ request()->is('cajas*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-cash-register text-info"></i>
                        <p>Mi Jornada (Abrir/Cerrar)</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('ventas.create') }}" class="nav-link {{ request()->is('ventas/create') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-shopping-cart text-success"></i>
                        <p>Realizar Venta</p>
                    </a>
                </li>
                @endcan

                {{-- Historial de Ventas --}}
                @can('ver-historial-ventas')
                <li class="nav-item">
                    <a href="{{ route('ventas.index') }}" class="nav-link {{ request()->is('ventas') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-list text-white"></i>
                        <p>Historial de Ventas</p>
                    </a>
                </li>
                @endcan

                {{-- AUDITORÍA DE CAJAS --}}
                @can('auditar-cajas')
                <li class="nav-header">CONTABILIDAD Y CIERRES</li>
                <li class="nav-item">
                    <a href="{{ route('cajas.index') }}" class="nav-link {{ request()->is('cajas/historial*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-vault text-warning"></i>
                        <p>Auditoría de Cajas</p>
                    </a>
                </li>
                @endcan

                {{-- REPORTES GERENCIALES --}}
                @can('ver-reportes')
                <li class="nav-header">REPORTES GERENCIALES</li>
                <li class="nav-item">
                    <a href="{{ route('reportes.index') }}" class="nav-link {{ Request::is('graficas*') || Request::is('reportes*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-chart-pie"></i>
                        <p>Gráficas de Ganancias</p>
                    </a>
                </li>
                @endcan

                {{-- MÓDULO MAYORISTA --}}
                @if(auth()->user()->hasRole('cliente_mayorista'))
                    <li class="nav-item">
                        <a href="{{ route('insumos-mayores.listas') }}" class="nav-link {{ Request::is('insumos-mayores') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-tags"></i>
                            <p>Productos al Mayor</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('pedidos.mis_pedidos') }}" class="nav-link {{ Request::is('mayorista/mis-pedidos*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-shopping-bag"></i>
                            <p>Mis Pedidos</p>
                        </a>
                    </li>
                @else
                    <li class="nav-item has-treeview {{ Request::is('insumos-mayores*') ? 'menu-open' : '' }}">
                        <a href="#" class="nav-link {{ Request::is('insumos-mayores*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-tags"></i>
                            <p>Mayorista <i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <li class="nav-item">
                                <a href="{{ route('insumos-mayores.listas') }}" class="nav-link {{ Request::is('insumos-mayores') ? 'active' : '' }}">
                                    <i class="fas fa-list-ul nav-icon text-info"></i>
                                    <p>Productos al Mayor</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('insumos-mayores.gestion') }}" class="nav-link {{ Request::is('ofertas/gestion') ? 'active' : '' }}">
                                    <i class="fas fa-cogs nav-icon text-warning"></i>
                                    <p>Gestionar Ofertas</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('insumos-mayores.formulario') }}" class="nav-link {{ Request::is('mayorista/cargar-oferta') ? 'active' : '' }}">
                                    <i class="fas fa-file-upload nav-icon text-success"></i>
                                    <p>Cargar Ofertas</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('insumos-mayores.plantilla') }}" class="nav-link {{ Request::is('mayorista/generar-plantilla*') ? 'active' : '' }}">
                                    <i class="fas fa-file-excel nav-icon text-info"></i>
                                    <p>Generar Plantilla Depósito</p>
                                </a>
                            </li>
                        </ul>
                    </li>
                @endif

                {{-- CONFIGURACIONES DEL SISTEMA --}}
                @if(auth()->user()->can('crear-configuracion') || auth()->user()->can('gestionar-usuarios') || auth()->user()->can('movimientos_caja'))
                <li class="nav-header">SISTEMA</li>
                <li class="nav-item has-treeview {{ Request::is('categorias*') || Request::is('modelos-venta*') || Request::is('local*') || Request::is('usuarios*') ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link {{ Request::is('categorias*') || Request::is('modelos-venta*') || Request::is('local*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-cog"></i>
                        <p>Configuraciones <i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                        @can('gestionar-promociones')
                        <li class="nav-item">
                            <a href="{{ route('promociones.index') }}" class="nav-link {{ Request::is('admin/promociones*') ? 'active' : '' }}">
                                <i class="fas fa-percent nav-icon text-success"></i>
                                <p>Reglas de Promoción</p>
                            </a>
                        </li>
                        @endcan
                        @can('gestionar-locales')
                        <li class="nav-item">
                            <a href="{{ route('local.index') }}" class="nav-link {{ Request::is('local*') ? 'active' : '' }}">
                                <i class="fas fa-store nav-icon"></i>
                                <p>Locales</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="{{ route('correlativos.index') }}" class="nav-link {{ request()->is('correlativos*') ? 'active' : '' }}">
                                <i class="fas fa-barcode nav-icon"></i>
                                <p>Correlativos SENIAT</p>
                            </a>
                        </li>
                        @endcan

                        @can('crear-configuracion')
                        <li class="nav-item">
                            <a href="{{ route('categorias.index') }}" class="nav-link {{ Request::is('categorias*') ? 'active' : '' }}">
                                <i class="far fa-circle nav-icon"></i>
                                <p>Categorías</p>
                            </a>
                        </li>
                        @endcan

                        @can('gestionar-usuarios')
                        <li class="nav-item">
                            <a href="{{ route('usuarios.index') }}" class="nav-link {{ Request::is('usuarios*') ? 'active' : '' }}">
                                <i class="fas fa-users-cog nav-icon"></i>
                                <p>Usuarios</p>
                            </a>
                        </li>
                        @endcan

                        @can('gestionar-modelos-venta')
                        <li class="nav-item">
                            <a href="{{ route('modelos-venta.index') }}" class="nav-link {{ Request::is('modelos-venta*') ? 'active' : '' }}">
                                <i class="fas fa-tags nav-icon"></i>
                                <p>Modelos de Venta</p>
                            </a>
                        </li>
                        @endcan

                        @can('gestionar-ofertas')
                        <li class="nav-item">
                            <a href="{{ route('config-ofertas.index') }}" class="nav-link {{ Request::is('config-ofertas*') ? 'active' : '' }}">
                                <i class="fas fa-percentage nav-icon"></i>
                                <p>Configuración de Ofertas</p>
                            </a>
                        </li>
                        @endcan

                        @can('movimientos_caja')
                        <li class="nav-item">
                            <a href="{{ route('movimientos.index') }}" class="nav-link {{ Request::is('movimientos-caja*') ? 'active' : '' }}">
                                <i class="fas fa-exchange-alt nav-icon"></i>
                                <p>Movimientos de Caja</p>
                            </a>
                        </li>
                        @endcan

                        @can('gestionar-auditoria-sistema')
                        <li class="nav-item">
                        <a href="{{ route('auditoria.index') }}" class="nav-link {{ Request::is('auditoria-sistema*') ? 'active' : '' }}">
                            <i class="fas fa-shield-alt nav-icon text-warning"></i>
                            <p>Auditoría del Sistema</p>
                        </a>
                        </li>
                        @endcan
                    </ul>
                </li>
                @endif
                @endauth

                @guest
                    <li class="nav-header">REGISTRO DE CLIENTE</li>
                    <li class="nav-item">
                        <a href="#" class="nav-link active">
                            <i class="nav-icon fas fa-user-edit text-success"></i>
                            <p>Formulario de Registro</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('login') }}" class="nav-link">
                            <i class="nav-icon fas fa-sign-in-alt"></i>
                            <p>Volver al Login</p>
                        </a>
                    </li>
                @endguest
            </ul>
        </nav>
        <br><br><br>
    </div>
</aside>