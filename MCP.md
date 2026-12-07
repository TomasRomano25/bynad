# Bynad Finance — servidor MCP

Expone la app como herramientas MCP para manejarla por chat desde Claude Code
(o cualquier cliente MCP): cargar gastos e ingresos, mover plata entre cuentas,
administrar tarjetas, presupuestos y patrimonio, y pedir reportes.

- **Transporte**: stdio (JSON-RPC 2.0, una linea por mensaje) o HTTP (`POST /mcp`,
  para el connector remoto que usa la app del celular).
- **Arranque**: `php artisan mcp:serve`
- **Herramientas**: 73. Para verlas: `php artisan mcp:serve --list-tools`
- **No usa HTTP ni tokens**: habla directo con Eloquent, con la misma logica de
  saldos que la web.

## Como se conecta

### 1. Desde el proyecto (ya configurado)

El repo trae `.mcp.json`, asi que al abrir Claude Code dentro de
`/home/karen/projects/untitled2` el servidor se ofrece solo. La primera vez
Claude Code pide aprobar el server del proyecto: aceptar.

```bash
cd /home/karen/projects/untitled2
claude
/mcp            # deberia listar bynad-finance como connected
```

### 2. Desde cualquier carpeta (scope de usuario)

Para tenerlo disponible en todas las sesiones, sin importar el directorio:

```bash
claude mcp add --scope user bynad-finance -- \
  php -dxdebug.mode=off /home/karen/projects/untitled2/artisan mcp:serve
```

Funciona desde cualquier cwd porque `artisan` se pasa con ruta absoluta y
Laravel resuelve su base path desde ahi.

### 3. Contra la base de produccion (via SSH)

El servidor lee la base que diga el `.env` del proyecto donde corre. En local
eso es `finanzasfamiliares` en `127.0.0.1`, que esta vacia: los datos reales
viven en el deploy (`/var/www/bynad`). Para operar sobre produccion, lo mas
limpio es correr el server alla y hablarle por stdio sobre SSH:

```bash
claude mcp add --scope user bynad-prod -- \
  ssh usuario@bynad.finance "php /var/www/bynad/artisan mcp:serve"
```

Requisitos: acceso por clave SSH (sin prompt de password) y que el `.env` del
servidor tenga `MCP_USER_EMAIL`. La alternativa es un tunel
(`ssh -L 3307:127.0.0.1:3306 usuario@bynad.finance`) y un `.env` local
apuntando a `127.0.0.1:3307`, pero el tunel hay que mantenerlo levantado.

> Conviene no mezclar: si configuras los dos, usa nombres distintos
> (`bynad-finance` local y `bynad-prod`) para no cargar gastos en la base
> equivocada.

### 4. Desde el celular (connector remoto)

La app de Claude en el celular no puede arrancar un proceso en tu maquina, asi
que los dos modos anteriores no le sirven. Para eso esta el endpoint remoto:
Claude se conecta desde la nube de Anthropic a `https://bynadfinance.com/mcp`.

**Cada persona tiene su propio token**, y el token define como quien actua el
endpoint. Eso importa: con un token compartido, todo lo que cargue uno queda
registrado a nombre del otro.

En el servidor:

```bash
php artisan mcp:token list                                  # quien tiene acceso
php artisan mcp:token issue karen@ejemplo.com --label=celu  # emitir
php artisan mcp:token revoke 2                              # revocar
```

El token se muestra una sola vez: en la base queda solo un hash (sha256), asi
que una filtracion de la base no entrega tokens usables.

Despues, en **claude.ai desde una computadora** (en el celular la carga de
connectors es beta):

1. Customize > Connectors > + Add > Add custom connector.
2. URL: `https://bynadfinance.com/mcp`
3. Autenticacion: credencial fija, header `Authorization` con valor
   `Bearer <token>`.

Una vez conectado ahi, aparece en la app de iOS y Android la proxima vez que
inicies sesion. Cada integrante hace esto desde su propia cuenta de Claude con
su propio token.

Sin ningun token emitido el endpoint responde 503, o sea que nace apagado. Solo
acepta HTTPS fuera de local, y esta limitado a 120 pedidos por minuto por token.

> El token da acceso de lectura y escritura a las finanzas de la familia a
> quien lo tenga. Si sospechas que se filtro, revocalo y emiti uno nuevo.

### 5. Claude Desktop

En `claude_desktop_config.json`:

```json
{
  "mcpServers": {
    "bynad-finance": {
      "command": "php",
      "args": ["-dxdebug.mode=off", "/home/karen/projects/untitled2/artisan", "mcp:serve"]
    }
  }
}
```

## Como quien actua

