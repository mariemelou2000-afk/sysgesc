import type { Defi } from './api';
import { empreinte } from './sha256';

const ESSAIS_PAR_LOT = 1000;
const attendre = (duree: number) => new Promise((suite) => setTimeout(suite, duree));

/** Nombre qui donne l'empreinte demandée. Par petits lots, pour que l'écran réponde encore sur un téléphone lent. */
export async function resoudre(defi: Defi, recuLe: number): Promise<string> {
  let essai = 0;
  while (Math.clz32(empreinte(`${defi.sel}:${String(essai)}`)) < defi.bits) {
    essai += 1;
    if (essai % ESSAIS_PAR_LOT === 0) {
      await attendre(0);
    }
  }
  const reste = recuLe + defi.secondes * 1000 - Date.now();
  if (reste > 0) {
    await attendre(reste);
  }
  return String(essai);
}

/** Hors de l'écran et de la navigation : seul un robot le remplit. */
export function ChampPiege() {
  return (
    <div className="piege" aria-hidden="true">
      <input name="site_web" tabIndex={-1} autoComplete="off" />
    </div>
  );
}
