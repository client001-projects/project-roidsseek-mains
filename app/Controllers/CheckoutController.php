<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\Auth;
use App\Support\Cart;
use App\Support\Database;
use App\Support\Payment;
use App\Support\PaymentAccess;
use App\Support\PaymentMethod;
use App\Support\View;
use Throwable;

class CheckoutController
{
    public function index(): void
    {
        if (Cart::isEmpty()) {
            flash('error', 'Your cart is empty.');
            redirect('cart');
        }

        // Price the summary for the country the form is pre-filled with.
        $country = (string) old('shipping_country', (string) (\App\Support\Site::get('country', '') ?: 'US'));

        View::render('pages/checkout', [
            'title' => 'Checkout - RoidsSeek',
            'items' => Cart::items(),
            'subtotal' => Cart::subtotal(),
            'discount' => Cart::discount(),
            'shipping' => Cart::shipping($country),
            'total' => Cart::total($country),
            'coupon' => Cart::coupon(),
            'errors' => [],
        ]);
    }

    public function place(): void
    {
        if (!is_post()) {
            redirect('checkout');
        }
        verify_csrf();

        if (Cart::isEmpty()) {
            flash('error', 'Your cart is empty.');
            redirect('cart');
        }

        $data = [
            'email' => strtolower(trim((string) input('email', ''))),
            'name' => trim((string) input('shipping_name', '')),
            'phone' => trim((string) input('shipping_phone', '')),
            'address' => trim((string) input('shipping_address', '')),
            'city' => trim((string) input('shipping_city', '')),
            'state' => trim((string) input('shipping_state', '')),
            'postal' => trim((string) input('shipping_postal', '')),
            'country' => trim((string) input('shipping_country', '')),
            // Crypto only: the customer picks Bitcoin or Ethereum.
            'payment' => PaymentMethod::normalise((string) input('payment_method', PaymentMethod::BITCOIN)),
            'notes' => trim((string) input('notes', '')),
        ];
        $requestedPayment = trim((string) input('payment_method', PaymentMethod::BITCOIN));

        $errors = [];
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($data['name'] === '') {
            $errors['shipping_name'] = 'Enter the recipient name.';
        }
        if ($data['address'] === '') {
            $errors['shipping_address'] = 'Enter a shipping address.';
        }
        if ($data['country'] === '') {
            $errors['shipping_country'] = 'Enter a country.';
        }
        if (!PaymentMethod::isValid($requestedPayment)) {
            $errors['payment_method'] = 'Choose Bitcoin or Ethereum to pay with.';
        }

        if ($errors !== []) {
            remember_old($_POST);
            View::render('pages/checkout', [
                'title' => 'Checkout - RoidsSeek',
                'items' => Cart::items(),
                'subtotal' => Cart::subtotal(),
                'discount' => Cart::discount(),
                'shipping' => Cart::shipping($data['country']),
                'total' => Cart::total($data['country']),
                'coupon' => Cart::coupon(),
                'errors' => $errors,
            ]);
            return;
        }

        $items = Cart::items();
        foreach ($items as $row) {
            if ((float) $row['unit_price'] <= 0) {
                flash('error', 'One of the products in your cart is no longer available. Please remove it and try again.');
                redirect('cart');
            }
        }

        $subtotal = Cart::subtotal();
        $discount = Cart::discount();
        $shipping = Cart::shipping($data['country']);
        $total = Cart::total($data['country']);
        $coupon = Cart::coupon();

        // Lock the coin quote and payment window at checkout time so the
        // customer pays the amount that was displayed and the window cannot
        // drift. Ethereum has no locked unit (wei exceeds the column), so its
        // amount is derived from the order total when the page is rendered.
        $method = PaymentMethod::get($data['payment']);
        $usdRate = (float) $method['usd_rate'];
        $paymentAddress = trim((string) $method['address']);
        $paymentAmountSat = $method['key'] === PaymentMethod::BITCOIN
            ? Payment::generateAmountSat((float) $total, $usdRate > 0 ? (string) $usdRate : '')
            : 0;
        $paymentNetwork = (string) $method['network'];
        $paymentToken = (string) $method['token'];
        $windowMinutes = max(1, (int) config('payments.window_minutes', 15));
        $paymentExpiresAt = gmdate('Y-m-d H:i:s', time() + ($windowMinutes * 60));

        $orderNumber = 'RS-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

        $pdo = Database::pdo();
        try {
            $pdo->beginTransaction();

            $orderId = Database::insert(
                'INSERT INTO orders (order_number, user_id, email, status, subtotal, discount, shipping_total, total,
                    coupon_code, payment_method, payment_address, payment_amount_sat, payment_network, payment_token,
                    payment_expires_at, shipping_name, shipping_phone, shipping_address, shipping_city,
                    shipping_state, shipping_postal, shipping_country, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $orderNumber,
                    Auth::id(),
                    $data['email'],
                    'pending_payment',
                    $subtotal,
                    $discount,
                    $shipping,
                    $total,
                    $coupon['code'] ?? null,
                    $data['payment'],
                    $paymentAddress !== '' ? $paymentAddress : null,
                    $paymentAmountSat,
                    $paymentNetwork,
                    $paymentToken,
                    $paymentExpiresAt,
                    $data['name'],
                    $data['phone'],
                    $data['address'],
                    $data['city'],
                    $data['state'],
                    $data['postal'],
                    $data['country'],
                    $data['notes'],
                ]
            );

            foreach ($items as $row) {
                $product = $row['product'];
                Database::run(
                    'INSERT INTO order_items (order_id, product_id, name, sku, unit_price, qty, total)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$orderId, $product['id'], $product['name'], $product['sku'], $row['unit_price'], $row['qty'], $row['line_total']]
                );

                Database::run(
                    'UPDATE products SET stock = GREATEST(stock - ?, 0) WHERE id = ?',
                    [$row['qty'], $product['id']]
                );
            }

            if ($coupon !== null) {
                Database::run('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [$coupon['id']]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[checkout] could not place order: ' . $e->getMessage());
            flash('error', 'We could not place the order. Please try again.');
            redirect('checkout');
        }

        Cart::clear();
        unset($_SESSION['_old']);
        $_SESSION['last_order'] = $orderNumber;

        // Signed guest link so the customer can reopen the payment page from
        // another device. Empty when PAYMENT_GUEST_SECRET is not configured.
        $guestToken = PaymentAccess::signGuestToken($orderId, $data['email'], (int) config('payments.guest_ttl_minutes', 1440));

        $paymentParams = ['orderId' => $orderNumber];
        if ($guestToken !== '') {
            $paymentParams['token'] = $guestToken;
        }

        redirect('checkout/payment', $paymentParams);
    }

    public function confirmation(string $number): void
    {
        $order = Database::one('SELECT * FROM orders WHERE order_number = ?', [$number]);
        if ($order === null) {
            http_response_code(404);
            View::render('pages/404', ['title' => 'Order not found - RoidsSeek']);
            return;
        }

        $allowed = ($_SESSION['last_order'] ?? null) === $number
            || (Auth::check() && (int) $order['user_id'] === Auth::id())
            || Auth::isAdmin();

        if (!$allowed) {
            flash('error', 'Please sign in to view that order.');
            redirect('login');
        }

        $items = Database::all('SELECT * FROM order_items WHERE order_id = ?', [$order['id']]);

        View::render('pages/order', [
            'title' => 'Order ' . $order['order_number'] . ' - RoidsSeek',
            'order' => $order,
            'items' => $items,
            'justPlaced' => ($_SESSION['last_order'] ?? null) === $number,
        ]);
    }
}
