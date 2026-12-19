import React from 'react';
import { createRoot } from 'react-dom/client';
import App from '@/components/App';

// Enable language support.
import './i18n';

const container = document.getElementById('app');
if (container) {
    // StrictMode only runs in development builds: it renders and runs effects
    // twice to surface React 18 problems early. Production is unaffected.
    const app =
        process.env.NODE_ENV === 'production' ? (
            <App />
        ) : (
            <React.StrictMode>
                <App />
            </React.StrictMode>
        );

    createRoot(container).render(app);
}
