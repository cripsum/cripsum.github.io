import { defineConfig } from 'vite';

export default defineConfig({
  base: './',            // indirizzi relativi: la pagina va bene sul computer e online
  publicDir: false,      // il resto lo mette al suo posto tools/publish.mjs
  build: {
    minify: !process.env.LEGGIBILE, // per capire chi rallenta: LEGGIBILE=1
    target: 'es2022',
    assetsInlineLimit: 0,
    modulePreload: { polyfill: false },
    rollupOptions: { input: ['index.html', 'it/index.html'] }
  }
});
