<?php
// Sync product prices from mirrored category pages.
//
// Usage:
//   php tools/price_sync.php "<dir with saved category pages>"          # dry run
//   php tools/price_sync.php "<dir>" --apply                            # write DB + JSON
//
// Matching, most reliable first:
//   1. SKU without the /USA or /INT suffix
//   2. the reference product id, which is kept in the slug suffix and in
//      RS-<id> SKUs on rows imported without a manufacturer SKU
//   3. an exact, case-insensitive product name when that name is unique
//
// products.price holds the international unit price; US domestic delivery is
// priced as a service on top of it. A struck-through reference price becomes
// old_price.
$dir = $argv[1] ?? '';
$apply = in_array('--apply', $argv, true);

if ($dir === '' || !is_dir($dir)) {
    fwrite(STDERR, "usage: php tools/price_sync.php <dir> [--apply]\n");
    exit(1);
}

$root = dirname(__DIR__);

// --- reference prices -------------------------------------------------------
$ref = [];
foreach (glob($dir . '/*.html') ?: [] as $file) {
    $html = (string) file_get_contents($file);
    foreach (preg_split('#(?=<div class="items-prod)#', $html) ?: [] as $card) {
        if (!preg_match('#data-variations="([^"]+)"#', $card, $vm)) {
            continue;
        }
        $variations = json_decode(html_entity_decode($vm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
        if (!is_array($variations)) {
            continue;
        }
        preg_match('#data-title="([^"]*)"#', $card, $tm);
        preg_match('#data-price="([0-9.]+)"#', $card, $pm);
        preg_match('#^(.*?)-(\d{3,})\.html#m', $card, $im);
        $base = null;
        $entry = [
            'title' => html_entity_decode($tm[1] ?? '', ENT_QUOTES, 'UTF-8'),
            'card' => (float) ($pm[1] ?? 0),
            'pid' => $im[2] ?? '',
        ];
        foreach ($variations as $v) {
            $sku = (string) ($v['id'] ?? '');
            $base = $base ?? preg_replace('#/(USA|INT)$#', '', $sku);
            $loc = str_contains($sku, '/USA') ? 'usa' : 'int';
            $entry[$loc] = (float) $v['unitPrice'];
            $entry[$loc . '_init'] = (float) ($v['unitPrice_init'] ?? $v['unitPrice']);
        }
        if ($base !== null && $base !== '' && !isset($ref[$base])) {
            $ref[$base] = $entry;
        }
    }
}

// --- config/prices.php ------------------------------------------------------
if (in_array('--write-config', $argv, true)) {
    $map = [];
    foreach ($ref as $base => $r) {
        $price = $r['int'] ?? $r['usa'] ?? $r['card'];
        if ($price <= 0) {
            continue;
        }
        $init = $r['int_init'] ?? $r['usa_init'] ?? null;
        $row = ['price' => round($price, 2), 'old_price' => ($init !== null && $init > $price) ? round($init, 2) : null];
        $map[$base] = $row;
        if ($r['pid'] !== '') {
            $map['RS-' . $r['pid']] = $row;
        }
    }
    ksort($map);
    $out = "<?php\n\n// Prices from the mirrored category pages of the reference store.\n"
        . "// Read by App\\Support\\Database, so every product row carries these prices\n"
        . "// whatever the products table holds. Keyed by SKU without the /USA or /INT\n"
        . "// suffix, and by RS-<reference product id> for rows imported without a\n"
        . "// manufacturer SKU. Regenerate with:\n"
        . "//   php tools/price_sync.php \"<dir with saved category pages>\" --write-config\n\n"
        . "return [\n";
    foreach ($map as $sku => $row) {
        $out .= "    '" . addslashes($sku) . "' => ['price' => "
            . var_export($row['price'], true) . ", 'old_price' => "
            . ($row['old_price'] === null ? 'null' : var_export($row['old_price'], true)) . "],\n";
    }
    $out .= "];\n";
    file_put_contents($root . '/config/prices.php', $out);
    printf("wrote config/prices.php with %d entries.\n", count($map));
    exit(0);
}

// --- store rows -------------------------------------------------------------
require $root . '/app/bootstrap.php';

$rows = \App\Support\Database::all('SELECT id, sku, slug, name, price, old_price FROM products ORDER BY id');
$bySku = [];
$byPid = [];
$byName = [];
foreach ($rows as $i => $r) {
    $bySku[preg_replace('#/(USA|INT)$#', '', (string) $r['sku'])] = $i;
    if (preg_match('#^(?:RS-)?(\d{3,})$#', (string) $r['sku'], $m)) {
        $byPid[$m[1]] ??= $i;
    }
    if (preg_match('#-(\d{3,})$#', (string) $r['slug'], $m)) {
        $byPid[$m[1]] ??= $i;
    }
    $byName[mb_strtolower(trim((string) $r['name']))][] = $i;
}

$changes = [];
$matched = [];
$same = 0;
$missed = [];
$used = [];
$method = ['sku' => 0, 'id' => 0, 'name' => 0];
foreach ($ref as $base => $r) {
    $price = $r['int'] ?? $r['usa'] ?? $r['card'];
    $init = $r['int_init'] ?? $r['usa_init'] ?? null;
    if ($price <= 0) {
        $missed[$base] = $r['title'] . ' (no price on the reference page)';
        continue;
    }
    $idx = $bySku[$base] ?? null;
    $how = 'sku';
    if ($idx === null && $r['pid'] !== '') {
        $idx = $byPid[$r['pid']] ?? null;
        $how = 'id';
    }
    if ($idx === null) {
        $hits = $byName[mb_strtolower(trim($r['title']))] ?? [];
        if (count($hits) !== 1) {
            $missed[$base] = $r['title'] . (count($hits) > 1 ? ' (several products share this name)' : ' (no such product)');
            continue;
        }
        $idx = $hits[0];
        $how = 'name';
    }
    if (isset($used[$idx])) {
        $missed[$base] = $r['title'] . ' (same row already matched by ' . $used[$idx] . ')';
        continue;
    }
    $used[$idx] = $base;
    $method[$how]++;

    $p = $rows[$idx];
    $newPrice = round($price, 2);
    $old = $init !== null && $init > $price ? round($init, 2) : null;
    $curOld = ($p['old_price'] === null || $p['old_price'] === '') ? null : round((float) $p['old_price'], 2);
    $entry = [
        'id' => $p['id'],
        'sku' => $p['sku'],
        'ref_sku' => $base,
        'ref_pid' => $r['pid'],
        'name' => $p['name'],
        'from' => (float) $p['price'],
        'to' => $newPrice,
        'old_from' => $curOld,
        'old_to' => $old,
        'how' => $how,
    ];
    $matched[] = $entry;
    if (abs((float) $p['price'] - $newPrice) < 0.01 && $curOld === $old) {
        $same++;
        continue;
    }
    $changes[] = $entry;
}

printf("reference products: %d | store products: %d\n", count($ref), count($rows));
printf("matched by sku: %d, by reference id: %d, by name: %d\n", $method['sku'], $method['id'], $method['name']);
printf("already correct: %d | to change: %d | not matched: %d\n\n", $same, count($changes), count($missed));

foreach ($changes as $c) {
    $oldNote = $c['old_to'] !== null || $c['old_from'] !== null
        ? '  old ' . ($c['old_from'] ?? '-') . ' -> ' . ($c['old_to'] ?? '-') : '';
    printf("%-9s %-22s %-32s %8s -> %-8s [%s]%s\n", $c['id'], $c['sku'], mb_substr($c['name'], 0, 32), $c['from'], $c['to'], $c['how'], $oldNote);
}

if ($missed !== []) {
    echo "\n== not matched (left untouched) ==\n";
    foreach ($missed as $base => $why) {
        printf("%-24s %s\n", $base, $why);
    }
}

if (!$apply) {
    echo "\nDry run. Add --apply to write the database and database/data/products.json.\n";
    exit(0);
}

$pdo = \App\Support\Database::pdo();
$pdo->beginTransaction();
$stmt = $pdo->prepare('UPDATE products SET price = ?, old_price = ? WHERE id = ?');
foreach ($changes as $c) {
    $stmt->execute([$c['to'], $c['old_to'], $c['id']]);
}
$pdo->commit();

// Keep the seed file in step so a fresh import does not undo the correction.
// database/import_static.py writes one space per indent level, so reformat the
// same way to keep the diff to the prices that changed.
$jsonPath = $root . '/database/data/products.json';
$data = json_decode((string) file_get_contents($jsonPath), true) ?: [];
$bySku = [];
$byPid = [];
foreach ($matched as $c) {
    $bySku[$c['ref_sku']] = $c;
    $byPid[(string) $c['ref_pid']] = $c;
}
$touched = 0;
foreach ($data as $i => $p) {
    $key = preg_replace('#/(USA|INT)$#', '', (string) ($p['sku'] ?? ''));
    $c = $bySku[$key] ?? $byPid[(string) ($p['id'] ?? '')] ?? null;
    if ($c === null) {
        continue;
    }
    $data[$i]['price'] = (float) $c['to'];
    $data[$i]['old_price'] = $c['old_to'] === null ? null : (float) $c['old_to'];
    $touched++;
}
$json = json_encode(
    $data,
    JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
);
$json = preg_replace_callback(
    '/^( +)/m',
    static fn (array $m): string => str_repeat(' ', intdiv(strlen($m[1]), 4)),
    (string) $json
);
// import_static.py leaves no trailing newline; keep it that way.
file_put_contents($jsonPath, rtrim((string) $json, "\n"));

printf("\nupdated %d database rows and %d products.json entries.\n", count($changes), $touched);
