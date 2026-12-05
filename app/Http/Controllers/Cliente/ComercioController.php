<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\Carrito;
use App\Models\Categoria;
use App\Models\Producto;
use App\Models\Resena;
use App\Models\Vendor;
use App\Services\Monetizacion\PlanesVendedorService;
use App\Support\CategoriasNegocio;
use App\Support\HorarioTienda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Storefront publico de comercios dentro del marketplace Atlantia.
 */
class ComercioController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $municipio = trim((string) $request->query('municipio', ''));
        $categoriaId = $request->integer('categoria') ?: null;
        $categoriaIds = $categoriaId === null
            ? null
            : Categoria::query()
                ->whereKey($categoriaId)
                ->where('is_active', true)
                ->with(['children' => fn ($query) => $query->active()])
                ->first()
                ?->children
                ->pluck('id')
                ->prepend($categoriaId)
                ->all();
        $deliveryTime = $request->integer('tiempo') ?: null;
        $deliveryTime = in_array($deliveryTime, [30, 45, 60], true) ? $deliveryTime : null;
        $sort = (string) $request->query('orden', 'popularidad');
        $sort = in_array($sort, ['popularidad', 'nombre', 'recientes', 'catalogo'], true)
            ? $sort
            : 'popularidad';
        $viewMode = (string) $request->query('vista', 'cuadricula');
        $viewMode = in_array($viewMode, ['cuadricula', 'lista'], true) ? $viewMode : 'cuadricula';

        $vendors = Vendor::query()
            ->approved()
            ->withCount([
                'productos as productos_publicados_count' => fn (Builder $query) => $query->publicados(),
            ])
            ->withMin([
                'vendorDeliveryZones as tiempo_entrega_min' => fn (Builder $query) => $query->where('activa', true),
            ], 'tiempo_estimado_min')
            ->whereHas('productos', fn (Builder $query) => $query->publicados())
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested
                        ->where('business_name', 'like', "%{$search}%")
                        ->orWhere('business_category', 'like', "%{$search}%")
                        ->when(CategoriasNegocio::buscar($search) !== [], function (Builder $porCategoria) use ($search): void {
                            foreach (CategoriasNegocio::buscar($search) as $clave) {
                                $porCategoria->orWhereJsonContains('categorias_negocio', $clave);
                            }
                        })
                        ->orWhere('descripcion', 'like', "%{$search}%")
                        ->orWhereHas('productos', function (Builder $productQuery) use ($search): void {
                            $productQuery
                                ->publicados()
                                ->where(function (Builder $productNested) use ($search): void {
                                    $productNested
                                        ->where('nombre', 'like', "%{$search}%")
                                        ->orWhere('descripcion', 'like', "%{$search}%");
                                });
                        });
                });
            })
            ->when($municipio !== '', fn (Builder $query) => $query->where('municipio', $municipio))
            ->when($categoriaIds !== null, function (Builder $query) use ($categoriaIds): void {
                $query->whereHas('productos', fn (Builder $productQuery) => $productQuery
                    ->publicados()
                    ->whereIn('categoria_id', $categoriaIds));
            })
            ->when($deliveryTime !== null, function (Builder $query) use ($deliveryTime): void {
                $query->whereHas('vendorDeliveryZones', fn (Builder $deliveryQuery) => $deliveryQuery
                    ->where('activa', true)
                    ->where('tiempo_estimado_min', '<=', $deliveryTime));
            })
            /* Beneficio de los planes Corporativo y Personalizado: sus tiendas van primero en el listado. */
            ->when(in_array($sort, ['popularidad', 'catalogo'], true), fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN plan IN ('.implode(',', array_map(fn ($p) => "'".addslashes($p)."'", PlanesVendedorService::planesConPrioridad() ?: ['-'])).') AND plan_hasta > ? THEN 0 ELSE 1 END', [now()]))
            ->when($sort === 'popularidad', fn (Builder $query) => $query
                ->orderByDesc('productos_publicados_count')
                ->orderBy('business_name'))
            ->when($sort === 'catalogo', fn (Builder $query) => $query
                ->orderByDesc('productos_publicados_count')
                ->orderByDesc('id'))
            ->when($sort === 'recientes', fn (Builder $query) => $query->latest())
            ->when($sort === 'nombre', fn (Builder $query) => $query->orderBy('business_name'))
            ->paginate(12)
            ->withQueryString();
        $vendors->getCollection()->transform(function (Vendor $vendor): Vendor {
            $vendor->setAttribute('logo_url', $this->publicFileUrl($vendor->logo_path));
            $vendor->setAttribute('cover_url', $this->publicFileUrl($vendor->cover_path));

            return $vendor;
        });

        return view('cliente.comercios.index', [
            'vendors' => $vendors,
            'ratings' => $this->ratingsForVendors($vendors->getCollection()->pluck('id')),
            'categorias' => Categoria::query()->active()->ordered()->get(),
            'municipios' => Vendor::query()
                ->approved()
                ->whereNotNull('municipio')
                ->distinct()
                ->orderBy('municipio')
                ->pluck('municipio'),
            'filters' => [
                'q' => $search,
                'municipio' => $municipio,
                'categoria' => $categoriaId,
                'tiempo' => $deliveryTime,
                'orden' => $sort,
                'vista' => $viewMode,
            ],
        ]);
    }

    public function show(Request $request, Vendor $vendor): View
    {
        abort_unless($vendor->is_approved && $vendor->status === 'approved', 404);

        $vendor->load(['vendorDeliveryZones' => fn ($query) => $query->where('activa', true)->with('deliveryZone')]);

        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->integer('categoria') ?: null;
        $offersOnly = $request->boolean('ofertas');
        $sort = (string) $request->query('orden', 'relevancia');
        $sort = in_array($sort, ['relevancia', 'precio_asc', 'precio_desc', 'nombre'], true)
            ? $sort
            : 'relevancia';

        $availableCategories = Categoria::query()
            ->active()
            ->whereHas('productos', fn (Builder $query) => $query
                ->publicados()
                ->where('vendor_id', $vendor->id))
            ->ordered()
            ->get();

        if ($categoryId !== null && ! $availableCategories->contains('id', $categoryId)) {
            $categoryId = null;
        }

        $products = Producto::query()
            ->with(['categoria', 'inventario', 'imagenPrincipal', 'media'])
            ->withAvg(['resenas as rating_promedio' => fn (Builder $query) => $query->aprobadas()], 'calificacion')
            ->publicados()
            ->where('vendor_id', $vendor->id)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $nested) use ($search): void {
                    $nested
                        ->where('nombre', 'like', "%{$search}%")
                        ->orWhere('descripcion', 'like', "%{$search}%")
                        ->orWhereHas('categoria', fn (Builder $categoryQuery) => $categoryQuery
                            ->where('nombre', 'like', "%{$search}%"));
                });
            })
            ->when($categoryId !== null, fn (Builder $query) => $query->where('categoria_id', $categoryId))
            ->when($offersOnly, fn (Builder $query) => $query
                ->whereNotNull('precio_oferta')
                ->whereColumn('precio_oferta', '<', 'precio_base'))
            ->when($sort === 'precio_asc', fn (Builder $query) => $query->orderByRaw('COALESCE(precio_oferta, precio_base) ASC'))
            ->when($sort === 'precio_desc', fn (Builder $query) => $query->orderByRaw('COALESCE(precio_oferta, precio_base) DESC'))
            ->when($sort === 'nombre', fn (Builder $query) => $query->orderBy('nombre'))
            ->when(! in_array($sort, ['precio_asc', 'precio_desc', 'nombre'], true), fn (Builder $query) => $query->orderByDesc('publicado_at')->orderBy('nombre'))
            ->get();

        $ratings = $this->ratingsForVendors(collect([$vendor->id]));
        $rating = $ratings->get($vendor->id, ['rating' => null, 'total' => 0]);
        $deliveryFee = match ($vendor->modoEntrega()) {
            Vendor::ENTREGA_PROPIA_GRATIS => 0.0,
            Vendor::ENTREGA_PROPIA_COBRO => $vendor->vendorDeliveryZones->min(fn ($zona) => $zona->costo_override ?? $zona->deliveryZone?->costo_base),
            default => $vendor->vendorDeliveryZones->min(fn ($zona) => $zona->deliveryZone?->costo_base),
        };
        $estimatedTime = $vendor->vendorDeliveryZones->min('tiempo_estimado_min');
        $carrito = $this->currentCartForRequest($request);
        $cartItems = $carrito?->items
            ->filter(fn ($item): bool => (int) ($item->producto?->vendor_id ?? 0) === (int) $vendor->id)
            ->values() ?? collect();

        return view('cliente.comercios.show', [
            'vendor' => $vendor,
            'products' => $products,
            'horario' => HorarioTienda::estado($vendor),
            'availableCategories' => $availableCategories,
            'rating' => $rating,
            'deliveryFee' => $deliveryFee === null ? null : (float) $deliveryFee,
            'estimatedTime' => $estimatedTime === null ? null : (int) $estimatedTime,
            'filters' => [
                'q' => $search,
                'categoria' => $categoryId,
                'ofertas' => $offersOnly,
                'orden' => $sort,
            ],
            'cartItems' => $cartItems,
            'logoUrl' => $this->publicFileUrl($vendor->logo_path),
            'coverUrl' => $this->publicFileUrl($vendor->cover_path),
        ]);
    }

    private function currentCartForRequest(Request $request): ?Carrito
    {
        $query = Carrito::query()
            ->active()
            ->with([
                'items.producto.imagenPrincipal',
                'items.producto.media',
                'items.producto.vendor',
            ]);

        if ($request->user()) {
            return $query->where('user_id', $request->user()->id)->first();
        }

        return $query->where('session_id', $request->session()->getId())->first();
    }

    /**
     * @param  Collection<int, int>  $vendorIds
     * @return Collection<int, array{rating: float|null, total: int}>
     */
    private function ratingsForVendors(Collection $vendorIds): Collection
    {
        if ($vendorIds->isEmpty()) {
            return collect();
        }

        return Resena::query()
            ->selectRaw('productos.vendor_id, AVG(resenas.calificacion) as rating, COUNT(*) as total')
            ->join('productos', 'productos.id', '=', 'resenas.producto_id')
            ->whereIn('productos.vendor_id', $vendorIds->unique()->values())
            ->where('resenas.aprobada', true)
            ->groupBy('productos.vendor_id')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->vendor_id => [
                    'rating' => $row->rating === null ? null : round((float) $row->rating, 1),
                    'total' => (int) $row->total,
                ],
            ]);
    }

    private function publicFileUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $path = trim($path);

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        if (Str::startsWith($path, ['/storage/', 'storage/'])) {
            return '/'.ltrim($path, '/');
        }

        $path = Str::after($path, 'public/');

        if (Storage::disk('public')->exists($path)) {
            return '/storage/'.ltrim($path, '/');
        }

        return null;
    }
}
