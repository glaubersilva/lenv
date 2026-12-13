// lenv php-react example: the React app of the example screen (resources/views/screens/example.blade.php).
// It starts from the data the page printed, then reads the API on the same domain. The browser
// sends the session cookie; for POST, PUT and DELETE, send the X-XSRF-TOKEN header too (axios
// does it by itself from the XSRF-TOKEN cookie).
import { StrictMode, useEffect, useState } from 'react';
import { createRoot } from 'react-dom/client';

function ExampleScreen({ appName, apiUrl }) {
    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        fetch(apiUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                return response.json();
            })
            .then(setData)
            .catch((e) => setError(e.message));
    }, [apiUrl]);

    return (
        <main>
            <h1 className="text-2xl font-semibold">{appName}: example screen</h1>
            <p className="mt-2">A PHP page with a React app mounted, reading {apiUrl}.</p>
            {error && <p className="mt-4 text-red-700">The API failed: {error}</p>}
            {!data && !error && <p className="mt-4">Loading…</p>}
            {data && (
                <dl className="mt-4">
                    <dt className="font-medium">Message</dt>
                    <dd data-testid="message">{data.message}</dd>
                    <dt className="mt-2 font-medium">Signed in as</dt>
                    <dd>{data.user ? data.user.name : 'nobody (the app has no login yet)'}</dd>
                </dl>
            )}
        </main>
    );
}

const root = document.getElementById('lenv-example');
createRoot(root).render(
    <StrictMode>
        <ExampleScreen {...JSON.parse(root.dataset.initial)} />
    </StrictMode>,
);
