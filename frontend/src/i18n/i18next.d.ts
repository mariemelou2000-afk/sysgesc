import 'i18next';
import type commun from './fr/commun.json';
import type demonstration from './fr/demonstration.json';

// Une clé absente du catalogue français est une erreur de compilation.
declare module 'i18next' {
  interface CustomTypeOptions {
    defaultNS: 'commun';
    resources: { commun: typeof commun; demonstration: typeof demonstration };
  }
}
