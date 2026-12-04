<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Asset;

class AssetTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'assets_list',
                'title' => 'Listar patrimonio',
                'description' => 'Activos del patrimonio familiar (inmuebles, vehiculos, inversiones, crypto, ahorros) valuados en ARS y USD, con el total.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                    'type' => $this->str('Filtrar por tipo.', ['inmueble', 'vehiculo', 'inversion', 'crypto', 'ahorro', 'otro']),
                ]),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'asset_create',
                'title' => 'Agregar activo',
                'description' => 'Agrega un activo al patrimonio. Se carga el valor en una moneda y el equivalente en la otra se calcula con la cotizacion de la familia; la moneda de carga queda como la canonica.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'name' => $this->str('Nombre del activo (ej: Departamento Tandil, BTC).'),
                    'type' => $this->str('Tipo de activo.', ['inmueble', 'vehiculo', 'inversion', 'crypto', 'ahorro', 'otro']),
                    'value' => $this->num('Valor del activo, en la moneda de "currency".'),
                    'currency' => $this->currencyProp(),
                    'description' => $this->str('Detalle.'),
                ]), ['name', 'type', 'value']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'asset_update',
                'title' => 'Modificar activo',
                'description' => 'Actualiza un activo, por ejemplo para revaluarlo. Si mandas "value", se recalcula el equivalente en la otra moneda.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del activo.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'type' => $this->str('Nuevo tipo.', ['inmueble', 'vehiculo', 'inversion', 'crypto', 'ahorro', 'otro']),
                    'value' => $this->num('Nuevo valor.'),
                    'currency' => $this->currencyProp(),
                    'description' => $this->str('Detalle.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'asset_delete',
                'title' => 'Eliminar activo',
                'description' => 'Quita un activo del patrimonio.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del activo.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $query = Asset::whereIn('user_id', $this->ctx->familyUserIds)->with('user');

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        if (! empty($args['type'])) {
            $query->where('type', $args['type']);
        }

        $assets = $query->orderBy('type')->orderBy('name')->get()
            ->map(fn (Asset $a) => [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                'value_ars' => (float) $a->value_ars,
                'value_usd' => (float) $a->value_usd,
                'entered_in' => $a->currency_input,
                'description' => $a->description,
                'owner' => $a->user?->name,
                'owner_id' => $a->user_id,
            ]);

        return [
            'count' => $assets->count(),
            'totals' => [
                'ars' => round($assets->sum('value_ars'), 2),
                'usd' => round($assets->sum('value_usd'), 2),
            ],
            'by_type' => $assets->groupBy('type')->map(fn ($g) => round($g->sum('value_ars'), 2)),
            'assets' => $assets,
        ];
    }

    private function create(array $args): array
    {
        $currency = $this->currency($args);
        $value = $this->amount($args, 'value');

        $asset = Asset::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'name' => $this->required($args, 'name'),
            'type' => $this->required($args, 'type'),
            'currency_input' => $currency,
            'value_ars' => $currency === 'ARS' ? $value : round($value * $this->ctx->usdRate, 2),
            'value_usd' => $currency === 'USD' ? $value : round($value / $this->ctx->usdRate, 2),
            'description' => $args['description'] ?? null,
        ]);

        return [
            'ok' => true,
            'asset' => $asset->fresh()->toArray(),
            'message' => sprintf(
                'Activo "%s" agregado por %s %s (equivalente %s %s).',
                $asset->name,
                $this->money($value),
                $currency,
                $this->money($currency === 'ARS' ? (float) $asset->value_usd : (float) $asset->value_ars),
                $currency === 'ARS' ? 'USD' : 'ARS'
            ),
        ];
    }

    private function update(array $args): array
    {
        /** @var Asset $asset */
        $asset = $this->ctx->assertOwned(
            Asset::find((int) $this->required($args, 'id')),
            'activo'
        );

        $fields = $this->only($args, ['name', 'type', 'description']);

        if (array_key_exists('value', $args)) {
            $currency = array_key_exists('currency', $args)
                ? $this->currency($args)
                : ($asset->currency_input ?: 'ARS');

            $value = $this->amount($args, 'value');

            $fields['currency_input'] = $currency;
            $fields['value_ars'] = $currency === 'ARS' ? $value : round($value * $this->ctx->usdRate, 2);
            $fields['value_usd'] = $currency === 'USD' ? $value : round($value / $this->ctx->usdRate, 2);
        } elseif (array_key_exists('currency', $args)) {
            throw new ToolError('Para cambiar la moneda hay que mandar tambien el valor ("value").');
        }

        $asset->update($fields);

        return [
            'ok' => true,
            'asset' => $asset->fresh()->toArray(),
            'message' => "Activo \"{$asset->name}\" actualizado.",
        ];
    }

    private function delete(array $args): array
    {
        /** @var Asset $asset */
        $asset = $this->ctx->assertOwned(
            Asset::find((int) $this->required($args, 'id')),
            'activo'
        );

        $name = $asset->name;
        $asset->delete();

        return ['ok' => true, 'message' => "Activo \"{$name}\" eliminado del patrimonio."];
    }
}
