import i18next from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './en/commun.json';
import fr from './fr/commun.json';
import { detecterLangue, LANGUE_PAR_DEFAUT } from './langue';

function adapterDocument(langue: string): void {
  document.documentElement.lang = langue;
  document.title = i18next.t('application.nom');
  // Présent dans le build seulement (vite.config.ts).
  document.querySelector('link[rel=manifest]')?.setAttribute('href', `/pwa/${langue}.webmanifest`);
}

i18next.on('languageChanged', adapterDocument);

await i18next.use(initReactI18next).init({
  lng: detecterLangue(),
  fallbackLng: LANGUE_PAR_DEFAUT,
  defaultNS: 'commun',
  resources: { fr: { commun: fr }, en: { commun: en } },
  interpolation: { escapeValue: false },
});
adapterDocument(i18next.language);

export default i18next;
