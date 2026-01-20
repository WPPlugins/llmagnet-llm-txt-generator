import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';
import { copyFileSync, mkdirSync } from 'fs';

// https://vitejs.dev/config/
export default defineConfig({
  plugins: [
    react(),
    {
      name: 'copy-image-files',
      closeBundle() {
        // Create assets directory if it doesn't exist
        const assetsDir = path.resolve(__dirname, 'assets/react-build/assets');
        try {
          mkdirSync(assetsDir, { recursive: true });
        } catch (err) {
          console.error('Error creating assets directory:', err);
        }

        // Copy SVG files
        try {
          copyFileSync(
            path.resolve(__dirname, 'src/assets/images/fkjogo.svg'),
            path.resolve(__dirname, 'assets/react-build/assets/fkjogo.svg')
          );
          copyFileSync(
            path.resolve(__dirname, 'src/assets/images/llmmagnetlogo.svg'),
            path.resolve(__dirname, 'assets/react-build/assets/llmmagnetlogo.svg')
          );
          console.log('SVG files copied successfully');
        } catch (err) {
          console.error('Error copying SVG files:', err);
        }
        
        // Copy banner image
        try {
          copyFileSync(
            path.resolve(__dirname, 'src/assets/images/banner_upgrade.jpg'),
            path.resolve(__dirname, 'assets/react-build/assets/banner_upgrade.jpg')
          );
          console.log('Banner image copied successfully');
        } catch (err) {
          console.error('Error copying banner image:', err);
        }
      }
    }
  ],
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
  },
  build: {
    outDir: 'assets/react-build',
    emptyOutDir: true,
    sourcemap: true,
    rollupOptions: {
      input: {
        index: path.resolve(__dirname, 'src/main.tsx'),
        dashboard: path.resolve(__dirname, 'src/dashboard-main.tsx'),
        overview: path.resolve(__dirname, 'src/overview-main.tsx'),
        analytics: path.resolve(__dirname, 'src/analytics-main.tsx'),
        pages: path.resolve(__dirname, 'src/pages-main.tsx'),
        products: path.resolve(__dirname, 'src/products-main.tsx'),
        'bot-analytics': path.resolve(__dirname, 'src/bot-analytics-main.tsx'),
        reports: path.resolve(__dirname, 'src/reports-main.tsx'),
        'content-settings': path.resolve(__dirname, 'src/content-settings-main.tsx'),
        'system-information': path.resolve(__dirname, 'src/system-information-main.tsx'),
      },
      output: {
        entryFileNames: 'js/[name].js',
        chunkFileNames: 'js/[name]-[hash].js',
        assetFileNames: ({name}) => {
          if (/\.(css)$/.test(name ?? '')) {
            return 'css/[name][extname]';
          }
          return 'assets/[name]-[hash][extname]';
        },
      },
      external: ['chart.js', 'chart.js/auto'],
    },
  },
}); 