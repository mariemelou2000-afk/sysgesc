import '@testing-library/jest-dom/vitest';
import { cleanup, configure } from '@testing-library/react';
import { afterEach, beforeEach, vi } from 'vitest';
import i18next from '../i18n';

// Une seconde par défaut : trop court quand toutes les suites tournent en même temps.
configure({ asyncUtilTimeout: 4000 });

beforeEach(async () => {
  document.cookie = 'langue=; Path=/; Max-Age=0';
  await i18next.changeLanguage('fr');
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

// jsdom ne sait pas faire défiler la page ; vérifié dans les tests visuels.
window.scrollTo = () => undefined;

// Comme sur http://sysgesc.local : absent hors HTTPS, alors que Node le fournit.
Object.defineProperty(globalThis.crypto, 'randomUUID', { value: undefined });
