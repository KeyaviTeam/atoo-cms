# Image du CMS pour les serveurs (le poste de développement garde
# docker-compose.yml, qui monte le dossier du projet).
#
# Tout le projet est copié, puis composer installe le cœur et les modules
# sans les outils de développement. La configuration (config/sync), le module
# atoo_contenu, le thème et les contenus de départ sont dans l'image ; les
# fichiers téléversés vivent dans un volume (web/sites/default/files).
#
# Première installation sur un serveur (base vide), une seule fois :
#   docker compose exec -u www-data cms vendor/bin/drush site:install minimal \
#       --existing-config --account-name=<admin> --account-mail=<email> -y
#   docker compose exec -u www-data cms vendor/bin/drush atoo:import
# Puis à chaque nouvelle image : drush updatedb -y && drush config:import -y
FROM drupal:11-php8.3-apache

WORKDIR /opt/drupal
COPY . .
RUN composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
    && mkdir -p web/sites/default/files \
    && chown -R www-data:www-data web/sites/default/files

# Réglages lus dans l'environnement (web/sites/default/settings.php) :
# DRUPAL_ENV=prod, DB_*, DRUPAL_HASH_SALT, DRUPAL_TRUSTED_HOSTS,
# DRUPAL_REVERSE_PROXY, DRUPAL_PROXY_ADDRESSES.
ENV DRUPAL_ENV=prod
