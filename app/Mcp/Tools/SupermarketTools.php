<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\SupermarketProduct;
use App\Models\SupermarketPurchase;
use App\Models\SupermarketPurchaseItem;
use Illuminate\Support\Facades\DB;

class SupermarketTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'supermarket_products_list',
                'title' => 'Listar productos',
                'description' => 'Catalogo de productos de supermercado con su precio de referencia. El catalogo es compartido, no pertenece a una familia.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'category' => $this->str('Filtrar por categoria.'),
                    'search' => $this->str('Buscar por nombre.'),
                    'limit' => $this->int('Maximo de resultados (default 200).'),
                ]),
                'handler' => fn (array $a) => $this->listProducts($a),
            ],
            [
                'name' => 'supermarket_product_create',
                'title' => 'Crear producto',
                'description' => 'Agrega un producto al catalogo de supermercado con su precio de referencia en ARS.',
                'schema' => $this->schema([
                    'name' => $this->str('Nombre del producto.'),
                    'category' => $this->str('Categoria (ej: Lacteos, Limpieza).'),
                    'default_price' => $this->num('Precio de referencia en ARS.'),
                    'is_necessary' => $this->bool('Si es un producto necesario. true por defecto.'),
                ], ['name', 'category']),
                'handler' => fn (array $a) => $this->createProduct($a),
            ],
            [
                'name' => 'supermarket_product_update',
                'title' => 'Modificar producto',
                'description' => 'Actualiza el nombre, la categoria o el precio de referencia de un producto del catalogo.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del producto.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'category' => $this->str('Nueva categoria.'),
                    'default_price' => $this->num('Nuevo precio de referencia en ARS.'),
                    'is_necessary' => $this->bool('Si es necesario.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->updateProduct($a),
            ],
            [
                'name' => 'supermarket_product_delete',
                'title' => 'Eliminar producto',
                'description' => 'Borra un producto del catalogo. Los items de compras ya registradas quedan sin producto asociado pero conservan su precio.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del producto.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->deleteProduct($a),
            ],
            [
                'name' => 'supermarket_purchase_create',
                'title' => 'Registrar compra de supermercado',
                'description' => 'Registra una compra de supermercado con sus items. Cada item puede referenciar un producto del catalogo (supermarket_product_id) o traer un nombre libre (custom_name). El total se calcula como precio por cantidad y, si la compra se vincula a una cuenta, se descuenta de su saldo.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'date' => $this->date('Fecha de la compra. Hoy por defecto.'),
                    'store' => $this->str('Nombre del supermercado.'),
                    'items' => [
                        'type' => 'array',
                        'description' => 'Productos comprados.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'supermarket_product_id' => $this->int('Id del producto del catalogo.'),
                                'product' => $this->str('Nombre de un producto del catalogo (alternativa al id).'),
                                'custom_name' => $this->str('Nombre libre si el producto no esta en el catalogo.'),
                                'quantity' => $this->int('Cantidad. 1 por defecto.'),
                                'price' => $this->num('Precio unitario en ARS.'),
                                'is_necessary' => $this->bool('Si era necesario.'),
                            ],
                            'required' => ['price'],
                            'additionalProperties' => false,
                        ],
                    ],
                ]), ['items']),
                'handler' => fn (array $a) => $this->createPurchase($a),
            ],
            [
                'name' => 'supermarket_purchases_list',
                'title' => 'Listar compras de supermercado',
                'description' => 'Compras de supermercado de un mes con su total y, opcionalmente, el detalle de items.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'with_items' => $this->bool('true para incluir el detalle de cada compra.'),
                    'all_months' => $this->bool('true para traer todo el historial.'),
                    'limit' => $this->int('Maximo de resultados (default 50).'),
                ])),
                'handler' => fn (array $a) => $this->listPurchases($a),
            ],
            [
                'name' => 'supermarket_purchase_delete',
                'title' => 'Eliminar compra de supermercado',
                'description' => 'Borra una compra de supermercado con todos sus items.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la compra.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->deletePurchase($a),
            ],
        ];
    }

    private function listProducts(array $args): array
    {
        $query = SupermarketProduct::query();

        if (! empty($args['category'])) {
            $query->where('category', $args['category']);
        }

        if (! empty($args['search'])) {
            $query->where('name', 'like', '%'.$args['search'].'%');
        }

        $products = $query->orderBy('category')->orderBy('name')
            ->limit($this->limit($args, 200))
            ->get(['id', 'name', 'category', 'default_price', 'is_necessary']);

        return [
            'count' => $products->count(),
            'categories' => SupermarketProduct::distinct()->orderBy('category')->pluck('category'),
            'products' => $products,
        ];
    }

    private function createProduct(array $args): array
    {
        $price = isset($args['default_price']) ? $this->amount($args, 'default_price') : 0.0;

        $product = SupermarketProduct::create([
            'name' => $this->required($args, 'name'),
            'category' => $this->required($args, 'category'),
            'default_price' => $price,
            'default_price_usd' => round($price / $this->ctx->usdRate, 2),
            'is_necessary' => $this->boolArg($args, 'is_necessary', true),
        ]);

        return [
            'ok' => true,
            'product' => $product->fresh()->toArray(),
            'message' => "Producto \"{$product->name}\" agregado al catalogo.",
        ];
    }

    private function updateProduct(array $args): array
    {
        $product = SupermarketProduct::find((int) $this->required($args, 'id'));

        if (! $product) {
            throw new ToolError('No existe ese producto.');
        }

        $fields = $this->only($args, ['name', 'category']);

        if (array_key_exists('default_price', $args)) {
            $price = $this->amount($args, 'default_price');
            $fields['default_price'] = $price;
            $fields['default_price_usd'] = round($price / $this->ctx->usdRate, 2);
        }

        if (array_key_exists('is_necessary', $args) && $args['is_necessary'] !== null) {
            $fields['is_necessary'] = $this->boolArg($args, 'is_necessary');
        }

        $product->update($fields);

        return [
            'ok' => true,
            'product' => $product->fresh()->toArray(),
            'message' => "Producto \"{$product->name}\" actualizado.",
        ];
    }

    private function deleteProduct(array $args): array
    {
        $product = SupermarketProduct::find((int) $this->required($args, 'id'));

        if (! $product) {
            throw new ToolError('No existe ese producto.');
        }

        $name = $product->name;
        $product->delete();

        return ['ok' => true, 'message' => "Producto \"{$name}\" eliminado del catalogo."];
    }

    private function createPurchase(array $args): array
    {
        $items = $this->required($args, 'items');

        if (! is_array($items) || $items === []) {
            throw new ToolError('"items" debe ser una lista con al menos un producto.');
        }

        $accountId = $this->resolveAccountId($args);
        $userId = $this->ctx->resolveUserId($args);
        $date = $this->dateArg($args);

        $purchase = DB::transaction(function () use ($items, $accountId, $userId, $date, $args) {
            $purchase = SupermarketPurchase::create([
                'user_id' => $userId,
                'account_id' => $accountId,
                'date' => $date,
                'store' => $args['store'] ?? null,
                'total' => 0,
                'total_usd' => 0,
            ]);

            $total = 0.0;

            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    throw new ToolError('Cada item debe ser un objeto con al menos "price".');
                }

                $productId = $this->resolveProductId($item, $index);
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                $price = $this->amount($item, 'price');

                if (! $productId && empty($item['custom_name'])) {
                    throw new ToolError('Item '.($index + 1).': indica un producto del catalogo o un custom_name.');
                }

                SupermarketPurchaseItem::create([
                    'supermarket_purchase_id' => $purchase->id,
                    'supermarket_product_id' => $productId,
                    'custom_name' => $item['custom_name'] ?? null,
                    'quantity' => $quantity,
                    'price' => $price,
                    'price_usd' => round($price / $this->ctx->usdRate, 2),
                    'is_necessary' => $this->boolArg($item, 'is_necessary', true),
                ]);

                $total += $price * $quantity;
            }

            $purchase->update([
                'total' => round($total, 2),
                'total_usd' => round($total / $this->ctx->usdRate, 2),
            ]);

            $this->finance->adjustAccount($accountId, round($total, 2), 'ARS', '-');

            return $purchase;
        });

        $purchase = $purchase->fresh('items');

        return [
            'ok' => true,
            'purchase' => [
                'id' => $purchase->id,
                'date' => $purchase->date?->toDateString(),
                'store' => $purchase->store,
                'total' => (float) $purchase->total,
                'total_usd' => (float) $purchase->total_usd,
                'items_count' => $purchase->items->count(),
                'account_id' => $purchase->account_id,
            ],
            'account_balance' => $this->accountBalance($purchase->account_id),
            'message' => sprintf(
                'Compra en "%s" registrada: %d item(s) por %s ARS%s.',
                $purchase->store ?: 'supermercado',
                $purchase->items->count(),
                $this->money((float) $purchase->total),
                $purchase->account_id ? ' y descontada de la cuenta' : ''
            ),
        ];
    }

    private function accountBalance(?int $accountId): ?array
    {
        if (! $accountId) {
            return null;
        }

        $account = \App\Models\Account::find($accountId);

        return $account ? [
            'id' => $account->id,
            'name' => $account->name,
            'balance' => (float) $account->balance,
            'currency' => $account->currency,
        ] : null;
    }

    private function resolveProductId(array $item, int $index): ?int
    {
        if (! empty($item['supermarket_product_id'])) {
            $product = SupermarketProduct::find((int) $item['supermarket_product_id']);

            if (! $product) {
                throw new ToolError('Item '.($index + 1).": no existe el producto {$item['supermarket_product_id']}.");
            }

            return $product->id;
        }

        if (empty($item['product'])) {
            return null;
        }

        $name = (string) $item['product'];

        $product = SupermarketProduct::where('name', $name)->first()
            ?? SupermarketProduct::where('name', 'like', '%'.$name.'%')->first();

        if (! $product) {
            throw new ToolError(
                'Item '.($index + 1).": no encontre \"{$name}\" en el catalogo. Usa custom_name o crealo con supermarket_product_create."
            );
        }

        return $product->id;
    }

    private function listPurchases(array $args): array
    {
        $query = SupermarketPurchase::whereIn('user_id', $this->ctx->familyUserIds)
            ->with(['user', 'account']);

        if (! $this->boolArg($args, 'all_months', false)) {
            $query->whereMonth('date', $this->month($args))
                ->whereYear('date', $this->year($args));
        }

        $withItems = $this->boolArg($args, 'with_items', false);

        if ($withItems) {
            $query->with('items.product');
        }

        $purchases = $query->orderByDesc('date')->orderByDesc('id')
            ->limit($this->limit($args, 50))
            ->get()
            ->map(function (SupermarketPurchase $p) use ($withItems) {
                $row = [
                    'id' => $p->id,
                    'date' => $p->date?->toDateString(),
                    'store' => $p->store,
                    'total' => (float) $p->total,
                    'total_usd' => (float) $p->total_usd,
                    'account' => $p->account?->name,
                    'person' => $p->user?->name,
                ];

                if ($withItems) {
                    $row['items'] = $p->items->map(fn (SupermarketPurchaseItem $i) => [
                        'id' => $i->id,
                        'name' => $i->product?->name ?? $i->custom_name,
                        'quantity' => $i->quantity,
                        'price' => (float) $i->price,
                        'subtotal' => round((float) $i->price * $i->quantity, 2),
                        'necessary' => (bool) $i->is_necessary,
                    ]);
                }

                return $row;
            });

        return [
            'count' => $purchases->count(),
            'total_ars' => round($purchases->sum('total'), 2),
            'purchases' => $purchases,
        ];
    }

    private function deletePurchase(array $args): array
    {
        /** @var SupermarketPurchase $purchase */
        $purchase = $this->ctx->assertOwned(
            SupermarketPurchase::find((int) $this->required($args, 'id')),
            'compra de supermercado'
        );

        $total = (float) $purchase->total;
        $accountId = $purchase->account_id;

        $this->finance->adjustAccount($accountId, $total, 'ARS', '+');
        $purchase->delete();

        return [
            'ok' => true,
            'account_balance' => $this->accountBalance($accountId),
            'message' => 'Compra de '.$this->money($total).' ARS eliminada con todos sus items; el saldo volvio a la cuenta.',
        ];
    }
}
