import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { Application } from './app/Application';
import './i18n';
import './styles.css';

const racine = document.getElementById('racine');
if (!racine) {
  throw new Error('Élément #racine absent de index.html');
}

createRoot(racine).render(
  <StrictMode>
    <Application />
  </StrictMode>,
);

// Absent hors HTTPS (sauf localhost) : l'application marche alors sans page hors ligne.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
  void navigator.serviceWorker.register('/sw.js');
}
