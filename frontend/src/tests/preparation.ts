import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach, beforeEach, vi } from 'vitest';
import i18next from '../i18n';

beforeEach(async () => {
  document.cookie = 'langue=; Path=/; Max-Age=0';
  await i18next.changeLanguage('fr');
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});
