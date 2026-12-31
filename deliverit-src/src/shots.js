// Le inquadrature. at: a che punto della sezione (0-1). ride: numeri contati dal camion. hold: lì la macchina si ferma.
// Il soggetto finisce al centro dello spazio lasciato libero dal testo: ci pensa free (calcolato dallo schermo vero).
import { SQUARE, NIGHT, HOME } from './route.js';

const S = (x, y, z) => [SQUARE + x, y, z], N = (x, y, z) => [NIGHT + x, y, z], H = (x, y, z) => [HOME + x, y, z];

export const WIDE = {
  town: [
    { in: 'yard', at: 0, p: [0.8, 2.9, 19.6], t: [-0.7, 2.2, -1.5], f: 36, hold: true },
    { in: 'yard', at: 1, p: [-8.2, 3.0, 17.2], t: [-2.6, 2.1, -2], f: 36 },
    { in: 'load', at: 0.15, p: [-17, 3.0, 7.6], t: [-4.2, 1.7, -4], f: 36 },
    { in: 'load', at: 0.34, p: [-19.4, 2.7, -1.8], t: [-6.0, 1.5, -5.0], f: 36 },
    { in: 'load', at: 0.52, p: [-19.0, 2.8, 0.6], t: [-6.2, 1.4, -4.9], f: 36 },
    { in: 'load', at: 0.62, p: [-15.5, 3.0, 9.5], t: [-4.8, 1.6, -4.2], f: 36 },
    { in: 'load', at: 0.74, p: [-3.5, 3.0, 15.4], t: [-1.2, 1.8, -2.2], f: 36 },
    { in: 'load', at: 0.84, p: [6.2, 2.4, 12.4], t: [0.6, 2.0, -0.8], f: 36 },
    { in: 'drive', at: 0.06, ride: true, p: [3.6, 2.7, 17.6], t: [0.9, 2.2, 0], f: 36 },
    { in: 'drive', at: 0.3, ride: true, p: [2.2, 2.6, 17.4], t: [0.8, 2.2, 0], f: 36 },
    { in: 'drive', at: 0.42, ride: true, p: [11, 1.7, 11.6], t: [1.4, 2.1, 0], f: 36 },
    { in: 'drive', at: 0.52, ride: true, p: [13.4, 1.1, 6.0], t: [2.2, 2.0, 0], f: 36 },
    { in: 'drive', at: 0.59, ride: true, p: [13.2, 1.3, 7.2], t: [2.2, 2.0, 0], f: 36 },
    { in: 'drive', at: 0.71, ride: true, p: [-1, 6.0, 14], t: [2.4, 1.6, 0], f: 37 },
    { in: 'drive', at: 0.82, ride: true, p: [-15.5, 6.6, 5.6], t: [5, 1.0, -0.4], f: 38 },
    { in: 'drive', at: 0.93, ride: true, p: [-15.5, 5.6, 7.4], t: [5, 1.2, -1], f: 37 },
    { in: 'parcels', at: 0.1, p: S(-3.8, 3.2, 14.5), t: S(4.2, 1.5, -1.5), f: 36, hold: true },
    { in: 'parcels', at: 0.3, p: S(0.5, 1.25, 6.2), t: S(0, 0.78, 1.4), f: 34 },
    { in: 'parcels', at: 0.9, p: S(1.0, 1.3, 6.1), t: S(0, 0.78, 1.4), f: 34 },
    { in: 'trouble', at: 0.1, p: S(0.2, 1.2, 5.9), t: S(0, 0.62, 1.4), f: 34 },
    { in: 'trouble', at: 0.44, p: S(-0.6, 2.4, 19), t: S(2.2, 1.7, -0.6), f: 36 },
    { in: 'trouble', at: 0.6, p: S(0, 2.7, 21), t: S(4.0, 2.0, -1), f: 36, hold: true },
    { in: 'trouble', at: 0.8, p: S(0.6, 2.6, 20.5), t: S(4.4, 1.9, -1), f: 36 },
    { in: 'trouble', at: 0.881, p: S(0.8, 2.6, 20), t: S(4.4, 1.9, -1), f: 36 }
  ],
  night: [
    { in: 'trouble', at: 0.882, p: N(-2.2, 2.7, 17.4), t: N(0, 1.9, -0.6), f: 36 },
    { in: 'friends', at: 0.12, p: N(-0.4, 2.0, 13.4), t: N(0, 1.75, -0.4), f: 36 },
    { in: 'friends', at: 0.75, p: N(0.8, 1.9, 12.9), t: N(0, 1.75, -0.4), f: 36 },
    { in: 'friends', at: 1, p: N(0, 2.6, 17), t: N(0, 2.0, -0.4), f: 36 }
  ],
  home: [
    { in: 'get', at: 0, p: H(-7, 2.8, 18), t: H(2.4, 1.8, -1), f: 36 },
    { in: 'get', at: 0.45, p: H(-5.8, 2.5, 15.6), t: H(1.2, 1.7, -0.8), f: 36 },
    { in: 'get', at: 0.8, p: H(-4.6, 2.2, 10.8), t: H(-2.4, 1.2, 0.2), f: 36 },
    { in: 'get', at: 1, p: H(-4.3, 2.15, 10.3), t: H(-2.5, 1.2, 0.2), f: 36, hold: true }
  ]
};

