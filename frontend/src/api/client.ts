export interface Violation {
  champ: string;
  cle: string;
  message: string;
}

interface CorpsErreur {
  cle?: string;
  message?: string;
  violations?: Violation[];
}

/** Erreur renvoyée par l'API, avec un message déjà traduit. Sans statut : réseau indisponible. */
export class ErreurApi extends Error {
  constructor(
    readonly statut: number | undefined,
    readonly cle: string | undefined,
    message: string,
    readonly violations: readonly Violation[] = [],
  ) {
    super(message);
  }
}

export interface Session {
  /** `permissions` : pour les menus ; le serveur vérifie chaque droit. */
  utilisateur: {
    email: string;
    role: string;
    langue: 'fr' | 'en';
    permissions: string[];
    /** Mot de passe provisoire : le serveur refuse tout le reste. */
    mot_de_passe_a_changer?: boolean;
    /** Compte établissement : identifiant de sa fiche. */
    etablissement?: number | null;
  } | null;
  jeton_csrf: string;
}

// En mémoire seulement : aucun jeton dans localStorage (AGENTS.md §3).
let jetonCsrf: string | undefined;

let signalerRefus: () => void = () => undefined;

/** Prévient quand le serveur exige une connexion (session expirée). Renvoie l'arrêt du suivi. */
export function surRefusDAuthentification(signaler: () => void): () => void {
  signalerRefus = signaler;
  return () => {
    signalerRefus = () => undefined;
  };
}

async function requete<T>(methode: string, chemin: string, donnees?: unknown, autres?: Record<string, string>): Promise<T> {
  const entetes: Record<string, string> = { Accept: 'application/json', ...autres };
  if (methode !== 'GET' && jetonCsrf) {
    entetes['X-CSRF-Token'] = jetonCsrf;
  }
  const options: RequestInit = { method: methode, headers: entetes, credentials: 'same-origin' };
  if (donnees instanceof FormData) {
    // Fichiers : le navigateur écrit lui-même le type, avec son séparateur.
    options.body = donnees;
  } else if (donnees !== undefined) {
    entetes['Content-Type'] = 'application/json';
    options.body = JSON.stringify(donnees);
  }

  let reponse: Response;
  try {
    reponse = await fetch(`/api${chemin}`, options);
  } catch {
    throw new ErreurApi(undefined, undefined, '');
  }

  const texte = await reponse.text();
  let corps: unknown;
  try {
    corps = texte === '' ? undefined : JSON.parse(texte);
  } catch {
    throw new ErreurApi(reponse.status, undefined, '');
  }
  if (!reponse.ok) {
    const erreur = (corps ?? {}) as CorpsErreur;
    if (erreur.cle === 'erreur.non_authentifie') {
      signalerRefus();
    }
    throw new ErreurApi(reponse.status, erreur.cle, erreur.message ?? '', erreur.violations);
  }
  return corps as T;
}

export function lire<T>(chemin: string): Promise<T> {
  return requete<T>('GET', chemin);
}

export async function lireSession(): Promise<Session> {
  const session = await requete<Session>('GET', '/session');
  jetonCsrf = session.jeton_csrf;
  return session;
}

/** Écriture : obtient le jeton CSRF au besoin, et le renouvelle une fois si la session a expiré. */
export async function ecrire<T = undefined>(
  methode: 'POST' | 'PUT' | 'PATCH' | 'DELETE',
  chemin: string,
  donnees?: unknown,
  entetes?: Record<string, string>,
): Promise<T> {
  if (!jetonCsrf) {
    await lireSession();
  }
  try {
    return await requete<T>(methode, chemin, donnees, entetes);
  } catch (erreur) {
    if (erreur instanceof ErreurApi && erreur.cle === 'erreur.csrf') {
      await lireSession();
      return requete<T>(methode, chemin, donnees, entetes);
    }
    throw erreur;
  }
}

export async function connecter(email: string, motDePasse: string): Promise<Session> {
  const session = await ecrire<Session>('POST', '/connexion', { email, mot_de_passe: motDePasse });
  jetonCsrf = session.jeton_csrf;
  return session;
}

export async function deconnecter(): Promise<void> {
  await ecrire('POST', '/deconnexion');
  jetonCsrf = undefined;
}
