import i18next from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './en/commun.json';
import fr from './fr/commun.json';

// Détection, préférence et sélecteur de langue : US-004.
await i18next.use(initReactI18next).init({
  lng: 'fr',
  fallbackLng: 'fr',
  defaultNS: 'commun',
  resources: { fr: { commun: fr }, en: { commun: en } },
  interpolation: { escapeValue: false },
});

export default i18next;
