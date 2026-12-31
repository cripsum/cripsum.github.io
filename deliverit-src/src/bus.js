// Il filo fra la pagina e la scena: nessuna delle due conosce l'altra.
const ears = {};
export const on = (name, ear) => { (ears[name] ??= []).push(ear); };
export const emit = (name, data) => { for (const ear of ears[name] ?? []) ear(data); };
