// The Laravel API (VITE_API_URL in .env). Every call is JSON; the signed-in calls carry the
// Sanctum token as a Bearer header.
export const API_URL = import.meta.env.VITE_API_URL;

export async function api(path, { token, method = 'GET', body } = {}) {
    const response = await fetch(API_URL + path, {
        method,
        headers: {
            Accept: 'application/json',
            ...(body ? { 'Content-Type': 'application/json' } : {}),
            ...(token ? { Authorization: `Bearer ${token}` } : {}),
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (response.status === 204) {
        return null;
    }

    const json = await response.json();
    if (!response.ok) {
        throw new Error(json.message ?? `HTTP ${response.status}`);
    }

    return json;
}