No hay sesion web, asi que el server inicia sesion como un usuario concreto y
desde ahi todo queda filtrado por su familia, igual que en el navegador.

Se resuelve en este orden:

1. `php artisan mcp:serve --user=mail@ejemplo.com`
2. `MCP_USER_EMAIL` en `.env` (hoy: `tomasromanocontacto@gmail.com`)
3. El primer usuario aprobado de la base

Ojo: en la base hay dos usuarios con su propia familia
(`tomasromanocontacto@gmail.com` y `tomasromanocontaco@gmail.com`, este ultimo
con el mail mal escrito). Los datos no se comparten entre familias, asi que
`MCP_USER_EMAIL` tiene que ser el mismo mail con el que entras a la web.

## Convenciones

- **Moneda**: cada monto se guarda en la moneda de `currency` (`ARS` por
  defecto) y el equivalente en la otra se calcula con la cotizacion de la
  familia. Los totales de los reportes vienen en ARS.
- **Fechas**: `YYYY-MM-DD`. Si se omiten, es hoy.
- **Saldos**: un gasto o ingreso con `account_id` ajusta el saldo de esa cuenta
  al crearse, modificarse y borrarse. Si no tiene cuenta, no toca ningun saldo.
- **Nombres en lugar de ids**: donde hay `account_id`, `budget_id` o `user_id`
  tambien se acepta `account`, `budget` o `person` por nombre. Si el nombre es
  ambiguo, la herramienta falla y lista las opciones en lugar de adivinar.
- **Carga masiva**: `variable_expenses_create_bulk`, `incomes_create_bulk` y
  `credit_card_expenses_create_bulk` guardan todo en una transaccion: si un item
  esta mal, no se guarda ninguno.

## Herramientas

| Grupo | Herramientas |
|---|---|
| Panorama | `finance_context`, `finance_summary`, `finance_query`, `family_members`, `usd_rate_set` |
| Cuentas | `accounts_list`, `account_create`, `account_update`, `account_delete`, `account_movements`, `account_recalculate` |
| Retenciones | `retention_create`, `retention_release`, `retention_delete` |
| Transferencias | `transfer_create`, `transfers_list`, `transfer_update`, `transfer_delete` |
| Gastos variables | `variable_expenses_list`, `variable_expense_create`, `variable_expenses_create_bulk`, `variable_expense_update`, `variable_expense_delete` |
| Gastos fijos | `fixed_expenses_list`, `fixed_expense_create`, `fixed_expense_update`, `fixed_expense_delete`, `fixed_expense_set_payment` |
| Ingresos | `incomes_list`, `income_create`, `incomes_create_bulk`, `income_update`, `income_delete`, `income_jobs_list`, `income_job_create`, `income_job_delete` |
| Tarjetas | `credit_cards_list`, `credit_card_create`, `credit_card_update`, `credit_card_delete`, `credit_card_statement`, `credit_card_pay_statement`, `credit_card_unpay_statement` |
| Consumos de tarjeta | `credit_card_expenses_list`, `credit_card_expense_create`, `credit_card_expenses_create_bulk`, `credit_card_expense_update`, `credit_card_expense_delete` |
| Presupuestos | `budgets_list`, `budget_create`, `budget_update`, `budget_delete` |
| Patrimonio | `assets_list`, `asset_create`, `asset_update`, `asset_delete` |
| Supermercado | `supermarket_products_list`, `supermarket_product_create`, `supermarket_product_update`, `supermarket_product_delete`, `supermarket_purchase_create`, `supermarket_purchases_list`, `supermarket_purchase_delete` |
| Objetivos | `goals_list`, `goal_show`, `goal_create`, `goal_update`, `goal_delete` |
| Plan de ejecucion | `goal_milestones_set`, `goal_milestone_add`, `goal_milestone_update`, `goal_milestone_delete` |
| Reportes | `insights_report` |

`finance_query` corre un unico `SELECT` de solo lectura: rechaza cualquier
escritura y agrega `LIMIT` si no lo trae. Sirve para los reportes que las otras
herramientas no cubren.

### Menos confirmaciones para las de lectura

Claude Code pide permiso por cada llamada. Para que las consultas no molesten,
agregar a `.claude/settings.local.json`:

```json
"mcp__bynad-finance__finance_context",
"mcp__bynad-finance__finance_summary",
"mcp__bynad-finance__finance_query",
"mcp__bynad-finance__accounts_list",
"mcp__bynad-finance__account_movements",
"mcp__bynad-finance__variable_expenses_list",
"mcp__bynad-finance__fixed_expenses_list",
"mcp__bynad-finance__incomes_list",
"mcp__bynad-finance__credit_cards_list",
"mcp__bynad-finance__credit_card_statement",
"mcp__bynad-finance__budgets_list",
"mcp__bynad-finance__assets_list"
```

