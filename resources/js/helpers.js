export const formatMoney = (amount, currency = 'ARS') => {
    if (amount === null || amount === undefined) return '$0';
    const num = parseFloat(amount);
    if (currency === 'USD') {
        return 'US$ ' + num.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    return '$ ' + num.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
};

export const formatDate = (date) => {
    if (!date) return '';
    // Parse plain YYYY-MM-DD (o con hora) como fecha LOCAL para evitar el corrimiento
    // de zona horaria (new Date('2026-07-01') se interpreta como UTC y en AR se va al dia anterior).
    if (typeof date === 'string') {
        const m = date.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (m) {
            return new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit', year: 'numeric' });
        }
    }
    return new Date(date).toLocaleDateString('es-AR', { day: '2-digit', month: '2-digit', year: 'numeric' });
};

export const months = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
];

export const accountTypes = {
    banco: 'Banco',
    billetera_virtual: 'Billetera Virtual',
    efectivo: 'Efectivo',
    otro: 'Otro',
};

export const assetTypes = {
    inmueble: 'Inmueble',
    vehiculo: 'Vehiculo',
    inversion: 'Inversion',
    crypto: 'Crypto',
    ahorro: 'Ahorro',
    otro: 'Otro',
};

export const cardBrands = {
    visa: 'Visa',
    mastercard: 'Mastercard',
    amex: 'American Express',
    naranja: 'Naranja',
    cabal: 'Cabal',
    otro: 'Otro',
};

export const fixedExpenseCategories = [
    'Alquiler / Hipoteca',
    'Expensas',
    'Electricidad',
    'Gas',
    'Agua',
    'Internet',
    'Telefonía / Celular',
    'Streaming / Suscripciones',
    'Seguro de vida',
    'Seguro del auto',
    'Seguro de hogar',
    'Salud / Medicina prepaga',
    'Educación / Colegio',
    'Gimnasio / Deporte',
    'Transporte / Nafta',
    'Crédito / Préstamo',
    'Tarjeta de crédito',
    'Otro',
];

export const variableExpenseCategories = [
    'Supermercado',
    'Restaurantes / Salidas',
    'Cafetería',
    'Ropa / Calzado',
    'Electrónica / Tecnología',
    'Salud / Farmacia',
    'Transporte / Taxi / Uber',
    'Nafta / Estacionamiento',
    'Entretenimiento',
    'Viajes / Vacaciones',
    'Mascotas',
    'Belleza / Cuidado personal',
    'Hogar / Decoración',
    'Regalos',
    'Educación',
    'Deporte',
    'Otro',
];

export const goalTypes = {
    ahorro: 'Ahorro',
    compra: 'Compra',
    mudanza: 'Mudanza',
    deuda: 'Deuda',
    ingreso: 'Ingreso',
    habito: 'Hábito',
    otro: 'Otro',
};

// Que mide cada objetivo. El texto es el que se muestra al elegir la métrica,
// así queda claro de dónde sale el avance sin tener que leer documentación.
export const goalMetrics = {
    saldo_cuentas: 'Saldo de las cuentas que elija',
    ahorro_neto: 'Ingresos menos gastos desde que arrancó',
    gasto_innecesario: 'Lo gastado en cosas innecesarias',
    gasto_categoria: 'Lo gastado en una categoría',
    ingresos: 'Ingresos del período',
    patrimonio: 'Patrimonio total (activos + cuentas)',
    manual: 'Lo que cargue a mano',
};

export const goalStatuses = {
    activo: 'Activo',
    pausado: 'Pausado',
    cumplido: 'Cumplido',
    abandonado: 'Abandonado',
};

export const milestoneStatuses = {
    pendiente: 'Pendiente',
    en_curso: 'En curso',
    cumplido: 'Cumplido',
    descartado: 'Descartado',
};

export const severityStyles = {
    alerta:   { label: 'Alerta',   chip: 'bg-rose-100 text-rose-700',      bar: 'bg-rose-500',    ring: 'border-rose-200' },
    atencion: { label: 'Atención', chip: 'bg-amber-100 text-amber-700',    bar: 'bg-amber-500',   ring: 'border-amber-200' },
    info:     { label: 'Dato',     chip: 'bg-blue-100 text-blue-700',      bar: 'bg-blue-500',    ring: 'border-blue-200' },
    ok:       { label: 'Bien',     chip: 'bg-emerald-100 text-emerald-700', bar: 'bg-emerald-500', ring: 'border-emerald-200' },
};
