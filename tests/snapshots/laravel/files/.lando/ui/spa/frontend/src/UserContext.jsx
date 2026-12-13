// The signed-in user. The token lives in localStorage, so a reload keeps the session.
import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api } from './api.js';

const UserContext = createContext(null);

export function UserProvider({ children }) {
    const [token, setToken] = useState(() => window.localStorage.getItem('token'));
    const [user, setUser] = useState(null);

    useEffect(() => {
        if (!token) {
            setUser(null);
            return;
        }
        api('/user', { token })
            .then(setUser)
            .catch(() => {
                window.localStorage.removeItem('token');
                setToken(null);
            });
    }, [token]);

    const login = useCallback(async (email, password) => {
        const json = await api('/login', { method: 'POST', body: { email, password } });
        window.localStorage.setItem('token', json.token);
        setToken(json.token);
    }, []);

    const logout = useCallback(async () => {
        await api('/logout', { method: 'POST', token }).catch(() => null);
        window.localStorage.removeItem('token');
        setToken(null);
    }, [token]);

    return <UserContext.Provider value={{ token, user, login, logout }}>{children}</UserContext.Provider>;
}

export function useUser() {
    return useContext(UserContext);
}
