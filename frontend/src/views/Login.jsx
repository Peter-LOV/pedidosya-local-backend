import { useState } from 'react';
import { login } from '../api.js';
import { errorText } from '../domain.js';

// Cuentas que crea el seeder (contraseña "password") para probar cada rol
const DEMO = [
  { role: 'Cliente', email: 'cliente@pizzaroma.test', hint: 'Pide del menú y paga' },
  { role: 'Cocina', email: 'cocina@pizzaroma.test', hint: 'Acepta y prepara comandas' },
  { role: 'Reparto', email: 'repartidor@pizzaroma.test', hint: 'Retira y entrega' },
  { role: 'Administración', email: 'admin@pizzaroma.test', hint: 'Métricas y catálogo' },
];

export default function Login() {
  const [tenant, setTenant] = useState('pizza-roma');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(null);

  async function submit(e, preset) {
    e?.preventDefault();
    const creds = preset ?? { tenant, email, password };
    setBusy(true);
    setError(null);
    try {
      await login(creds.tenant, creds.email, creds.password);
    } catch (err) {
      setError(errorText(err));
      setBusy(false);
    }
  }

  return (
    <main className="login">
      <section className="login__brand">
        <div className="login__mark" aria-hidden="true" />
        <h1>PedidosYa Local</h1>
        <p>
          Pedidos en línea para restaurantes del barrio: el cliente pide y paga, la cocina
          prepara, el repartidor entrega y cada negocio ve solo lo suyo.
        </p>
      </section>

      <section className="login__panel">
        <form onSubmit={submit} className="login__form" aria-labelledby="login-title">
          <h2 id="login-title">Ingresar</h2>

          <label className="field">
            <span>Negocio</span>
            <input value={tenant} onChange={(e) => setTenant(e.target.value)} required autoComplete="organization"
              placeholder="pizza-roma" />
          </label>
          <label className="field">
            <span>Correo</span>
            <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoComplete="username" />
          </label>
          <label className="field">
            <span>Contraseña</span>
            <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} required
              autoComplete="current-password" />
          </label>

          {error && <p className="field-error" role="alert">{error}</p>}

          <button type="submit" className="btn btn--primary btn--block" disabled={busy}>
            {busy ? 'Ingresando…' : 'Ingresar'}
          </button>
        </form>

        <div className="demo">
          <h3>Probar con una cuenta de demostración</h3>
          <p className="muted">Negocio <strong>pizza-roma</strong>, contraseña <strong>password</strong>.</p>
          <div className="demo__grid">
            {DEMO.map((d) => (
              <button
                key={d.email}
                type="button"
                className="demo__account"
                disabled={busy}
                onClick={(e) => submit(e, { tenant: 'pizza-roma', email: d.email, password: 'password' })}
              >
                <span className="demo__role">{d.role}</span>
                <span className="demo__hint">{d.hint}</span>
              </button>
            ))}
          </div>
        </div>
      </section>
    </main>
  );
}
