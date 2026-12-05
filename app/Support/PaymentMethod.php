<?php

declare(strict_types=1);

namespace App\Support;

/**
 * The crypto payment methods offered at checkout.
 *
 * One place describes each coin: its label, receive address, how many network
 * confirmations are required, the amount the customer has to send and the wallet
 * link the buttons open. The checkout, the payment page and the order view all
 * read from here so they can never drift apart.
 */
final class PaymentMethod
{
    public const BITCOIN = 'bitcoin';
    public const ETHEREUM = 'ethereum';

    /** @return array<int,string> */
    public static function keys(): array
    {
        return [self::BITCOIN, self::ETHEREUM];
    }

    /** True when a submitted value names one of the supported methods. */
    public static function isValid(string $value): bool
    {
        return in_array(
            strtolower(trim($value)),
            ['bitcoin', 'btc', 'ethereum', 'eth', 'ether'],
            true
        );
    }

    /** Canonical key for an alias such as "btc" or "ETH". */
    public static function normalise(string $value): string
    {
        return in_array(strtolower(trim($value)), ['ethereum', 'eth', 'ether'], true)
            ? self::ETHEREUM
            : self::BITCOIN;
    }

    /**
     * Official coin mark as inline SVG: no icon font, no external requests.
     *
     * Both marks use the real 32x32 brand geometry (Bitcoin: orange roundel with
     * the white B; Ethereum: the blue diamond), so they read as the actual logos
     * at any size and stay crisp on retina screens.
     */
    public static function icon(string $key): string
    {
        if (self::normalise($key) === self::ETHEREUM) {
            return '<svg class="coin-icon coin-icon--eth" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'
                . '<circle cx="16" cy="16" r="16" fill="#627EEA"/>'
                . '<path fill="#fff" fill-opacity=".602" d="M16.498 4v8.87l7.497 3.35z"/>'
                . '<path fill="#fff" d="M16.498 4 9 16.22l7.498-3.35z"/>'
                . '<path fill="#fff" fill-opacity=".602" d="M16.498 21.968v6.027L24 17.616z"/>'
                . '<path fill="#fff" d="M16.498 27.995v-6.028L9 17.616z"/>'
                . '<path fill="#fff" fill-opacity=".2" d="m16.498 20.573 7.497-4.353-7.497-3.348z"/>'
                . '<path fill="#fff" fill-opacity=".602" d="m9 16.22 7.498 4.353v-7.701z"/>'
                . '</svg>';
        }

        return '<svg class="coin-icon coin-icon--btc" viewBox="0 0 32 32" aria-hidden="true" focusable="false">'
            . '<circle cx="16" cy="16" r="16" fill="#F7931A"/>'
            . '<path fill="#fff" fill-rule="nonzero" d="M23.189 14.02c.314-2.096-1.283-3.223-3.465-3.975l.708-2.84-1.728-.43-.69 2.765c-.454-.114-.92-.22-1.385-.326l.695-2.783L15.596 6l-.708 2.839c-.376-.086-.746-.17-1.104-.26l.002-.009-2.384-.595-.46 1.846s1.283.294 1.256.312c.7.175.826.638.805 1.006l-.806 3.235c.048.012.11.03.18.057l-.183-.045-1.13 4.532c-.086.212-.303.531-.793.41.018.025-1.256-.313-1.256-.313l-.858 1.978 2.25.561c.418.105.828.215 1.231.318l-.715 2.872 1.727.43.708-2.84c.472.127.93.245 1.378.357l-.706 2.828 1.728.43.715-2.866c2.948.558 5.164.333 6.097-2.333.752-2.146-.037-3.385-1.588-4.192 1.13-.26 1.979-1.003 2.206-2.537zm-3.949 5.537c-.535 2.145-4.144.985-5.316.694l.948-3.8c1.172.293 4.93.872 4.368 3.106zm.534-5.568c-.488 1.953-3.489.96-4.465.717l.86-3.447c.975.243 4.113.696 3.605 2.73z"/>'
            . '</svg>';
    }

    /** True when an address looks like it belongs to this coin's network. */
    public static function addressFits(string $key, string $address): bool
    {
        $address = trim($address);
        if ($address === '') {
            return false;
        }

        if (self::normalise($key) === self::ETHEREUM) {
            return preg_match('/^0x[0-9a-fA-F]{40}$/', $address) === 1;
        }

        // Base58 (1…/3…) or bech32 (bc1…).
        return preg_match('/^(?:[13][1-9A-HJ-NP-Za-km-z]{25,34}|bc1[02-9ac-hj-np-z]{11,71})$/i', $address) === 1;
    }

