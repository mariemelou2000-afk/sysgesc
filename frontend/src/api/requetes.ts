import { onlineManager, QueryClient } from '@tanstack/react-query';

/**
 * Sans réseau, une requête échoue tout de suite. Par défaut, elle serait mise en attente puis
 * envoyée au retour du réseau, à l'insu de l'utilisateur (pas de synchronisation, docs/10 §4.2).
 */
export function creerClientRequetes(): QueryClient {
  // La bibliothèque se croit connectée au départ : ouverte hors ligne, elle ne verrait pas le retour.
  onlineManager.setOnline(navigator.onLine);

  return new QueryClient({
    defaultOptions: {
      // « always » désactive la relecture au retour du réseau : la redemander.
      queries: { networkMode: 'always', refetchOnReconnect: true },
      mutations: { networkMode: 'always' },
    },
  });
}