export const TALL = {
  town: [
    { in: 'yard', at: 0, p: [17.2, 2.8, 13.6], t: [2.6, 1.75, -0.6], f: 41, hold: true },
    { in: 'yard', at: 1, p: [-1.5, 3.1, 19.5], t: [-1.8, 1.8, -2.4], f: 40 },
    { in: 'load', at: 0.15, p: [-17.5, 3.3, 11], t: [-4.4, 1.7, -4], f: 41 },
    { in: 'load', at: 0.34, p: [-20.2, 3.1, -4.6], t: [-6.8, 1.5, -5.3], f: 41 },
    { in: 'load', at: 0.54, p: [-20.4, 3.2, -2.6], t: [-7.6, 1.4, -5.3], f: 41 },
    { in: 'load', at: 0.64, p: [-20.6, 3.3, 3.4], t: [-10.0, 1.3, -5.4], f: 41 },
    { in: 'load', at: 0.735, p: [-13.5, 3.2, 13.2], t: [-4.6, 1.6, -3.6], f: 41 },
    { in: 'load', at: 0.83, p: [0.5, 2.9, 17], t: [-0.8, 1.9, -1.6], f: 41 },
    { in: 'load', at: 0.92, p: [10.5, 2.6, 14.2], t: [1.6, 1.9, -0.4], f: 41 },
    { in: 'drive', at: 0.06, ride: true, p: [17, 2.5, 10.8], t: [2.0, 1.9, 0], f: 41 },
    { in: 'drive', at: 0.3, ride: true, p: [18, 2.3, 12.2], t: [2.4, 1.9, 0], f: 41 },
    { in: 'drive', at: 0.44, ride: true, p: [19, 1.4, 7.8], t: [3.0, 1.9, 0], f: 41 },
    { in: 'drive', at: 0.53, ride: true, p: [19, 1.5, 6.6], t: [3.0, 1.9, 0], f: 41 },
    { in: 'drive', at: 0.68, ride: true, p: [3.5, 5.2, 19.5], t: [1.3, 1.8, 0], f: 41 },
    { in: 'drive', at: 0.76, ride: true, p: [-9.5, 6.5, 15.8], t: [0.4, 1.7, 0], f: 41 },
    { in: 'drive', at: 0.86, ride: true, p: [-18.5, 6.6, 6], t: [-0.6, 1.5, 0], f: 41 },
    { in: 'drive', at: 0.93, ride: true, p: [-18.5, 5.8, 7.2], t: [-1, 1.6, -0.4], f: 40 },
    { in: 'parcels', at: 0.1, p: S(-9.4, 3.2, 14.5), t: S(4.0, 1.5, -1.2), f: 41, hold: true },
    { in: 'parcels', at: 0.3, p: S(0, 1.35, 6.9), t: S(0, 0.72, 1.4), f: 38 },
    { in: 'parcels', at: 0.9, p: S(0.5, 1.4, 6.8), t: S(0, 0.72, 1.4), f: 38 },
    { in: 'trouble', at: 0.1, p: S(0.2, 1.4, 6.8), t: S(0, 0.6, 1.4), f: 38 },
    { in: 'trouble', at: 0.44, p: S(-4.6, 3.0, 17), t: S(1.2, 1.5, 0), f: 41 },
    { in: 'trouble', at: 0.6, p: S(-4.4, 3.8, 23), t: S(3.4, 1.8, -1), f: 41, hold: true },
    { in: 'trouble', at: 0.8, p: S(-3.2, 3.8, 23), t: S(3.8, 1.8, -1), f: 41 },
    { in: 'trouble', at: 0.881, p: S(-3, 3.8, 23), t: S(3.8, 1.8, -1), f: 41 }
  ],
  night: [
    { in: 'trouble', at: 0.882, p: N(-1.2, 2.9, 17), t: N(0.1, 1.85, 0), f: 40 },
    { in: 'friends', at: 0.12, p: N(-0.3, 2.3, 14.4), t: N(0.1, 1.65, 0.2), f: 40 },
    { in: 'friends', at: 0.75, p: N(0.5, 2.2, 13.8), t: N(0.1, 1.65, 0.2), f: 40 },
    { in: 'friends', at: 1, p: N(0, 2.8, 16.5), t: N(0.1, 1.9, 0), f: 40 }
  ],
  home: [
    { in: 'get', at: 0, p: H(-9.5, 3.0, 16.5), t: H(1.8, 1.7, -0.8), f: 41 },
    { in: 'get', at: 0.45, p: H(-9.2, 2.9, 14), t: H(0, 1.5, -0.6), f: 41 },
    { in: 'get', at: 0.8, p: H(-5.4, 2.6, 11.4), t: H(-2.9, 1.15, 0.3), f: 40 },
    { in: 'get', at: 1, p: H(-5.0, 2.5, 10.9), t: H(-3.0, 1.15, 0.3), f: 40, hold: true }
  ]
};
