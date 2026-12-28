import { useId, useState, type ComponentProps, type ReactNode, type SyntheticEvent } from 'react';
import { useTranslation } from 'react-i18next';

interface Habillage {
  libelle: string;
  aide?: string;
  erreur?: string | undefined;
}

type Saisie = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;
type Defaut = 'requis' | 'email' | 'trop_court' | 'format';

function defautDe(saisie: Saisie): Defaut {
  if (saisie.validity.valueMissing) {
    return 'requis';
  }
  if (saisie.validity.tooShort) {
    return 'trop_court';
  }
  return saisie.type === 'email' ? 'email' : 'format';
}

/**
 * Libellé, aide et erreur communs à toutes les saisies. Les contrôles du navigateur (required,
 * type, minLength) sont gardés, mais leurs messages suivent la langue de l'application (RG-93).
 */
function useHabillage({ libelle, aide, erreur }: Habillage) {
  const { t } = useTranslation();
  const id = useId();
  const [invalide, setInvalide] = useState<{ defaut: Defaut; minimum: number }>();
  const message = invalide
    ? t(`champ_invalide.${invalide.defaut}`, { minimum: invalide.minimum })
    : erreur;
  const description = [aide && `${id}-aide`, message && `${id}-erreur`].filter(Boolean).join(' ');

  return {
    attributs: {
      id,
      'aria-invalid': message ? true : undefined,
      'aria-describedby': description || undefined,
      onInvalid: (evenement: SyntheticEvent<Saisie>) => {
        // Sans la bulle du navigateur, c'est à nous de mener au premier champ à corriger.
        evenement.preventDefault();
        const saisie = evenement.currentTarget;
        setInvalide({
          defaut: defautDe(saisie),
          minimum: 'minLength' in saisie ? saisie.minLength : 0,
        });
        if (saisie.form?.querySelector('input:invalid, select:invalid, textarea:invalid') === saisie) {
          saisie.focus();
        }
      },
      onInput: () => {
        setInvalide(undefined);
      },
    },
    habiller: (saisie: ReactNode) => (
      <div className="champ">
        <label htmlFor={id}>{libelle}</label>
        {saisie}
        {aide && <p id={`${id}-aide`}>{aide}</p>}
        {message && (
          <p id={`${id}-erreur`} className="erreur">
            {message}
          </p>
        )}
      </div>
    ),
  };
}

export function Champ({
  libelle,
  aide,
  erreur,
  ...saisie
}: Habillage & Omit<ComponentProps<'input'>, 'onInvalid' | 'onInput'>) {
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  return habiller(<input {...saisie} {...attributs} />);
}

/** Les options viennent toujours d'un référentiel, jamais du code (AGENTS.md §4.1). */
export function ChampChoix({
  libelle,
  aide,
  erreur,
  ...saisie
}: Habillage & Omit<ComponentProps<'select'>, 'onInvalid' | 'onInput'>) {
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  return habiller(<select {...saisie} {...attributs} />);
}

export function ZoneTexte({
  libelle,
  aide,
  erreur,
  ...saisie
}: Habillage & Omit<ComponentProps<'textarea'>, 'onInvalid' | 'onInput'>) {
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  return habiller(<textarea rows={3} {...saisie} {...attributs} />);
}

/** Fichier envoyé avec le reste du formulaire. Pour un envoi immédiat : ChoixFichier. */
export function ChampFichier({
  libelle,
  aide,
  erreur,
  ...saisie
}: Habillage & Omit<ComponentProps<'input'>, 'type' | 'onInvalid' | 'onInput' | 'onChange'>) {
  const { t } = useTranslation();
  const { attributs, habiller } = useHabillage({ libelle, erreur, ...(aide && { aide }) });
  const [nom, setNom] = useState<string>();
  return habiller(
    <>
      {/* Le bouton du navigateur ne suit pas la langue de l'application : il est couvert par le nôtre. */}
      <span className="choix-fichier">
        {t('fichier.choisir')}
        <input
          type="file"
          {...saisie}
          {...attributs}
          onChange={({ target }) => {
            setNom(target.files?.[0]?.name);
          }}
        />
      </span>
      <p role="status">{nom && t('fichier.choisi', { nom })}</p>
    </>,
  );
}

/** Toute la ligne est tactile, libellé compris. */
export function CaseACocher({
  libelle,
  erreur,
  ...saisie
}: { libelle: string; erreur?: string | undefined } & Omit<ComponentProps<'input'>, 'type'>) {
  const idErreur = useId();
  return (
    <>
      <label className="case">
        <input
          {...saisie}
          type="checkbox"
          aria-invalid={erreur ? true : undefined}
          aria-describedby={erreur && idErreur}
        />
        {libelle}
      </label>
      {erreur && (
        <p id={idErreur} className="erreur">
          {erreur}
        </p>
      )}
    </>
  );
}
