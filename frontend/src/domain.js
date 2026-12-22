// Vocabulario del negocio compartido por todas las vistas.

export const STATUS = {
  pendiente: { label: 'Pendiente de pago', tone: 'muted' },
  pagado: { label: 'Pagado', tone: 'blue' },
  confirmado: { label: 'Aceptado', tone: 'violet' },
  en_preparacion: { label: 'En preparación', tone: 'amber' },
  listo: { label: 'Listo para retirar', tone: 'green' },
  en_camino: { label: 'En camino', tone: 'teal' },
  entregado: { label: 'Entregado', tone: 'ink' },
  cancelado: { label: 'Cancelado', tone: 'red' },
};

// Botón que lleva el pedido a cada estado. "pagado" abre el formulario de pago.
export const ACTION = {
  pagado: 'Pagar',
  confirmado: 'Aceptar pedido',
  en_preparacion: 'Empezar a preparar',
  listo: 'Marcar como listo',
  en_camino: 'Salir a entregar',
  entregado: 'Confirmar entrega',
  cancelado: 'Cancelar pedido',
};

// Mensaje del aviso tras cada acción (mismo verbo que el botón)
export const DONE = {
  pagado: 'Pago aprobado',
  confirmado: 'Pedido aceptado',
  en_preparacion: 'Pedido en preparación',
  listo: 'Pedido marcado como listo',
  en_camino: 'Pedido en camino',
  entregado: 'Entrega confirmada',
  cancelado: 'Pedido cancelado',
};

export const ROLE = {
  admin: 'Administración',
  cocina: 'Cocina',
  repartidor: 'Reparto',
  cliente: 'Cliente',
};

const money = new Intl.NumberFormat('es-EC', { style: 'currency', currency: 'USD' });
export const formatMoney = (value) => money.format(Number(value ?? 0));

const time = new Intl.DateTimeFormat('es-EC', { hour: '2-digit', minute: '2-digit' });
const dateTime = new Intl.DateTimeFormat('es-EC', {
  day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
});

export const formatTime = (iso) => (iso ? time.format(new Date(iso)) : '');
export const formatDateTime = (iso) => (iso ? dateTime.format(new Date(iso)) : '');

/** "hace 7 min" — cuánto lleva esperando un pedido */
export function elapsed(iso, now = Date.now()) {
  if (!iso) return '';
  const minutes = Math.max(0, Math.round((now - new Date(iso).getTime()) / 60000));
  if (minutes < 1) return 'recién';
  if (minutes < 60) return `hace ${minutes} min`;
  const hours = Math.floor(minutes / 60);
  return `hace ${hours} h ${minutes % 60} min`;
}

/** Primer mensaje de validación de Laravel, o el mensaje general */
export function errorText(error) {
  if (error?.errors) {
    const first = Object.values(error.errors)[0];
    if (Array.isArray(first) && first[0]) return first[0];
  }
  return error?.message ?? 'Algo salió mal.';
}
