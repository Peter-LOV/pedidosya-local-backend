// Cliente de la API REST de PedidosYa Local.
// Mismo origen que el frontend (Nginx hace de proxy), así que no hay CORS.

const BASE = '/api/v1';
const STORAGE_KEY = 'pedidosya.session';

export class ApiError extends Error {
  constructor(status, message, errors = null) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

let session = loadSession();
const listeners = new Set();

function loadSession() {
  try {
    return JSON.parse(sessionStorage.getItem(STORAGE_KEY)) ?? null;
  } catch {
    return null;
  }
}

function saveSession(next) {
  session = next;
  try {
    if (next) sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    else sessionStorage.removeItem(STORAGE_KEY);
  } catch {
    /* almacenamiento no disponible: la sesión vive en memoria */
  }
  listeners.forEach((fn) => fn(next));
}

export const getSession = () => session;
export const onSessionChange = (fn) => {
  listeners.add(fn);
  return () => listeners.delete(fn);
};

async function parse(response) {
  const type = response.headers.get('content-type') ?? '';
  if (response.status === 204) return null;
  if (type.includes('application/json')) return response.json();
  return response.text();
}

function messageFrom(status, body) {
  if (body && typeof body === 'object' && body.message) return body.message;
  if (status === 0) return 'No hay conexión con el servidor.';
  if (status >= 500) return 'El servidor tuvo un problema. Intenta de nuevo en unos segundos.';
  return `La solicitud falló (${status}).`;
}

let refreshing = null;

async function refreshToken() {
  if (!session?.token) return false;
  refreshing ??= fetch(`${BASE}/auth/refresh`, {
    method: 'POST',
    headers: { Accept: 'application/json', Authorization: `Bearer ${session.token}` },
  })
    .then(async (r) => {
      if (!r.ok) return false;
      const body = await r.json();
      saveSession({ ...session, token: body.access_token });
      return true;
    })
    .catch(() => false)
    .finally(() => {
      refreshing = null;
    });
  return refreshing;
}

/**
 * request('GET', '/orders') · request('POST', '/orders', {...})
 * opts.tenant: envía X-Tenant (login y registro, antes de tener token)
 * opts.raw: devuelve la Response sin parsear (descarga de facturas)
 */
export async function request(method, path, body, opts = {}, retried = false) {
  const headers = { Accept: 'application/json' };
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  if (session?.token) headers.Authorization = `Bearer ${session.token}`;
  if (opts.tenant) headers['X-Tenant'] = opts.tenant;

  let response;
  try {
    response = await fetch(`${BASE}${path}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch {
    throw new ApiError(0, messageFrom(0));
  }

  // Token vencido: se renueva una vez y se repite la petición
  if (response.status === 401 && session?.token && !retried && !path.startsWith('/auth/')) {
    if (await refreshToken()) return request(method, path, body, opts, true);
    saveSession(null);
    throw new ApiError(401, 'Tu sesión terminó. Vuelve a ingresar.');
  }

  if (opts.raw && response.ok) return response;

  const data = await parse(response);
  if (!response.ok) {
    throw new ApiError(response.status, messageFrom(response.status, data), data?.errors ?? null);
  }
  return data;
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, body ?? {}),
  put: (path, body) => request('PUT', path, body ?? {}),
  patch: (path, body) => request('PATCH', path, body ?? {}),
  del: (path) => request('DELETE', path),
};

export async function login(tenant, email, password) {
  const data = await request('POST', '/auth/login', { email, password }, { tenant });
  saveSession({ token: data.access_token, user: data.user, tenantSlug: tenant });
  try {
    const me = await api.get('/auth/me');
    saveSession({ ...session, user: me.user, tenant: me.tenant });
  } catch {
    /* /auth/me es informativo */
  }
  return session;
}

export async function logout() {
  try {
    if (session?.token) await request('POST', '/auth/logout', {});
  } catch {
    /* aunque falle, la sesión local se cierra */
  }
  saveSession(null);
}

/** Descarga la factura con el token y la abre en una pestaña nueva. */
export async function openInvoice(orderId) {
  const response = await request('GET', `/orders/${orderId}/invoice`, undefined, { raw: true });
  if (response.status === 202) {
    throw new ApiError(202, 'La factura se está generando. Prueba de nuevo en unos segundos.');
  }
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  window.open(url, '_blank', 'noopener');
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export async function readiness() {
  try {
    const r = await fetch(`${BASE}/health/ready`, { headers: { Accept: 'application/json' } });
    return { ok: r.ok, data: await r.json() };
  } catch {
    return { ok: false, data: null };
  }
}
