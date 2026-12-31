// Le poche cose che la pagina ricorda (suono, lingua già proposta, grafica): restano nel browser di chi guarda.
let kept = {};
try { kept = JSON.parse(localStorage.getItem('deliverit') || '{}'); } catch { /* memoria chiusa: si va avanti senza */ }

export const recall = key => kept[key];
export function remember(key, value) {
  kept[key] = value;
  try { localStorage.setItem('deliverit', JSON.stringify(kept)); } catch { /* idem */ }
}
