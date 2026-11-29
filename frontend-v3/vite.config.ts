import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ isSsrBuild }) => ({
  plugins: [react({babel:{plugins:[['babel-plugin-styled-components',{ssr:true,displayName:true}]]}}),tailwindcss()],
  ssr: { noExternal: ['styled-components'] },
  build: {copyPublicDir: !isSsrBuild, sourcemap:false},
}));
