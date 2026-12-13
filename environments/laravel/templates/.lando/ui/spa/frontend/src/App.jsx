// Lenv spa example: three screens with React Router. Home reads a public endpoint, Login gets a
// token, Account reads the signed-in user.
import { useEffect, useState } from 'react';
import { Link, Navigate, Route, Routes, useNavigate } from 'react-router-dom';
import { api, API_URL } from './api.js';
import { useUser } from './UserContext.jsx';

function Home() {
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        api('/example').then(setData).catch((e) => setError(e.message));
    }, []);

    return (
        <section>
            <h1>Home</h1>
            <p>This React app talks to the Laravel API at {API_URL}.</p>
            {error && <p>The API failed: {error}</p>}
            {data && <p data-testid="message">{data.message}</p>}
        </section>
    );
}

function Login() {
    const { login, user } = useUser();
    const navigate = useNavigate();
    const [email, setEmail] = useState('test@example.com');
    const [password, setPassword] = useState('password');
    const [error, setError] = useState(null);

    if (user) {
        return <Navigate to="/account" />;
    }

    async function submit(event) {
        event.preventDefault();
        setError(null);
        try {
            await login(email, password);
            navigate('/account');
        } catch (e) {
            setError(e.message);
        }
    }

    return (
        <form onSubmit={submit}>
            <h1>Log in</h1>
            <label>
                Email <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
            </label>
            <label>
                Password <input type="password" value={password} onChange={(e) => setPassword(e.target.value)} />
            </label>
            <button type="submit">Log in</button>
            {error && <p>{error}</p>}
        </form>
    );
}

function Account() {
    const { token, user, logout } = useUser();

    if (!token) {
        return <Navigate to="/login" />;
    }

    return (
        <section>
            <h1>Account</h1>
            {user ? <p>Signed in as {user.name} ({user.email}).</p> : <p>Loading…</p>}
            <button type="button" onClick={logout}>
                Log out
            </button>
        </section>
    );
}

export default function App() {
    const { user } = useUser();

    return (
        <>
            <nav>
                <Link to="/">Home</Link> · {user ? <Link to="/account">Account</Link> : <Link to="/login">Log in</Link>}
            </nav>
            <main>
                <Routes>
                    <Route path="/" element={<Home />} />
                    <Route path="/login" element={<Login />} />
                    <Route path="/account" element={<Account />} />
                </Routes>
            </main>
        </>
    );
}
