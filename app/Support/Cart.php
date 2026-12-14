<?php

declare(strict_types=1);

namespace App\Support;

class Cart
{
    /** Cheaper delivery service, used unless the customer picks domestic. */
    public const SERVICE_INTERNATIONAL = 'international';
    /** US delivery: 20% more than international. */
    public const SERVICE_DOMESTIC = 'domestic';

    private static ?array $rows = null;

    /** @return array<int,int> product_id => qty */
    public static function raw(): array
    {
        $cart = $_SESSION['cart'] ?? [];
        $clean = [];
        foreach ($cart as $id => $qty) {
            $qty = (int) $qty;
            if ($qty > 0) {
                $clean[(int) $id] = $qty;
            }
        }

        return $clean;
    }

    public static function add(int $productId, int $qty = 1): bool
    {
        $product = Database::one('SELECT id, sku, price, old_price, stock, is_active FROM products WHERE id = ?', [$productId]);
        if ($product === null || (int) $product['is_active'] !== 1) {
            return false;
        }

        // Unpriced or exhausted products cannot be ordered.
        if ((float) $product['price'] <= 0 || (int) $product['stock'] <= 0) {
            return false;
        }

        $qty = max(1, $qty);
        $current = self::raw()[$productId] ?? 0;
        $newQty = min($current + $qty, (int) $product['stock']);

        $_SESSION['cart'][$productId] = $newQty;
        self::$rows = null;

        return true;
    }

    public static function update(int $productId, int $qty): void
    {
        if ($qty <= 0) {
            self::remove($productId);
            return;
        }

        if (!isset($_SESSION['cart'][$productId])) {
            return;
        }

        $stock = (int) Database::value('SELECT stock FROM products WHERE id = ?', [$productId]);
        $_SESSION['cart'][$productId] = $stock > 0 ? min($qty, $stock) : $qty;
        self::$rows = null;
    }

    public static function remove(int $productId): void
    {
        unset($_SESSION['cart'][$productId]);
        self::$rows = null;
    }

    public static function clear(): void
    {
        unset($_SESSION['cart'], $_SESSION['coupon']);
        self::$rows = null;
    }

    public static function count(): int
    {
        return array_sum(self::raw());
    }

    public static function isEmpty(): bool
    {
        return self::raw() === [];
    }

    /** Basket rows with product data joined in. */
    public static function items(): array
    {
        if (self::$rows !== null) {
            return self::$rows;
        }

        $raw = self::raw();
        if ($raw === []) {
            return self::$rows = [];
        }

        $ids = array_keys($raw);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        // The brand is joined in because products.manufacturer is optional free
        // text: most rows only carry a brand, and the cart modal shows whichever
        // of the two is available as the manufacturer.
        $products = Database::all(
            "SELECT p.*, b.name AS brand_name, b.slug AS brand_slug
             FROM products p LEFT JOIN brands b ON b.id = p.brand_id
             WHERE p.id IN ($placeholders)",
            $ids
        );

        $rows = [];
        foreach ($products as $product) {
            $qty = $raw[(int) $product['id']] ?? 0;
            if ($qty <= 0) {
                continue;
            }
            $price = (float) $product['price'];
            $rows[] = [
                'product' => $product,
                'qty' => $qty,
                'unit_price' => $price,
                'line_total' => round($price * $qty, 2),
            ];
        }

        return self::$rows = $rows;
    }

    public static function subtotal(): float
    {
        $total = 0.0;
        foreach (self::items() as $row) {
            $total += $row['line_total'];
        }

        return round($total, 2);
    }

