<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Precio del plan premium
    |--------------------------------------------------------------------------
    |
    | Sin precio definido la pagina de precios muestra el plan como "en
    | preparacion" en vez de inventar un numero. Cuando lo decidas, poné
    | PREMIUM_PRICE_ARS en el .env y la pagina lo toma sola.
    |
    */

    'premium_price_ars' => env('PREMIUM_PRICE_ARS') ? (int) env('PREMIUM_PRICE_ARS') : null,

    /*
    |--------------------------------------------------------------------------
    | Limites por plan
    |--------------------------------------------------------------------------
    |
    | null significa sin limite. Un limite nunca esconde lo que ya se cargo:
    | solo frena cosas nuevas, asi que bajar de plan no hace desaparecer datos.
    |
    */

    'limits' => [
        'free' => [
            'members' => 1,
            'accounts' => 3,
            'credit_cards' => 1,
            'goals' => 2,
            'budgets' => 2,
            'report_months' => 3,
            'remote_mcp' => false,
        ],
        'premium' => [
            'members' => 6,
            'accounts' => null,
            'credit_cards' => null,
            'goals' => null,
            'budgets' => null,
            'report_months' => 24,
            'remote_mcp' => true,
        ],
    ],

    /*
    | Como se llama cada cosa cuando hay que avisar que se lleno el limite.
    */
    'labels' => [
        'members' => ['una persona', 'personas en la familia'],
        'accounts' => ['una cuenta', 'cuentas'],
        'credit_cards' => ['una tarjeta', 'tarjetas'],
        'goals' => ['un objetivo', 'objetivos'],
        'budgets' => ['un presupuesto', 'presupuestos'],
    ],

];
