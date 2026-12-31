// Quanto può reggere questo apparecchio: si decide all'inizio e poi si scende un gradino alla volta se le immagini arrivano lente.
import { recall, remember } from './kept.js';

const touch = matchMedia('(pointer: coarse)').matches, narrow = Math.min(screen.width, screen.height) < 700;
const weak = touch || narrow || (navigator.deviceMemory ?? 8) < 4 || (navigator.hardwareConcurrency ?? 8) < 4;
const forced = new URLSearchParams(location.search).get('grafica');

export const quality = {
  touch, rich: forced ? forced === 'alta' : !weak,
  steps: weak ? [1.6, 1.35, 1.15, 1, 0.85] : [2, 1.5, 1.25, 1, 0.8],
  step: 0, thin: false, given: false
};
quality.step = Math.min(recall('step') ?? 0, 2);
export const density = () => Math.min(devicePixelRatio || 1, quality.steps[quality.step]);

const LIMIT = weak ? 38 : 22;
let times = [], sum = 0, rest = 2, bad = 0;
/** Dopo un cambio di scena o il ritorno da un'altra scheda si aspetta un momento prima di misurare. */
export function pause(seconds = 2) { rest = Math.max(rest, seconds); }

/** Si chiama a ogni immagine; torna 'lower' quando bisogna alleggerire, 'photos' quando non c'è altro da togliere. */
export function watch(ms) {
  if (ms > 1500) return; // era ferma la pagina, non lenta
  if (rest > 0) { rest -= ms / 1000; return; }
  times.push(ms); sum += ms;
  if (times.length < 90 && sum < 2500) return; // chi va piano si giudica in due secondi e mezzo, non dopo novanta immagini
  const sorted = times.sort((a, b) => a - b), at = part => sorted[Math.floor((sorted.length - 1) * part)], middle = at(0.5), steady = at(0.78) - at(0.22) < 3;
  times = []; sum = 0;
  quality.middle = middle;
  // un telefono in risparmio energetico è fermo a 30 al secondo e va benissimo così
  if (middle <= LIMIT || (steady && middle > 31 && middle < 35)) { bad = 0; return; }
  const last = quality.steps.length - 1;
  if (quality.step < last) { quality.step = middle > 130 ? last : Math.min(last, quality.step + (middle > LIMIT * 2 ? 2 : 1)); quality.thin = quality.step > 1; remember('step', quality.step); rest = 1; return 'lower'; }
  if (middle > 60 && ++bad >= 2) { quality.given = true; return 'photos'; }
}
