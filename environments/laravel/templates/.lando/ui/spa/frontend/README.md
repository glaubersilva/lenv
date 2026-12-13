# __PROJECT_NAME__ frontend

A React app (Vite, React Router) that talks to the Laravel API of this project, created by
`lando laravel-install --ui=spa`. Laravel only answers JSON; this app owns the screens, the
routes and the login.

| What | Command (inside `frontend/`) |
|---|---|
| Develop, with hot reload on http://localhost:__VITE_PORT__ | `lando npm run dev` |
| Build for production into `dist/` | `lando npm run build` |

- The API address is `VITE_API_URL` in `.env` (`https://__PROJECT_NAME__.lndo.site/api` locally).
- Login: `POST /api/login` with an email and password gives a Sanctum token, kept in
  localStorage and sent as `Authorization: Bearer <token>`. `GET /api/user` answers with the
  user; `POST /api/logout` revokes the token. The test user is `test@example.com` / `password`.
- The API routes are in `../routes/api.php`. Laravel's CORS defaults let this app call
  `/api/*` from another origin.
- Port __VITE_PORT__ is the one the environment publishes: do not run Laravel's own Vite
  (`lando composer run dev`) at the same time.
