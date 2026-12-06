<?php

/**
 * @file
 * Réglages Drupal d'Atoo CMS. Tout vient de l'environnement (voir .env.example) :
 * ce fichier est versionné et ne contient aucun secret.
 *
 * Sûr par défaut : sans `DRUPAL_ENV=dev`, le site se considère en production
 * et refuse de démarrer s'il lui manque un secret, plutôt que de tourner avec
 * une valeur de secours devinable.
 */

$env = static fn (string $name, ?string $default = NULL): ?string =>
  ($value = getenv($name)) !== FALSE && $value !== '' ? $value : $default;

$is_dev = $env('DRUPAL_ENV', 'prod') === 'dev';

/**
 * Valeur obligatoire en production ; en développement, la valeur de secours.
 * Le message ne dit que le NOM de la variable, jamais une valeur.
 */
$required = static function (string $name, string $dev_default) use ($env, $is_dev): string {
  $value = $env($name);
  if ($value !== NULL) {
    return $value;
  }
  if ($is_dev) {
    return $dev_default;
  }
  throw new \RuntimeException("Atoo CMS : la variable d'environnement $name est obligatoire en production.");
};

$databases['default']['default'] = [
  'driver' => 'mysql',
  'host' => $env('DB_HOST', 'db'),
  'port' => $env('DB_PORT', '3306'),
  'database' => $env('DB_NAME', 'atoo_cms'),
  'username' => $env('DB_USER', 'atoo'),
  'password' => $required('DB_PASSWORD', 'atoo'),
  'prefix' => '',
  'collation' => 'utf8mb4_general_ci',
  'namespace' => 'Drupal\\mysql\\Driver\\Database\\mysql',
  'autoload' => 'core/modules/mysql/src/Driver/Database/mysql/',
];

// Le sel signe les sessions et les liens de connexion : il doit être long et
// propre à chaque serveur (openssl rand -hex 32 donne 64 caractères).
$settings['hash_salt'] = $required('DRUPAL_HASH_SALT', 'dev-only-change-me-' . __DIR__);
if (!$is_dev && strlen($settings['hash_salt']) < 32) {
  throw new \RuntimeException('Atoo CMS : DRUPAL_HASH_SALT doit faire au moins 32 caractères en production.');
}

$settings['config_sync_directory'] = '../config/sync';
$settings['file_private_path'] = $env('DRUPAL_PRIVATE_PATH');

// Domaines acceptés (ex. "^cms\.atoo\.ci$,^localhost$"), séparés par des virgules.
$settings['trusted_host_patterns'] = array_filter(explode(',', $env('DRUPAL_TRUSTED_HOSTS', '^localhost$,^127\.0\.0\.1$,^10\.0\.2\.2$,^cms$')));

// Derrière la passerelle atoo-infra ou un reverse proxy (Traefik, Caddy).
// Drupal ne croit l'en-tête X-Forwarded-For que s'il vient de ces adresses
// (IP ou plage CIDR, ex. "172.18.0.0/16"). Faire confiance à n'importe quel
// appelant laisserait un visiteur se faire passer pour une autre IP, et
// contourner ainsi la limite d'essais de connexion.
if ($env('DRUPAL_REVERSE_PROXY') === '1') {
  $proxies = array_values(array_filter(array_map('trim', explode(',', (string) $env('DRUPAL_PROXY_ADDRESSES', '')))));
  if ($proxies === []) {
    throw new \RuntimeException('Atoo CMS : DRUPAL_REVERSE_PROXY=1 demande DRUPAL_PROXY_ADDRESSES (adresse ou plage du proxy).');
  }
  $settings['reverse_proxy'] = TRUE;
  $settings['reverse_proxy_addresses'] = $proxies;
}

$settings['update_free_access'] = FALSE;
$settings['entity_update_batch_size'] = 50;
$settings['file_scan_ignore_directories'] = ['node_modules', 'bower_components'];

// Développement seulement : erreurs affichées. En production, elles vont au journal.
if ($is_dev) {
  $config['system.logging']['error_level'] = 'verbose';
}
else {
  $config['system.logging']['error_level'] = 'hide';
}

if (file_exists(__DIR__ . '/settings.local.php')) {
  include __DIR__ . '/settings.local.php';
}
