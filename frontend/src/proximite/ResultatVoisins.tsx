import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';
import { CarteAnnotee } from '../carte/CarteAnnotee';
import type { Marqueur } from '../carte/CarteInteractive';
import type { Point } from '../carte/creerCarte';
import { empriseCercle } from '../carte/geometrie';
import { Tableau } from '../composants/Tableau';
import { formaterDistance, formaterNombre } from '../i18n/formats';
import type { Langue } from '../i18n/langue';
import type { Voisin, Voisinage } from './api';
import './textes';

const cleDe = (rang: number) => String(rang);

/** Nombre de voisins et de ceux qu'on ne peut pas voir : l'un ne s'affiche jamais sans l'autre (RG-107). */
export function BilanVoisins({ voisinage }: { voisinage: Voisinage }) {
  const { t, i18n } = useTranslation('proximite');
  const langue = i18n.language as Langue;
  const { total, resultats, rayon_m: rayon, sans_position: sans } = voisinage;
  return (
    <div role="status">
      <p className="resultat-distance">{t('total', { nombre: formaterNombre(total, langue), rayon: formaterDistance(rayon, langue) })}</p>
      {total > resultats.length && <p>{t('plafond', { nombre: formaterNombre(resultats.length, langue) })}</p>}
      {sans ? (
        <p>
          {t('sans_position', {
            arrondissement: sans.arrondissement,
            nombre_arrondissement: formaterNombre(sans.nombre_arrondissement, langue),
            departement: sans.departement,
            nombre_departement: formaterNombre(sans.nombre_departement, langue),
          })}{' '}
          {sans.approximatif && t('approximatif')}
        </p>
      ) : (
        <p>{t('sans_lieu')}</p>
      )}
    </div>
  );
}

interface ProprietesCarte {
  centre: Point | null;
  libelleCentre: string;
  rayon: number;
  voisins: Voisin[];
  onPointer?: (point: Point) => void;
}

/** Le cercle, son centre et les voisins numérotés comme dans la liste. */
export function CarteVoisins({ centre, libelleCentre, rayon, voisins, onPointer }: ProprietesCarte) {
  const { t, i18n } = useTranslation('proximite');
  const langue = i18n.language as Langue;
  const marqueurs = useMemo<Marqueur[]>(
    () => [
      ...voisins.map(({ latitude, longitude, nom, distance, concurrent }, rang) => ({
        cle: cleDe(rang), latitude, longitude, titre: `${nom}, ${formaterDistance(distance, langue)}`, texte: String(rang + 1), classe: concurrent ? 'groupe concurrent' : 'groupe',
      })),
      ...(centre ? [{ ...centre, cle: 'centre', titre: libelleCentre, classe: 'moi' }] : []),
    ],
    [voisins, centre, libelleCentre, langue],
  );
  const formes = useMemo(() => (centre ? [{ type: 'cercle' as const, centre, rayon }] : []), [centre, rayon]);
  return (
    <CarteAnnotee
      libelle={t('carte')}
      marqueurs={marqueurs}
      formes={formes}
      cadrage={centre && { cle: JSON.stringify([centre, rayon]), emprise: empriseCercle(centre, rayon) }}
      {...(onPointer && { onPointer })}
    />
  );
}

export function ListeVoisins({ voisins }: { voisins: Voisin[] }) {
  const { t, i18n } = useTranslation('proximite');
  const langue = i18n.language as Langue;
  return (
    <Tableau
      titre={t('voisins')}
      vide={t('aucun')}
      lignes={voisins.map((voisin, rang) => ({ ...voisin, rang }))}
      cleLigne={({ rang }) => rang}
      colonnes={[
        {
          cle: 'nom', titre: t('colonne.nom'),
          contenu: ({ id, nom, rang, hors_perimetre: hors, concurrent }) => (
            <>
              {rang + 1}. {id === undefined ? nom : <Link className="lien" to={`/etablissements/${String(id)}`}>{nom}</Link>}
              {' '}
              {concurrent && <span className="etiquette entiere attention">{t('concurrent')}</span>}
              {' '}
              {hors && <span className="etiquette entiere">{t('hors_perimetre')}</span>}
            </>
          ),
        },
        { cle: 'distance', titre: t('colonne.distance'), contenu: ({ distance }) => formaterDistance(distance, langue) },
        { cle: 'matricule', titre: t('colonne.matricule'), contenu: ({ matricule }) => matricule ?? t('sans_matricule') },
        { cle: 'type', titre: t('colonne.type'), contenu: ({ type, sous_systeme: sousSysteme }) => [type, sousSysteme].filter(Boolean).join(', ') },
        { cle: 'ordre', titre: t('colonne.ordre'), contenu: ({ ordre, secteur }) => (ordre === secteur ? ordre : `${ordre} (${secteur})`) },
        { cle: 'statut', titre: t('colonne.statut'), contenu: ({ statut }) => statut },
      ]}
    />
  );
}
