import { useEffect, useState } from 'react';
import { getSession, logout, onSessionChange, readiness } from './api.js';
import { ROLE } from './domain.js';
import { ToastProvider } from './components/ui.jsx';
import Login from './views/Login.jsx';
import ClientMenu from './views/ClientMenu.jsx';
import MyOrders from './views/MyOrders.jsx';
import Notifications from './views/Notifications.jsx';
import KitchenBoard from './views/KitchenBoard.jsx';
import CourierBoard from './views/CourierBoard.jsx';
import AdminDashboard from './views/AdminDashboard.jsx';
import AdminOrders from './views/AdminOrders.jsx';
import AdminCatalog from './views/AdminCatalog.jsx';
import AdminBusiness from './views/AdminBusiness.jsx';

// Secciones de cada rol (la primera es la de inicio)
const SECTIONS = {
  cliente: [
    { id: 'menu', label: 'Menú', view: ClientMenu },
    { id: 'orders', label: 'Mis pedidos', view: MyOrders },
    { id: 'notifications', label: 'Avisos', view: Notifications },
  ],
  cocina: [{ id: 'kitchen', label: 'Comandas', view: KitchenBoard }],
  repartidor: [{ id: 'delivery', label: 'Entregas', view: CourierBoard }],
  admin: [
    { id: 'dashboard', label: 'Resumen', view: AdminDashboard },
    { id: 'orders', label: 'Pedidos', view: AdminOrders },
    { id: 'kitchen', label: 'Cocina', view: KitchenBoard },
    { id: 'catalog', label: 'Catálogo', view: AdminCatalog },
    { id: 'business', label: 'Negocio', view: AdminBusiness },
  ],
};

export default function App() {
  const [session, setSession] = useState(getSession());
  useEffect(() => onSessionChange(setSession), []);

  return (
    <ToastProvider>
      {session?.token ? <Workspace session={session} /> : <Login />}
    </ToastProvider>
  );
}

function Workspace({ session }) {
  const role = session.user?.role ?? 'cliente';
  const sections = SECTIONS[role] ?? SECTIONS.cliente;
  const [current, setCurrent] = useState(sections[0].id);
  const section = sections.find((s) => s.id === current) ?? sections[0];
  const View = section.view;

  return (
    <div className="app">
      <header className="topbar">
        <div className="topbar__brand">
          <span className="topbar__logo" aria-hidden="true" />
          <div>
            <strong>{session.tenant?.name ?? session.tenantSlug}</strong>
            <span className="topbar__sub">{ROLE[role]} · {session.user?.name}</span>
          </div>
        </div>

        <nav className="tabs" aria-label="Secciones">
          {sections.map((s) => (
            <button
              key={s.id}
              type="button"
              className={`tabs__item${s.id === section.id ? ' is-active' : ''}`}
              aria-current={s.id === section.id ? 'page' : undefined}
              onClick={() => setCurrent(s.id)}
            >
              {s.label}
            </button>
          ))}
        </nav>

        <div className="topbar__end">
          <SystemStatus />
          <button type="button" className="btn btn--ghost-light" onClick={logout}>Salir</button>
        </div>
      </header>

      <main className="page">
        <View role={role} session={session} goTo={setCurrent} />
      </main>
    </div>
  );
}

/** Punto de estado: consulta /api/v1/health/ready (PostgreSQL, caché y cola) */
function SystemStatus() {
  const [state, setState] = useState({ ok: null, detail: 'Comprobando servicios…' });

  useEffect(() => {
    let alive = true;
    const check = async () => {
      const { ok, data } = await readiness();
      if (!alive) return;
      const db = data?.checks?.database;
      setState({
        ok,
        detail: ok
          ? `Servicios operativos · ${db?.engine ?? 'PostgreSQL'} ${db?.ms ?? ''} ms · cola ${data?.checks?.queue?.pending_jobs ?? 0}`
          : 'Algún servicio no responde',
      });
    };
    check();
    const timer = setInterval(check, 30_000);
    return () => {
      alive = false;
      clearInterval(timer);
    };
  }, []);

  return (
    <span
      className={`status-dot ${state.ok === null ? '' : state.ok ? 'is-ok' : 'is-down'}`}
      title={state.detail}
      aria-label={state.detail}
      role="img"
    />
  );
}
