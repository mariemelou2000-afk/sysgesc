import { expect, test } from 'vitest';
import { formaterDate, formaterDistance, formaterNombre } from './formats';
import { detecterLangue } from './langue';

test.each([
  ['choix enregistré', 'a=1; langue=en', ['fr'], 'en'],
  ['choix invalide ignoré', 'langue=xx', ['en-GB'], 'en'],
  ['navigateur', '', ['de', 'en-US', 'fr'], 'en'],
  ['navigateur en majuscules', '', ['FR-CM'], 'fr'],
  ['français par défaut', '', ['de'], 'fr'],
  ['cookie au nom proche ignoré', 'autre_langue=en', [], 'fr'],
])('%s', (_cas, cookies, navigateur, attendu) => {
  expect(detecterLangue(cookies, navigateur)).toBe(attendu);
});

test('dates à l’heure de Douala et nombres selon la langue', () => {
  const date = new Date('2026-12-31T23:30:00Z');

  expect(formaterDate(date, 'fr')).toBe('01/01/2027');
  expect(formaterDate(date, 'en')).toBe('01/01/2027');
  expect(formaterNombre(1234.5, 'fr')).toMatch(/^1\s234,5$/);
  expect(formaterNombre(1234.5, 'en')).toBe('1,234.5');
});

test('les distances sont arrondies à 10 m près', () => {
  expect([4, 994, 995, 12_346].map((metres) => formaterDistance(metres, 'fr'))).toEqual(['0 m', '990 m', '1 km', '12,35 km']);
  expect(formaterDistance(12_346, 'en')).toBe('12.35 km');
});
