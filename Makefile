# Atoo CMS — commandes courantes. Toutes passent par le conteneur `cms`.
DC    := docker compose
EXEC  := $(DC) exec cms
# drush tourne sous www-data, comme le serveur web : les fichiers qu'il crée
# (photos importées, styles d'image) restent modifiables par le site.
DRUSH := $(DC) exec -u www-data cms vendor/bin/drush

-include .env
export

.PHONY: up down deps install reinstall export import contenu drush shell logs uli

up: ## Démarre les conteneurs
	$(DC) up -d

down: ## Arrête les conteneurs
	$(DC) down

deps: up ## Installe les dépendances PHP (crée composer.lock la première fois)
	$(EXEC) composer install --no-interaction
	$(EXEC) sh -c 'mkdir -p web/sites/default/files && chown -R www-data:www-data web/sites/default/files'

install: deps ## Première installation : Drupal minimal en français + module atoo_contenu, puis export de la config
	@if [ -f config/sync/core.extension.yml ]; then \
		echo "config/sync existe déjà : installation depuis la config exportée"; \
		$(DRUSH) site:install minimal --existing-config --account-name=$(ADMIN_USER) --account-pass=$(ADMIN_PASSWORD) --account-mail=$(ADMIN_MAIL) -y; \
	else \
		$(DRUSH) site:install minimal --locale=fr --site-name="Atoo Contenu" --account-name=$(ADMIN_USER) --account-pass=$(ADMIN_PASSWORD) --account-mail=$(ADMIN_MAIL) -y && \
		$(DRUSH) pm:install atoo_contenu -y && \
		$(DRUSH) config:export -y; \
	fi
	$(DRUSH) cache:rebuild
	@echo "Admin : http://localhost:$(CMS_PORT)/user/login  —  API : http://localhost:$(CMS_PORT)/jsonapi"

reinstall: ## Repart de zéro, depuis config/sync
	$(DRUSH) sql:drop -y
	$(MAKE) install

export: ## Exporte la config vers config/sync (à committer)
	$(DRUSH) config:export -y

import: ## Applique config/sync à la base
	$(DRUSH) config:import -y && $(DRUSH) cache:rebuild

contenu: ## Importe content/seed.json (photos, œuvres, galeries, musées, lieux, itinéraires) sans toucher à l'existant
	$(DRUSH) atoo:import

uli: ## Lien de connexion admin à usage unique
	$(DRUSH) user:login --uri=http://localhost:$(CMS_PORT)

drush: ## make drush c="status"
	$(DRUSH) $(c)

shell:
	$(EXEC) bash

logs:
	$(DC) logs -f cms