    /**
     * Every supported method, keyed by its canonical name.
     *
     * @return array<string,array{key:string,label:string,symbol:string,network:string,token:string,address:string,confirmations:int,usd_rate:float,decimals:int,wallet_scheme:string,explorer:string,blurb:string}>
     */
    public static function all(): array
    {
        $btc = (array) config('payments.btc', []);
        $eth = (array) config('payments.eth', []);

        return [
            self::BITCOIN => [
                'key' => self::BITCOIN,
                'label' => 'Bitcoin',
                'symbol' => 'BTC',
                'network' => 'Bitcoin',
                'token' => 'Bitcoin (BTC)',
                'address' => trim((string) ($btc['address'] ?? '')),
                'confirmations' => max(1, (int) ($btc['confirmations'] ?? 2)),
                'usd_rate' => (float) ($btc['usd_rate'] ?? 0),
                'decimals' => 8,
                'wallet_scheme' => 'bitcoin',
                'explorer' => 'https://mempool.space/tx/',
                'blurb' => 'Send Bitcoin (BTC) on the Bitcoin network.',
            ],
            self::ETHEREUM => [
                'key' => self::ETHEREUM,
                'label' => 'Ethereum',
                'symbol' => 'ETH',
                'network' => 'Ethereum',
                'token' => 'Ethereum (ETH)',
                'address' => trim((string) ($eth['address'] ?? '')),
                'confirmations' => max(1, (int) ($eth['confirmations'] ?? 12)),
                'usd_rate' => (float) ($eth['usd_rate'] ?? 0),
                'decimals' => 6,
                'wallet_scheme' => 'ethereum',
                'explorer' => 'https://etherscan.io/tx/',
                'blurb' => 'Send Ether (ETH) on the Ethereum mainnet (ERC-20 network).',
            ],
        ];
    }

    /**
     * @return array{key:string,label:string,symbol:string,network:string,token:string,address:string,confirmations:int,usd_rate:float,decimals:int,wallet_scheme:string,explorer:string,blurb:string}
     */
    public static function get(?string $key): array
    {
        $all = self::all();

        return $all[self::normalise((string) $key)];
    }

    /**
     * Amount the customer must send, as a decimal string.
     *
     * Bitcoin uses the amount locked on the order at checkout. Ethereum has no
     * per-order unit stored (its wei value exceeds the BIGINT column), so the
     * amount is converted from the order total at the configured ETH rate.
     * Null means no rate is configured and support confirms the amount.
     */
    public static function amount(array $order, array $method): ?string
    {
        if ($method['key'] === self::BITCOIN) {
            $sat = (int) ($order['payment_amount_sat'] ?? 0);
            if ($sat > 0) {
                return number_format($sat / 100000000.0, 8, '.', '');
            }
        }

        $rate = (float) $method['usd_rate'];
        if ($rate <= 0) {
            return null;
        }

        return number_format((float) $order['total'] / $rate, (int) $method['decimals'], '.', '');
    }

    /** Wallet deep link (BIP-21 for Bitcoin, EIP-681 for Ethereum). */
    public static function uri(array $method, string $address, ?string $amount, string $label): string
    {
        if ($address === '') {
            return '';
        }

        if ($method['key'] === self::ETHEREUM) {
            $wei = self::etherToWei($amount);

            return 'ethereum:' . $address . ($wei !== null ? '?value=' . $wei : '');
        }

        $uri = 'bitcoin:' . $address . '?label=' . rawurlencode($label);
        if ($amount !== null && $amount !== '') {
            $uri .= '&amount=' . $amount;
        }

        return $uri;
    }

    /** Transaction explorer link, empty when the hash is not known/fitting. */
    public static function explorerUrl(array $method, string $txHash): string
    {
        $txHash = trim($txHash);
        if ($txHash === '') {
            return '';
        }

        return (string) $method['explorer'] . rawurlencode($txHash);
    }

    /** Convert a decimal ETH amount to wei without bcmath. */
    private static function etherToWei(?string $amount): ?string
    {
        if ($amount === null || $amount === '' || !preg_match('/^\d+(?:\.\d+)?$/', $amount)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        $wei = ltrim($whole . substr(str_pad($fraction, 18, '0'), 0, 18), '0');

        return $wei === '' ? '0' : $wei;
    }
}