    public static function applyCoupon(string $code): array
    {
        $coupon = Database::one(
            'SELECT * FROM coupons WHERE UPPER(code) = UPPER(?) AND is_active = 1',
            [trim($code)]
        );

        if ($coupon === null) {
            return [false, 'That coupon code is not valid.'];
        }

        if ($coupon['expires_at'] !== null && $coupon['expires_at'] < date('Y-m-d')) {
            return [false, 'That coupon has expired.'];
        }

        if ($coupon['usage_limit'] !== null && (int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
            return [false, 'That coupon has reached its usage limit.'];
        }

        if (self::subtotal() < (float) $coupon['min_subtotal']) {
            return [false, sprintf('This coupon requires a minimum order of %s.', money($coupon['min_subtotal']))];
        }

        $_SESSION['coupon'] = $coupon['code'];

        return [true, 'Coupon "' . $coupon['code'] . '" applied.'];
    }

    public static function removeCoupon(): void
    {
        unset($_SESSION['coupon']);
    }

    public static function coupon(): ?array
    {
        $code = $_SESSION['coupon'] ?? null;
        if (!$code) {
            return null;
        }

        $coupon = Database::one('SELECT * FROM coupons WHERE code = ? AND is_active = 1', [$code]);
        if ($coupon === null) {
            self::removeCoupon();
            return null;
        }

        return $coupon;
    }

    public static function discount(): float
    {
        $coupon = self::coupon();
        if ($coupon === null) {
            return 0.0;
        }

        $subtotal = self::subtotal();
        $discount = $coupon['type'] === 'percent'
            ? $subtotal * ((float) $coupon['value'] / 100)
            : (float) $coupon['value'];

        return round(min($discount, $subtotal), 2);
    }

    /**
     * Delivery cost for the basket.
     *
     * International is the cheaper service; US domestic costs 20% more. Until
     * the customer reaches checkout the service they picked in the cart modal
     * decides; once a shipping country is known that country wins, so a US
     * address is always charged the domestic rate.
     */
    public static function shipping(string $country = ''): float
    {
        if (self::isEmpty()) {
            return 0.0;
        }

        if (self::amountBeforeShipping() >= (float) config('app.free_shipping_threshold')) {
            return 0.0;
        }

        $domestic = $country !== ''
            ? self::isDomestic($country)
            : self::shippingService() === self::SERVICE_DOMESTIC;

        return $domestic
            ? (float) config('app.shipping_domestic_rate')
            : (float) config('app.shipping_international_rate');
    }

    /** Basket value the delivery fee is calculated on, after any coupon. */
    public static function amountBeforeShipping(): float
    {
        return round(max(0, self::subtotal() - self::discount()), 2);
    }

    /** Delivery service chosen in the cart modal; international by default. */
    public static function shippingService(): string
    {
        return ($_SESSION['shipping_service'] ?? '') === self::SERVICE_DOMESTIC
            ? self::SERVICE_DOMESTIC
            : self::SERVICE_INTERNATIONAL;
    }

    public static function setShippingService(string $service): void
    {
        $_SESSION['shipping_service'] = trim($service) === self::SERVICE_DOMESTIC
            ? self::SERVICE_DOMESTIC
            : self::SERVICE_INTERNATIONAL;
    }

    /** @return array{international:float,domestic:float,threshold:float} */
    public static function shippingRates(): array
    {
        return [
            'international' => (float) config('app.shipping_international_rate'),
            'domestic' => (float) config('app.shipping_domestic_rate'),
            'threshold' => (float) config('app.free_shipping_threshold'),
        ];
    }

    /** True once the basket qualifies for free delivery. */
    public static function hasFreeShipping(): bool
    {
        return !self::isEmpty()
            && self::amountBeforeShipping() >= (float) config('app.free_shipping_threshold');
    }

    /** True when a free-text country means the United States. */
    public static function isDomestic(string $country): bool
    {
        $value = strtolower(trim(preg_replace('/\s+/', ' ', $country) ?? ''));
        $value = rtrim($value, '.');

        return in_array($value, ['us', 'u.s', 'usa', 'u.s.a', 'united states', 'united states of america'], true);
    }

    public static function total(string $country = ''): float
    {
        return round(max(0, self::subtotal() - self::discount() + self::shipping($country)), 2);
    }
}
