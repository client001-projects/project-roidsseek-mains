<?php
use App\Support\Nav;

$navCategories = Nav::categories();
$navBrands = Nav::brands();
$navGoals = Nav::goals();
$user = user();
$flashSuccess = flash('success');
$flashError = flash('error');
$isHome = (string) ($_GET[route_param()] ?? $_GET['r'] ?? '') === '';

// Controllers pass an SEO definition; the legacy $title/$description pair is
// still accepted so every route keeps working while pages are migrated.
$seo = \App\Support\Seo::page($seo ?? array_filter([
    'title' => $title ?? '',
    'description' => $description ?? '',
], static fn ($value) => $value !== ''));
$htmlLang = \App\Support\Site::htmlLang();
$logoPath = (string) \App\Support\Site::get('logoPath', '');
$brandName = \App\Support\Site::name();
?>
<!DOCTYPE html>
<html<?= $htmlLang !== '' ? ' lang="' . e($htmlLang) . '"' : '' ?>>
<head prefix="og: http://ogp.me/ns#">
    <?php require __DIR__ . '/partials/seo-head.php'; ?>
    <!-- Favicons. Google Search reads a square icon of at least 48x48 from the
         home page, so keep the 96x96 and 144x144 PNGs reachable. /favicon.ico is
         a real multi-size ICO (16/32/48px) for browsers that request it directly. -->
    <link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48">
    <link rel="icon" type="image/png" sizes="16x16" href="/assets/img/favicon-16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/assets/img/favicon-96.png">
    <link rel="icon" type="image/png" sizes="144x144" href="/assets/img/favicon-144.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/img/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <link rel="stylesheet" href="<?= e(asset('css/theme.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/compat.css')) ?>">
</head>
<body class="<?= $isHome ? 'home' : '' ?>">
<div id="quick-search" data-characters="More then 4 characters" data-outofstock="Out of stock" data-search="Search" data-noitems="No Items" data-itemsfound="0 Items Found">
    <div class="quick-search-overlay"></div>
    <div class="quick-search-content">
        <div class="quick-search-field-container container">
            <form action="<?= e(url()) ?>" method="get" id="searchform">
                <input type="hidden" name="<?= e(route_param()) ?>" value="search">
                <button type="submit">
                    <img src="<?= e(asset('img/ico-search-444.svg')) ?>" alt="Search Button" title="Search Button">
                </button>
                <span class="loader">
                    <img src="<?= e(asset('img/ajax-loader.gif')) ?>" alt="Ajax Loader">
                </span>
                <input type="text" autocomplete="off" id="textbox" class="text quick-search-field" maxlength="100" name="q" value="" placeholder="Search">
            </form>
            <div id="result"></div>
        </div>
    </div>
</div>

