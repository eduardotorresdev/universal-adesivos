import * as Sentry from '@sentry/react';
import { createRoot } from 'react-dom/client';
import App from './components/App';

const dsn = import.meta.env.VITE_SENTRY_DSN as string | undefined;

if (dsn) {
    Sentry.init({
        dsn,
        environment: import.meta.env.MODE,
    });
    Sentry.setTag('surface', 'cms');
}

const container = document.getElementById('app');
const root = createRoot(container!);
root.render(<App/>);
