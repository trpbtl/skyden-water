<?php
/*
 * AI declaration: AI-assisted about 25% · done independently by me (Eyram Awoye) about 75%.
 * AI-assisted: finding the brand product images with Claude.
 * Mine: the brands and pack sizes my client sells.
 * Project overall: about 25% AI-assisted, 75% my own work. All ideas and decisions were mine.
 */
/**
 * Brands added after the store went live. bin/sync_catalog.php adds each one (brand, product,
 * pack sizes and photo) to a live database once, then never again, so the owner can still edit
 * or delete them in Admin. New installs get them from sql/seed.sql. Raise CATALOG_VERSION after
 * adding a brand here. Prices are starting prices: the owner sets the real ones in Admin -> Products.
 */
const CATALOG_VERSION = 1;

return [
    ['brand' => 'Perla', 'description' => 'Mineral water by Multi Pac, Tema.', 'color' => '#ea580c',
     'product' => 'Perla Mineral Water', 'about' => 'Mineral water in 500 ml bottles, packed 24 to a pack.',
     'photo' => 'perla.webp', 'packs' => [[500, 24, 36.00, 15]]],
    ['brand' => 'Slemfit', 'description' => 'Purified water by Twellium.', 'color' => '#4f46e5',
     'product' => 'Slemfit Purified Water', 'about' => 'Purified drinking water from Twellium, the makers of Verna.',
     'photo' => 'slemfit.webp', 'packs' => [[500, 24, 34.00, 15], [750, 12, 32.00, 10]]],
];
