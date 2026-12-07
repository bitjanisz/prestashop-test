<?php
/**
 * Idempotent seed: category "Kolory" + COLOR-* products.
 * Run inside the PrestaShop container:
 *   php /opt/seed/seed-colors.php
 */

declare(strict_types=1);

$root = '/var/www/html';
if (!is_file($root . '/config/config.inc.php')) {
    fwrite(STDERR, "PrestaShop not found at {$root}\n");
    exit(1);
}

require_once $root . '/config/config.inc.php';

$idShop = (int) Configuration::get('PS_SHOP_DEFAULT');
if ($idShop <= 0) {
    $idShop = 1;
}
Shop::setContext(Shop::CONTEXT_SHOP, $idShop);
$shop = new Shop($idShop);
Context::getContext()->shop = $shop;

$idLang = (int) Configuration::get('PS_LANG_DEFAULT');
if ($idLang <= 0) {
    fwrite(STDERR, "Brak domyślnego języka (PS_LANG_DEFAULT). Instalacja niekompletna?\n");
    exit(1);
}
Context::getContext()->language = new Language($idLang);
Context::getContext()->employee = new Employee();

$colors = [
    ['reference' => 'COLOR-RED', 'name' => 'Czerwony', 'price' => 10.0],
    ['reference' => 'COLOR-BLUE', 'name' => 'Niebieski', 'price' => 10.0],
    ['reference' => 'COLOR-GREEN', 'name' => 'Zielony', 'price' => 10.0],
    ['reference' => 'COLOR-YELLOW', 'name' => 'Żółty', 'price' => 10.0],
    ['reference' => 'COLOR-BLACK', 'name' => 'Czarny', 'price' => 10.0],
    ['reference' => 'COLOR-WHITE', 'name' => 'Biały', 'price' => 10.0],
    ['reference' => 'COLOR-ORANGE', 'name' => 'Pomarańczowy', 'price' => 10.0],
    ['reference' => 'COLOR-PURPLE', 'name' => 'Fioletowy', 'price' => 10.0],
];

$idShopGroup = (int) $shop->id_shop_group;
$categoryId = ensureColorsCategory($idLang, $idShop);
$rows = [];

foreach ($colors as $color) {
    $productId = upsertColorProduct($color, $categoryId, $idLang, $idShop, $idShopGroup);
    $rows[] = [
        'id_product' => $productId,
        'reference' => $color['reference'],
        'name' => $color['name'],
    ];
}

echo "\n=== Produkty kolorów ===\n";
echo str_pad('id_product', 12) . str_pad('reference', 16) . "name\n";
echo str_repeat('-', 48) . "\n";
foreach ($rows as $row) {
    echo str_pad((string) $row['id_product'], 12)
        . str_pad($row['reference'], 16)
        . $row['name'] . "\n";
}
echo "\nKategoria Kolory id_category={$categoryId}\n";

function ensureColorsCategory(int $idLang, int $idShop): int
{
    $existingId = (int) Db::getInstance()->getValue(
        'SELECT c.id_category
         FROM `' . _DB_PREFIX_ . 'category` c
         INNER JOIN `' . _DB_PREFIX_ . 'category_lang` cl
           ON c.id_category = cl.id_category AND cl.id_lang = ' . (int) $idLang . '
         WHERE cl.name = \'Kolory\'
         ORDER BY c.id_category ASC'
    );

    if ($existingId > 0) {
        return $existingId;
    }

    $homeId = (int) Configuration::get('PS_HOME_CATEGORY');
    if ($homeId <= 0) {
        $homeId = 2;
    }

    $parent = new Category($homeId);
    if (!Validate::isLoadedObject($parent)) {
        throw new RuntimeException("Kategoria nadrzędna id={$homeId} nie istnieje.");
    }

    $category = new Category();
    $category->id_parent = $homeId;
    $category->active = 1;
    $category->name = [$idLang => 'Kolory'];
    $category->link_rewrite = [$idLang => 'kolory'];
    $category->description = [$idLang => 'Podstawowe produkty-kolory do śledzenia identyfikatorów.'];

    if (!$category->add()) {
        throw new RuntimeException('Nie udało się utworzyć kategorii Kolory.');
    }

    $category->addGroups([Configuration::get('PS_CUSTOMER_GROUP') ?: 1, Configuration::get('PS_GUEST_GROUP') ?: 2, Configuration::get('PS_UNIDENTIFIED_GROUP') ?: 3]);
    if (method_exists($category, 'addShop')) {
        $category->addShop($idShop);
    }

    return (int) $category->id;
}

/**
 * @param array{reference:string,name:string,price:float} $color
 */
function upsertColorProduct(array $color, int $categoryId, int $idLang, int $idShop, int $idShopGroup): int
{
    $existingId = (int) Db::getInstance()->getValue(
        'SELECT id_product FROM `' . _DB_PREFIX_ . 'product`
         WHERE reference = \'' . pSQL($color['reference']) . '\''
    );

    if ($existingId > 0) {
        $product = new Product($existingId, false, $idLang, $idShop);
    } else {
        $product = new Product();
    }

    $product->reference = $color['reference'];
    $product->price = (float) $color['price'];
    $product->id_tax_rules_group = 0;
    $product->active = 1;
    $product->visibility = 'both';
    $product->redirect_type = '404';
    $product->minimal_quantity = 1;
    $product->show_price = 1;
    $product->available_for_order = 1;
    $product->name = [$idLang => $color['name']];
    $product->link_rewrite = [$idLang => Tools::str2url($color['name'])];
    $product->description_short = [
        $idLang => 'Produkt testowy: ' . $color['name'] . ' (' . $color['reference'] . ').',
    ];
    $product->description = [
        $idLang => 'Podstawowy produkt-kolor do śledzenia identyfikatorów. Reference: ' . $color['reference'] . '.',
    ];
    $product->id_category_default = $categoryId;

    if ($existingId > 0) {
        if (!$product->update()) {
            throw new RuntimeException('Nie udało się zaktualizować produktu ' . $color['reference']);
        }
        $productId = $existingId;
    } else {
        if (!$product->add()) {
            throw new RuntimeException('Nie udało się dodać produktu ' . $color['reference']);
        }
        $productId = (int) $product->id;
    }

    $homeId = (int) Configuration::get('PS_HOME_CATEGORY');
    $product->updateCategories(array_values(array_unique([$homeId, $categoryId])));
    StockAvailable::setQuantity($productId, 0, 100, $idShop);

    return $productId;
}
