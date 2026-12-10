import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/connexion.js', 'resources/js/partage.js', 'resources/js/equipe-alerte.js', 'resources/js/equipe-anime.js', 'resources/js/equipe-menu.js'],
            refresh: true,
            fonts: [
                // Police de l'identité visuelle, servie ensuite par l'application.
                bunny('Montserrat', {
                    weights: [400, 500, 600, 700],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
