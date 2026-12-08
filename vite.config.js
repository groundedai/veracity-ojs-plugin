import { resolve } from "path";
import { defineConfig } from "vite";
import vue from "@vitejs/plugin-vue";

// Builds an IIFE that registers the Vue components with OJS (pkp.registry).
// Vue itself is provided by OJS as pkp.modules.vue.
export default defineConfig({
  publicDir: false,
  plugins: [vue()],
  build: {
    lib: {
      entry: resolve(__dirname, "resources/js/main.js"),
      name: "VeracityPlugin",
      fileName: "build",
      cssFileName: "build",
      formats: ["iife"],
    },
    outDir: resolve(__dirname, "public/build"),
    rollupOptions: {
      external: ["vue"],
      output: { globals: { vue: "pkp.modules.vue" } },
    },
  },
});
