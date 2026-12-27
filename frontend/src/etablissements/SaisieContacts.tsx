import { useTranslation } from 'react-i18next';
import { texte } from '../administration/saisie';
import { Champ, ZoneTexte } from '../composants/Champ';
import { erreurDuChamp } from '../composants/MessageErreur';
import type { ProprietesSaisie } from './rubriques';
import './textes';

export function SaisieContacts({ fiche, erreur }: Pick<ProprietesSaisie, 'fiche' | 'erreur'>) {
  const { t } = useTranslation('etablissements');
  const contacts = fiche?.contacts;
  return (
    <>
      <ZoneTexte
        libelle={t('champ.adresse')}
        name="adresse"
        defaultValue={contacts?.adresse ?? ''}
        maxLength={500}
        erreur={erreurDuChamp(erreur, 'adresse')}
      />
      <Champ
        libelle={t('champ.telephone')}
        name="telephone"
        type="tel"
        defaultValue={contacts?.telephone ?? ''}
        maxLength={30}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'telephone')}
      />
      <Champ
        libelle={t('champ.email')}
        name="email"
        type="email"
        defaultValue={contacts?.email ?? ''}
        maxLength={180}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'email')}
      />
      <Champ
        libelle={t('champ.site_web')}
        aide={t('contacts.site_web_aide')}
        name="site_web"
        type="url"
        defaultValue={contacts?.site_web ?? ''}
        maxLength={255}
        autoComplete="off"
        erreur={erreurDuChamp(erreur, 'site_web')}
      />
    </>
  );
}

export function lireContacts(donnees: FormData) {
  return {
    adresse: texte(donnees, 'adresse') || null,
    telephone: texte(donnees, 'telephone') || null,
    email: texte(donnees, 'email') || null,
    site_web: texte(donnees, 'site_web') || null,
  };
}
