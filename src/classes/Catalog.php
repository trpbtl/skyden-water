<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: debugging help and code review from Claude (Anthropic).
 * Mine: the feature, how the page works and looks, and the business rules; I tested it in the browser.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Catalog
 * Read-only product queries for the storefront: search, filters, sorting and
 * live stock levels. Stock only counts batches that have not expired, in shops
 * that are open.
 */

declare(strict_types=1);

final class Catalog
{
    /** SQL for "packs available" per variant (optionally for one shop). */
    private const STOCK_SUBQUERY = '(SELECT COALESCE(SUM(b.qty_remaining), 0) FROM stock_batches b
        JOIN shops s ON s.id = b.shop_id AND s.is_active = 1
        WHERE b.variant_id = v.id AND b.expiry_date >= CURDATE())';

    public const SORTS = [
        'popular'    => 'Most popular',
        'price_asc'  => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'name'       => 'Name A–Z',
    ];

    public const SIZES = [500 => '500ml', 750 => '750ml', 1500 => '1.5L'];

    public static function brands(): array
    {
        return Database::all('SELECT b.*, (SELECT COUNT(*) FROM products p WHERE p.brand_id = b.id AND p.is_archived = 0) AS product_count
            FROM brands b ORDER BY b.name');
    }

    public static function shops(bool $activeOnly = true): array
    {
        return Database::all('SELECT * FROM shops' . ($activeOnly ? ' WHERE is_active = 1' : '') . ' ORDER BY id');
    }

    /**
     * Search pack variants. $filters has already been validated by the page
     * (see public/shop.php), so every value here is a clean type.
     */
    public static function search(array $filters): array
    {
        $where = ['p.is_archived = 0', 'v.is_archived = 0'];
        $params = [];

        if ($filters['q'] !== '') {
            $where[] = '(p.name LIKE ? OR b.name LIKE ? OR p.description LIKE ?)';
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
        if ($filters['brand'] !== null) {
            $where[] = 'b.id = ?';
            $params[] = $filters['brand'];
        }
        if ($filters['size'] !== null) {
            $where[] = 'v.bottle_ml = ?';
            $params[] = $filters['size'];
        }
        if ($filters['min'] !== null) {
            $where[] = 'v.price >= ?';
            $params[] = $filters['min'];
        }
        if ($filters['max'] !== null) {
            $where[] = 'v.price <= ?';
            $params[] = $filters['max'];
        }
        $having = $filters['in_stock'] ? 'HAVING stock > 0' : '';

        $order = match ($filters['sort']) {
            'price_asc'  => 'v.price ASC',
            'price_desc' => 'v.price DESC',
            'name'       => 'p.name ASC, v.bottle_ml ASC',
            default      => 'sold DESC, p.name ASC',
        };

        $sql = 'SELECT v.id AS variant_id, v.bottle_ml, v.pack_qty, v.price, v.low_stock_threshold,
                       p.id AS product_id, p.name AS product_name, p.description, p.image_id,
                       b.id AS brand_id, b.name AS brand_name, b.color,
                       ' . self::STOCK_SUBQUERY . ' AS stock,
                       (SELECT COALESCE(SUM(oi.qty), 0) FROM order_items oi WHERE oi.variant_id = v.id) AS sold
                FROM product_variants v
                JOIN products p ON p.id = v.product_id
                JOIN brands b ON b.id = p.brand_id
                WHERE ' . implode(' AND ', $where) . "
                $having
                ORDER BY stock > 0 DESC, $order";

        return Database::all($sql, $params);
    }

    /** One product with all of its (non-archived) pack sizes. */
    public static function product(int $id): ?array
    {
        $product = Database::one('SELECT p.*, b.name AS brand_name, b.color FROM products p JOIN brands b ON b.id = p.brand_id
            WHERE p.id = ? AND p.is_archived = 0', [$id]);
        if ($product === null) {
            return null;
        }
        $product['variants'] = Database::all('SELECT v.*, ' . self::STOCK_SUBQUERY . ' AS stock FROM product_variants v
            WHERE v.product_id = ? AND v.is_archived = 0 ORDER BY v.bottle_ml, v.pack_qty', [$id]);
        return $product;
    }

    /** Stock of one variant in each open shop: [shop_id => packs]. */
    public static function stockByShop(int $variantId): array
    {
        $rows = Database::all('SELECT s.id, COALESCE(SUM(CASE WHEN b.expiry_date >= CURDATE() THEN b.qty_remaining END), 0) AS qty
            FROM shops s LEFT JOIN stock_batches b ON b.shop_id = s.id AND b.variant_id = ?
            WHERE s.is_active = 1 GROUP BY s.id', [$variantId]);
        return array_column($rows, 'qty', 'id');
    }

    /** Price range across the catalogue, used for the filter hints. */
    public static function priceRange(): array
    {
        $row = Database::one('SELECT MIN(v.price) AS min, MAX(v.price) AS max FROM product_variants v
            JOIN products p ON p.id = v.product_id WHERE p.is_archived = 0 AND v.is_archived = 0');
        return ['min' => (float) ($row['min'] ?? 0), 'max' => (float) ($row['max'] ?? 0)];
    }

    /** Picture for a product: uploaded photo if there is one, else the brand-coloured drawing. */
    public static function pictureHtml(array $row, string $label = ''): string
    {
        if (!empty($row['image_id'])) {
            return '<img src="' . h(image_url((int) $row['image_id'])) . '" alt="' . h(($row['product_name'] ?? $row['name'] ?? '') . ' ' . $label) . '" loading="lazy">';
        }
        return pack_svg($row['brand_name'] ?? 'Water', $row['color'] ?? '#0e7490', $label);
    }
}
