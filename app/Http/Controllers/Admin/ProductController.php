<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Models\Product;
use App\Models\SystemLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->visibleToAdmin($request->user())
            ->when($request->input('search'), fn ($q, $t) => $q->where('name', 'like', "%{$t}%"))
            ->when($request->filled('status'), fn ($q) => $q->where('is_active', $request->input('status') === '1'))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
        ]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('products', 'public')
            : null;

        $baseSlug = Str::slug($data['name']) ?: 'producto';
        $slug = $baseSlug.'-'.Str::lower(Str::random(5));

        $product = Product::query()->create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'price_usdt' => number_format((float) $data['price_usdt'], 8, '.', ''),
            'currency' => strtoupper($data['currency'] ?? 'USDT'),
            'image_path' => $imagePath,
            'is_active' => $request->boolean('is_active', true),
            'is_available' => $request->boolean('is_available', true),
        ]);

        SystemLog::record('create_product', 'products', "Producto creado: {$product->name} ({$product->price_usdt} USDT).", $request);

        return redirect()->route('admin.products.index')->with('success', "Producto «{$product->name}» creado correctamente.");
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        if (! $product->isOwnedByAdmin($request->user())) {
            abort(403, 'No tienes permiso para modificar un producto de otro administrador.');
        }

        $data = $request->validated();

        $payload = [
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'price_usdt' => number_format((float) $data['price_usdt'], 8, '.', ''),
            'currency' => strtoupper($data['currency'] ?? ($product->currency ?: 'USDT')),
            'is_active' => $request->boolean('is_active'),
            'is_available' => ($request->boolean('has_availability_toggle') || $request->has('is_available'))
                ? $request->boolean('is_available')
                : ($product->is_available ?? true),
        ];

        if ($request->hasFile('image')) {
            if ($product->image_path && Storage::disk('public')->exists($product->image_path)) {
                Storage::disk('public')->delete($product->image_path);
            }
            $payload['image_path'] = $request->file('image')->store('products', 'public');
        }

        $product->update($payload);

        SystemLog::record('update_product', 'products', "Producto actualizado: {$product->name}.", $request);

        return redirect()->route('admin.products.index')->with('success', "Producto «{$product->name}» actualizado.");
    }

    public function toggleStatus(Request $request, Product $product): RedirectResponse
    {
        if (! $product->isOwnedByAdmin($request->user())) {
            abort(403, 'No tienes permiso para modificar un producto de otro administrador.');
        }

        $product->update(['is_active' => ! $product->is_active]);

        $state = $product->is_active ? 'activado' : 'desactivado';
        SystemLog::record('toggle_product', 'products', "Producto {$product->name} {$state}.", $request);

        return redirect()->route('admin.products.index')->with('success', "Producto «{$product->name}» {$state}.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        if (! $product->isOwnedByAdmin($request->user())) {
            abort(403, 'No tienes permiso para eliminar un producto de otro administrador.');
        }

        $name = $product->name;
        if ($product->image_path && Storage::disk('public')->exists($product->image_path)) {
            Storage::disk('public')->delete($product->image_path);
        }

        $product->delete();

        SystemLog::record('delete_product', 'products', "Producto eliminado: {$name}.", $request);

        return redirect()->route('admin.products.index')->with('success', "Producto «{$name}» eliminado.");
    }
}
