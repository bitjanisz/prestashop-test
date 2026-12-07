<?php
/**
 * Lock PrestaShop FO/BO URLs to a stable host (default: localhost:8080)
 * and disable the Docker dynamic-domain updater (redirect-loop prone).
 *
 * Run inside the container:
 *   php /opt/seed/fix-shop-url.php [host]
 */

declare(strict_types=1);

$root = '/var/www/html';
require_once $root . '/config/config.inc.php';

$desired = $argv[1] ?? getenv('PS_DOMAIN') ?: 'localhost:8080';
$desired = preg_replace('#^https?://#', '', (string) $desired);
$desired = rtrim($desired, '/');

if ($desired === '') {
    fwrite(STDERR, "Empty domain.\n");
    exit(1);
}

$idShop = (int) Configuration::get('PS_SHOP_DEFAULT') ?: 1;
Shop::setContext(Shop::CONTEXT_SHOP, $idShop);

$url = ShopUrl::getShopUrls($idShop)->where('main', '=', 1)->getFirst();
if (!$url) {
    fwrite(STDERR, "Missing main shop URL row.\n");
    exit(1);
}

$url->domain = $desired;
$url->domain_ssl = $desired;
$url->physical_uri = '/';
$url->virtual_uri = '';
$url->main = 1;
$url->active = 1;
$url->save();

Configuration::updateValue('PS_SHOP_DOMAIN', $desired);
Configuration::updateValue('PS_SHOP_DOMAIN_SSL', $desired);
Configuration::updateValue('PS_SSL_ENABLED', 0);
Configuration::updateValue('PS_SSL_ENABLED_EVERYWHERE', 0);
// Port-forward / proxy friendly
Configuration::updateValue('PS_COOKIE_CHECKIP', 0);

Tools::generateHtaccess();
Tools::generateRobotsFile();
Tools::clearSmartyCache();
Tools::clearSf2Cache();
if (class_exists('Media')) {
    Media::clearCache();
}

// Disable Docker dynamic domain updater if present (causes FO redirect loops).
$updater = $root . '/docker_updt_ps_domains.php';
$disabled = $root . '/docker_updt_ps_domains.php.disabled';
if (is_file($updater)) {
    @rename($updater, $disabled);
}
$apacheConf = getenv('APACHE_CONFDIR') ?: '/etc/apache2';
$phpConf = $apacheConf . '/conf-available/docker-php.conf';
if (is_file($phpConf) && is_writable($phpConf)) {
    $conf = file_get_contents($phpConf);
    $updated = str_replace(
        'DirectoryIndex docker_updt_ps_domains.php index.php index.html',
        'DirectoryIndex index.php index.html',
        $conf
    );
    if ($updated !== $conf) {
        file_put_contents($phpConf, $updated);
    }
}

echo "Shop URL locked to http://{$desired}/\n";
echo "PS_SHOP_DOMAIN=" . Configuration::get('PS_SHOP_DOMAIN') . "\n";
echo "ps_shop_url.domain={$url->domain}\n";