<header class="header-fixed">
    <div class="container nav-container">
        <span class="mob-menu close-btn-js">
            <img src="<?= e(asset('img/mob-menu.svg')) ?>" alt="Mobile Menu" title="Mobile Menu">
        </span>
        <a class="logo" href="<?= e(url()) ?>">
            <img src="<?= e($logoPath !== '' ? image_url($logoPath) : image_url('assets/img/77094.webp')) ?>"
                 alt="<?= e($brandName !== '' ? $brandName : 'Home') ?>">
        </a>
        <nav class="nav-menu">
            <span class="close-btn close-btn-js">
                <img src="<?= e(asset('img/ico-close-444.svg')) ?>" alt="Close Button">
            </span>
            <form action="<?= e(url()) ?>" method="get" class="searchform-mob" id="searchform-mob">
                <input type="hidden" name="<?= e(route_param()) ?>" value="search">
                <button type="submit">
                    <img src="<?= e(asset('img/ico-search-444.svg')) ?>" alt="Search Button">
                </button>
                <input type="text" class="text" maxlength="100" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search">
            </form>
            <ul class="menu-lvl-1">
                <li class="d-lg-none">
                    <a href="<?= e($user ? url('account') : url('login')) ?>">
                        <?= $user ? 'My Account' : 'Login' ?>
                    </a>
                </li>
                <li class="d-lg-none">
                    <a href="<?= e($user ? url('logout') : url('register')) ?>">
                        <?= $user ? 'Logout' : 'Join' ?>
                    </a>
                </li>
                <li class="">
                    <a href="<?= e(url('sale')) ?>"><span style="font-weight: bold;color: red;">ON SALE</span></a>
                </li>
                <li>
                    <span class="has-children">SHIPPING</span>
                    <div class="dropdown-menu">
                        <div class="container">
                            <ul class="menu-lvl-2">
                                <li class="">
                                    <a href="<?= e(url('shipping', ['slug' => 'usa'])) ?>" title="View products in USA DOMESTIC">USA DOMESTIC</a>
                                </li>
                                <li class="">
                                    <a href="<?= e(url('shipping', ['slug' => 'international'])) ?>" title="View products in International">International</a>
                                </li>
                            </ul>
                        </div>
                    </div>
                </li>
                <li>
                    <span class="has-children">Categories</span>
                    <div class="dropdown-menu">
                        <div class="container">
                            <ul class="menu-lvl-2">
                                <?php foreach ($navCategories as $category): ?>
                                    <li class="">
                                        <a href="<?= e(url('category', ['slug' => $category['slug']])) ?>" title="View products in <?= e($category['name']) ?>">
                                            <?= e($category['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </li>
                <li>
                    <span class="has-children">Brands</span>
                    <div class="dropdown-menu">
                        <div class="container">
                            <ul class="menu-lvl-2">
                                <?php foreach ($navBrands as $brand): ?>
                                    <li class="">
                                        <a href="<?= e(url('brand', ['slug' => $brand['slug']])) ?>" title="View products in <?= e($brand['name']) ?>">
                                            <?= e($brand['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </li>
                <li>
                    <span class="has-children">By Goal</span>
                    <div class="dropdown-menu">
                        <div class="container">
                            <ul class="menu-lvl-2">
                                <?php foreach ($navGoals as $goal): ?>
                                    <li class="">
                                        <a href="<?= e(url('goal', ['slug' => $goal['slug']])) ?>" title="View products in <?= e($goal['name']) ?>">
                                            <?= e($goal['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                </li>
                <li class="">
                    <a href="<?= e(url('events')) ?>">Events</a>
                </li>
                <li class="">
                    <a href="<?= e(url('articles')) ?>">Articles</a>
                </li>
                <li class="">
                    <a href="<?= e(url('faq')) ?>">Faq</a>
                </li>
                <li class="">
                    <a href="<?= e(url('contact')) ?>">Contact Us</a>
                </li>
            </ul>
        </nav>
        <div class="user-info">
            <img id="searchBtn" class="search-btn" src="<?= e(asset('img/ico-search-444.svg')) ?>" alt="Search Button" title="Search Button">
            <?php if ($user): ?>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a class="btn std-button" href="<?= e(url('admin')) ?>">Admin</a>
                <?php endif; ?>
                <a class="btn std-button" href="<?= e(url('account')) ?>">My Account</a>
                <a class="btn std-button gray-invers" href="<?= e(url('logout')) ?>">Logout</a>
            <?php else: ?>
                <a class="btn std-button" href="<?= e(url('login')) ?>">Login</a>
                <a class="btn std-button gray-invers" href="<?= e(url('register')) ?>">Join</a>
            <?php endif; ?>
            <div class="cart-container">
                <a class="x-cartmini" href="<?= e(url('cart')) ?>" id="shopping-cart-headr" data-count="<?= cart_count() ?>">
                    <i class="shopping-cart">
                        <svg width="16" height="21" viewBox="0 0 16 21" version="1.1" xmlns="http://www.w3.org/2000/svg">
                            <g stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                                <g fill="#FFF" fill-rule="nonzero">
                                    <path d="M15.5,5.3 L12,5.3 L12,4.4 C12,2.1 10.2,0.2 8,0.2 C5.8,0.2 4,2.1 4,4.4 L4,5.3 L0.5,5.3 C0.2,5.3 0,5.5 0,5.8 L0,20.4 C0,20.7 0.2,20.9 0.5,20.9 L15.5,20.9 C15.8,20.9 16,20.7 16,20.4 L16,5.8 C16,5.5 15.8,5.3 15.5,5.3 Z M5,4.4 C5,2.7 6.4,1.2 8.1,1.2 C9.7,1.2 11,2.7 11,4.4 L11,5.3 L5,5.3 L5,4.4 Z M15,19.8 L1,19.8 L1,6.3 L4,6.3 L4,7.8 C4,8 4.2,8.2 4.5,8.2 C4.8,8.2 5,8 5,7.7 L5,6.3 L11,6.3 L11,7.8 C11,8.1 11.2,8.3 11.5,8.3 C11.8,8.3 12,8 12,7.7 L12,6.3 L15,6.3 L15,19.8 Z"></path>
                                </g>
                            </g>
                        </svg>
                    </i>
                    <span class="info">Cart (</span><span class="items"><?= cart_count() ?></span><span class="info">)</span>
                </a>
            </div>
        </div>
    </div>
</header>

<section class="wrapp">
    <main class="main">
        <?php if ($flashSuccess): ?>
            <div class="container">
                <div class="site-flash site-flash--success"><?= e($flashSuccess) ?></div>
            </div>
        <?php endif; ?>
        <?php if ($flashError): ?>
            <div class="container">
                <div class="site-flash site-flash--error"><?= e($flashError) ?></div>
            </div>
        <?php endif; ?>

        <?= $content ?>
    </main>
    <?php require __DIR__ . '/partials/footer.php'; ?>
</section>
<?php require __DIR__ . '/partials/cart-modal.php'; ?>
<script src="<?= e(asset('js/ui.js')) ?>"></script>
</body>
</html>
