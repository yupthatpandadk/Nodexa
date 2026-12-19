import React from 'react';
import { createRoot } from 'react-dom/client';
import App from '@/components/App';

// Enable language support.
import './i18n';

const container = document.getElementById('app');
if (container) {
    createRoot(container).render(<App />);
}
