// Fait défiler le menu de l'espace équipe jusqu'à la page en cours.
const menu = document.querySelector('[data-menu-equipe]');
const actif = menu?.querySelector('[aria-current="page"]');
if (actif) menu.scrollLeft = actif.offsetLeft - menu.offsetLeft - 16;