Las de escritura conviene dejarlas pidiendo confirmacion.

## Objetivos y reportes

Un objetivo no guarda su avance: lo **calcula** cruzando lo que ya se carga en
la app. La metrica define de donde sale:

| Metrica | Mide |
|---|---|
| `saldo_cuentas` | la suma de los saldos de las cuentas vinculadas |
| `ahorro_neto` | ingresos menos gastos desde que arranco |
| `gasto_innecesario` | lo gastado en variables marcados innecesarios |
| `gasto_categoria` | lo gastado en una categoria |
| `ingresos` | los ingresos del periodo |
| `patrimonio` | activos mas saldos de cuentas |
| `manual` | lo que se cargue a mano |

`direction=acumular` es llegar a un monto; `limitar` es no pasarse de el.
`period=mensual` mide el mes en curso; `total` mide desde `start_date`.

Con una `target_date` el sistema calcula cuanto hace falta por mes y si el
ritmo alcanza, asi un objetivo deja de ser un deseo y pasa a ser un plan. Cada
objetivo tiene ademas una lista de pasos (`goal_milestones_set` para dictar el
plan entero de una vez, `goal_milestone_update` para ir tachandolos).

`insights_report` devuelve el diagnostico: tasa de ahorro, meses en rojo, peso
del gasto innecesario, categorias en alza, concentracion, gastos que se repiten
todos los meses (suscripciones olvidadas), presupuestos excedidos, cuantos
meses cubre el colchon, exposicion a dolares, gastos atipicos, retenciones
viejas y objetivos fuera de curso. Cada hallazgo trae los numeros con los que
se concluyo, asi se puede discutir contra la base. El mes en curso queda afuera
porque esta incompleto.

## Saldos

Cada cuenta guarda su **saldo inicial** (`opening_balance`) aparte del saldo
actual, y vale siempre:

```
saldo = saldo inicial + movimientos
```

Los movimientos son ingresos, gastos variables, gastos fijos pagados, compras
de supermercado, pagos de resumen de tarjeta y transferencias, cada uno
convertido a la moneda de la cuenta. `account_recalculate` reconstruye el saldo
con esa formula, asi que sirve para arreglar una cuenta que quedo desfasada sin
perder el saldo con el que arranco. Si ajustas el saldo a mano con
`account_update`, el saldo inicial se reancla para que el ajuste sobreviva a un
recalculo posterior.

Las cuotas de tarjeta pesan en cada mes en el que vencen: una compra en 6 cuotas
aparece en seis resumenes, no solo en el mes de la compra, y deja de ocupar
limite cuando se termina de pagar.

## Arquitectura

```
app/Mcp/
  McpServer.php      transporte stdio + ruteo JSON-RPC
  ToolRegistry.php   junta las herramientas y arma el tools/list
  Context.php        como quien actua: usuario, familia, cotizacion
  ToolError.php      errores que el que llama puede corregir
  Tools/
    Tools.php        base: atajos de schema y validacion de argumentos
    OverviewTools.php AccountTools.php TransferTools.php
    VariableExpenseTools.php FixedExpenseTools.php IncomeTools.php
    CreditCardTools.php BudgetTools.php AssetTools.php SupermarketTools.php
app/Services/
  FinanceService.php aritmetica de saldos, transferencias y pagos de resumen
app/Console/Commands/McpServe.php
config/mcp.php
```

`FinanceService` es la unica fuente de la aritmetica de plata: conversion de
monedas, ajustes de saldo, transferencias, cuotas de tarjeta y lo gastado de
cada presupuesto. La usan tanto el MCP como los controllers de Inertia, asi que
las dos vias no pueden dar numeros distintos.

Los numeros estan cubiertos por `tests/Feature/MoneyMathTest.php`:

```bash
php artisan test --filter=MoneyMathTest
```

## Problemas comunes

- **`/mcp` lo muestra como failed**: correr el comando a mano para ver el error
  real, `php artisan mcp:serve --list-tools`. Casi siempre es la base
  (credenciales de `.env`) o que no hay usuarios.
- **Se cuelga sin responder**: algo escribio en STDOUT y rompio el stream. Todo
  log va a STDERR; un `dd()` o `echo` suelto en el codigo de la app lo rompe.
- **Carga datos que no se ven en la web**: el `MCP_USER_EMAIL` apunta a una
  familia distinta de la que usas en el navegador, o estas apuntando a la base
  local en vez de la de produccion.
